<?php
declare(strict_types=1);

use NSXCA\Services\ServiceFactory;

function config(string $key, mixed $default = null): mixed
{
    $value = $GLOBALS['config'];
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

/** HTML-escape. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** URL path prefix the site lives under, e.g. "/nsxca" (or "" at a domain root). */
function base_path(): string
{
    static $p = null;
    return $p ??= rtrim((string) parse_url((string) config('base_url'), PHP_URL_PATH), '/');
}

/** Site-relative link, e.g. url('/events') -> "/nsxca/events". */
function url(string $path = '/'): string
{
    return base_path() . '/' . ltrim($path, '/');
}

/** Asset URL with a cache-busting mtime query. */
function asset(string $path): string
{
    $file = ROOT . '/public/assets/' . ltrim($path, '/');
    $v = is_file($file) ? '?v=' . filemtime($file) : '';
    return url('assets/' . ltrim($path, '/')) . $v;
}

/** Request path with the base path removed, e.g. "/nsxca/events" -> "/events". */
function current_path(): string
{
    $path = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
    $base = base_path();
    if ($base !== '' && (strcasecmp($path, $base) === 0 || stripos($path, $base . '/') === 0)) {
        $path = substr($path, strlen($base));
    }
    return rtrim($path, '/') ?: '/';
}

/** True when the current path is $path or below it. */
function is_active(string $path): bool
{
    $cur = current_path();
    return $path === '/' ? $cur === '/' : ($cur === $path || str_starts_with($cur, $path . '/'));
}

function services(): ServiceFactory
{
    static $factory = null;
    return $factory ??= new ServiceFactory($GLOBALS['config']);
}

/** Render a page template inside the main layout. */
function render(string $template, array $data = [], int $status = 200): void
{
    http_response_code($status);
    $content = partial('pages/' . $template, $data);
    echo partial('layout', $data + ['content' => $content]);
}

function partial(string $template, array $data = []): string
{
    extract($data, EXTR_SKIP);
    ob_start();
    require ROOT . '/templates/' . $template . '.php';
    return (string) ob_get_clean();
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    if (!hash_equals(csrf_token(), (string) ($_POST['_csrf'] ?? ''))) {
        http_response_code(419);
        exit('Session expired. Please go back and try again.');
    }
}

function flash(?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['flash'] = $message;
        return null;
    }
    $m = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $m;
}

function current_member(): ?array
{
    return $_SESSION['member'] ?? null;
}

/** "Oct 1 – 5, 2026" style ranges. */
function date_range(string $start, ?string $end = null): string
{
    $s = new DateTimeImmutable($start);
    if (!$end || substr($end, 0, 10) === substr($start, 0, 10)) {
        return $s->format('D, M j, Y');
    }
    $e = new DateTimeImmutable($end);
    if ($s->format('Y-m') === $e->format('Y-m')) {
        return $s->format('M j') . ' – ' . $e->format('j, Y');
    }
    if ($s->format('Y') === $e->format('Y')) {
        return $s->format('M j') . ' – ' . $e->format('M j, Y');
    }
    return $s->format('M j, Y') . ' – ' . $e->format('M j, Y');
}

function money(float $amount): string
{
    return '$' . number_format($amount, $amount == floor($amount) ? 0 : 2);
}

function icon(string $name, string $class = 'icon'): string
{
    $paths = [
        'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'pin'      => '<path d="M12 22s-8-6.5-8-13a8 8 0 1 1 16 0c0 6.5-8 13-8 13z"/><circle cx="12" cy="9" r="3"/>',
        'arrow'    => '<path d="M5 12h14M13 5l7 7-7 7"/>',
        'chevron'  => '<path d="M6 9l6 6 6-6"/>',
        'check'    => '<path d="M20 6 9 17l-5-5"/>',
        'user'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'menu'     => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'close'    => '<path d="M6 6l12 12M18 6 6 18"/>',
        'book'     => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20V3H6.5A2.5 2.5 0 0 0 4 5.5z"/><path d="M4 19.5A2.5 2.5 0 0 0 6.5 22H20v-5"/>',
        'tag'      => '<path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.5"/>',
        'flag'     => '<path d="M4 22V4M4 4h13l-2 4 2 4H4"/>',
        'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/><path d="M12 15V3"/>',
        'chart'    => '<path d="M3 3v18h18"/><path d="M7 15v3M12 10v8M17 6v12"/>',
        'users'    => '<circle cx="9" cy="8" r="4"/><path d="M1 21a8 8 0 0 1 16 0"/><path d="M17 4a4 4 0 0 1 0 8M23 21a8 8 0 0 0-5-7.4"/>',
        'heart'    => '<path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21.2l8.8-8.8a5.5 5.5 0 0 0 0-7.8z"/>',
        'mail'     => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 6-10 7L2 6"/>',
        'image'    => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/>',
        'upload'   => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m17 8-5-5-5 5"/><path d="M12 3v12"/>',
        'logout'   => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
        'lock'     => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'globe'    => '<circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15 15 0 0 1 0 20M12 2a15 15 0 0 0 0 20"/>',
        'play'     => '<path d="M6 4l14 8-14 8z"/>',
        'car'      => '<path d="M3 16v-3l2.5-5h13L21 13v3"/><path d="M3 16h18v2H3z"/><circle cx="7" cy="16" r="2"/><circle cx="17" cy="16" r="2"/>',
    ];
    $p = $paths[$name] ?? '';
    return '<svg class="' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}

/** Absolute URL (for OAuth redirect/return addresses). Prefers base_url over the Host header. */
function absolute_url(string $path = '/'): string
{
    $base = rtrim((string) config('base_url'), '/');
    if ($base === '') {   // local dev
        $https = ($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off';
        $base = ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? '127.0.0.1');
    }
    return $base . '/' . ltrim($path, '/');
}

/** Only allow same-site relative paths as post-login destinations. */
function safe_next(mixed $next, string $default = '/account'): string
{
    $next = is_string($next) ? $next : '';
    return (str_starts_with($next, '/') && !str_starts_with($next, '//') && !str_contains($next, '\\')) ? $next : $default;
}

/** Redirect to an external (already absolute) URL. */
function redirect_away(string $absoluteUrl): never
{
    header('Location: ' . $absoluteUrl);
    exit;
}

/**
 * Is this a paid-up member? Logging in only proves someone has a WA account;
 * event-only contacts can log in too, so members-only features check this.
 */
function is_active_member(?array $member): bool
{
    return $member !== null && !empty($member['membership_enabled'])
        && in_array($member['status'] ?? '', ['Active', 'PendingRenewal', 'PendingUpgrade'], true);
}

function wants_json(): bool
{
    return str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

/** Parse php.ini sizes like "8M". */
/** 1536 -> "1.5 KB", 104857600 -> "100 MB". */
function human_bytes(int $bytes): string
{
    foreach (['GB' => 1073741824, 'MB' => 1048576, 'KB' => 1024] as $unit => $size) {
        if ($bytes >= $size) {
            $n = $bytes / $size;
            return ($n >= 10 || floor($n) == $n ? number_format($n) : number_format($n, 1)) . ' ' . $unit;
        }
    }
    return $bytes . ' bytes';
}

function ini_bytes(string $key): int
{
    $v = trim((string) ini_get($key));
    $n = (int) $v;
    return match (strtolower(substr($v, -1))) {
        'g' => $n * 1024 ** 3, 'm' => $n * 1024 ** 2, 'k' => $n * 1024, default => $n,
    };
}

/*
 * Roles. Wild Apricot grants two: account administrators are web masters, and
 * Club Role "Regional Representatives" are reps. An overlord can give anyone
 * any role on this site (nsxca_site_roles). Overlords in config 'overlords'
 * (server config.local.php) are permanent and can't be removed from the site.
 */

/** Site roles given to this member on /admin/roles (role keys). Empty if the database can't be read. */
function site_roles(?array $member = null): array
{
    static $cache = [];
    $member ??= current_member();
    if (!$member) {
        return [];
    }
    $key = ($member['id'] ?? '') . '|' . strtolower((string) ($member['email'] ?? ''));
    if (!isset($cache[$key])) {
        $cache[$key] = [];
        if (NSXCA\Db::configured()) {
            try {
                $cache[$key] = (new NSXCA\Repositories\SiteRoles(NSXCA\Db::pdo()))->forPerson((int) ($member['id'] ?? 0), (string) ($member['email'] ?? ''));
            } catch (Throwable $ex) {
                error_log('[roles] could not read site roles: ' . $ex->getMessage());
            }
        }
    }
    return $cache[$key];
}

function has_site_role(string $role, ?array $member = null): bool
{
    return in_array($role, site_roles($member), true);
}

/** Permanent overlords: emails in config 'overlords' (comma-separated or a list). */
function config_overlords(): array
{
    $v = config('overlords', []);
    $list = is_array($v) ? $v : explode(',', (string) $v);
    return array_values(array_filter(array_map(fn ($e) => strtolower(trim((string) $e)), $list)));
}

/** Can give and remove roles on this site. Also a web master. */
function is_overlord(?array $member = null): bool
{
    $member ??= current_member();
    if (!$member) {
        return false;
    }
    return in_array(strtolower(trim((string) ($member['email'] ?? ''))), config_overlords(), true) || has_site_role('overlord', $member);
}

/** Web master: every admin tool. Wild Apricot account administrators, site web masters and overlords. */
function is_admin(?array $member = null): bool
{
    $member ??= current_member();
    return $member !== null && (!empty($member['is_admin']) || has_site_role('webmaster', $member) || is_overlord($member));
}

/** The member's Club Role from Wild Apricot ("Regional Representatives"...), or null. */
function club_role(?array $member = null): ?string
{
    $member ??= current_member();
    $role = trim((string) ($member['club_role'] ?? ''));
    return $role === '' || strcasecmp($role, 'None') === 0 ? null : $role;
}

/** Regional representative, from the Wild Apricot Club Role or a site role. Their region comes from the region's representative. */
function is_region_rep(?array $member = null): bool
{
    $member ??= current_member();
    return preg_replace('/[^a-z]/', '', strtolower((string) club_role($member))) === 'regionalrepresentatives'
        || has_site_role('region_rep', $member);
}

/** Approve, edit and delete regional events in every region. */
function can_manage_all_events(?array $member = null): bool
{
    return is_admin($member) || has_site_role('events_coordinator', $member);
}

/** Upload, edit and delete NSX Driver issues. */
function can_edit_magazine(?array $member = null): bool
{
    return is_admin($member) || has_site_role('driver_editor', $member);
}

/** Approving and denying photos for the shared User Images page, and requests for album space. */
function can_review_photos(?array $member = null): bool
{
    return is_admin($member);   // a board role can be added here later
}

/** The shop tool (once the store is connected). */
function can_manage_shop(?array $member = null): bool
{
    return is_admin($member) || has_site_role('shop_manager', $member);
}

/** Does this member have any admin tools? */
function has_tools(?array $member = null): bool
{
    $member ??= current_member();
    return $member !== null && (is_admin($member) || is_region_rep($member) || site_roles($member) !== []);
}

/** Labels of everything this member can do, for "Your roles" on the account page. */
function role_labels(?array $member = null): array
{
    $member ??= current_member();
    if (!$member) {
        return [];
    }
    $out = [];
    if (is_overlord($member)) {
        $out[] = 'Overlord';
    }
    if (!empty($member['is_admin'])) {
        $out[] = 'Web master (Wild Apricot administrator)';
    }
    foreach (site_roles($member) as $r) {
        $out[] = NSXCA\Repositories\SiteRoles::label($r);
    }
    if (preg_replace('/[^a-z]/', '', strtolower((string) club_role($member))) === 'regionalrepresentatives') {
        $out[] = 'Regional representative (Wild Apricot Club Role)';
    }
    return array_values(array_unique($out));
}
