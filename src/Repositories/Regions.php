<?php
declare(strict_types=1);

namespace NSXCA\Repositories;

use PDO;

/**
 * nsxca_regions: one row per region. The representative is a board member
 * (REGION_Board_ID -> nsxca_board_members.BOARD_ID); their name, email,
 * photo and bio live on the board record. The URL slug comes from the name
 * ("NorthWest" -> /regions/northwest), so there's no slug column.
 *
 * The older REGION_Representative / REGION_Contact_Email / REGION_Rep_*
 * columns are no longer used and can be dropped.
 */
final class Regions
{
    public const MAX = ['name' => 64, 'states' => 256, 'description' => 20000];

    private const COLS = 'REGION_ID, REGION_Name, REGION_States, REGION_Description, REGION_Image, REGION_Board_ID';

    public function __construct(private PDO $db)
    {
    }

    public static function slug(string $name): string
    {
        return preg_replace('/[^a-z0-9]/', '', str_replace('region', '', strtolower($name)));
    }

    /** All regions in REGION_ID order (the order they were created in). */
    public function all(): array
    {
        return array_map([$this, 'row'], $this->db->query('SELECT ' . self::COLS . ' FROM nsxca_regions ORDER BY REGION_ID')->fetchAll());
    }

    public function count(): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM nsxca_regions')->fetchColumn();
    }

    public function find(int $id): ?array
    {
        $st = $this->db->prepare('SELECT ' . self::COLS . ' FROM nsxca_regions WHERE REGION_ID = ?');
        $st->execute([$id]);
        $r = $st->fetch();
        return $r ? $this->row($r) : null;
    }

    /** Regions whose representative is one of these board member ids. */
    public function forBoardIds(array $ids): array
    {
        $ids = array_map('intval', $ids);
        return array_values(array_filter($this->all(), fn ($r) => $r['board_id'] !== null && in_array($r['board_id'], $ids, true)));
    }

    public function create(array $d): int
    {
        $cols = $this->writable($d);
        $st = $this->db->prepare('INSERT INTO nsxca_regions (' . implode(', ', array_keys($cols)) . ') VALUES ('
            . implode(', ', array_fill(0, count($cols), '?')) . ')');
        $st->execute(array_values($cols));
        return (int) $this->db->lastInsertId();
    }

    /** Update only the keys present in $d (reps can't send the admin-only ones). */
    public function update(int $id, array $d): void
    {
        $cols = $this->writable($d);
        if (!$cols) {
            return;
        }
        $st = $this->db->prepare('UPDATE nsxca_regions SET ' . implode(', ', array_map(fn ($c) => "{$c} = ?", array_keys($cols))) . ' WHERE REGION_ID = ?');
        $st->execute([...array_values($cols), $id]);
    }

    /** Set or clear the banner filename. */
    public function setImage(int $id, ?string $file): void
    {
        $st = $this->db->prepare('UPDATE nsxca_regions SET REGION_Image = ? WHERE REGION_ID = ?');
        $st->execute([$file, $id]);
    }

    /** Does the table have the board member link column yet? */
    public function hasBoardLink(): bool
    {
        try {
            $this->db->query('SELECT REGION_Board_ID FROM nsxca_regions WHERE 1 = 0');
            return true;
        } catch (\PDOException) {
            return false;
        }
    }

    private function writable(array $d): array
    {
        $map = ['name' => 'REGION_Name', 'states' => 'REGION_States', 'description' => 'REGION_Description',
                'image' => 'REGION_Image', 'board_id' => 'REGION_Board_ID'];
        $cols = [];
        foreach ($map as $k => $col) {
            if (array_key_exists($k, $d)) {
                $v = $d[$k];
                $cols[$col] = match (true) {
                    $k === 'board_id' => $v ? (int) $v : null,
                    is_array($v) => implode(', ', $v),
                    default => (string) $v === '' ? null : (string) $v,
                };
            }
        }
        return $cols;
    }

    /**
     * Validate a form post. Admins also set name, states and the representative
     * (board_id; the route checks it's a regional rep). Reps edit the description.
     * @return array{0: array, 1: array<string,string>}
     */
    public static function validate(array $in, bool $admin): array
    {
        $d = ['description' => trim((string) preg_replace('/[^\P{C}\n]/u', '', str_replace("\r\n", "\n", (string) ($in['description'] ?? ''))))];
        if ($admin) {
            $d['name'] = trim((string) preg_replace('/\p{C}/u', '', (string) ($in['name'] ?? '')));
            $d['states'] = implode(', ', array_filter(array_map('trim', preg_split('/[,;\n]+/', (string) ($in['states'] ?? '')))));
            $d['board_id'] = (int) ($in['board_id'] ?? 0) ?: null;
        }
        $errors = [];
        if ($admin && $d['name'] === '') {
            $errors['name'] = 'Name is required.';
        }
        foreach (self::MAX as $k => $max) {
            if (isset($d[$k]) && mb_strlen($d[$k]) > $max) {
                $errors[$k] = 'Keep this under ' . number_format($max) . ' characters.';
            }
        }
        return [$d, $errors];
    }

    private function row(array $r): array
    {
        $name = (string) $r['REGION_Name'];
        return [
            'id'          => (int) $r['REGION_ID'],
            'slug'        => self::slug($name),
            'name'        => $name,
            'states'      => array_values(array_filter(array_map('trim', explode(',', (string) $r['REGION_States'])))),
            'description' => $r['REGION_Description'],
            'image'       => $r['REGION_Image'],
            'board_id'    => $r['REGION_Board_ID'] ? (int) $r['REGION_Board_ID'] : null,
        ];
    }
}
