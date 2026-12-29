<?php

namespace App\Domain\AgentApi;

use App\Models\AgentApiKey;
use App\Models\AgentLocation;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;

/**
 * Which location one agent request is for.
 *
 *  - A key bound to a location always serves that location. If the request also names a dialed
 *    number, it must be that location's number.
 *  - A platform key (no location) serves whichever location owns the dialed number sent in the
 *    X-Agent-Number header. An unknown or inactive number is refused, never guessed.
 *
 * The location is never taken from a request body or from anything the language model said.
 */
final class AgentLocationContext
{
    public const NUMBER_HEADER = 'X-Agent-Number';

    private function __construct(
        public readonly int $officeId,
        public readonly ?int $clinicNum,
        public readonly ?AgentLocation $settings,
    ) {}

    /** A string that is the same for every request to the same location. */
    public function cacheKey(): string
    {
        return $this->officeId.':'.($this->clinicNum ?? '-');
    }

    /** @throws HttpResponseException a JSON 4xx when the location cannot be determined */
    public static function resolve(AgentApiKey $key, Request $request): self
    {
        return self::forNumber($key, $request->header(self::NUMBER_HEADER));
    }

    /** @throws HttpResponseException */
    public static function forNumber(AgentApiKey $key, ?string $number): self
    {
        $number = filled($number) ? (string) $number : null;
        $record = $number !== null ? AgentLocation::findActiveByNumber($number) : null;

        if ($key->office_id !== null) {
            if ($number !== null && ($record === null || ! self::sameLocation($record, $key))) {
                throw self::refuse('This agent key does not serve that phone number.', 'location_mismatch', 403);
            }

            return new self((int) $key->office_id, $key->clinic_num !== null ? (int) $key->clinic_num : null, $record);
        }

        if ($number === null) {
            throw self::refuse('This key serves every location; send the dialed number in the '.self::NUMBER_HEADER.' header.', 'number_required', 422);
        }

        if ($record === null) {
            throw self::refuse('No active location uses that phone number.', 'unknown_number', 404);
        }

        return new self((int) $record->office_id, $record->clinic_num !== null ? (int) $record->clinic_num : null, $record);
    }

    private static function sameLocation(AgentLocation $record, AgentApiKey $key): bool
    {
        return (int) $record->office_id === (int) $key->office_id
            && ($record->clinic_num === null ? null : (int) $record->clinic_num) === ($key->clinic_num === null ? null : (int) $key->clinic_num);
    }

    private static function refuse(string $message, string $code, int $status): HttpResponseException
    {
        return new HttpResponseException(response()->json(['message' => $message, 'code' => $code], $status));
    }
}
