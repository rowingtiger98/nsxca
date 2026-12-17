<?php
declare(strict_types=1);

namespace NSXCA\Services;

/**
 * NSX Driver issues, read from documents/NSXDriver/<year>/*.pdf (outside the
 * web folder; the site serves them through routes).
 *
 * Per issue, next to the PDF and with the same name:
 *   <name>.jpg   cover image (optional; a plain placeholder is shown without it)
 *   <name>.json  {"title": "...", "highlights": ["...", ...]} (optional)
 *
 * The issue number comes from "Issue<n>" in the file name. Files are only ever
 * found by listing the folder, never by joining a requested path.
 */
final class Magazine
{
    public function __construct(private string $dir)
    {
    }

    /** @return array<int, array> newest first */
    public function issues(): array
    {
        $out = [];
        foreach (glob($this->dir . '/[0-9][0-9][0-9][0-9]', GLOB_ONLYDIR) ?: [] as $yearDir) {
            $year = (int) basename($yearDir);
            foreach (glob($yearDir . '/*.pdf') ?: [] as $pdf) {
                if (is_file($pdf) && is_readable($pdf)) {
                    $out[] = $this->issue($year, $pdf);
                }
            }
        }
        usort($out, fn ($a, $b) => [$b['year'], $b['number']] <=> [$a['year'], $a['number']]);
        return $out;
    }

    /** The newest issue, or one year's newest when $year is given. */
    public function featured(?int $year = null): ?array
    {
        foreach ($this->issues() as $i) {
            if ($year === null || $i['year'] === $year) {
                return $i;
            }
        }
        return null;
    }

    /** The issue the home page shows (and anyone may read): the newest. */
    public function homeIssue(): ?array
    {
        return $this->featured();
    }

    public function find(int $year, string $slug): ?array
    {
        foreach ($this->issues() as $i) {
            if ($i['year'] === $year && $i['slug'] === strtolower($slug)) {
                return $i;
            }
        }
        return null;
    }

    /* ---------- web admin changes ---------- */

    public const MAX_HIGHLIGHTS = 10;
    public const MAX_HIGHLIGHT_LEN = 120;
    private const COVER_TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];

    public function exists(int $year, int $number): ?array
    {
        foreach ($this->issues() as $i) {
            if ($i['year'] === $year && $i['number'] === $number) {
                return $i;
            }
        }
        return null;
    }

    /**
     * Save an uploaded issue as <year>/<year>-NSXDriver-Issue<n>.pdf, with its
     * cover and story list beside it. Replaces that issue's files if it exists.
     * $pdfTmp and $coverTmp are PHP upload temp files, checked by the caller.
     */
    public function save(int $year, int $number, string $pdfTmp, ?string $coverTmp, array $highlights): array
    {
        $dir = $this->dir . '/' . $year;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            throw new \RuntimeException("The folder documents/NSXDriver/$year could not be created. Check that documents/NSXDriver is writable.");
        }
        // Save the new PDF first, so a failed upload never loses the old issue.
        $base = "$dir/$year-NSXDriver-Issue$number";
        $incoming = "$base.uploading";
        if (!move_uploaded_file($pdfTmp, $incoming)) {
            throw new \RuntimeException('The PDF could not be saved. Check that documents/NSXDriver is writable.');
        }
        if ($old = $this->exists($year, $number)) {
            $this->delete($old, keepFolder: true);
        }
        rename($incoming, "$base.pdf");
        @chmod("$base.pdf", 0644);
        if ($coverTmp !== null) {
            $this->storeCover($base, $coverTmp);
        }
        $this->writeHighlights($base, $highlights);
        return $this->find($year, 'issue-' . $number) ?? throw new \RuntimeException('The issue was saved but could not be read back.');
    }

    public function replaceCover(array $issue, string $coverTmp): void
    {
        $base = substr($issue['pdf'], 0, -4);
        foreach (self::COVER_TYPES as $ext) {
            @unlink("$base.$ext");
        }
        @unlink("$base.jpeg");
        $this->storeCover($base, $coverTmp);
    }

    public function writeHighlights(string|array $issueOrBase, array $highlights): void
    {
        $base = is_array($issueOrBase) ? substr($issueOrBase['pdf'], 0, -4) : $issueOrBase;
        $json = json_encode(['highlights' => array_values($highlights)], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (file_put_contents("$base.json", $json . "\n") === false) {
            throw new \RuntimeException('The story list could not be saved.');
        }
        @chmod("$base.json", 0644);
    }

    /** Remove an issue's PDF, cover and story list. */
    public function delete(array $issue, bool $keepFolder = false): void
    {
        $base = substr($issue['pdf'], 0, -4);
        foreach (['pdf', 'json', 'jpg', 'jpeg', 'png', 'webp'] as $ext) {
            if (is_file("$base.$ext")) {
                unlink("$base.$ext");
            }
        }
        if (!$keepFolder) {
            @rmdir(dirname($base));   // only succeeds when the year folder is now empty
        }
    }

    /** True if the file starts like a PDF. */
    public static function looksLikePdf(string $path): bool
    {
        $h = @fopen($path, 'rb');
        $head = $h ? (string) fread($h, 5) : '';
        $h && fclose($h);
        return $head === '%PDF-';
    }

    /** True if the file is a JPEG, PNG or WebP image. */
    public static function isCoverImage(string $path): bool
    {
        $info = @getimagesize($path);
        return $info && isset(self::COVER_TYPES[$info[2]]);
    }

    /** One story per line; blank lines dropped; trimmed to the limits. */
    public static function parseHighlights(string $text): array
    {
        $lines = preg_split('/\R/', $text) ?: [];
        $lines = array_values(array_filter(array_map(fn ($l) => trim(preg_replace('/\s+/', ' ', $l)), $lines), 'strlen'));
        return array_slice(array_map(fn ($l) => mb_substr($l, 0, self::MAX_HIGHLIGHT_LEN), $lines), 0, self::MAX_HIGHLIGHTS);
    }

    private function storeCover(string $base, string $tmp): void
    {
        $info = @getimagesize($tmp);
        $ext = $info ? (self::COVER_TYPES[$info[2]] ?? null) : null;
        if (!$ext || !move_uploaded_file($tmp, "$base.$ext")) {
            throw new \RuntimeException('The cover image could not be saved.');
        }
        @chmod("$base.$ext", 0644);
    }

    private function issue(int $year, string $pdf): array
    {
        $base = substr($pdf, 0, -4);
        $name = basename($base);
        $number = preg_match('/issue[\s_-]*(\d+)/i', $name, $m) ? (int) $m[1] : 0;
        $slug = $number ? 'issue-' . $number : trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');

        $meta = [];
        if (is_file($base . '.json')) {
            $meta = json_decode((string) file_get_contents($base . '.json'), true) ?: [];
        }
        $cover = null;
        foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
            if (is_file("$base.$ext")) { $cover = "$base.$ext"; break; }
        }

        $label = $number ? "Issue $number, $year" : $name;
        return [
            'year'       => $year,
            'number'     => $number,
            'slug'       => $slug,
            'label'      => $label,
            'title'      => (string) ($meta['title'] ?? ''),
            'highlights' => array_values(array_filter(array_map('strval', (array) ($meta['highlights'] ?? [])))),
            'pdf'        => $pdf,
            'cover'      => $cover,
            'url'        => "/nsx-driver/$year/$slug",
            'pdf_url'    => "/nsx-driver/$year/$slug/issue-pdf?v=" . filemtime($pdf),
            'cover_url'  => $cover ? "/nsx-driver/$year/$slug/cover?v=" . filemtime($cover) : null,
        ];
    }
}
