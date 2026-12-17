<?php
declare(strict_types=1);

namespace NSXCA\Repositories;

use PDO;

/**
 * nsxca_board_members: BOARD_ID, BOARD_Name, BOARD_Title, BOARD_Contact, and the
 * optional columns BOARD_Photo, BOARD_Role, BOARD_Term (used only once they exist).
 */
final class BoardMembers
{
    public const MAX = ['name' => 48, 'title' => 48, 'contact' => 128, 'term' => 32, 'bio' => 8000];

    /** The About page sections, in display order. BOARD_Role stores these exact strings. */
    public const ROLES = ['Elected Officers', 'Regional Representatives', 'Appointed Positions'];

    /** Sort order of titles within a section; anything else follows alphabetically. */
    private const TITLE_ORDER = [
        'president', 'vicepresident', 'secretary', 'treasurer',
        'northwest', 'midwest', 'northeast', 'southwest', 'southcentral', 'southeast', 'international',
        'nsxpodirector', 'nsxdrivereditor',
    ];

    /** @var array<string, bool> */
    private array $has = [];

    public function __construct(private PDO $db)
    {
    }

    /** Does the table have this (optional) column yet? */
    public function hasColumn(string $col): bool
    {
        if (!isset($this->has[$col])) {
            try {
                $this->db->query("SELECT {$col} FROM nsxca_board_members WHERE 1 = 0");
                $this->has[$col] = true;
            } catch (\PDOException) {
                $this->has[$col] = false;
            }
        }
        return $this->has[$col];
    }

    public function hasPhotoColumn(): bool
    {
        return $this->hasColumn('BOARD_Photo');
    }

    /** Optional columns present, mapped to their form keys. */
    private function optional(): array
    {
        return array_filter(['BOARD_Photo' => 'photo', 'BOARD_Role' => 'role', 'BOARD_Term' => 'term', 'BOARD_Bio' => 'bio'], fn ($c) => $this->hasColumn($c), ARRAY_FILTER_USE_KEY);
    }

    private function cols(): string
    {
        return implode(', ', array_merge(['BOARD_ID', 'BOARD_Name', 'BOARD_Title', 'BOARD_Contact'], array_keys($this->optional())));
    }

    /** All board members, sorted by section then title (unclassified last). */
    public function all(): array
    {
        $rows = array_map([$this, 'row'], $this->db->query('SELECT ' . $this->cols() . ' FROM nsxca_board_members')->fetchAll());
        usort($rows, fn ($a, $b) => self::sortKey($a) <=> self::sortKey($b));
        return $rows;
    }

    /**
     * Classified members grouped for the About page: [role => rows], in ROLES
     * order, empty sections dropped. Unclassified members are left out.
     */
    public function bySection(): array
    {
        $out = array_fill_keys(self::ROLES, []);
        foreach ($this->all() as $r) {
            if (isset($out[$r['role'] ?? ''])) {
                $out[$r['role']][] = $r;
            }
        }
        return array_filter($out);
    }

    private static function sortKey(array $r): array
    {
        $section = array_search($r['role'] ?? '', self::ROLES, true);
        $t = preg_replace('/[^a-z]/', '', strtolower((string) $r['title']));
        $rank = array_search($t, self::TITLE_ORDER, true);
        return [$section === false ? 99 : $section, $rank === false ? 99 : $rank, strtolower((string) $r['title']), strtolower((string) $r['name'])];
    }

    public function find(int $id): ?array
    {
        $st = $this->db->prepare('SELECT ' . $this->cols() . ' FROM nsxca_board_members WHERE BOARD_ID = ?');
        $st->execute([$id]);
        $r = $st->fetch();
        return $r ? $this->row($r) : null;
    }

    /** Columns written from the form (photo is handled separately by setPhoto). */
    private function writable(array $d): array
    {
        $cols = ['BOARD_Name' => $d['name'], 'BOARD_Title' => ($d['title'] ?? '') ?: null, 'BOARD_Contact' => ($d['contact'] ?? '') ?: null];
        foreach (['BOARD_Role' => 'role', 'BOARD_Term' => 'term', 'BOARD_Bio' => 'bio'] as $col => $k) {
            if ($this->hasColumn($col) && array_key_exists($k, $d)) {
                // Role: '' = unclassified (works whether or not the column allows NULL).
                $cols[$col] = $k === 'role' ? (string) $d[$k] : ($d[$k] ?: null);
            }
        }
        return $cols;
    }

    public function create(array $d): int
    {
        $cols = $this->writable($d);
        $st = $this->db->prepare('INSERT INTO nsxca_board_members (' . implode(', ', array_keys($cols)) . ') VALUES ('
            . implode(', ', array_fill(0, count($cols), '?')) . ')');
        $st->execute(array_values($cols));
        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, array $d): bool
    {
        $cols = $this->writable($d);
        $st = $this->db->prepare('UPDATE nsxca_board_members SET ' . implode(', ', array_map(fn ($c) => "{$c} = ?", array_keys($cols)))
            . ' WHERE BOARD_ID = ?');
        $st->execute([...array_values($cols), $id]);
        return $st->rowCount() > 0;
    }

    /** Set or clear the photo filename. */
    public function setPhoto(int $id, ?string $file): void
    {
        $st = $this->db->prepare('UPDATE nsxca_board_members SET BOARD_Photo = ? WHERE BOARD_ID = ?');
        $st->execute([$file, $id]);
    }

    public function delete(int $id): bool
    {
        $st = $this->db->prepare('DELETE FROM nsxca_board_members WHERE BOARD_ID = ?');
        $st->execute([$id]);
        return $st->rowCount() > 0;
    }

    /** Validate form input. @return array{0: array, 1: array<string,string>} [clean data, errors] */
    public static function validate(array $in): array
    {
        $d = [];
        foreach (['name', 'title', 'contact', 'term', 'role'] as $k) {
            $d[$k] = trim((string) preg_replace('/\p{C}/u', '', (string) ($in[$k] ?? '')));
        }
        if (array_key_exists('bio', $in)) {   // only forms that show the bio send it
            $d['bio'] = self::cleanBio((string) $in['bio']);
        }
        $errors = [];
        if ($d['name'] === '') {
            $errors['name'] = 'Name is required.';
        }
        if ($d['role'] !== '' && !in_array($d['role'], self::ROLES, true)) {
            $errors['role'] = 'Choose one of the listed sections.';
        }
        foreach (self::MAX as $k => $max) {
            if (mb_strlen($d[$k] ?? '') > $max) {
                $errors[$k] = "Keep this under {$max} characters.";
            }
        }
        return [$d, $errors];
    }

    private function row(array $r): array
    {
        return ['id' => (int) $r['BOARD_ID'], 'name' => $r['BOARD_Name'], 'title' => $r['BOARD_Title'],
                'contact' => $r['BOARD_Contact'], 'photo' => $r['BOARD_Photo'] ?? null,
                'role' => $r['BOARD_Role'] ?? null, 'term' => $r['BOARD_Term'] ?? null, 'bio' => $r['BOARD_Bio'] ?? null];
    }

    /** Bio text: keep line breaks, drop other control characters. */
    public static function cleanBio(string $v): string
    {
        return trim((string) preg_replace('/[^\P{C}\n]/u', '', str_replace("\r\n", "\n", $v)));
    }

    /** Board members in the "Regional Representatives" section (who can be linked to a region). */
    public function regionalReps(): array
    {
        return array_values(array_filter($this->all(), fn ($r) => ($r['role'] ?? '') === 'Regional Representatives'));
    }

    /** Board rows whose Contact is this email (a member's own board record). */
    public function forEmail(string $email): array
    {
        $email = strtolower(trim($email));
        return $email === '' ? [] : array_values(array_filter($this->all(), fn ($r) => strtolower(trim((string) $r['contact'])) === $email));
    }

    public function setBio(int $id, string $bio): void
    {
        $st = $this->db->prepare('UPDATE nsxca_board_members SET BOARD_Bio = ? WHERE BOARD_ID = ?');
        $st->execute([$bio === '' ? null : $bio, $id]);
    }
}
