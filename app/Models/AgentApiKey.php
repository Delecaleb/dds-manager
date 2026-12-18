<?php

namespace App\Models;

use App\Models\Concerns\HasMarketingLocation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A key for the Front Desk phone agent, bound to exactly one location. Separate from
 * ApiKey (the Developer API): own table, own abilities, own prefix.
 */
class AgentApiKey extends Model
{
    use HasMarketingLocation;

    /** Check a caller's identity (name + birth date [+ phone]). */
    public const ABILITY_VERIFY = 'patients:verify';

    /** Read a verified caller's own upcoming appointments. */
    public const ABILITY_APPOINTMENTS = 'appointments:read';

    public const ABILITIES = [
        self::ABILITY_VERIFY => 'Verify a caller by name and birth date',
        self::ABILITY_APPOINTMENTS => 'Read a verified caller\'s upcoming appointments',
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
        $plain = config('front_desk_agent.key_prefix').Str::random(48);

        $key->token_hash = self::hash($plain);
        $key->token_hint = substr($plain, -4);
        $key->save();

        return [$key, $plain];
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
