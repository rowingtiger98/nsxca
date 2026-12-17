<?php
declare(strict_types=1);

namespace NSXCA\Services;

use RuntimeException;

/**
 * Admin-uploaded images served straight from a folder under public/assets/img
 * (board photos, region banners, rep pictures). Files are named
 * "{prefix}-{id}-{random}.jpg" and the filename is stored in the database.
 *
 * With GD available every upload is re-encoded as a JPEG: resized, rotated
 * upright, metadata (GPS etc) stripped, and guaranteed to be a plain image.
 */
class ImageStore
{
    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

    /**
     * @param string $dir     absolute folder the files go in
     * @param string $prefix  filename prefix, letters only (e.g. "board", "banner")
     * @param int    $maxEdge longest side after resizing, in pixels
     */
    public function __construct(
        private string $dir,
        private int $maxBytes,
        private string $prefix,
        private int $maxEdge = 800,
    ) {
    }

    public function maxBytes(): int
    {
        return $this->maxBytes;
    }

    /** Is $file a name this store created? (Never trust a DB value as a path.) */
    public function owns(?string $file): bool
    {
        return (bool) ($file && preg_match('/^' . preg_quote($this->prefix, '/') . '-\d+-[a-f0-9]{8,}\.(jpg|png|webp|gif)$/', $file));
    }

    /**
     * Validate and store an uploaded file for record $id. Returns the new
     * filename; throws RuntimeException with a message for the admin.
     */
    public function save(int $id, array $file): string
    {
        $mb = round($this->maxBytes / 1048576);
        $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
            throw new RuntimeException("That image is larger than {$mb} MB.");
        }
        if ($err !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
            throw new RuntimeException('The image didn’t upload. Please try again.');
        }
        $tmp = (string) $file['tmp_name'];
        if (filesize($tmp) > $this->maxBytes) {
            throw new RuntimeException("That image is larger than {$mb} MB.");
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '';
        if (!isset(self::TYPES[$mime]) || @getimagesize($tmp) === false) {
            throw new RuntimeException('Please upload a JPG, PNG, WebP or GIF image.');
        }
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0755, true);
        }
        if (!is_dir($this->dir) || !is_writable($this->dir)) {
            error_log('[images] folder missing or not writable: ' . $this->dir);
            throw new RuntimeException('The image folder isn’t writable on the server.');
        }

        $name = $this->prefix . '-' . $id . '-' . bin2hex(random_bytes(6));
        if (extension_loaded('gd') && ($img = $this->load($tmp, $mime))) {
            $img = $this->orient($img, $tmp, $mime);
            $img = $this->shrink($img);
            $out = $name . '.jpg';
            $ok = imagejpeg($img, $this->dir . '/' . $out, 85);
            imagedestroy($img);
        } else {
            $out = $name . '.' . self::TYPES[$mime];
            $ok = move_uploaded_file($tmp, $this->dir . '/' . $out);
        }
        if (!$ok) {
            throw new RuntimeException('The image couldn’t be saved on the server.');
        }
        @chmod($this->dir . '/' . $out, 0644);
        return $out;
    }

    /** Remove a stored file (only names this store created). */
    public function delete(?string $file): void
    {
        if ($this->owns($file) && is_file($this->dir . '/' . $file)) {
            @unlink($this->dir . '/' . $file);
        }
    }

    private function load(string $tmp, string $mime): \GdImage|false
    {
        $img = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($tmp),
            'image/png'  => @imagecreatefrompng($tmp),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmp) : false,
            'image/gif'  => @imagecreatefromgif($tmp),
            default      => false,
        };
        if (!$img) {
            return false;
        }
        // Flatten transparency onto white (JPEG has no alpha).
        $w = imagesx($img);
        $h = imagesy($img);
        $flat = imagecreatetruecolor($w, $h);
        imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
        imagecopy($flat, $img, 0, 0, 0, 0, $w, $h);
        imagedestroy($img);
        return $flat;
    }

    /** Phones store rotation in EXIF; apply it so the image is upright. */
    private function orient(\GdImage $img, string $tmp, string $mime): \GdImage
    {
        if ($mime !== 'image/jpeg' || !function_exists('exif_read_data')) {
            return $img;
        }
        $o = (int) (@exif_read_data($tmp)['Orientation'] ?? 1);
        $angle = match ($o) { 3 => 180, 6 => -90, 8 => 90, default => 0 };
        if ($angle !== 0 && ($r = imagerotate($img, $angle, 0))) {
            imagedestroy($img);
            return $r;
        }
        return $img;
    }

    private function shrink(\GdImage $img): \GdImage
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, $this->maxEdge / max($w, $h));
        if ($scale >= 1) {
            return $img;
        }
        // imagecopyresampled works on every GD build (imagescale's bicubic mode doesn't).
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $out = imagecreatetruecolor($nw, $nh);
        if ($out && imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h)) {
            imagedestroy($img);
            return $out;
        }
        error_log('[images] resize failed; keeping original size');
        return $img;
    }
}
