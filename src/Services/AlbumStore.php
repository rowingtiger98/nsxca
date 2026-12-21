<?php
declare(strict_types=1);

namespace NSXCA\Services;

use RuntimeException;

/**
 * Image files for members' photo albums: Photos/Users/<WA contact id>/.
 *
 * Every upload is re-encoded with GD into two JPEGs: the photo (longest side
 * at most max_px) and a thumbnail. Re-encoding means
 *   - only real images are ever stored (nothing else survives decoding),
 *   - camera data is dropped, including GPS location, and phone photos are
 *     turned upright from their EXIF orientation,
 *   - files are a sensible size, so a member's allowance goes further.
 * The folder is outside public/ and blocked in .htaccess; photos are served
 * by the site after checking who may see them.
 */
final class AlbumStore
{
    private const TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    private const THUMB_PX = 640;
    private const MAX_PIXELS = 50_000_000;   // ~50 megapixels: larger needs too much memory to decode

    public function __construct(private string $dir, private int $maxUploadBytes, private int $maxPx)
    {
    }

    public static function acceptAttr(): string
    {
        return implode(',', self::TYPES);
    }

    public function maxUploadBytes(): int
    {
        return $this->maxUploadBytes;
    }

    public function path(int $contactId, string $file, bool $thumb = false): string
    {
        return $this->ownerDir($contactId) . '/' . ($thumb ? preg_replace('/\.jpg$/', '_t.jpg', $file) : $file);
    }

    /**
     * Check and re-encode one uploaded file ($_FILES entry). Returns
     * ['file', 'width', 'height', 'bytes'] once both JPEGs are written.
     * Throws RuntimeException with a member-facing reason ("is larger than …").
     */
    public function store(int $contactId, array $upload): array
    {
        match ((int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE)) {
            UPLOAD_ERR_OK => null,
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => throw new RuntimeException('is larger than ' . human_bytes($this->maxUploadBytes) . '.'),
            UPLOAD_ERR_PARTIAL => throw new RuntimeException('was only partly uploaded. Try again.'),
            UPLOAD_ERR_NO_FILE => throw new RuntimeException('was empty.'),
            default => throw new RuntimeException('couldn’t be saved (server error).'),
        };
        $tmp = (string) $upload['tmp_name'];
        if (!is_uploaded_file($tmp)) {
            throw new RuntimeException('wasn’t a valid upload.');
        }
        if (filesize($tmp) > $this->maxUploadBytes) {
            throw new RuntimeException('is larger than ' . human_bytes($this->maxUploadBytes) . '.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '';
        $info = @getimagesize($tmp);
        if (!in_array($mime, self::TYPES, true) || $info === false) {
            $heic = in_array($mime, ['image/heic', 'image/heif'], true) || preg_match('/\.hei[cf]$/i', (string) ($upload['name'] ?? ''));
            throw new RuntimeException($heic
                ? 'is an iPhone HEIC photo, which can’t be used. Choose it from the Photos app (which converts it to JPEG), or set Camera > Formats to “Most Compatible”.'
                : 'isn’t a JPG, PNG, GIF or WebP image.');
        }
        [$w, $h] = $info;
        if ($w < 1 || $h < 1 || $w * $h > self::MAX_PIXELS) {
            throw new RuntimeException('is too large in pixels (the limit is about 50 megapixels).');
        }

        $this->raiseMemory();
        $img = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($tmp),
            'image/png'  => @imagecreatefrompng($tmp),
            'image/gif'  => @imagecreatefromgif($tmp),
            'image/webp' => @imagecreatefromwebp($tmp),
        };
        if (!$img) {
            throw new RuntimeException('couldn’t be read. The file may be damaged.');
        }
        if ($mime === 'image/jpeg') {
            $img = $this->upright($img, $tmp);
        }
        $img = $this->flatten($img);

        $dir = $this->ownerDir($contactId);
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            imagedestroy($img);
            throw new RuntimeException('couldn’t be saved (the album folder isn’t writable).');
        }
        $file = date('Ymd') . '-' . bin2hex(random_bytes(8)) . '.jpg';
        $full = $this->path($contactId, $file);
        $thumb = $this->path($contactId, $file, true);
        try {
            [$fw, $fh] = $this->writeScaled($img, $full, $this->maxPx, 85);
            $this->writeScaled($img, $thumb, self::THUMB_PX, 78);
        } catch (RuntimeException $ex) {
            @unlink($full);
            @unlink($thumb);
            throw $ex;
        } finally {
            imagedestroy($img);
        }
        clearstatcache();
        return ['file' => $file, 'width' => $fw, 'height' => $fh, 'bytes' => (int) filesize($full) + (int) filesize($thumb)];
    }

    public function remove(int $contactId, string $file): void
    {
        if (preg_match('/^[0-9]{8}-[0-9a-f]{16}\.jpg$/', $file)) {
            @unlink($this->path($contactId, $file));
            @unlink($this->path($contactId, $file, true));
        }
    }

    private function ownerDir(int $contactId): string
    {
        return rtrim($this->dir, '/') . '/' . max(0, $contactId);
    }

    private function raiseMemory(): void
    {
        $limit = ini_bytes('memory_limit');
        if ($limit > 0 && $limit < 512 * 1048576) {
            @ini_set('memory_limit', '512M');
        }
    }

    /** Turn phone photos upright from their EXIF orientation. */
    private function upright(\GdImage $img, string $path): \GdImage
    {
        $o = function_exists('exif_read_data') ? (int) (@exif_read_data($path)['Orientation'] ?? 1) : 1;
        if (in_array($o, [2, 4, 5, 7], true)) {
            imageflip($img, IMG_FLIP_HORIZONTAL);
        }
        $angle = match ($o) { 3, 4 => 180, 5, 6 => -90, 7, 8 => 90, default => 0 };
        if ($angle !== 0) {
            $rot = imagerotate($img, $angle, 0);
            if ($rot) {
                imagedestroy($img);
                $img = $rot;
            }
        }
        return $img;
    }

    /** Transparent PNG/GIF/WebP: put it on the site's dark background (JPEG has no transparency). */
    private function flatten(\GdImage $img): \GdImage
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $out = imagecreatetruecolor($w, $h);
        imagefill($out, 0, 0, imagecolorallocate($out, 0x16, 0x17, 0x1a));
        imagecopy($out, $img, 0, 0, 0, 0, $w, $h);
        imagedestroy($img);
        return $out;
    }

    /** Write $img as a JPEG no larger than $max px on its longest side. Returns [w, h]. */
    private function writeScaled(\GdImage $img, string $path, int $max, int $quality): array
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, $max / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $out = $img;
        if ($scale < 1) {
            $out = imagecreatetruecolor($nw, $nh);
            imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        }
        imageinterlace($out, true);
        $ok = imagejpeg($out, $path, $quality);
        if ($out !== $img) {
            imagedestroy($out);
        }
        if (!$ok) {
            throw new RuntimeException('couldn’t be saved (server error).');
        }
        @chmod($path, 0640);
        return [$nw, $nh];
    }
}
