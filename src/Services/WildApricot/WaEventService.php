<?php
declare(strict_types=1);

namespace NSXCA\Services\WildApricot;

use NSXCA\Services\EventService;

/**
 * Maps Wild Apricot events onto the site's event shape.
 *
 * Region and type come from the event's WA tags, as the club already uses them:
 * a region name ("southeast", "midwest"...) puts the event in that region, and
 * "national" marks a national event (an NSXPO one if its name says NSXPO).
 * "key:value" tags still work too: type:nsxpo, region:southeast, slug:nsxpo-2027,
 * image:hero/red-side.jpg (a path under assets/img/).
 *
 * Hidden events never appear: anything set to "Administrators only" in WA, and
 * member-submitted events still waiting for approval (see RegionalEvents).
 */
final class WaEventService implements EventService
{
    /** @param array<string,string> $regionImages region slug => image path under assets/img/ */
    public function __construct(private ApiClient $api, private array $regionImages, private string $portalUrl)
    {
    }

    public function upcoming(?int $limit = null): array
    {
        $today = date('Y-m-d');
        $res = $this->api->get('events', ['$filter' => "EndDate ge {$today}"]);
        $list = array_map([$this, 'map'], array_filter($res['Events'] ?? [], [$this, 'visible']));
        usort($list, fn ($a, $b) => strcmp($a['start'], $b['start']));
        return array_slice($list, 0, $limit);
    }

    public function past(?int $limit = null): array
    {
        $today = date('Y-m-d');
        $res = $this->api->get('events', ['$filter' => "EndDate lt {$today}"], 3600);
        $list = array_map([$this, 'map'], array_filter($res['Events'] ?? [], [$this, 'visible']));
        usort($list, fn ($a, $b) => strcmp($b['start'], $a['start']));
        return array_slice($list, 0, $limit);
    }

    public function find(string $slug): ?array
    {
        $id = ctype_digit($slug) ? $slug : null;
        if ($id === null) {
            foreach (array_merge($this->upcoming(), $this->past()) as $e) {
                if ($e['slug'] === $slug) {
                    $id = $e['id'];
                    break;
                }
            }
        }
        if ($id === null) {
            return null;
        }
        try {
            $w = $this->api->get('events/' . $id);
        } catch (\RuntimeException $ex) {
            if ($ex->getCode() === 404) {
                return null;
            }
            throw $ex;
        }
        // A copied link to a hidden or pending event shows "not found".
        return $this->visible($w) ? $this->map($w) : null;
    }

    private function visible(array $w): bool
    {
        return ($w['AccessLevel'] ?? '') !== 'AdminOnly'
            && !in_array(RegionalEvents::PENDING, $w['Tags'] ?? [], true);
    }

    private function map(array $w): array
    {
        $kv = [];
        $plain = [];
        foreach ($w['Tags'] ?? [] as $t) {
            if (str_contains($t, ':')) {
                [$k, $v] = explode(':', $t, 2);
                $kv[$k] = $v;
            } else {
                $plain[] = strtolower($t);
            }
        }
        $region = $kv['region'] ?? null;
        foreach ($plain as $t) {
            if ($region === null && isset($this->regionImages[$t])) {
                $region = $t;
            }
        }
        $national = in_array('national', $plain, true);
        $type = $kv['type'] ?? match (true) {
            $national && stripos((string) $w['Name'], 'nsxpo') !== false => 'nsxpo',
            $national => 'national',
            default => 'regional',
        };

        // "Venue, Street, City, ST 12345" -> venue + city + state, when it has that shape.
        $parts = array_map('trim', explode(',', (string) ($w['Location'] ?? '')));
        $city = $state = '';
        if (count($parts) >= 3) {
            $state = array_pop($parts);
            $city = array_pop($parts);
        }
        $venue = $parts[0] ?? '';

        $image = isset($kv['image']) ? preg_replace('#^/?(assets/)?img/#', '', ltrim($kv['image'], '/')) : null;
        $image ??= $region !== null ? ($this->regionImages[$region] ?? null) : null;
        $image ??= 'hero/garage-lineup.jpg';

        $html = (string) ($w['Details']['DescriptionHtml'] ?? '');
        $text = RegionalEvents::plainText($html);
        $limit = $w['RegistrationsLimit'] ?? null;
        $limit = $limit !== null && $limit < 100000 ? (int) $limit : null;   // 100000 = "no limit" (see RegionalEvents)
        return [
            'id'          => $w['Id'],
            'slug'        => $kv['slug'] ?? (string) $w['Id'],
            'name'        => $w['Name'],
            'type'        => $type,
            'region'      => $region,
            'start'       => $w['StartDate'],
            'end'         => $w['EndDate'] ?? $w['StartDate'],
            'venue'       => $venue,
            'city'        => $kv['city'] ?? $city,
            'state'       => $kv['state'] ?? $state,
            'image'       => $image,
            'image_style' => isset($kv['logo']) ? 'logo' : 'photo',
            'summary'     => mb_strimwidth(preg_replace('/\s+/', ' ', $text), 0, 180, '…'),
            'description' => $text !== '' ? preg_split('/\n\s*\n/', $text) : [],
            'members_only' => ($w['AccessLevel'] ?? '') === 'Restricted',
            'registration' => [
                'open'         => (bool) ($w['RegistrationEnabled'] ?? false),
                // Registration (and any payment) happens on the event's WA page.
                'url'          => rtrim($this->portalUrl, '/') . '/event-' . $w['Id'],
                'member_price' => null,
                'guest_price'  => null,
                'spots_left'   => $limit !== null ? max(0, $limit - (int) ($w['ConfirmedRegistrationsCount'] ?? 0)) : null,
            ],
        ];
    }
}
