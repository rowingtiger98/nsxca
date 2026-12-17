<?php
declare(strict_types=1);

namespace NSXCA\Services;

/**
 * Events come from Wild Apricot (events + registrations live there).
 *
 * Normalised event shape used by every template:
 *   id, slug, name, type (nsxpo|regional|track|social), region,
 *   start, end (ISO 8601), venue, city, state,
 *   image, image_style (photo|logo), summary, description (string[]),
 *   registration: [open(bool), url, member_price, guest_price, spots_left]
 */
interface EventService
{
    /** @return array<int, array> soonest first */
    public function upcoming(?int $limit = null): array;

    /** @return array<int, array> most recent first */
    public function past(?int $limit = null): array;

    public function find(string $slug): ?array;
}
