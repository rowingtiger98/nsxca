<?php
declare(strict_types=1);

namespace NSXCA\Services;

/**
 * Board member photos in public/assets/img/board_members/ (served directly,
 * since they appear on the public About page). BOARD_Photo holds the filename.
 */
final class BoardPhotos extends ImageStore
{
    private const NAME = '/^board-\d+-[a-f0-9]{8,}\.(jpg|png|webp|gif)$/';

    public function __construct(string $dir, int $maxBytes)
    {
        parent::__construct($dir, $maxBytes, 'board', 800);
    }

    /** Public path for a stored filename, relative to assets/img/. */
    public static function path(?string $file): ?string
    {
        return $file && preg_match(self::NAME, $file) ? 'board_members/' . $file : null;
    }
}
