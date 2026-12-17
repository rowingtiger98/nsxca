<?php
declare(strict_types=1);

namespace NSXCA\Services\Mock;

use NSXCA\Services\MemberService;

/**
 * Demo login: any email + the password "nsx" signs in as the sample member.
 */
final class MockMemberService implements MemberService
{
    public const DEMO_PASSWORD = 'nsx';

    public function __construct(private string $dir)
    {
    }

    public function levels(): array
    {
        return $this->load('membership_levels');
    }

    public function loginUrl(string $state, string $redirectUri): ?string
    {
        return null; // demo uses the password form
    }

    public function completeLogin(string $code, string $redirectUri): array
    {
        throw new \LogicException('Hosted login is not available in mock mode.');
    }

    public function logoutUrl(?string $token, string $email, string $returnUrl): ?string
    {
        return null;
    }

    public function refreshToken(string $refreshToken): ?array
    {
        return null;
    }

    /** Sample editable fields; values live on the session's member array. */
    public function editableProfile(?string $token, array $member): array
    {
        $states = ['1' => 'GA', '2' => 'FL', '3' => 'NC', '4' => 'SC', '5' => 'TN'];
        $defs = [
            ['key' => 'phone',    'label' => 'Phone',          'type' => 'text',     'value' => '(555) 010-0000', 'section' => 'Contact'],
            ['key' => 'address',  'label' => 'Address',        'type' => 'text',     'value' => '123 Sample St',  'section' => 'Contact'],
            ['key' => 'city',     'label' => 'City',           'type' => 'text',     'value' => 'Sampleville',    'section' => 'Contact'],
            ['key' => 'state',    'label' => 'State/Province', 'type' => 'select',   'value' => '1', 'options' => $states, 'section' => 'Contact'],
            ['key' => 'zip',      'label' => 'Zip/Post Code',  'type' => 'text',     'value' => '30000',          'section' => 'Contact'],
            ['key' => 'model',    'label' => 'NSX Model',      'type' => 'text',     'value' => 'NSX',            'section' => 'My NSX'],
            ['key' => 'year',     'label' => 'NSX Year',       'type' => 'text',     'value' => '1991',           'section' => 'My NSX'],
            ['key' => 'color',    'label' => 'NSX Color',      'type' => 'text',     'value' => 'Formula Red',    'section' => 'My NSX'],
            ['key' => 'news',     'label' => 'Member emails and newsletters', 'type' => 'checkbox', 'value' => true, 'section' => 'Subscriptions'],
        ];
        foreach ($defs as &$d) {
            $d += ['code' => '', 'options' => [], 'help' => ''];
            if (array_key_exists($d['key'], $member['editable'] ?? [])) {
                $d['value'] = $member['editable'][$d['key']];
            }
        }
        return $defs;
    }

    public function saveProfile(?string $token, array $member, array $changes): array
    {
        $member['editable'] = $changes + ($member['editable'] ?? []);
        // Keep the read-only panels in step with the demo edits.
        $bySection = [];
        foreach ($this->editableProfile(null, $member) as $f) {
            $v = $f['value'];
            $bySection[$f['section']][$f['label']] = match ($f['type']) {
                'select'   => $f['options'][$v] ?? '',
                'checkbox' => $v ? 'Yes' : 'No',
                default    => (string) $v,
            };
        }
        foreach ($member['profile'] as &$sec) {
            if (isset($bySection[$sec['title']])) {
                $sec['rows'] = array_filter($bySection[$sec['title']] + $sec['rows'], fn ($v) => $v !== '');
            }
        }
        $car = $bySection['My NSX'] ?? [];
        if ($car) {
            $member['cars'][0] = ['year' => $car['NSX Year'], 'model' => $car['NSX Model'], 'color' => $car['NSX Color']]
                + ($member['cars'][0] ?? ['image' => 'cars/first-generation-popup-red.png']);
        }
        return $member;
    }

    public function groupMembers(string $name, ?string $token): array
    {
        $people = [['Sam', 'Example'], ['Jordan', 'Sample'], ['TAYLOR', 'DEMO'], ['Casey', 'Placeholder']];
        return array_map(fn ($p, $i) => [
            'contact_id' => 900 + $i, 'first_name' => $p[0], 'last_name' => $p[1],
            'email' => strtolower($p[0]) . '@example.com', 'status' => 'Active',
        ], $people, array_keys($people));
    }

    /** Demo: emails ending @unknown.example aren't in WA; group additions are kept in the session. */
    public function addToGroup(string $name, string $email, ?string $token): array
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('Contact needs to be their Wild Apricot email address.', 422);
        }
        if (str_ends_with($email, '@unknown.example')) {
            throw new \RuntimeException("No Wild Apricot contact has the email {$email}.", 404);
        }
        $id = 1000 + (crc32($email) % 9000);
        $already = !empty($_SESSION['mock_groups'][$name][$id]);
        $_SESSION['mock_groups'][$name][$id] = true;
        return ['status' => $already ? 'already' : 'added', 'contact_id' => $id, 'name' => $email];
    }

    public function removeFromGroup(string $name, string $email, ?string $token): array
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('Contact needs to be their Wild Apricot email address.', 422);
        }
        if (str_ends_with($email, '@unknown.example')) {
            throw new \RuntimeException("No Wild Apricot contact has the email {$email}.", 404);
        }
        $id = 1000 + (crc32($email) % 9000);
        $was = !empty($_SESSION['mock_groups'][$name][$id]);
        unset($_SESSION['mock_groups'][$name][$id]);
        return ['status' => $was ? 'removed' : 'not-in-group', 'contact_id' => $id, 'name' => $email];
    }

    public function memberRoleField(?string $token): array
    {
        return ['name' => 'Club Role', 'code' => 'ClubRole',
                'choices' => ['Elected Officers', 'Regional Representatives', 'Appointed Positions', 'None']];
    }

    /** Demo: every valid email "exists" in WA; roles are kept in the session. */
    public function memberRoles(array $emails, ?string $token): array
    {
        $out = [];
        foreach ($emails as $e) {
            $e = strtolower(trim((string) $e));
            if (filter_var($e, FILTER_VALIDATE_EMAIL) && !str_ends_with($e, '@unknown.example')) {
                $id = 1000 + (crc32($e) % 9000);
                $out[$e] = ['contact_id' => $id, 'name' => $e, 'role' => $_SESSION['mock_roles'][$id] ?? null];
            }
        }
        return $out;
    }

    public function setMemberRole(int $contactId, string $role, ?string $token): void
    {
        $_SESSION['mock_roles'][$contactId] = $role;
    }

    public function authenticate(string $email, string $password): ?array
    {
        if ($password !== self::DEMO_PASSWORD || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        $member = $this->load('member');
        $member['email'] = $email;
        // Demo: an email starting "rep" signs in as a regional rep (not an admin).
        if (str_starts_with(strtolower($email), 'rep')) {
            $member['is_admin'] = false;
            $member['club_role'] = 'Regional Representatives';
        }
        return $member;
    }

    public function find(int|string $id): ?array
    {
        $member = $this->load('member');
        return (string) $member['id'] === (string) $id ? $member : null;
    }

    private function load(string $name): array
    {
        return json_decode((string) file_get_contents("{$this->dir}/{$name}.json"), true, 512, JSON_THROW_ON_ERROR);
    }
}
