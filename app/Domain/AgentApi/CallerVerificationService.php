<?php

namespace App\Domain\AgentApi;

use App\Enums\PatientStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Decides whether a phone caller is a known patient: first name, last name and birth date must
 * all match, and a phone number only narrows the result when several patients share them.
 * Only a single remaining patient counts as verified; anything else is never guessed at,
 * because confirming the wrong patient exposes their care.
 *
 * Owned by the Front Desk Agent API. It does not share code with the Developer API's
 * patient matching on purpose, so changes to one cannot alter who the agent trusts.
 */
class CallerVerificationService
{
    public const MATCHED = 'matched';

    public const NONE = 'none';

    public const MULTIPLE = 'multiple';

    /**
     * @return array{result: string, patient: ?object}
     */
    public function verify(int $officeId, ?int $clinicNum, string $firstName, string $lastName, string $birthdate, ?string $phone): array
    {
        $candidates = DB::table('od_patients')
            ->where('office_id', $officeId)
            ->when($clinicNum !== null, fn (Builder $q) => $q->where('ClinicNum', $clinicNum))
            ->where('Birthdate', 'like', $birthdate.'%')
            ->where(fn (Builder $q) => $q->whereNull('PatStatus')->orWhereNotIn('PatStatus', PatientStatus::deletedValues()))
            ->get(['PatNum', 'FName', 'LName', 'HmPhone', 'WkPhone', 'WirelessPhone'])
            ->filter(fn (object $p) => $this->same($p->FName, $firstName) && $this->same($p->LName, $lastName))
            ->values();

        if ($candidates->count() > 1) {
            $byPhone = $this->withPhone($candidates, $phone);
            $candidates = $byPhone->isNotEmpty() ? $byPhone : $candidates;
        }

        return match (true) {
            $candidates->count() === 1 => ['result' => self::MATCHED, 'patient' => $candidates->first()],
            $candidates->isEmpty() => ['result' => self::NONE, 'patient' => null],
            default => ['result' => self::MULTIPLE, 'patient' => null],
        };
    }

    private function same(?string $stored, string $given): bool
    {
        return mb_strtolower(trim((string) $stored)) === mb_strtolower(trim($given));
    }

    /** @param  Collection<int, object>  $patients */
    private function withPhone(Collection $patients, ?string $phone): Collection
    {
        $wanted = $this->lastTenDigits($phone);

        if ($wanted === '') {
            return new Collection;
        }

        return $patients->filter(fn (object $p) => in_array(
            $wanted,
            array_map($this->lastTenDigits(...), [$p->WirelessPhone, $p->HmPhone, $p->WkPhone]),
            true,
        ))->values();
    }

    private function lastTenDigits(?string $phone): string
    {
        return substr(preg_replace('/\D+/', '', (string) $phone) ?? '', -10);
    }
}
