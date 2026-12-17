<?php
declare(strict_types=1);

namespace NSXCA\Repositories;

use PDO;

/**
 * Roles given on this site by an overlord (table nsxca_site_roles), on top of
 * what Wild Apricot already grants (account administrators are web masters,
 * Club Role "Regional Representatives" are reps). One row per person per role.
 * People are matched by Wild Apricot contact id, or by login email.
 */
final class SiteRoles
{
    public const TABLE = 'nsxca_site_roles';

    /** key => [label, what it allows] */
    public const ROLES = [
        'overlord'           => ['Overlord', 'Everything a web master can do, plus giving and removing these roles.'],
        'webmaster'          => ['Web master', 'Every admin tool: board members, regions, regional events in every region, NSX Driver issues.'],
        'region_rep'         => ['Regional representative', 'Their region’s page and its regional events. Which region comes from the representative chosen on the region.'],
        'events_coordinator' => ['Events coordinator', 'The Regional events tool for every region: approve, edit and delete.'],
        'driver_editor'      => ['NSX Driver editor', 'The NSX Driver issues tool: upload, edit and delete magazine issues.'],
        'shop_manager'       => ['Shop manager', 'The shop tool, once the club store is connected.'],
    ];

    private static bool $checked = false;

    public function __construct(private PDO $db)
    {
        $this->ensureTable();
    }

    public static function label(string $role): string
    {
        return self::ROLES[$role][0] ?? $role;
    }

    /** Role keys held by this person. */
    public function forPerson(int $contactId, string $email): array
    {
        $st = $this->db->prepare('SELECT ROLE_Role FROM ' . self::TABLE . ' WHERE (ROLE_Contact_ID = ? AND ROLE_Contact_ID > 0) OR ROLE_Email = ?');
        $st->execute([$contactId, strtolower(trim($email))]);
        return array_values(array_unique(array_filter($st->fetchAll(PDO::FETCH_COLUMN), fn ($r) => isset(self::ROLES[$r]))));
    }

    /** Everyone with a site role, grouped by person (email), names sorted. */
    public function people(): array
    {
        $rows = $this->db->query('SELECT * FROM ' . self::TABLE . ' ORDER BY ROLE_Name, ROLE_Email, ROLE_ID')->fetchAll();
        $out = [];
        foreach ($rows as $r) {
            $key = strtolower((string) $r['ROLE_Email']);
            $out[$key] ??= ['email' => $key, 'name' => (string) $r['ROLE_Name'], 'contact_id' => (int) $r['ROLE_Contact_ID'], 'roles' => []];
            $out[$key]['roles'][] = [
                'id'         => (int) $r['ROLE_ID'],
                'role'       => (string) $r['ROLE_Role'],
                'label'      => self::label((string) $r['ROLE_Role']),
                'granted_by' => (string) $r['ROLE_Granted_By'],
                'granted_at' => (string) $r['ROLE_Granted_At'],
            ];
        }
        return array_values($out);
    }

    public function find(int $id): ?array
    {
        $st = $this->db->prepare('SELECT * FROM ' . self::TABLE . ' WHERE ROLE_ID = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /** False if they already have it. */
    public function grant(string $email, int $contactId, string $name, string $role, string $grantedBy): bool
    {
        $email = strtolower(trim($email));
        $st = $this->db->prepare('SELECT 1 FROM ' . self::TABLE . ' WHERE ROLE_Email = ? AND ROLE_Role = ?');
        $st->execute([$email, $role]);
        if ($st->fetchColumn()) {
            return false;
        }
        $this->db->prepare('INSERT INTO ' . self::TABLE . ' (ROLE_Contact_ID, ROLE_Email, ROLE_Name, ROLE_Role, ROLE_Granted_By, ROLE_Granted_At) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$contactId, $email, mb_substr($name, 0, 128), $role, strtolower($grantedBy), date('Y-m-d H:i:s')]);
        return true;
    }

    public function revoke(int $id): void
    {
        $this->db->prepare('DELETE FROM ' . self::TABLE . ' WHERE ROLE_ID = ?')->execute([$id]);
    }

    /** Create the table the first time (same schema as sql/007_nsxca_site_roles.sql). */
    private function ensureTable(): void
    {
        if (self::$checked) {
            return;
        }
        $sqlite = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
        $this->db->exec($sqlite
            ? 'CREATE TABLE IF NOT EXISTS ' . self::TABLE . ' (ROLE_ID INTEGER PRIMARY KEY AUTOINCREMENT, ROLE_Contact_ID INTEGER NOT NULL DEFAULT 0,
               ROLE_Email VARCHAR(255) NOT NULL, ROLE_Name VARCHAR(128) NULL, ROLE_Role VARCHAR(32) NOT NULL,
               ROLE_Granted_By VARCHAR(255) NULL, ROLE_Granted_At DATETIME NOT NULL, UNIQUE (ROLE_Email, ROLE_Role))'
            : 'CREATE TABLE IF NOT EXISTS ' . self::TABLE . ' (ROLE_ID INT NOT NULL AUTO_INCREMENT, ROLE_Contact_ID INT NOT NULL DEFAULT 0,
               ROLE_Email VARCHAR(255) NOT NULL, ROLE_Name VARCHAR(128) NULL, ROLE_Role VARCHAR(32) NOT NULL,
               ROLE_Granted_By VARCHAR(255) NULL, ROLE_Granted_At DATETIME NOT NULL,
               PRIMARY KEY (ROLE_ID), UNIQUE KEY site_role_person (ROLE_Email, ROLE_Role)) DEFAULT CHARSET = utf8mb4');
        self::$checked = true;
    }
}
