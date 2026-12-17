<?php
declare(strict_types=1);

namespace NSXCA\Services\Mock;

use NSXCA\Services\EventService;

final class MockEventService implements EventService
{
    private array $events;

    public function __construct(string $file, private ?\DateTimeImmutable $now = null)
    {
        $this->events = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $this->now ??= new \DateTimeImmutable('today');
    }

    public function upcoming(?int $limit = null): array
    {
        $list = array_filter($this->events, fn ($e) => new \DateTimeImmutable($e['end'] ?? $e['start']) >= $this->now);
        usort($list, fn ($a, $b) => strcmp($a['start'], $b['start']));
        return array_slice(array_values($list), 0, $limit);
    }

    public function past(?int $limit = null): array
    {
        $list = array_filter($this->events, fn ($e) => new \DateTimeImmutable($e['end'] ?? $e['start']) < $this->now);
        usort($list, fn ($a, $b) => strcmp($b['start'], $a['start']));
        return array_slice(array_values($list), 0, $limit);
    }

    public function find(string $slug): ?array
    {
        foreach ($this->events as $e) {
            if ($e['slug'] === $slug) {
                return $e;
            }
        }
        return null;
    }
}
