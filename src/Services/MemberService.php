<?php
declare(strict_types=1);

namespace NSXCA\Services;

/**
 * Members, membership levels and sign-in all stay in Wild Apricot.
 *
 * Normalised member shape:
 *   id, first_name, last_name, email, level, status (Active|Lapsed|PendingNew|
 *   PendingRenewal|PendingUpgrade|Suspended), membership_enabled (bool),
 *   member_since, renewal_due, region, cars[] (year, model, color, image),
 *   registrations[] (event slug + status)
 *
 * Login comes in two flavours:
 *   - hosted (Wild Apricot): loginUrl() -> WA login page -> completeLogin(code)
 *   - password form (mock/demo only): authenticate()
 */
interface MemberService
{
    /** @return array<int, array> id, name, price, period, auto_renew, international, description */
    public function levels(): array;

    /** Hosted login URL, or null when this service uses the local password form. */
    public function loginUrl(string $state, string $redirectUri): ?string;

    /**
     * Finish a hosted login. Returns ['member' => array, 'token' => string,
     * 'refresh' => ?string], throws on failure.
     */
    public function completeLogin(string $code, string $redirectUri): array;

    /** Renew an expired login token. Returns ['token' => ..., 'refresh' => ...] or null. */
    public function refreshToken(string $refreshToken): ?array;

    /**
     * Fields the member may edit, with current values (see ProfileForm for the
     * shape). Respects the field access settings in Wild Apricot.
     */
    public function editableProfile(?string $token, array $member): array;

    /**
     * Save validated changes (keyed by field key) to the member's own record.
     * Returns the updated member. Throws RuntimeException with a member-facing
     * message on failure.
     */
    public function saveProfile(?string $token, array $member, array $changes): array;

    /** Password form login (demo only). Null on bad credentials. */
    public function authenticate(string $email, string $password): ?array;

    /** Where to send the browser to end the upstream session, or null for local-only logout. */
    public function logoutUrl(?string $token, string $email, string $returnUrl): ?string;

    public function find(int|string $id): ?array;

    /**
     * Members of a Wild Apricot group by name (e.g. "Board Members"): list of
     * [contact_id, first_name, last_name, email, status]. Throws if not found.
     */
    public function groupMembers(string $name, ?string $token): array;

    /**
     * Add the contact with this email to the Wild Apricot group named $name, keeping
     * their other groups. Returns [status ('added'|'already'), contact_id, name].
     * Throws RuntimeException (code 404) when there is no such contact or group.
     */
    public function addToGroup(string $name, string $email, ?string $token): array;

    /**
     * Take the contact with this email out of the Wild Apricot group named $name,
     * keeping their other groups. Status 'removed' or 'not-in-group'; throws as addToGroup.
     */
    public function removeFromGroup(string $name, string $email, ?string $token): array;

    /**
     * The "Club Role" custom field (config wildapricot.member_role_field, default label
     * "Club Role"): [name, code, choices (labels; [] = free text)].
     */
    public function memberRoleField(?string $token): array;

    /**
     * Look contacts up by email: [lowercase email => [contact_id, name, role]],
     * role = current Club Role label or null. Emails not found are absent.
     */
    public function memberRoles(array $emails, ?string $token): array;

    /** Set a contact's Club Role (a choice label such as "Elected Officers" or "None"). */
    public function setMemberRole(int $contactId, string $role, ?string $token): void;
}
