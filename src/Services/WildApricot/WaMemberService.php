<?php
declare(strict_types=1);

namespace NSXCA\Services\WildApricot;

use NSXCA\Services\MemberService;
use RuntimeException;

final class WaMemberService implements MemberService
{
    /**
     * @param ?MemberService $levelsFallback used for levels() while the site has
     *        no WA API key (login works with client id/secret alone).
     */
    /**
     * @param array $layout data/content/profile_fields.json: which WA fields to
     *        show/edit and where (sections, car, region...).
     */
    public function __construct(
        private ApiClient $api,
        private array $config,
        private ?MemberService $levelsFallback = null,
        private array $layout = [],
    ) {
    }

    public function levels(): array
    {
        if ($this->levelsFallback) {
            return $this->levelsFallback->levels();
        }
        $levels = $this->api->get('membershiplevels', [], 3600);
        return array_map(fn ($l) => [
            'id'            => $l['Id'],
            'name'          => $l['Name'],
            'price'         => (float) $l['MembershipFee'],
            'period'        => '1 year',
            'auto_renew'    => str_contains(strtolower($l['Name']), 'auto-renew'),
            'international' => str_contains(strtolower($l['Name']), 'international'),
            'description'   => trim(strip_tags($l['Description'] ?? '')),
        ], $levels);
    }

    public function loginUrl(string $state, string $redirectUri): ?string
    {
        return $this->api->authorizeUrl($state, $redirectUri);
    }

    public function completeLogin(string $code, string $redirectUri): array
    {
        $res = $this->api->codeToken($code, $redirectUri);
        $token = $res['access_token'] ?? throw new RuntimeException('Wild Apricot did not return an access token.');

        $record = $this->record($token);
        error_log('[login] contact record layout: ' . self::layout($record));
        return ['member' => $this->map($record), 'token' => $token, 'refresh' => $res['refresh_token'] ?? null];
    }

    public function refreshToken(string $refreshToken): ?array
    {
        try {
            $res = $this->api->refreshToken($refreshToken);
        } catch (RuntimeException $ex) {
            error_log('[login] token refresh failed: ' . substr($ex->getMessage(), 0, 120));
            return null;
        }
        return isset($res['access_token'])
            ? ['token' => $res['access_token'], 'refresh' => $res['refresh_token'] ?? $refreshToken]
            : null;
    }

    /* ---------------- Profile editing ---------------- */

    /** Never editable from this site, whatever WA's field settings say. */
    private const NEVER_EDIT = '/email|password|membersince|renewal|membershiplevel|membershipstatus|^status$|balance|total|lastlogin|memberid|^id$|creat|updated|archived|admin|notes|donor|attendee|suspend|subscription|bundle|termsofuse/';

    /** Field types the form can't handle (files, pictures, calculated fields...). */
    private const SKIP_TYPES = '/picture|image|document|upload|file|memberlevel|level|calc|extra|rules|terms|divider|section|signature/';

    /** Used only if WA's field definitions carry no member-access info. */
    private const FALLBACK_EDIT = '/phone|mobile|cell|address|street|city|state|province|zip|postal|country|organi[sz]ation|company/';

    private ?array $fieldDefs = null;

    public function editableProfile(?string $token, array $member): array
    {
        if (!$token) {
            throw new RuntimeException('Your login has expired. Please log out and back in.', 401);
        }
        $record = $this->record($token);
        if ((int) ($record['Id'] ?? 0) !== (int) $member['id']) {
            throw new RuntimeException('Signed-in member does not match this session.', 403);
        }
        $values = [];
        foreach ($record['FieldValues'] ?? [] as $fv) {
            $values['n:' . self::norm((string) ($fv['FieldName'] ?? ''))] = $fv['Value'] ?? null;
            if (!empty($fv['SystemCode'])) {
                $values['c:' . $fv['SystemCode']] = $fv['Value'] ?? null;
            }
        }

        $fields = [];
        $usedFallback = false;
        foreach ($this->fieldDefinitions($token) as $d) {
            $label = (string) ($d['FieldName'] ?? '');
            $code = (string) ($d['SystemCode'] ?? '');
            $type = strtolower((string) ($d['Type'] ?? $d['FieldType'] ?? 'string'));
            if ($label === '' || preg_match(self::SKIP_TYPES, $type)
                || preg_match(self::NEVER_EDIT, self::norm($label)) || preg_match(self::NEVER_EDIT, self::norm($code))) {
                continue;
            }
            // Must be in an editable section of the site's layout...
            $place = $this->editPlace($label, $code);
            if ($place === null) {
                continue;
            }
            // ...and editable by members in Wild Apricot (if WA says).
            $access = self::memberAccess($d);
            if ($access === null) {
                $usedFallback = true;
                if (empty($this->layout['sections']) && !preg_match(self::FALLBACK_EDIT, self::norm($label . ' ' . $code))) {
                    continue;
                }
            } elseif ($access !== 'edit') {
                continue;
            }

            $kind = match (true) {
                str_contains($type, 'multiple'), str_contains($type, 'checkboxes') => 'multi',
                str_contains($type, 'choice'), str_contains($type, 'select'),
                str_contains($type, 'dropdown'), str_contains($type, 'radio') => 'select',
                str_contains($type, 'date') => 'date',
                str_contains($type, 'bool') => 'checkbox',
                str_contains($type, 'number'), str_contains($type, 'decimal'), str_contains($type, 'int') => 'number',
                $type === 'text', str_contains($type, 'multiline'), str_contains($type, 'area') => 'textarea',
                default => 'text',
            };
            $options = [];
            foreach ($d['AllowedValues'] ?? [] as $o) {
                if (isset($o['Id'])) {
                    $options[(string) $o['Id']] = (string) ($o['Label'] ?? $o['Value'] ?? $o['Id']);
                }
            }
            if (in_array($kind, ['select', 'multi'], true) && !$options) {
                continue;
            }

            $raw = $code !== '' && array_key_exists('c:' . $code, $values)
                ? $values['c:' . $code]
                : ($values['n:' . self::norm($label)] ?? null);

            $fields[] = [
                'key'     => isset($d['Id']) ? 'f' . preg_replace('/\D/', '', (string) $d['Id']) : 'c' . preg_replace('/\W/', '', $code ?: $label),
                'label'   => $label,
                'code'    => $code,
                'type'    => $kind,
                'options' => $options,
                'value'   => self::formValue($kind, $raw),
                'help'    => trim(strip_tags((string) ($d['Description'] ?? ''))),
                'section' => $place[0],
                'order'   => $place[1],
            ];
        }
        usort($fields, fn ($a, $b) => $a['order'] <=> $b['order']);
        if ($usedFallback) {
            error_log('[profile-edit] WA field definitions have no member-access info; relying on the site layout');
        }
        return $fields;
    }

    public function saveProfile(?string $token, array $member, array $changes): array
    {
        if (!$changes) {
            return $member;
        }
        $fields = [];
        foreach ($this->editableProfile($token, $member) as $f) {   // re-checks identity + editability
            $fields[$f['key']] = $f;
        }
        $fieldValues = [];
        foreach ($changes as $key => $value) {
            $f = $fields[$key] ?? null;
            if (!$f) {
                continue;   // not editable (or no longer): ignore silently
            }
            $fv = ['FieldName' => $f['label'], 'Value' => self::waValue($f['type'], $value)];
            if ($f['code'] !== '') {
                $fv['SystemCode'] = $f['code'];
            }
            $fieldValues[] = $fv;
        }
        if (!$fieldValues) {
            return $member;
        }

        $id = (int) $member['id'];
        try {
            $this->api->call('PUT', 'accounts/' . $this->api->accountId() . '/contacts/' . $id, (string) $token,
                ['Id' => $id, 'FieldValues' => $fieldValues]);
        } catch (RuntimeException $ex) {
            error_log('[profile-edit] save failed for contact ' . $id . ': ' . $ex->getMessage());
            throw match ($ex->getCode()) {
                401 => $ex,   // expired: caller refreshes the token and retries
                403 => new RuntimeException('Wild Apricot didn’t allow the site to save this change. You can still update your profile on nsxca.org.', 403),
                400 => new RuntimeException('Wild Apricot rejected one of the values. Check the format (for example dates and phone numbers) and try again.', 400),
                default => new RuntimeException('Wild Apricot couldn’t save your changes right now. Please try again shortly.', 502),
            };
        }
        error_log('[profile-edit] contact ' . $id . ' updated ' . count($fieldValues) . ' field(s): '
            . implode(', ', array_column($fieldValues, 'FieldName')));
        return $this->map($this->record((string) $token));
    }

    /**
     * [section title, sort order] if the field is in an editable section of
     * the layout, else null. Without a layout, everything is a candidate.
     */
    private function editPlace(string $label, string $code): ?array
    {
        if (empty($this->layout['sections'])) {
            return ['Profile', 0];
        }
        $i = 0;
        foreach ($this->layout['sections'] as $sec) {
            foreach ($sec['fields'] as $ref) {
                $i++;
                if (!empty($sec['edit']) && (($code !== '' && self::norm($ref) === self::norm($code)) || self::norm($ref) === self::norm($label))) {
                    return [$sec['title'], $i];
                }
            }
        }
        return null;
    }

    /** Contact field definitions (labels, types, options, access). Not personal data, so cacheable. */
    private function fieldDefinitions(string $token): array
    {
        if ($this->fieldDefs !== null) {
            return $this->fieldDefs;
        }
        $path = 'contactfields';
        try {
            $defs = $this->api->call('GET', 'accounts/' . $this->api->accountId() . '/' . $path, $token);
        } catch (RuntimeException $ex) {
            if (!$this->api->hasApiKey()) {
                throw new RuntimeException('Could not load the profile fields from Wild Apricot.', $ex->getCode());
            }
            $defs = $this->api->get($path, [], 3600);
        }
        $defs = array_is_list($defs) ? $defs : ($defs['Fields'] ?? $defs['ContactFields'] ?? []);
        if ($defs) {
            error_log('[profile-edit] ' . count($defs) . ' field definitions; keys: ' . implode(',', array_keys($defs[0]))
                . '; access sample: ' . json_encode(array_intersect_key($defs[0], array_flip(['MemberAccess', 'Access', 'AccessLevel', 'MemberAccessLevel']))));
        }
        return $this->fieldDefs = $defs;
    }

    /** 'edit' | 'view' | 'none', or null if WA didn't say. */
    private static function memberAccess(array $d): ?string
    {
        foreach ([$d['MemberAccess']['Access'] ?? null, $d['MemberAccess'] ?? null, $d['MemberAccessLevel'] ?? null] as $v) {
            if (!is_string($v) || $v === '') {
                continue;
            }
            $v = strtolower($v);
            return match (true) {
                str_contains($v, 'edit'), str_contains($v, 'write') => 'edit',
                str_contains($v, 'view'), str_contains($v, 'read') => 'view',
                default => 'none',
            };
        }
        return null;
    }

    /** WA value -> form value. */
    private static function formValue(string $kind, mixed $raw): mixed
    {
        return match ($kind) {
            'checkbox' => (bool) $raw,
            'select'   => is_array($raw) && isset($raw['Id']) ? (string) $raw['Id'] : '',
            'multi'    => is_array($raw) ? array_values(array_map(fn ($o) => (string) ($o['Id'] ?? ''), array_filter($raw, 'is_array'))) : [],
            'date'     => self::isoDate($raw),
            default    => is_scalar($raw) ? trim((string) $raw) : '',
        };
    }

    /** Form value -> WA value. */
    private static function waValue(string $kind, mixed $v): mixed
    {
        return match ($kind) {
            'checkbox' => (bool) $v,
            'select'   => $v === '' ? null : ['Id' => (int) $v],
            'multi'    => array_map(fn ($id) => ['Id' => (int) $id], (array) $v),
            'date'     => $v === '' ? null : $v,
            'number'   => $v === '' ? null : $v + 0,
            default    => (string) $v,
        };
    }

    private static function isoDate(mixed $raw): string
    {
        if (!is_string($raw) || $raw === '') {
            return '';
        }
        try {
            return (new \DateTimeImmutable($raw))->format('Y-m-d');
        } catch (\Exception) {
            return '';
        }
    }

    /**
     * The signed-in member's fullest available record.
     *
     * contacts/me (member token) proves who they are but only returns basics,
     * no FieldValues. The full record (member since, renewal, custom fields)
     * comes from contacts/{id}: first try with the member's own token, then
     * with the site's server API key. Falls back to the basics.
     */
    public function record(string $token): array
    {
        $me = $this->me($token);
        if (empty($me['Id'])) {
            throw new RuntimeException('Wild Apricot did not return the signed-in contact.');
        }
        $path = 'contacts/' . (int) $me['Id'];

        try {
            $full = $this->api->call('GET', 'accounts/' . $this->api->accountId() . '/' . $path, $token);
            if (!empty($full['FieldValues']) && (int) ($full['Id'] ?? 0) === (int) $me['Id']) {
                error_log('[profile] full record via member token');
                return $full;
            }
        } catch (RuntimeException $ex) {
            error_log('[profile] member token cannot read ' . $path . ' (' . substr($ex->getMessage(), 0, 80) . ')');
        }

        if ($this->api->hasApiKey()) {
            try {
                $full = $this->api->get($path, [], 0);   // never cache personal data on disk
                if ((int) ($full['Id'] ?? 0) === (int) $me['Id']) {
                    error_log('[profile] full record via server API key');
                    return $full;
                }
            } catch (RuntimeException $ex) {
                error_log('[profile] API key read failed: ' . substr($ex->getMessage(), 0, 120));
            }
        } else {
            error_log('[profile] no api_key configured: showing basic record only');
        }
        return $me;
    }

    /** Map a raw WA contact record (e.g. a fresh me() result) to the member shape. */
    public function fromRecord(array $c): array
    {
        return $this->map($c);
    }

    /** Key names and field names/codes only, never values: safe for logs and sharing. */
    public static function layout(array $c): string
    {
        $top = array_map(fn ($k, $v) => $k . ':' . get_debug_type($v), array_keys($c), $c);
        $fv = $c['FieldValues'] ?? null;
        $fields = is_array($fv)
            ? count($fv) . ' FieldValues [' . implode('; ', array_map(fn ($f) => ($f['FieldName'] ?? '?') . '=' . ($f['SystemCode'] ?? '?'), $fv)) . ']'
            : 'no FieldValues';
        return 'top-level {' . implode(', ', $top) . '}; ' . $fields;
    }

    /** The signed-in member's own full WA record, custom fields included. */
    public function me(string $token): array
    {
        return $this->api->call('GET', 'accounts/' . $this->api->accountId() . '/contacts/me?includeDetails=true', $token);
    }

    public function authenticate(string $email, string $password): ?array
    {
        return null; // live members sign in on the Wild Apricot login page
    }

    public function logoutUrl(?string $token, string $email, string $returnUrl): ?string
    {
        return $token ? $this->api->logoutUrl($token, $email, $returnUrl) : null;
    }

    public function find(int|string $id): ?array
    {
        $c = $this->api->get('contacts/' . (int) $id, [], 60);
        return $c ? $this->map($c) : null;
    }

    private function map(array $c): array
    {
        $fields = $this->fields($c);
        // Look a field up by system code or display name, ignoring case/spaces:
        // "MemberSince", "Member since" and "member_since" all match.
        $raw = function (string ...$refs) use ($fields, $c) {
            foreach ($refs as $ref) {
                $want = self::norm($ref);
                foreach ($fields as [$name, $code, $value]) {
                    if (($code !== '' && self::norm($code) === $want) || self::norm($name) === $want) {
                        if ($this->display($value, false) !== '') {
                            return $value;
                        }
                    }
                }
                if (isset($c[$ref]) && is_scalar($c[$ref]) && $c[$ref] !== '') {
                    return $c[$ref];   // some values are also top-level (e.g. MemberRenewalType)
                }
            }
            return null;
        };
        $field = function (string ...$refs) use ($raw) {
            $v = $raw(...$refs);
            return $v === null ? null : ($this->display($v, false) ?: null);
        };
        $L = $this->layout;
        $level = $c['MembershipLevel'] ?? null;

        return [
            'id'                 => $c['Id'],
            'first_name'         => $c['FirstName'] ?? '',
            'last_name'          => $c['LastName'] ?? '',
            'email'              => $c['Email'] ?? '',
            'level'              => is_array($level) ? ($level['Name'] ?? 'Member') : ($field('Membership level') ?? 'Non-member'),
            'status'             => $c['Status'] ?? $field('Membership status', 'Status') ?? 'Unknown',
            'membership_enabled' => (bool) ($c['MembershipEnabled'] ?? $field('Membership enabled') ?? is_array($level)),
            'is_admin'           => self::isAdmin($c, $raw('AdminRole')),
            // Club Role (custom field): unlocks tools, e.g. regional reps edit their region.
            'club_role'          => $field((string) ($this->config['member_role_field'] ?? 'Club Role')),
            'member_since'       => $field(...(array) ($L['member_since'] ?? ['MemberSince', 'Member since'])),
            'renewal_due'        => $field('RenewalDue', 'Renewal due'),
            'renewal_type'       => self::humanize($field($L['renewal_type'] ?? 'MemberRenewalType')),
            'member_number'      => $field($L['member_number'] ?? 'Member Number'),
            'region'             => $field($L['region'] ?? 'Region'),
            'cars'               => $this->cars($field),
            'car_notes'          => isset($L['car']['notes']) ? $field($L['car']['notes']) : null,
            'registrations'      => [],                      // GET eventregistrations?contactId=
            'profile'            => $this->sections($fields),
            'profile_url'        => rtrim($this->config['portal_url'], '/') . '/Sys/Profile',
        ];
    }

    /**
     * Full WA account administrator? Admin tools on this site are only for
     * them. Other WA admin roles (event manager etc) don't count, for now.
     */
    private static function isAdmin(array $c, mixed $adminRole): bool
    {
        if (($c['IsAccountAdministrator'] ?? false) === true) {
            return true;
        }
        foreach (is_array($adminRole) ? $adminRole : [] as $r) {
            if (is_array($r) && preg_match('/account administrator|full access/i', (string) ($r['Label'] ?? ''))) {
                return true;
            }
        }
        return false;
    }

    /* ---------------- Groups ---------------- */

    /**
     * Members of the WA group named $name (e.g. "Board Members"):
     * list of [contact_id, first_name, last_name, email, status]. Reads with the
     * signed-in admin's own token, falling back to the server API key.
     */
    public function groupMembers(string $name, ?string $token): array
    {
        $get = function (string $path) use ($token): array {
            if ($token) {
                try {
                    return $this->api->call('GET', 'accounts/' . $this->api->accountId() . '/' . $path, $token);
                } catch (RuntimeException $ex) {
                    if ($ex->getCode() === 401 || !$this->api->hasApiKey()) {
                        throw $ex;
                    }
                }
            }
            return $this->api->get($path, [], 0);
        };
        $group = null;
        foreach ($get('membergroups') as $g) {
            if (self::norm((string) ($g['Name'] ?? '')) === self::norm($name)) {
                $group = $g;
                break;
            }
        }
        if (!$group) {
            throw new RuntimeException("No Wild Apricot group named “{$name}”.", 404);
        }
        $out = [];
        foreach ($get('membergroups/' . (int) $group['Id'])['ContactIds'] ?? [] as $id) {
            $c = $get('contacts/' . (int) $id);
            $out[] = [
                'contact_id' => (int) $id,
                'first_name' => (string) ($c['FirstName'] ?? ''),
                'last_name'  => (string) ($c['LastName'] ?? ''),
                'email'      => (string) ($c['Email'] ?? ''),
                'status'     => (string) ($c['Status'] ?? ''),
            ];
        }
        return $out;
    }

    /** Add the contact to the group (see changeGroup). Status 'added' or 'already'. */
    public function addToGroup(string $name, string $email, ?string $token): array
    {
        return $this->changeGroup($name, $email, $token, true);
    }

    /** Take the contact out of the group (see changeGroup). Status 'removed' or 'not-in-group'. */
    public function removeFromGroup(string $name, string $email, ?string $token): array
    {
        return $this->changeGroup($name, $email, $token, false);
    }

    /**
     * Add one contact to, or remove them from, a group through their own "Group
     * participation" field (system code Groups), so only that contact changes. WA
     * replaces the whole list on save, so their other groups are sent back with it;
     * then it's read back to make sure it took.
     */
    private function changeGroup(string $name, string $email, ?string $token, bool $add): array
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || str_contains($email, "'")) {
            throw new RuntimeException('Contact needs to be their Wild Apricot email address.', 422);
        }
        $group = null;
        foreach ($this->adminCall('GET', 'membergroups', $token) as $g) {
            if (self::norm((string) ($g['Name'] ?? '')) === self::norm($name)) {
                $group = $g;
                break;
            }
        }
        if (!$group) {
            throw new RuntimeException("No Wild Apricot group named “{$name}”.", 404);
        }
        $groupId = (int) $group['Id'];

        $found = $this->adminCall('GET', 'contacts?' . http_build_query(['$async' => 'false', '$filter' => "Email eq '{$email}'"]), $token)['Contacts'] ?? [];
        $found = array_values(array_filter($found, fn ($c) => strtolower((string) ($c['Email'] ?? '')) === $email));
        if (!$found) {
            throw new RuntimeException("No Wild Apricot contact has the email {$email}.", 404);
        }
        $contactId = (int) $found[0]['Id'];
        $who = trim(($found[0]['FirstName'] ?? '') . ' ' . ($found[0]['LastName'] ?? ''));
        $result = fn (string $status) => ['status' => $status, 'contact_id' => $contactId, 'name' => $who];

        // [field name, group ids] from the contact's Groups field; null if WA didn't send it.
        $groupsOf = function () use ($contactId, $token): ?array {
            foreach ($this->adminCall('GET', 'contacts/' . $contactId, $token)['FieldValues'] ?? [] as $fv) {
                if (($fv['SystemCode'] ?? '') === 'Groups') {
                    $ids = array_map(fn ($g) => (int) (is_array($g) ? ($g['Id'] ?? 0) : $g), (array) ($fv['Value'] ?? []));
                    return [(string) ($fv['FieldName'] ?? 'Group participation'), array_values(array_filter($ids))];
                }
            }
            return null;
        };
        $current = $groupsOf();
        if ($current === null) {
            // Without their current groups, saving would drop them from every other group.
            throw new RuntimeException('Wild Apricot didn’t return the contact’s groups, so they weren’t changed.', 502);
        }
        [$fieldName, $ids] = $current;
        if (in_array($groupId, $ids, true) === $add) {
            return $result($add ? 'already' : 'not-in-group');
        }
        $ids = $add ? [...$ids, $groupId] : array_values(array_filter($ids, fn ($id) => $id !== $groupId));
        $this->adminCall('PUT', 'contacts/' . $contactId, $token, ['Id' => $contactId, 'FieldValues' => [
            ['FieldName' => $fieldName, 'SystemCode' => 'Groups', 'Value' => array_map(fn ($id) => ['Id' => $id], $ids)],
        ]]);
        $after = $groupsOf();
        if ($after === null || in_array($groupId, $after[1], true) !== $add) {
            throw new RuntimeException('Wild Apricot accepted the change but the group list didn’t change.', 502);
        }
        return $result($add ? 'added' : 'removed');
    }

    /* ---------------- Club Role (custom contact field; methods keep the old "member role" names) ---------------- */

    /** Admin read/write: the signed-in admin's token first, then the server API key. */
    private function adminCall(string $method, string $path, ?string $token, ?array $body = null): array
    {
        if ($token) {
            try {
                return $this->api->call($method, 'accounts/' . $this->api->accountId() . '/' . $path, $token, $body);
            } catch (RuntimeException $ex) {
                if ($ex->getCode() === 401 || !$this->api->hasApiKey()) {
                    throw $ex;
                }
                error_log("[admin] {$method} {$path} with the admin's token failed ({$ex->getCode()}); retrying with the API key");
            }
        } elseif (!$this->api->hasApiKey()) {
            throw new RuntimeException('Your login has expired. Please log out and back in.', 401);
        }
        return $this->api->appCall($method, $path, $body);
    }

    private ?array $roleField = null;

    public function memberRoleField(?string $token): array
    {
        if ($this->roleField !== null) {
            return $this->roleField;
        }
        // The club's own field, by label or system code. WA's built-in fields are
        // skipped: its bundle "Member role" (Individual / Bundle member...) is not ours.
        $code = (string) ($this->config['member_role_field'] ?? 'Club Role');
        $defs = $this->adminCall('GET', 'contactfields', $token);
        $defs = array_is_list($defs) ? $defs : ($defs['Fields'] ?? $defs['ContactFields'] ?? []);
        foreach ($defs as $d) {
            if (!empty($d['IsSystem']) || !empty($d['IsBuiltIn'])) {
                continue;
            }
            if (self::norm((string) ($d['SystemCode'] ?? '')) === self::norm($code) || self::norm((string) ($d['FieldName'] ?? '')) === self::norm($code)) {
                $options = [];
                foreach ($d['AllowedValues'] ?? [] as $o) {
                    if (isset($o['Id'])) {
                        $options[(int) $o['Id']] = (string) ($o['Label'] ?? $o['Value'] ?? $o['Id']);
                    }
                }
                error_log('[member-role] field "' . ($d['FieldName'] ?? '') . '" type ' . ($d['Type'] ?? '?') . ', choices: ' . ($options ? implode(' | ', $options) : 'free text'));
                return $this->roleField = ['name' => (string) ($d['FieldName'] ?? $code), 'code' => (string) ($d['SystemCode'] ?? $code), 'choices' => array_values($options), 'ids' => $options];
            }
        }
        throw new RuntimeException("Wild Apricot has no custom contact field labelled “{$code}”.", 404);
    }

    public function memberRoles(array $emails, ?string $token): array
    {
        $field = $this->memberRoleField($token);
        $emails = array_values(array_unique(array_filter(array_map(fn ($e) => strtolower(trim((string) $e)), $emails),
            fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL) && !str_contains($e, "'"))));
        if (!$emails) {
            return [];
        }
        $query = fn (string $filter) => $this->adminCall('GET', 'contacts?' . http_build_query(['$async' => 'false', '$filter' => $filter]), $token)['Contacts'] ?? [];
        // One list call for everyone (WA rate-limits contact searches); one per email if WA won't take the OR.
        try {
            $contacts = $query(implode(' or ', array_map(fn ($e) => "Email eq '{$e}'", $emails)));
        } catch (RuntimeException $ex) {
            if ($ex->getCode() === 401) {
                throw $ex;
            }
            error_log('[member-role] combined email search failed (' . $ex->getCode() . '); searching one at a time');
            $contacts = [];
            foreach ($emails as $e) {
                array_push($contacts, ...$query("Email eq '{$e}'"));
            }
        }
        $out = [];
        foreach ($contacts as $c) {
            $email = strtolower((string) ($c['Email'] ?? ''));
            if (!in_array($email, $emails, true) || isset($out[$email])) {
                continue;
            }
            $role = null;
            foreach ($c['FieldValues'] ?? [] as $fv) {
                if (($fv['SystemCode'] ?? '') === $field['code'] || self::norm((string) ($fv['FieldName'] ?? '')) === self::norm($field['name'])) {
                    $role = self::roleLabel($fv['Value'] ?? null);
                }
            }
            $out[$email] = [
                'contact_id' => (int) $c['Id'],
                'name'       => trim(($c['FirstName'] ?? '') . ' ' . ($c['LastName'] ?? '')),
                'role'       => $role,
            ];
        }
        return $out;
    }

    public function setMemberRole(int $contactId, string $role, ?string $token): void
    {
        $field = $this->memberRoleField($token);
        $value = $role;
        if ($field['ids']) {
            $id = null;
            foreach ($field['ids'] as $oid => $label) {
                if (self::norm($label) === self::norm($role)) {
                    $id = $oid;
                }
            }
            if ($id === null) {
                throw new RuntimeException("“{$role}” isn’t one of the {$field['name']} choices in Wild Apricot.", 422);
            }
            $value = ['Id' => $id, 'Label' => $field['ids'][$id]];
        }
        $this->adminCall('PUT', 'contacts/' . $contactId, $token, ['Id' => $contactId, 'FieldValues' => [
            ['FieldName' => $field['name'], 'SystemCode' => $field['code'], 'Value' => $value],
        ]]);
    }

    private static function roleLabel(mixed $v): ?string
    {
        if (is_array($v)) {
            $v = $v['Label'] ?? $v['Value'] ?? null;
        }
        $v = is_scalar($v) ? trim((string) $v) : '';
        return $v === '' ? null : $v;
    }

    /** The member's NSX from the profile's model/year/color fields (one car for now). */
    private function cars(callable $field): array
    {
        $map = $this->layout['car'] ?? [];
        if (!$map) {
            return [];
        }
        $model = isset($map['model']) ? $field($map['model']) : null;
        $year = isset($map['year']) ? $field($map['year']) : null;
        $color = isset($map['color']) ? $field($map['color']) : null;
        if (!$model && !$year && !$color) {
            return [];
        }
        return [[
            'year'     => $year,
            'model'    => $model ?: 'NSX',
            'color'    => $color,
            'interior' => isset($map['interior']) ? $field($map['interior']) : null,
            'image'    => self::carImage((int) preg_replace('/\D/', '', (string) $year), (string) $color),
        ]];
    }

    /** Pick the closest silhouette we have for the car's generation and color. */
    private static function carImage(int $year, string $color): string
    {
        $c = strtolower($color);
        if ($year >= 2016) {
            return 'cars/second-generation-new-' . (str_contains($c, 'blue') ? 'blue' : 'red') . '.png';
        }
        if ($year >= 2002 && $year <= 2005) {
            return 'cars/first-generation-nonpopup-silver.png';
        }
        foreach (['black', 'yellow', 'red'] as $k) {
            if (str_contains($c, $k)) {
                return "cars/first-generation-popup-{$k}.png";
            }
        }
        return str_contains($c, 'silver') || str_contains($c, 'grey') || str_contains($c, 'gray')
            ? 'cars/first-generation-nonpopup-silver.png'
            : 'cars/first-generation-popup-red.png';
    }

    /**
     * Profile panel: the layout's visible sections, each [title, rows[label => value]],
     * empty values and empty sections dropped. Without a layout, every
     * member-facing field in one section (the old behaviour).
     */
    private function sections(array $fields): array
    {
        if (empty($this->layout['sections'])) {
            return [['title' => 'Profile', 'rows' => $this->profile($fields)]];
        }
        $out = [];
        foreach ($this->layout['sections'] as $sec) {
            if (empty($sec['show'])) {
                continue;
            }
            $rows = [];
            foreach ($sec['fields'] as $ref) {
                foreach ($fields as [$name, $code, $value]) {
                    if (($code !== '' && self::norm($code) === self::norm($ref)) || self::norm($name) === self::norm($ref)) {
                        $v = $this->display($value);
                        if ($v !== '') {
                            $rows[$name] = $v;
                        }
                        break;
                    }
                }
            }
            if ($rows) {
                $out[] = ['title' => $sec['title'], 'rows' => $rows];
            }
        }
        return $out;
    }

    /** "RecurringPayments" -> "Recurring payments". */
    private static function humanize(?string $v): ?string
    {
        if ($v === null || str_contains($v, ' ')) {
            return $v;
        }
        return ucfirst(strtolower(trim((string) preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', $v))));
    }

    /**
     * Normalise the record into [name, systemCode, value] rows. WA normally
     * puts profile data in FieldValues; if not, fall back to top-level keys.
     */
    private function fields(array $c): array
    {
        $rows = [];
        if (!empty($c['FieldValues']) && is_array($c['FieldValues'])) {
            foreach ($c['FieldValues'] as $f) {
                if (is_array($f) && isset($f['FieldName'])) {
                    $rows[] = [(string) $f['FieldName'], (string) ($f['SystemCode'] ?? ''), $f['Value'] ?? null];
                }
            }
        }
        if (!$rows) {
            $skip = ['Id', 'Url', 'FieldValues', 'FirstName', 'LastName', 'Email', 'DisplayName'];
            foreach ($c as $k => $v) {
                if (!in_array($k, $skip, true)) {
                    $rows[] = [trim((string) preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', (string) $k)), (string) $k, $v];
                }
            }
        }
        return $rows;
    }

    private static function norm(string $s): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower($s));
    }

    /** Every non-empty, member-facing field as [label => display value], in WA's order. */
    private function profile(array $fields): array
    {
        $out = [];
        foreach ($fields as [$name, $code, $value]) {
            if (in_array($code, self::HIDDEN_FIELDS, true)) {
                continue;
            }
            $v = $this->display($value);
            if ($v !== '') {
                $out[$name] = $v;
            }
        }
        return $out;
    }

    /** Internal/admin bookkeeping fields that don't belong on a member's page. */
    private const HIDDEN_FIELDS = [
        'AdminRole', 'Notes', 'IsArchived', 'LastUpdated', 'LastUpdatedBy', 'CreationDate',
        'SubscriptionSource', 'Password', 'IsAccountAdministrator', 'TermsOfUseAccepted',
        'ProfileLastUpdated', 'MembershipEnabled', 'PasswordExpiration', 'AdministrativeRoleTypes', 'Url',
    ];

    private function display(mixed $v, bool $formatDates = true): string
    {
        if ($v === null || $v === '' || $v === []) {
            return '';
        }
        if (is_bool($v)) {
            return $v ? 'Yes' : 'No';
        }
        if (is_array($v)) {
            if (isset($v['Label'])) {                     // single choice
                return (string) $v['Label'];
            }
            if (isset($v['Name'])) {                      // e.g. membership level object
                return (string) $v['Name'];
            }
            if (array_is_list($v)) {                      // multiple choice
                return implode(', ', array_filter(array_map(fn ($x) => $this->display($x, $formatDates), $v)));
            }
            return '';
        }
        $s = trim((string) $v);
        // ISO dates/times from WA -> "Jun 2, 2014"
        if ($formatDates && preg_match('/^\d{4}-\d{2}-\d{2}(T[\d:.]+([+-]\d{2}:?\d{2}|Z)?)?$/', $s)) {
            try {
                return (new \DateTimeImmutable($s))->format('M j, Y');
            } catch (\Exception) {
            }
        }
        return $s;
    }
}
