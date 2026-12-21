<?php
declare(strict_types=1);

namespace NSXCA\Repositories;

use PDO;

/**
 * Members' photo albums (tables nsxca_album_photos and nsxca_album_owners).
 *
 * A photo belongs to one Wild Apricot contact. Its status says who can see it:
 *   private   only the owner
 *   pending   the owner; waiting for a reviewer to approve it for User Images
 *   approved  shown to members on the shared User Images page
 *   denied    the owner, with the reviewer's note; they can submit it again
 *
 * nsxca_album_owners keeps each member's credit name, their storage allowance
 * (null = the site default) and any request for more space.
 */
final class AlbumPhotos
{
    public const PHOTOS = 'nsxca_album_photos';
    public const OWNERS = 'nsxca_album_owners';
    public const STATUSES = ['private', 'pending', 'approved', 'denied'];

    private static bool $checked = false;

    public function __construct(private PDO $db)
    {
        $this->ensureTables();
    }

    /* ---------- photos ---------- */

    public function find(int $id): ?array
    {
        $st = $this->db->prepare('SELECT p.*, o.OWNER_Name FROM ' . self::PHOTOS . ' p LEFT JOIN ' . self::OWNERS . ' o ON o.OWNER_Contact_ID = p.PHOTO_Contact_ID WHERE p.PHOTO_ID = ?');
        $st->execute([$id]);
        $r = $st->fetch();
        return $r ? self::photo($r) : null;
    }

    /** The owner's photos, newest first. */
    public function forOwner(int $contactId): array
    {
        $st = $this->db->prepare('SELECT * FROM ' . self::PHOTOS . ' WHERE PHOTO_Contact_ID = ? ORDER BY PHOTO_ID DESC');
        $st->execute([$contactId]);
        return array_map([self::class, 'photo'], $st->fetchAll());
    }

    /** Photos in one status with their owner's credit name; pending oldest first, others newest first. */
    public function withStatus(string $status, int $limit = 200, int $offset = 0): array
    {
        $order = $status === 'pending' ? 'p.PHOTO_ID ASC' : 'COALESCE(p.PHOTO_Reviewed_At, p.PHOTO_Uploaded_At) DESC, p.PHOTO_ID DESC';
        $st = $this->db->prepare('SELECT p.*, o.OWNER_Name FROM ' . self::PHOTOS . ' p LEFT JOIN ' . self::OWNERS . ' o ON o.OWNER_Contact_ID = p.PHOTO_Contact_ID
            WHERE p.PHOTO_Status = ? ORDER BY ' . $order . ' LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset));
        $st->execute([$status]);
        return array_map([self::class, 'photo'], $st->fetchAll());
    }

    public function countStatus(string $status): int
    {
        $st = $this->db->prepare('SELECT COUNT(*) FROM ' . self::PHOTOS . ' WHERE PHOTO_Status = ?');
        $st->execute([$status]);
        return (int) $st->fetchColumn();
    }

    public function usedBytes(int $contactId): int
    {
        $st = $this->db->prepare('SELECT COALESCE(SUM(PHOTO_Bytes), 0) FROM ' . self::PHOTOS . ' WHERE PHOTO_Contact_ID = ?');
        $st->execute([$contactId]);
        return (int) $st->fetchColumn();
    }

    public function add(int $contactId, string $file, int $width, int $height, int $bytes, string $caption, string $status): int
    {
        $this->db->prepare('INSERT INTO ' . self::PHOTOS . ' (PHOTO_Contact_ID, PHOTO_File, PHOTO_Width, PHOTO_Height, PHOTO_Bytes, PHOTO_Caption, PHOTO_Status, PHOTO_Uploaded_At)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$contactId, $file, $width, $height, $bytes, self::cleanCaption($caption), $status, date('Y-m-d H:i:s')]);
        return (int) $this->db->lastInsertId();
    }

    /** Owner changes: status private/pending and caption. Clears an old review note when resubmitted. */
    public function setStatus(int $id, string $status, ?string $by = null, ?string $note = null): void
    {
        $reviewed = in_array($status, ['approved', 'denied'], true);
        $this->db->prepare('UPDATE ' . self::PHOTOS . ' SET PHOTO_Status = ?, PHOTO_Reviewed_By = ?, PHOTO_Reviewed_At = ?, PHOTO_Review_Note = ? WHERE PHOTO_ID = ?')
            ->execute([$status, $reviewed ? $by : null, $reviewed ? date('Y-m-d H:i:s') : null, $reviewed ? mb_substr(trim((string) $note), 0, 300) : null, $id]);
    }

    public function setCaption(int $id, string $caption): void
    {
        $this->db->prepare('UPDATE ' . self::PHOTOS . ' SET PHOTO_Caption = ? WHERE PHOTO_ID = ?')->execute([self::cleanCaption($caption), $id]);
    }

    public function delete(int $id): void
    {
        $this->db->prepare('DELETE FROM ' . self::PHOTOS . ' WHERE PHOTO_ID = ?')->execute([$id]);
    }

    public static function cleanCaption(string $c): string
    {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', $c) ?? ''), 0, 300);
    }

    private static function photo(array $r): array
    {
        return [
            'id'          => (int) $r['PHOTO_ID'],
            'contact_id'  => (int) $r['PHOTO_Contact_ID'],
            'file'        => (string) $r['PHOTO_File'],
            'width'       => (int) $r['PHOTO_Width'],
            'height'      => (int) $r['PHOTO_Height'],
            'bytes'       => (int) $r['PHOTO_Bytes'],
            'caption'     => (string) $r['PHOTO_Caption'],
            'status'      => (string) $r['PHOTO_Status'],
            'uploaded_at' => (string) $r['PHOTO_Uploaded_At'],
            'reviewed_by' => (string) ($r['PHOTO_Reviewed_By'] ?? ''),
            'reviewed_at' => (string) ($r['PHOTO_Reviewed_At'] ?? ''),
            'note'        => (string) ($r['PHOTO_Review_Note'] ?? ''),
            'credit'      => (string) ($r['OWNER_Name'] ?? ''),
        ];
    }

    /* ---------- owners: credit name, allowance, requests for more ---------- */

    public function owner(int $contactId): ?array
    {
        $st = $this->db->prepare('SELECT * FROM ' . self::OWNERS . ' WHERE OWNER_Contact_ID = ?');
        $st->execute([$contactId]);
        $r = $st->fetch();
        return $r ? self::ownerRow($r) : null;
    }

    /** Create or refresh the owner's name and email (called on each album visit and upload). */
    public function touchOwner(int $contactId, string $name, string $email): void
    {
        $name = mb_substr(trim($name), 0, 128);
        $email = strtolower(trim($email));
        if ($this->owner($contactId)) {
            $this->db->prepare('UPDATE ' . self::OWNERS . ' SET OWNER_Name = ?, OWNER_Email = ? WHERE OWNER_Contact_ID = ?')->execute([$name, $email, $contactId]);
        } else {
            $this->db->prepare('INSERT INTO ' . self::OWNERS . ' (OWNER_Contact_ID, OWNER_Name, OWNER_Email) VALUES (?, ?, ?)')->execute([$contactId, $name, $email]);
        }
    }

    public function requestSpace(int $contactId, int $mb, string $note): void
    {
        $this->db->prepare('UPDATE ' . self::OWNERS . ' SET OWNER_Request_MB = ?, OWNER_Request_Note = ?, OWNER_Requested_At = ?, OWNER_Decision_Note = NULL WHERE OWNER_Contact_ID = ?')
            ->execute([$mb, mb_substr(trim($note), 0, 500), date('Y-m-d H:i:s'), $contactId]);
    }

    /** Grant ($mb = new allowance) or turn down ($mb = null) the open request. */
    public function decideSpace(int $contactId, ?int $mb, string $by, string $note = ''): void
    {
        $this->db->prepare('UPDATE ' . self::OWNERS . ' SET OWNER_Quota_MB = COALESCE(?, OWNER_Quota_MB), OWNER_Request_MB = NULL, OWNER_Request_Note = NULL, OWNER_Requested_At = NULL,
            OWNER_Decided_By = ?, OWNER_Decided_At = ?, OWNER_Decision_Note = ? WHERE OWNER_Contact_ID = ?')
            ->execute([$mb, $by, date('Y-m-d H:i:s'), mb_substr(trim($note), 0, 300) ?: null, $contactId]);
    }

    /** Owners with an open request for more space, oldest first, with what they use now. */
    public function spaceRequests(): array
    {
        $rows = $this->db->query('SELECT o.*, (SELECT COALESCE(SUM(p.PHOTO_Bytes), 0) FROM ' . self::PHOTOS . ' p WHERE p.PHOTO_Contact_ID = o.OWNER_Contact_ID) AS used
            FROM ' . self::OWNERS . ' o WHERE o.OWNER_Request_MB IS NOT NULL ORDER BY o.OWNER_Requested_At')->fetchAll();
        return array_map(fn ($r) => self::ownerRow($r) + ['used' => (int) $r['used']], $rows);
    }

    private static function ownerRow(array $r): array
    {
        return [
            'contact_id'    => (int) $r['OWNER_Contact_ID'],
            'name'          => (string) $r['OWNER_Name'],
            'email'         => (string) $r['OWNER_Email'],
            'quota_mb'      => $r['OWNER_Quota_MB'] !== null ? (int) $r['OWNER_Quota_MB'] : null,
            'request_mb'    => $r['OWNER_Request_MB'] !== null ? (int) $r['OWNER_Request_MB'] : null,
            'request_note'  => (string) ($r['OWNER_Request_Note'] ?? ''),
            'requested_at'  => (string) ($r['OWNER_Requested_At'] ?? ''),
            'decided_at'    => (string) ($r['OWNER_Decided_At'] ?? ''),
            'decision_note' => (string) ($r['OWNER_Decision_Note'] ?? ''),
        ];
    }

    /** Create the tables the first time (same schema as sql/008_nsxca_photo_albums.sql). */
    private function ensureTables(): void
    {
        if (self::$checked) {
            return;
        }
        $sqlite = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
        $id = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT NOT NULL AUTO_INCREMENT';
        $tail = $sqlite ? '' : ' DEFAULT CHARSET = utf8mb4';
        $this->db->exec('CREATE TABLE IF NOT EXISTS ' . self::PHOTOS . " (
            PHOTO_ID $id,
            PHOTO_Contact_ID INT NOT NULL,
            PHOTO_File VARCHAR(64) NOT NULL,
            PHOTO_Width INT NOT NULL DEFAULT 0,
            PHOTO_Height INT NOT NULL DEFAULT 0,
            PHOTO_Bytes INT NOT NULL DEFAULT 0,
            PHOTO_Caption VARCHAR(300) NOT NULL DEFAULT '',
            PHOTO_Status VARCHAR(16) NOT NULL DEFAULT 'private',
            PHOTO_Uploaded_At DATETIME NOT NULL,
            PHOTO_Reviewed_By VARCHAR(255) NULL,
            PHOTO_Reviewed_At DATETIME NULL,
            PHOTO_Review_Note VARCHAR(300) NULL"
            . ($sqlite ? ')' : ', PRIMARY KEY (PHOTO_ID), KEY album_owner (PHOTO_Contact_ID), KEY album_status (PHOTO_Status))') . $tail);
        $this->db->exec('CREATE TABLE IF NOT EXISTS ' . self::OWNERS . " (
            OWNER_Contact_ID INT NOT NULL PRIMARY KEY,
            OWNER_Name VARCHAR(128) NOT NULL DEFAULT '',
            OWNER_Email VARCHAR(255) NOT NULL DEFAULT '',
            OWNER_Quota_MB INT NULL,
            OWNER_Request_MB INT NULL,
            OWNER_Request_Note VARCHAR(500) NULL,
            OWNER_Requested_At DATETIME NULL,
            OWNER_Decided_By VARCHAR(255) NULL,
            OWNER_Decided_At DATETIME NULL,
            OWNER_Decision_Note VARCHAR(300) NULL)" . $tail);
        self::$checked = true;
    }
}
