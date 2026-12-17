<?php
declare(strict_types=1);

namespace NSXCA\Services\WildApricot;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Throwable;

/**
 * Member-submitted regional events, kept in Wild Apricot.
 *
 * A member fills in the form on /regions/{slug}/events/new. The event is
 * created in WA straight away but hidden (AccessLevel "AdminOnly", registration
 * off, tag "nsxca:pending"). The region's representative (or a web admin)
 * approves it on /admin/events, which makes it Public, turns on the free RSVP
 * if the member asked for one, and drops the pending tag. The public event
 * lists (WaEventService) skip AdminOnly and pending events.
 *
 * Tags used (WA event tags):
 *   <region slug>      e.g. "southeast": the same tags the club already uses
 *   nsxca:site         created through this site's form
 *   nsxca:pending      waiting for approval
 *   nsxca:rsvp         the submitter wants free sign-ups
 *   nsxca:by:<id>      the submitter's WA contact id (for the approval email)
 *
 * Every call uses the server API key; members can't create WA events themselves.
 */
final class RegionalEvents
{
    public const PENDING = 'nsxca:pending';
    public const SITE    = 'nsxca:site';
    public const RSVP    = 'nsxca:rsvp';
    public const BY      = 'nsxca:by:';

    /** key => [label, WA time zone id, PHP time zone] */
    public const ZONES = [
        'eastern'  => ['Eastern', 'Eastern Standard Time', 'America/New_York'],
        'central'  => ['Central', 'Central Standard Time', 'America/Chicago'],
        'mountain' => ['Mountain', 'Mountain Standard Time', 'America/Denver'],
        'arizona'  => ['Arizona', 'US Mountain Standard Time', 'America/Phoenix'],
        'pacific'  => ['Pacific', 'Pacific Standard Time', 'America/Los_Angeles'],
        'alaska'   => ['Alaska', 'Alaskan Standard Time', 'America/Anchorage'],
        'hawaii'   => ['Hawaii', 'Hawaiian Standard Time', 'Pacific/Honolulu'],
    ];

    /** Most likely time zone for each region, used as the form's default. */
    public const REGION_ZONE = [
        'northwest' => 'pacific', 'southwest' => 'pacific', 'southcentral' => 'central',
        'midwest' => 'central', 'northeast' => 'eastern', 'southeast' => 'eastern', 'international' => 'eastern',
    ];

    public const MAX = ['name' => 120, 'venue' => 120, 'street' => 120, 'city' => 60, 'state' => 40, 'description' => 5000];

    /** @param string[] $regionSlugs the site's regions, so their tags are recognised */
    public function __construct(private ApiClient $api, private array $regionSlugs)
    {
    }

    /**
     * Upcoming and pending events that belong to a region, for the admin tool.
     * Pending first, then by date. $only limits it to those region slugs.
     */
    public function list(?array $only = null): array
    {
        $today = date('Y-m-d');
        $res = $this->api->appCall('GET', 'events?' . http_build_query(['$filter' => "EndDate ge {$today}"]));
        $out = [];
        foreach ($res['Events'] ?? [] as $w) {
            $e = $this->summary($w);
            if ($e['region'] === null || ($only !== null && !in_array($e['region'], $only, true))) {
                continue;
            }
            $out[] = $e;
        }
        usort($out, fn ($a, $b) => [$b['pending'], $a['start']] <=> [$a['pending'], $b['start']]);
        return $out;
    }

    /** One event with everything the edit form needs, or null if WA doesn't have it. */
    public function find(int $id): ?array
    {
        try {
            $w = $this->api->appCall('GET', 'events/' . $id);
        } catch (RuntimeException $ex) {
            if ($ex->getCode() === 404) {
                return null;
            }
            throw $ex;
        }
        return $this->summary($w) + ['form' => $this->formFrom($w), 'tags' => $w['Tags'] ?? []];
    }

    /** Create the hidden, pending event. Returns its WA id. */
    public function create(array $f, string $region, int|string $submitterId): int
    {
        $tags = [$region, self::SITE, self::PENDING, self::BY . (int) $submitterId];
        if ($f['rsvp']) {
            $tags[] = self::RSVP;
        }
        $body = $this->fields($f) + [
            'EventType'           => 'Rsvp',
            'RegistrationEnabled' => false,
            'Tags'                => $tags,
            'AccessLevel'         => 'AdminOnly',
        ];
        $body['Details']['AccessControl'] = ['AccessLevel' => 'AdminOnly'];
        $res = $this->api->appCall('POST', 'events', $body);
        $id = (int) ($res['value'] ?? $res['Id'] ?? 0);
        if ($id <= 0) {
            throw new RuntimeException('Wild Apricot did not return the new event id.');
        }
        return $id;
    }

    /** Save the edit form. $region null keeps the event's region. */
    public function update(int $id, array $f, ?string $region = null): void
    {
        $ev = $this->find($id) ?? throw new RuntimeException('Event not found.', 404);
        $tags = array_values(array_filter($ev['tags'], fn ($t) => $t !== self::RSVP && ($region === null || !in_array($t, $this->regionSlugs, true))));
        if ($region !== null) {
            array_unshift($tags, $region);
        }
        if ($f['rsvp']) {
            $tags[] = self::RSVP;
        }
        $body = ['Id' => $id] + $this->fields($f) + ['Tags' => $tags];
        if (!$ev['pending']) {
            $body['RegistrationEnabled'] = (bool) $f['rsvp'];   // pending events stay closed until approved
        }
        $this->api->appCall('PUT', 'events/' . $id, $body);
        $this->api->clearCache();
    }

    /** Make it public; open the free RSVP if the submitter asked for one. */
    public function approve(int $id): array
    {
        $ev = $this->find($id) ?? throw new RuntimeException('Event not found.', 404);
        $this->api->appCall('PUT', 'events/' . $id, [
            'Id'                  => $id,
            'AccessLevel'         => 'Public',
            'RegistrationEnabled' => in_array(self::RSVP, $ev['tags'], true),
            'Tags'                => array_values(array_filter($ev['tags'], fn ($t) => $t !== self::PENDING)),
            'Details'             => ['AccessControl' => ['AccessLevel' => 'Public']],
        ]);
        $this->api->clearCache();
        return $ev;
    }

    public function delete(int $id): void
    {
        $this->api->appCall('DELETE', 'events/' . $id);
        $this->api->clearCache();
    }

    /** The submitter's name and email from WA, or null. */
    public function contact(?int $contactId): ?array
    {
        if (!$contactId) {
            return null;
        }
        try {
            $c = $this->api->appCall('GET', 'contacts/' . $contactId);
        } catch (Throwable $ex) {
            error_log('[regional-events] contact lookup failed: ' . $ex->getMessage());
            return null;
        }
        $email = trim((string) ($c['Email'] ?? ''));
        return filter_var($email, FILTER_VALIDATE_EMAIL)
            ? ['email' => $email, 'name' => trim(($c['FirstName'] ?? '') . ' ' . ($c['LastName'] ?? '')) ?: $email]
            : null;
    }

    /* ---------------- form ---------------- */

    /** Empty form for a new event in $region. */
    public static function blank(string $region): array
    {
        return ['name' => '', 'start_date' => '', 'start_time' => '', 'end_date' => '', 'end_time' => '',
            'zone' => self::REGION_ZONE[$region] ?? 'eastern', 'venue' => '', 'street' => '', 'city' => '', 'state' => '',
            'description' => '', 'rsvp' => false, 'limit' => ''];
    }

    /** @return array{0: array, 1: array<string,string>} [clean values, errors by field] */
    public static function validate(array $in): array
    {
        $s = fn (string $k) => trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string) ($in[$k] ?? '')));
        $f = [
            'name' => $s('name'), 'start_date' => $s('start_date'), 'start_time' => $s('start_time'),
            'end_date' => $s('end_date'), 'end_time' => $s('end_time'), 'zone' => $s('zone'),
            'venue' => $s('venue'), 'street' => $s('street'), 'city' => $s('city'), 'state' => $s('state'),
            'description' => str_replace("\r\n", "\n", $s('description')),
            'rsvp' => !empty($in['rsvp']), 'limit' => $s('limit'),
        ];
        $errors = [];
        foreach (['name' => 'a name', 'venue' => 'the venue', 'city' => 'the city', 'state' => 'the state'] as $k => $what) {
            if ($f[$k] === '') {
                $errors[$k] = "Please enter {$what}.";
            }
        }
        foreach (self::MAX as $k => $max) {
            if (!isset($errors[$k]) && mb_strlen($f[$k]) > $max) {
                $errors[$k] = "Keep this under {$max} characters.";
            }
        }
        if (!isset($errors['description']) && mb_strlen($f['description']) < 20) {
            $errors['description'] = 'Please describe the event (at least a sentence or two).';
        }
        if (!isset(self::ZONES[$f['zone']])) {
            $errors['zone'] = 'Choose a time zone.';
            $f['zone'] = 'eastern';
        }
        if ($f['end_date'] === '') {
            $f['end_date'] = $f['start_date'];
        }
        $tz = new DateTimeZone(self::ZONES[$f['zone']][2]);
        $at = function (string $d, string $t) use ($tz): ?DateTimeImmutable {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || !preg_match('/^\d{2}:\d{2}$/', $t)) {
                return null;
            }
            $dt = DateTimeImmutable::createFromFormat('!Y-m-d H:i', "{$d} {$t}", $tz);
            return $dt && $dt->format('Y-m-d H:i') === "{$d} {$t}" ? $dt : null;
        };
        $start = $at($f['start_date'], $f['start_time']);
        $end = $at($f['end_date'], $f['end_time']);
        if (!$start) {
            $errors['start_date'] = 'Enter the date and start time.';
        } elseif ($start < new DateTimeImmutable('now')) {
            $errors['start_date'] = 'The event has to be in the future.';
        } elseif ($start > new DateTimeImmutable('+2 years')) {
            $errors['start_date'] = 'Events can be added up to two years ahead.';
        }
        if (!$end) {
            $errors['end_time'] = 'Enter when it ends.';
        } elseif ($start && $end <= $start) {
            $errors['end_time'] = 'It has to end after it starts.';
        } elseif ($start && $end > $start->modify('+14 days')) {
            $errors['end_time'] = 'Regional events can last up to two weeks.';
        }
        if ($f['limit'] !== '' && (!ctype_digit($f['limit']) || (int) $f['limit'] < 1 || (int) $f['limit'] > 2000)) {
            $errors['limit'] = 'Enter a number from 1 to 2000, or leave it empty for no limit.';
        }
        return [$f, $errors];
    }

    /* ---------------- mapping ---------------- */

    /** WA body fields shared by create and update. */
    private function fields(array $f): array
    {
        [, $zoneId, $php] = self::ZONES[$f['zone']];
        $tz = new DateTimeZone($php);
        $iso = fn (string $d, string $t) => (new DateTimeImmutable("{$d} {$t}", $tz))->format('Y-m-d\TH:i:sP');
        $paras = array_filter(array_map('trim', preg_split('/\n\s*\n/', $f['description'])));
        $html = implode('', array_map(fn ($p) => '<p>' . nl2br(htmlspecialchars($p, ENT_QUOTES, 'UTF-8'), false) . '</p>', $paras));
        return [
            'Name'               => $f['name'],
            'StartDate'          => $iso($f['start_date'], $f['start_time']),
            'EndDate'            => $iso($f['end_date'], $f['end_time']),
            'StartTimeSpecified' => true,
            'EndTimeSpecified'   => true,
            'Location'           => implode(', ', array_filter([$f['venue'], $f['street'], $f['city'], $f['state']], fn ($v) => $v !== '')),
            // WA ignores a null limit on update, so "no limit" is sent as a very large one.
            'RegistrationsLimit' => $f['limit'] !== '' ? (int) $f['limit'] : 100000,
            'Details'            => ['DescriptionHtml' => $html, 'TimeZone' => ['ZoneId' => $zoneId]],
        ];
    }

    /** What the admin list shows. */
    private function summary(array $w): array
    {
        $tags = $w['Tags'] ?? [];
        $region = null;
        foreach ($tags as $t) {
            if (in_array($t, $this->regionSlugs, true)) {
                $region = $t;
                break;
            }
            if (str_starts_with($t, 'region:') && in_array(substr($t, 7), $this->regionSlugs, true)) {
                $region = substr($t, 7);
                break;
            }
        }
        $by = null;
        foreach ($tags as $t) {
            if (str_starts_with($t, self::BY)) {
                $by = (int) substr($t, strlen(self::BY));
            }
        }
        $limit = $w['RegistrationsLimit'] ?? null;
        return [
            'id'        => (int) $w['Id'],
            'name'      => (string) $w['Name'],
            'region'    => $region,
            'start'     => (string) $w['StartDate'],
            'end'       => (string) ($w['EndDate'] ?? $w['StartDate']),
            'location'  => (string) ($w['Location'] ?? ''),
            'pending'   => in_array(self::PENDING, $tags, true),
            'hidden'    => ($w['AccessLevel'] ?? '') === 'AdminOnly',   // also true for events hidden by hand in WA
            'site'      => in_array(self::SITE, $tags, true),
            'rsvp'      => in_array(self::RSVP, $tags, true),
            'open'      => (bool) ($w['RegistrationEnabled'] ?? false),
            'going'     => (int) ($w['ConfirmedRegistrationsCount'] ?? 0),
            'limit'     => $limit !== null && $limit < 100000 ? (int) $limit : null,
            'submitter' => $by,
        ];
    }

    /** Edit-form values from a WA event. */
    private function formFrom(array $w): array
    {
        $zoneId = $w['Details']['TimeZone']['ZoneId'] ?? null;
        $zone = 'eastern';
        foreach (self::ZONES as $k => [, $id]) {
            if ($id === $zoneId) {
                $zone = $k;
            }
        }
        $tz = new DateTimeZone(self::ZONES[$zone][2]);
        $start = (new DateTimeImmutable((string) $w['StartDate']))->setTimezone($tz);
        $end = (new DateTimeImmutable((string) ($w['EndDate'] ?? $w['StartDate'])))->setTimezone($tz);
        $parts = array_map('trim', explode(',', (string) ($w['Location'] ?? '')));
        $venue = $street = $city = $state = '';
        if (count($parts) >= 3) {
            $state = array_pop($parts);
            $city = array_pop($parts);
            $venue = array_shift($parts);
            $street = implode(', ', $parts);
        } else {
            $venue = implode(', ', $parts);
        }
        $limit = $w['RegistrationsLimit'] ?? null;
        return [
            'name' => (string) $w['Name'],
            'start_date' => $start->format('Y-m-d'), 'start_time' => $start->format('H:i'),
            'end_date' => $end->format('Y-m-d'), 'end_time' => $end->format('H:i'),
            'zone' => $zone, 'venue' => $venue, 'street' => $street, 'city' => $city, 'state' => $state,
            'description' => self::plainText((string) ($w['Details']['DescriptionHtml'] ?? '')),
            'rsvp' => in_array(self::RSVP, $w['Tags'] ?? [], true) || !empty($w['RegistrationEnabled']),
            'limit' => $limit !== null && $limit < 100000 ? (string) $limit : '',
        ];
    }

    /** WA description HTML as plain text with blank lines between paragraphs. */
    public static function plainText(string $html): string
    {
        $t = preg_replace(['#<br\s*/?>\s*#i', '#</(p|div|li|h[1-6])>\s*#i'], ["\n", "\n\n"], $html);
        $t = html_entity_decode(strip_tags((string) $t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = str_replace("\u{00A0}", ' ', $t);
        $t = preg_replace(["/[ \t]+\n/", "/\n{3,}/"], ["\n", "\n\n"], $t);
        return trim((string) $t);
    }
}
