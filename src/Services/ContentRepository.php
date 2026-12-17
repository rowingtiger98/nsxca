<?php
declare(strict_types=1);

namespace NSXCA\Services;

/**
 * Site content that Wild Apricot does NOT manage (its API has no pages/CMS):
 * board, regions, benefits, FAQ, NSXPO history, news, classifieds.
 *
 * Stored as plain JSON in data/content so non-developers can edit it, and so
 * a small admin screen (or a headless CMS) can be added later without
 * touching templates.
 */
final class ContentRepository
{
    private array $cache = [];

    public function __construct(private string $dir)
    {
    }

    public function get(string $name): array
    {
        if (!isset($this->cache[$name])) {
            $file = $this->dir . '/' . basename($name) . '.json';
            $this->cache[$name] = is_file($file)
                ? json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR)
                : [];
        }
        return $this->cache[$name];
    }

    /** Find a region by slug ("southeast") or by name as WA may store it ("Southeast", "South East Region"). */
    public function region(string $slug): ?array
    {
        $norm = fn (string $v) => preg_replace('/[^a-z]/', '', str_replace('region', '', strtolower($v)));
        foreach ($this->get('regions') as $r) {
            if ($r['slug'] === $slug || $norm($r['name']) === $norm($slug) || $norm($r['slug']) === $norm($slug)) {
                return $r;
            }
        }
        return null;
    }
}
