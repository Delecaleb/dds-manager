<?php

namespace App\Models;

use App\Models\Concerns\HasMarketingLocation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A key for the Front Desk phone agent: bound to one location, or a platform key (no
 * location) that serves every location the agent has a phone number for. Separate from
 * ApiKey (the Developer API): own table, own abilities, own prefix.
 */
class AgentApiKey extends Model
{
    use HasMarketingLocation;

    /** Check a caller's identity (name + birth date [+ phone]). */
    public const ABILITY_VERIFY = 'patients:verify';

    /** Read a verified caller's own upcoming appointments. */
    public const ABILITY_APPOINTMENTS = 'appointments:read';

    /** Report a finished call (outcome, summary, transcript) for the Front Desk Calls page. */
    public const ABILITY_CALLS = 'calls:write';

    /** Look up a location by its dialed number: the clinic and agent names for the greeting. */
    public const ABILITY_LOCATIONS = 'locations:read';

    /** Receive a location's Twilio auth token, to verify that a webhook really came from Twilio. */
    public const ABILITY_TWILIO = 'twilio:credentials';

    public const ABILITIES = [
        self::ABILITY_VERIFY => 'Verify a caller by name and birth date',
        self::ABILITY_APPOINTMENTS => 'Read a verified caller\'s upcoming appointments',
        self::ABILITY_CALLS => 'Report finished calls to the AI Front Desk Calls page',
        self::ABILITY_LOCATIONS => 'Look up a location by its phone number (clinic and agent names)',
        self::ABILITY_TWILIO => 'Receive a location\'s Twilio auth token to verify incoming calls',
    ];

    protected $fillable = [
        'name', 'office_id', 'clinic_num', 'abilities', 'allowed_ips', 'rate_limit_per_minute', 'expires_at',
    ];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'abilities' => 'array',
            'allowed_ips' => 'array',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * Save a new key and return it with its plain-text value (shown once).
     *
     * @return array{0: self, 1: string}
     */
    public static function issue(self $key): array
    {
        return [$key, $key->assignNewToken()];
    }

    /**
     * Replace the key's value: the old one stops working at once. Name, location, permissions
     * and request history are kept.
     *
     * @return string the new plain-text key (shown once)
     */
    public function regenerate(): string
    {
        return $this->assignNewToken();
    }

    private function assignNewToken(): string
    {
        $plain = config('front_desk_agent.key_prefix').Str::random(48);

        $this->token_hash = self::hash($plain);
        $this->token_hint = substr($plain, -4);
        $this->save();

        return $plain;
    }

    /** What an admin sees in place of the key: "dda_…a1b2". */
    public function maskedKey(): string
    {
        return config('front_desk_agent.key_prefix').'…'.$this->token_hint;
    }

    /** A key with no location serves every location; the dialed number picks one per call. */
    public function isPlatform(): bool
    {
        return $this->office_id === null;
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public static function findActive(string $plain): ?self
    {
        if ($plain === '') {
            return null;
        }

        return static::query()->active()->where('token_hash', self::hash($plain))->first();
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at')
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function allows(string $ability): bool
    {
        return in_array($ability, (array) $this->abilities, true);
    }

    public function allowsIp(?string $ip): bool
    {
        $allowed = (array) $this->allowed_ips;

        return $allowed === [] || ($ip !== null && in_array($ip, $allowed, true));
    }

    public function revoke(): void
    {
        $this->forceFill(['revoked_at' => now()])->save();
    }

    public function logs(): HasMany
    {
        return $this->hasMany(AgentApiLog::class);
    }
}
