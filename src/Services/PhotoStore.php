<?php
declare(strict_types=1);

namespace NSXCA\Services;

use RuntimeException;

/**
 * NSX Driver photo submissions (replaces Beta/UPLOADFunctions.php).
 *
 * Layout matches the Beta so editors find things where they used to:
 *   storage/uploads/<WA contact id>/<photo id>.<ext>
 *   storage/uploads/<WA contact id>/photos.json   (who, original name, caption, when)
 *
 * Differences from the Beta:
 *   - stored outside the web root; served only to the owner via /account/photos/{id}
 *   - content is checked (real image, allowed type), not just the extension
 *   - per-photo size limit and per-member cap
 *   - random file names, so uploads never overwrite each other
 */
final class PhotoStore
{
    private const TYPES = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/webp' => 'webp',
    ];

    public function __construct(private string $dir, private int $maxBytes, private int $maxPerMember)
    {
    }

    public function maxBytes(): int
    {
        return $this->maxBytes;
    }

    public static function acceptAttr(): string
    {
        return implode(',', array_keys(self::TYPES));
    }

    /** @return array<int, array> newest first */
    public function forMember(int|string $memberId): array
    {
        return array_reverse($this->manifest($memberId));
    }

    public function find(int|string $memberId, string $photoId): ?array
    {
        foreach ($this->manifest($memberId) as $p) {
            if ($p['id'] === $photoId) {
                return $p + ['path' => $this->memberDir($memberId) . '/' . $p['file']];
            }
        }
        return null;
    }

    /**
     * Save one uploaded file. $file is a single entry: name, type, tmp_name, error, size.
     * Returns the stored photo record; throws RuntimeException with a member-facing message.
     */
    public function save(array $member, array $file, string $caption = ''): array
    {
        $name = $this->cleanName((string) ($file['name'] ?? 'photo'));

        match ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE)) {
            UPLOAD_ERR_OK => null,
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => throw new RuntimeException('is larger than ' . $this->human($this->maxBytes) . '.'),
            UPLOAD_ERR_PARTIAL => throw new RuntimeException('only partly uploaded. Try again.'),
            UPLOAD_ERR_NO_FILE => throw new RuntimeException('was empty.'),
            default => throw new RuntimeException('could not be saved (server error).'),
        };
        $tmp = (string) $file['tmp_name'];
        if (!is_uploaded_file($tmp)) {
            throw new RuntimeException('was not a valid upload.');
        }
        $size = (int) filesize($tmp);
        if ($size > $this->maxBytes) {
            throw new RuntimeException('is larger than ' . $this->human($this->maxBytes) . '.');
        }

        // Trust the bytes, not the extension or the browser-supplied type.
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '';
        $info = @getimagesize($tmp);
        if (!isset(self::TYPES[$mime]) || $info === false) {
            throw new RuntimeException('isn’t a JPG, PNG, GIF or WebP image.');
        }

        $dir = $this->memberDir($member['id']);
        $lock = $this->lock($dir);
        try {
            $photos = $this->manifest($member['id']);
            if (count($photos) >= $this->maxPerMember) {
                throw new RuntimeException('wasn’t saved: you’ve reached the limit of ' . $this->maxPerMember . ' photos.');
            }
            $id = date('Ymd') . '-' . bin2hex(random_bytes(6));
            $stored = $id . '.' . self::TYPES[$mime];
            if (!move_uploaded_file($tmp, $dir . '/' . $stored)) {
                throw new RuntimeException('could not be saved (server error).');
            }
            @chmod($dir . '/' . $stored, 0640);

            $record = [
                'id'          => $id,
                'file'        => $stored,
                'original'    => $name,
                'mime'        => $mime,
                'bytes'       => $size,
                'width'       => $info[0],
                'height'      => $info[1],
                'caption'     => mb_substr(trim($caption), 0, 500),
                'uploaded_at' => date('c'),
                'member'      => [
                    'id'    => $member['id'],
                    'name'  => trim(($member['first_name'] ?? '') . ' ' . ($member['last_name'] ?? '')),
                    'email' => $member['email'] ?? '',
                ],
            ];
            $photos[] = $record;
            $this->writeManifest($member['id'], $photos);
            return $record;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function delete(int|string $memberId, string $photoId): bool
    {
        $dir = $this->memberDir($memberId);
        $lock = $this->lock($dir);
        try {
            $photos = $this->manifest($memberId);
            foreach ($photos as $i => $p) {
                if ($p['id'] === $photoId) {
                    @unlink($dir . '/' . $p['file']);
                    array_splice($photos, $i, 1);
                    $this->writeManifest($memberId, $photos);
                    return true;
                }
            }
            return false;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function memberDir(int|string $memberId): string
    {
        $id = (int) $memberId;   // WA contact ids are numeric; never trust a path segment
        if ($id <= 0) {
            throw new RuntimeException('could not be saved: unknown member.');
        }
        $dir = $this->dir . '/' . $id;
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('could not be saved (storage unavailable).');
        }
        return $dir;
    }

    private function manifest(int|string $memberId): array
    {
        $file = $this->memberDir($memberId) . '/photos.json';
        return is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
    }

    private function writeManifest(int|string $memberId, array $photos): void
    {
        $file = $this->memberDir($memberId) . '/photos.json';
        file_put_contents($file . '.tmp', json_encode(array_values($photos), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        rename($file . '.tmp', $file);
    }

    /** @return resource */
    private function lock(string $dir)
    {
        $h = fopen($dir . '/.lock', 'c');
        flock($h, LOCK_EX);
        return $h;
    }

    private function cleanName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        return mb_substr(preg_replace('/[^\p{L}\p{N} ._()-]+/u', '_', $name) ?: 'photo', 0, 120);
    }

    private function human(int $bytes): string
    {
        return round($bytes / 1048576) . ' MB';
    }
}
