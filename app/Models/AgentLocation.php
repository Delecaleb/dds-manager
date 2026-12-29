<?php

namespace App\Models;

use App\Models\Concerns\HasMarketingLocation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A location the phone agent answers for: its dialed number, the name the agent uses for the
 * clinic and for itself, and the clinic's own Twilio account (token encrypted at rest).
 */
class AgentLocation extends Model
{
    use HasMarketingLocation;

    public const DEFAULT_AGENT_NAME = 'Sophie';

    /** Letters, spaces, apostrophes and hyphens: the name is spoken and placed in the prompt. */
    public const AGENT_NAME_PATTERN = "/^\p{L}[\p{L} '\-]{0,29}$/u";

    /** Clinic names also allow digits and a little punctuation ("Detroit Dental – 8-Mile"). */
    public const CLINIC_NAME_PATTERN = "/^[\p{L}\p{N}][\p{L}\p{N} .,'&()\-–]{0,119}$/u";

    protected $fillable = [
        'office_id', 'clinic_num', 'clinic_name', 'agent_name', 'phone_number', 'transfer_number',
        'twilio_account_sid', 'twilio_auth_token', 'is_active',
    ];

    protected $hidden = ['twilio_auth_token'];

    protected function casts(): array
    {
        return [
            'twilio_auth_token' => 'encrypted',
            'is_active' => 'boolean',
        ];
    }

    /** "(313) 555-0100", "313-555-0100", "+1 313 555 0100" → "+13135550100"; null if not a phone number. */
    public static function normalizeNumber(?string $input): ?string
    {
        $input = trim((string) $input);
        $digits = preg_replace('/\D/', '', $input) ?? '';

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($input, '+')) {
            return strlen($digits) >= 8 && strlen($digits) <= 15 ? '+'.$digits : null;
        }

        if (strlen($digits) === 10) {
            return '+1'.$digits;
        }

        if (strlen($digits) === 11 && $digits[0] === '1') {
            return '+'.$digits;
        }

        return null;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public static function findActiveByNumber(?string $number): ?self
    {
        $normalized = self::normalizeNumber($number);

        return $normalized === null ? null : static::query()->active()->where('phone_number', $normalized)->first();
    }

    /** True when the location row holds exactly this Twilio account SID (constant-time). */
    public function hasTwilioAccount(string $accountSid): bool
    {
        return hash_equals((string) $this->twilio_account_sid, $accountSid);
    }
}
