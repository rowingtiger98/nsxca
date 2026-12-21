<?php
declare(strict_types=1);

namespace NSXCA\Services\WildApricot;

use DateTimeImmutable;
use RuntimeException;

/**
 * Membership numbers from Wild Apricot, for the web admin Reports tool.
 *
 * All contacts with a membership (current or lapsed) are read with one WA
 * background search (paged 100 at a time), reduced to the few fields the
 * report uses, and kept in storage/cache for an hour: loading takes ~15 s.
 * The cached file holds names and emails, so it is written owner-only.
 */
final class MembershipReport
{
    private const FIELDS = ['Member since', 'NSXCA Member Since', 'Renewal due', 'Region', 'State/Province', 'Country', 'Membership status'];
    public const CURRENT = ['Active', 'PendingRenewal', 'PendingUpgrade'];
    public const TTL = 3600;

    public function __construct(private ApiClient $api, private string $cacheDir)
    {
    }

    /** ['rows' => member rows, 'fetched' => unix time]; cached for an hour unless $refresh. */
    public function members(bool $refresh = false): array
    {
        $file = $this->cacheDir . '/report_membership.json';
        if (!$refresh && is_file($file) && filemtime($file) > time() - self::TTL) {
            $data = json_decode((string) file_get_contents($file), true);
            if (is_array($data) && isset($data['rows'], $data['fetched'])) {
                return $data;
            }
        }
        $data = ['rows' => $this->fetch(), 'fetched' => time()];
        if (is_dir($this->cacheDir) && is_writable($this->cacheDir)) {
            $tmp = $file . '.' . getmypid();
            file_put_contents($tmp, json_encode($data));
            @chmod($tmp, 0600);
            rename($tmp, $file);
        }
        return $data;
    }

    private function fetch(): array
    {
        @set_time_limit(120);
        $select = implode(',', array_map(fn ($f) => "'$f'", self::FIELDS));
        $start = $this->api->appCall('GET', 'contacts?' . http_build_query(['$async' => 'true', '$filter' => "'Member' eq true", '$select' => $select]));
        $id = (string) ($start['ResultId'] ?? '');
        if ($id === '') {
            throw new RuntimeException('Wild Apricot didn’t start the member search.');
        }
        $deadline = time() + 60;
        do {
            usleep(800000);
            $state = (string) ($this->api->appCall('GET', 'contacts?' . http_build_query(['resultId' => $id, '$top' => 1]))['State'] ?? '');
            if ($state === 'Failed') {
                throw new RuntimeException('Wild Apricot’s member search failed. Try again.');
            }
        } while ($state !== 'Complete' && time() < $deadline);
        if ($state !== 'Complete') {
            throw new RuntimeException('Wild Apricot took too long to search the members. Try again in a minute.');
        }

        $rows = [];
        for ($skip = 0; $skip < 20000; $skip += 100) {
            $page = $this->api->appCall('GET', 'contacts?' . http_build_query(['resultId' => $id, '$top' => 100, '$skip' => $skip]))['Contacts'] ?? [];
            foreach ($page as $c) {
                $rows[] = $this->row($c);
            }
            if (count($page) < 100) {
                break;
            }
        }
        return $rows;
    }

    private function row(array $c): array
    {
        $f = [];
        foreach ($c['FieldValues'] ?? [] as $fv) {
            $f[(string) ($fv['FieldName'] ?? '')] = $fv['Value'] ?? null;
        }
        $label = function (mixed $v): string {
            if (is_array($v)) {
                if (isset($v['Label'])) {
                    return (string) $v['Label'];
                }
                $first = array_values(array_filter($v, 'is_array'))[0] ?? null;   // multi-choice: first pick
                return (string) ($first['Label'] ?? '');
            }
            return is_scalar($v) ? trim((string) $v) : '';
        };
        $date = fn (mixed $v): ?string => is_string($v) && preg_match('/^\d{4}-\d\d-\d\d/', $v) ? substr($v, 0, 10) : null;
        $level = (string) ($c['MembershipLevel']['Name'] ?? '');
        return [
            'id'      => (int) ($c['Id'] ?? 0),
            'name'    => trim(($c['FirstName'] ?? '') . ' ' . ($c['LastName'] ?? '')) ?: (string) ($c['DisplayName'] ?? ''),
            'email'   => (string) ($c['Email'] ?? ''),
            'level'   => $level !== '' ? $level : 'No level',
            'status'  => (string) ($c['Status'] ?? '') ?: ($label($f['Membership status'] ?? null) ?: 'Unknown'),
            // The club's own join date where it was carried over from before WA.
            'joined'  => $date($f['NSXCA Member Since'] ?? null) ?? $date($f['Member since'] ?? null),
            'renewal' => $date($f['Renewal due'] ?? null),
            'region'  => $label($f['Region'] ?? null),
            'state'   => strtoupper($label($f['State/Province'] ?? null)),
            'country' => $label($f['Country'] ?? null),
        ];
    }

    /** Everything the report page shows, worked out from the rows. */
    public static function summarize(array $rows, DateTimeImmutable $today): array
    {
        $t = $today->format('Y-m-d');
        $in = fn (int $days) => $today->modify("+$days days")->format('Y-m-d');
        $ago = fn (int $days) => $today->modify("-$days days")->format('Y-m-d');
        $isCurrent = fn (array $r) => in_array($r['status'], self::CURRENT, true);

        $current = array_values(array_filter($rows, $isCurrent));
        $byStatus = self::countBy($rows, fn ($r) => $r['status']);
        $count = fn (callable $f) => count(array_filter($rows, $f));

        // Joined per year (current and lapsed alike: everyone who ever joined), last 12 years.
        $thisYear = (int) $today->format('Y');
        $joinYears = [];
        for ($y = $thisYear - 11; $y <= $thisYear; $y++) {
            $joinYears[(string) $y] = 0;
        }
        foreach ($rows as $r) {
            $y = $r['joined'] ? substr($r['joined'], 0, 4) : null;
            if ($y !== null && isset($joinYears[$y])) {
                $joinYears[$y]++;
            }
        }
        // Joined per month, last 12 months.
        $joinMonths = [];
        for ($i = 11; $i >= 0; $i--) {
            $joinMonths[$today->modify('first day of this month')->modify("-$i months")->format('Y-m')] = 0;
        }
        foreach ($rows as $r) {
            $m = $r['joined'] ? substr($r['joined'], 0, 7) : null;
            if ($m !== null && isset($joinMonths[$m])) {
                $joinMonths[$m]++;
            }
        }

        $renewing = array_values(array_filter($current, fn ($r) => $r['renewal'] && $r['renewal'] >= $t && $r['renewal'] <= $in(90)));
        usort($renewing, fn ($a, $b) => [$a['renewal'], $a['name']] <=> [$b['renewal'], $b['name']]);
        $lapsed = array_values(array_filter($rows, fn ($r) => $r['status'] === 'Lapsed' && $r['renewal'] && $r['renewal'] >= $ago(180) && $r['renewal'] < $t));
        usort($lapsed, fn ($a, $b) => [$b['renewal'], $a['name']] <=> [$a['renewal'], $b['name']]);

        $intl = fn ($r) => $r['country'] !== '' && !preg_match('/^(united states|usa?|us)$/i', $r['country']);

        return [
            'total'        => count($rows),
            'current'      => count($current),
            'lapsed'       => $byStatus['Lapsed'] ?? 0,
            'pendingNew'   => $byStatus['PendingNew'] ?? 0,
            'pendingRenew' => $byStatus['PendingRenewal'] ?? 0,
            'renew30'      => count(array_filter($renewing, fn ($r) => $r['renewal'] <= $in(30))),
            'renew60'      => count(array_filter($renewing, fn ($r) => $r['renewal'] <= $in(60))),
            'renew90'      => count($renewing),
            'joinedThisYear' => $count(fn ($r) => $r['joined'] && substr($r['joined'], 0, 4) === (string) $thisYear),
            'byLevel'      => self::countBy($current, fn ($r) => $r['level']),
            'byRegion'     => self::countBy($current, fn ($r) => $r['region'] ?: 'No region set'),
            'byState'      => self::countBy(array_filter($current, fn ($r) => !$intl($r)), fn ($r) => $r['state'] ?: 'Not set'),
            'byCountry'    => self::countBy(array_filter($current, $intl), fn ($r) => $r['country']),
            'joinYears'    => $joinYears,
            'joinMonths'   => $joinMonths,
            'renewing'     => $renewing,
            'lapsedRecent' => $lapsed,
        ];
    }

    /** label => count, largest first; ties alphabetical. */
    private static function countBy(iterable $rows, callable $key): array
    {
        $out = [];
        foreach ($rows as $r) {
            $k = (string) $key($r);
            $out[$k] = ($out[$k] ?? 0) + 1;
        }
        uksort($out, fn ($a, $b) => [$out[$b], $a] <=> [$out[$a], $b]);
        return $out;
    }
}
