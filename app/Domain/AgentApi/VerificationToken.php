<?php

namespace App\Domain\AgentApi;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Proof that one caller was verified, bound to the key that verified them, to the location
 * they were verified at, and short-lived. The agent can only read appointments by presenting
 * one, so a wrong or invented patient id (a model mistake, or a caller steering the
 * conversation) can never reach another patient, and a token from one location is worthless
 * at another even though patient numbers repeat across locations.
 */
class VerificationToken
{
    public static function issue(int $patNum, int $keyId, AgentLocationContext $location): string
    {
        return Crypt::encryptString(json_encode([
            'p' => $patNum,
            'k' => $keyId,
            'l' => $location->cacheKey(),
            'e' => now()->addMinutes((int) config('front_desk_agent.verification_ttl_minutes'))->getTimestamp(),
        ], JSON_THROW_ON_ERROR));
    }

    /** The verified PatNum, or null when the token is forged, expired, or issued to another key or location. */
    public static function patientFor(string $token, int $keyId, AgentLocationContext $location): ?int
    {
        try {
            $data = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            return null;
        }

        if (! is_array($data)
            || ($data['k'] ?? null) !== $keyId
            || ($data['l'] ?? null) !== $location->cacheKey()
            || ($data['e'] ?? 0) < now()->getTimestamp()) {
            return null;
        }

        return isset($data['p']) ? (int) $data['p'] : null;
    }
}
