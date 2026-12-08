<?php

namespace App\Domain\Marketing;

use App\Models\Office;
use App\Services\OpenDental\QueryService;
use Illuminate\Http\Client\RequestException;

class SmsReportService
{
    public const MSG_TYPES = [
        3  => 'Reminder',
        5  => 'Confirmation',
        6  => 'ConfirmationRequest',
        10 => 'Verify',
        16 => 'ApptThankYou',
        17 => 'ConfirmationAutoReply',
        24 => 'GeneralMessage',
    ];

    private const SENT_STATUS = [
        0 => 'None', 1 => 'Pending', 2 => 'DeliveryConf',
        3 => 'DeliveryUnconf', 4 => 'FailWithCharge', 5 => 'FailNoCharge',
    ];

    private const MSG_TYPE_IN = '3,5,6,10,16,17,24';

    public function __construct(private readonly QueryService $query) {}

    /**
     * Sent messages (smstomobile) across the given offices for the date window.
     *
     * @param  list<Office>  $offices
     * @return array{rows: list<array<string,mixed>>, errors: list<string>}
     */
    public function sent(array $offices, string $start, string $end): array
    {
        $safeStart = addslashes($start.' 00:00:00');
        $safeEnd   = addslashes($end.' 23:59:59');

        $sql = "
            SELECT
                s.SmsToMobileNum,
                s.PatNum,
                s.ClinicNum,
                s.DateTimeSent,
                s.MobilePhoneNumber,
                s.MsgType,
                s.SmsStatus,
                s.MsgParts,
                s.MsgText,
                IFNULL((SELECT Description FROM clinic c WHERE c.ClinicNum = s.ClinicNum), 'Unknown') AS ClinicName
            FROM smstomobile s
            WHERE s.DateTimeSent BETWEEN '{$safeStart}' AND '{$safeEnd}'
              AND s.MsgType IN (".self::MSG_TYPE_IN.")
            ORDER BY s.DateTimeSent DESC
            LIMIT 2000
        ";

        return $this->fetchAcrossOffices($offices, $sql, function (array $row): array {
            return [
                'date'    => $row['DateTimeSent'] ?? '',
                'clinic'  => $row['ClinicName'] ?? '',
                'patient' => $row['PatNum'] ?? '',
                'mobile'  => $row['MobilePhoneNumber'] ?? '',
                'type'    => self::MSG_TYPES[(int) ($row['MsgType'] ?? -1)] ?? ('Type '.$row['MsgType']),
                'status'  => self::SENT_STATUS[(int) ($row['SmsStatus'] ?? 0)] ?? 'Unknown',
                'parts'   => (int) ($row['MsgParts'] ?? 1),
                'message' => $row['MsgText'] ?? '',
            ];
        });
    }

    /**
     * Received messages (smsfromobile) across the given offices for the date window.
     *
     * @param  list<Office>  $offices
     * @return array{rows: list<array<string,mixed>>, errors: list<string>}
     */
    public function received(array $offices, string $start, string $end): array
    {
        $safeStart = addslashes($start.' 00:00:00');
        $safeEnd   = addslashes($end.' 23:59:59');

        $sql = "
            SELECT
                s.SmsFromMobileNum,
                s.PatNum,
                s.ClinicNum,
                s.DateTimeReceived,
                s.MobilePhoneNumber,
                s.MsgText,
                IFNULL((SELECT Description FROM clinic c WHERE c.ClinicNum = s.ClinicNum), 'Unknown') AS ClinicName
            FROM smsfromobile s
            WHERE s.DateTimeReceived BETWEEN '{$safeStart}' AND '{$safeEnd}'
            ORDER BY s.DateTimeReceived DESC
            LIMIT 2000
        ";

        return $this->fetchAcrossOffices($offices, $sql, function (array $row): array {
            return [
                'date'    => $row['DateTimeReceived'] ?? '',
                'clinic'  => $row['ClinicName'] ?? '',
                'patient' => $row['PatNum'] ?? '',
                'mobile'  => $row['MobilePhoneNumber'] ?? '',
                'message' => $row['MsgText'] ?? '',
            ];
        }, silentIfTableMissing: true);
    }

    /**
     * Query each office's OpenDental API, skip those with a down eConnector, merge rows.
     *
     * @param  list<Office>  $offices
     * @param  callable(array<string,mixed>): array<string,mixed>  $transform
     * @param  bool  $silentIfTableMissing  When true, a "table doesn't exist" error is treated as
     *                                       zero rows rather than a user-visible error (for tables
     *                                       that only exist when an OD feature is enabled).
     * @return array{rows: list<array<string,mixed>>, errors: list<string>}
     */
    private function fetchAcrossOffices(array $offices, string $sql, callable $transform, bool $silentIfTableMissing = false): array
    {
        $rows   = [];
        $errors = [];

        foreach ($offices as $office) {
            try {
                $raw = $this->query->forOffice($office)->shortQuery($sql);

                foreach ((array) $raw as $row) {
                    $rows[] = $transform((array) $row) + ['office' => $office->name];
                }
            } catch (RequestException $e) {
                $body = $e->response?->body() ?? $e->getMessage();
                // "Table doesn't exist" on the remote OD side comes back as an HTTP error body.
                if ($silentIfTableMissing && str_contains($body, "doesn't exist")) {
                    continue;
                }
                $errors[] = "{$office->name}: ".mb_substr($body, 0, 120);
            } catch (\Throwable $e) {
                if ($silentIfTableMissing && str_contains($e->getMessage(), "doesn't exist")) {
                    continue;
                }
                $errors[] = "{$office->name}: ".$e->getMessage();
            }
        }

        // Sort merged results by date descending.
        usort($rows, fn ($a, $b) => strcmp((string) ($b['date'] ?? ''), (string) ($a['date'] ?? '')));

        return ['rows' => $rows, 'errors' => $errors];
    }
}
