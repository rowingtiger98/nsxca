<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

// Built-in dev server only (Apache uses .htaccess): serve real files from
// public/, including when base_url puts the site in a sub-folder.
if (PHP_SAPI === 'cli-server') {
    $rel = current_path();
    $file = realpath(__DIR__ . $rel);
    if ($rel !== '/' && $file && str_starts_with($file, __DIR__ . '/') && is_file($file) && !str_ends_with($file, '.php')) {
        $types = ['css' => 'text/css', 'js' => 'text/javascript', 'svg' => 'image/svg+xml', 'png' => 'image/png',
                  'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp', 'ico' => 'image/x-icon'];
        header('Content-Type: ' . ($types[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
        readfile($file);
        return true;
    }
}

use NSXCA\Db;
use NSXCA\Repositories\BoardMembers;
use NSXCA\Router;

$router  = new Router();
$events  = fn () => services()->events();
$members = fn () => services()->members();
$content = fn () => services()->content();

$requireMember = function (): array {
    $m = current_member();
    if (!$m) {
        redirect('/login?next=' . rawurlencode(current_path()));
    }
    return $m;
};

/* ---------- Public pages ---------- */

// $publicRegions (database first, else regions.json) is defined in src/Routes/regions.php,
// which is required further down; capturing it by reference picks it up by request time.
$router->get('/', function () use ($events, $content, &$publicRegions) {
    $upcoming = $events()->upcoming();
    $nsxpo = null;
    foreach ($upcoming as $e) {
        if ($e['type'] === 'nsxpo') { $nsxpo = $e; break; }
    }
    render('home', [
        'title'    => 'NSX Club of America',
        'upcoming' => array_slice(array_values(array_filter($upcoming, fn ($e) => $e !== $nsxpo)), 0, 6),
        'nsxpo'    => $nsxpo,
        'benefits' => $content()->get('benefits'),
        'news'     => $content()->get('news'),
        'regions'  => $publicRegions(),
        'magazine' => (new NSXCA\Services\Magazine((string) config('magazine.dir')))->homeIssue(),
    ]);
});

$router->get('/events', function () use ($events, $content) {
    render('events', [
        'title'    => 'Events',
        'upcoming' => $events()->upcoming(),
        'past'     => $events()->past(6),
        'regions'  => $content()->get('regions'),
    ]);
});

$router->get('/events/{slug}', function (string $slug) use ($events, $content) {
    $event = $events()->find($slug);
    if (!$event) {
        render('404', ['title' => 'Event not found'], 404);
        return;
    }
    render('event', [
        'title'  => $event['name'],
        'event'  => $event,
        'region' => $event['region'] ? $content()->region($event['region']) : null,
        'isPast' => new DateTimeImmutable($event['end']) < new DateTimeImmutable('today'),
    ]);
});

$router->post('/events/{slug}/register', function (string $slug) use ($events, $requireMember) {
    csrf_check();
    $requireMember();
    $event = $events()->find($slug) ?? redirect('/events');
    if (!services()->isMock('events') && !empty($event['registration']['url'])) {
        // Live mode: hand off to the WA-hosted registration + payment page.
        header('Location: ' . $event['registration']['url']);
        exit;
    }
    flash("Mock registration for {$event['name']} received. In production this step opens the secure Wild Apricot checkout.");
    redirect('/events/' . $slug);
});

$router->get('/nsxpo', function () use ($events, $content) {
    $next = null;
    foreach ($events()->upcoming() as $e) {
        if ($e['type'] === 'nsxpo') { $next = $e; break; }
    }
    render('nsxpo', [
        'title'   => 'NSXPO',
        'next'    => $next,
        'history' => $content()->get('nsxpo_history'),
    ]);
});

// /regions and /regions/{slug}: see src/Routes/regions.php

$router->get('/membership', function () use ($members, $content) {
    render('membership', [
        'title'    => 'Membership',
        'levels'   => $members()->levels(),
        'benefits' => $content()->get('benefits'),
        'faq'      => $content()->get('faq'),
    ]);
});

$router->get('/join', function () use ($members, $content) {
    render('join', [
        'title'   => 'Join the NSXCA',
        'levels'  => $members()->levels(),
        'regions' => $content()->get('regions'),
        'chosen'  => (int) ($_GET['level'] ?? 0),
        'errors'  => [],
        'old'     => [],
    ]);
});

$router->post('/join', function () use ($members, $content) {
    csrf_check();
    $old = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $_POST);
    $errors = [];
    $levels = $members()->levels();
    $level = null;
    foreach ($levels as $l) {
        if ((int) $l['id'] === (int) ($old['level'] ?? 0)) { $level = $l; }
    }
    if (!$level) { $errors['level'] = 'Choose a membership level.'; }
    if (($old['first_name'] ?? '') === '') { $errors['first_name'] = 'Required.'; }
    if (($old['last_name'] ?? '') === '') { $errors['last_name'] = 'Required.'; }
    if (!filter_var($old['email'] ?? '', FILTER_VALIDATE_EMAIL)) { $errors['email'] = 'Enter a valid email.'; }

    if ($errors) {
        render('join', [
            'title' => 'Join the NSXCA', 'levels' => $levels, 'regions' => $content()->get('regions'),
            'chosen' => (int) ($old['level'] ?? 0), 'errors' => $errors, 'old' => $old,
        ], 422);
        return;
    }
    // Live mode will: POST /contacts (pending member) -> invoice -> redirect to WA payment page.
    render('join-done', ['title' => 'Almost there', 'level' => $level, 'name' => $old['first_name']]);
});

$router->get('/about', function () use ($content) {
    // Board from the site database, grouped into the three sections; only
    // classified members are shown. Sample list if there's no database yet.
    $sections = null;
    if (Db::configured()) {
        try {
            $repo = new BoardMembers(Db::pdo());
            $sections = $repo->hasColumn('BOARD_Role') ? $repo->bySection() : ['Board of directors' => $repo->all()];
        } catch (Throwable $ex) {
            error_log('[about] board from DB failed: ' . $ex->getMessage());
        }
    }
    $sections ??= ['Board of directors' => array_map(fn ($b) => ['name' => $b['name'], 'title' => $b['role']], $content()->get('board'))];
    render('about', ['title' => 'About the NSXCA', 'sections' => $sections]);
});

$router->get('/cares', function () {
    render('cares', ['title' => 'NSXCA Cares']);
});

$router->get('/contact', function () {
    render('contact', ['title' => 'Contact us', 'sent' => false]);
});

$router->post('/contact', function () {
    csrf_check();
    // TODO: send via mail provider. Mock just acknowledges.
    render('contact', ['title' => 'Contact us', 'sent' => true]);
});

/* ---------- Members ---------- */

$loginRedirectUri = fn (): string => (string) config('wildapricot.redirect_uri') ?: absolute_url('/auth/callback');

$startSession = function (array $member, ?string $token = null, ?string $refresh = null): void {
    session_regenerate_id(true);
    $_SESSION['member'] = $member;
    $_SESSION['last_activity'] = time();
    if ($token) {
        // The member's own WA login: used to read/update their record and to
        // end the WA session at logout. Never sent to the browser.
        $_SESSION['wa_token'] = $token;
        $_SESSION['wa_refresh'] = $refresh;
    }
};

/**
 * Run $fn with the member's WA token. WA login tokens expire after a while;
 * on a 401, renew it once with the refresh token and retry.
 */
$withMemberToken = function (callable $fn) use ($members): mixed {
    try {
        return $fn($_SESSION['wa_token'] ?? null);
    } catch (RuntimeException $ex) {
        if ($ex->getCode() !== 401 || empty($_SESSION['wa_refresh'])) {
            throw $ex;
        }
        $new = $members()->refreshToken($_SESSION['wa_refresh']);
        if (!$new) {
            throw new RuntimeException('Your login has expired. Please log out and back in.', 401);
        }
        $_SESSION['wa_token'] = $new['token'];
        $_SESSION['wa_refresh'] = $new['refresh'];
        return $fn($new['token']);
    }
};

$router->get('/login', function () {
    if (current_member()) {
        redirect('/account');
    }
    render('login', [
        'title'  => 'Member login',
        'error'  => isset($_GET['error']) ? 'Login didn’t complete. Please try again.' : null,
        'next'   => safe_next($_GET['next'] ?? null),
        'hosted' => !services()->isMock('members'),
    ]);
});

// Hosted login (Wild Apricot): ported from Beta/fredlogin.php.
$router->get('/login/start', function () use ($members, $loginRedirectUri) {
    $state = bin2hex(random_bytes(16));
    $_SESSION['oauth'] = ['state' => $state, 'next' => safe_next($_GET['next'] ?? null), 'at' => time()];
    $url = $members()->loginUrl($state, $loginRedirectUri());
    $url ? redirect_away($url) : redirect('/login');
});

// Wild Apricot sends the member back here: ported from Beta/fredcallback.php.
$router->get('/auth/callback', function () use ($members, $loginRedirectUri, $startSession) {
    $pending = $_SESSION['oauth'] ?? null;
    unset($_SESSION['oauth']);   // one use only
    $fail = function (string $why, int $status = 400) {
        error_log('[login] ' . $why);
        render('login', ['title' => 'Member login', 'error' => 'Login didn’t complete. Please try again.', 'next' => '/account', 'hosted' => true], $status);
        exit;
    };
    if (isset($_GET['error'])) {
        $fail('WA returned error: ' . substr((string) $_GET['error'], 0, 100));
    }
    if (!$pending || time() - $pending['at'] > 600
        || !hash_equals($pending['state'], (string) ($_GET['state'] ?? ''))) {
        $fail('state missing, expired or mismatched');
    }
    $code = (string) ($_GET['code'] ?? '');
    if ($code === '') {
        $fail('no authorization code');
    }
    try {
        $login = $members()->completeLogin($code, $loginRedirectUri());
    } catch (Throwable $ex) {
        $fail('token exchange failed: ' . $ex->getMessage(), 502);
    }
    $startSession($login['member'], $login['token'], $login['refresh'] ?? null);
    flash('Welcome back, ' . $login['member']['first_name'] . '!');
    redirect($pending['next']);
});

// Password form: demo/mock only.
$router->post('/login', function () use ($members, $startSession) {
    csrf_check();
    $next = safe_next($_POST['next'] ?? null);
    if (!services()->isMock('members')) {
        redirect('/login/start?next=' . rawurlencode($next));
    }
    $member = $members()->authenticate((string) ($_POST['email'] ?? ''), (string) ($_POST['password'] ?? ''));
    if (!$member) {
        render('login', ['title' => 'Member login', 'error' => 'That email and password didn’t match.', 'next' => $next, 'hosted' => false], 401);
        return;
    }
    $startSession($member);
    flash('Welcome back, ' . $member['first_name'] . '!');
    redirect($next);
});

// Ported from Beta/fredlogout.php: also ends the Wild Apricot session.
$router->post('/logout', function () use ($members) {
    csrf_check();
    $token = $_SESSION['wa_token'] ?? null;
    $email = current_member()['email'] ?? '';
    $_SESSION = [];
    session_regenerate_id(true);
    $wa = $members()->logoutUrl($token, $email, absolute_url('/'));
    $wa ? redirect_away($wa) : redirect('/');
});
$router->get('/logout', fn () => redirect(current_member() ? '/account' : '/'));

// The member's current WA record, fetched with their own login token. Null in
// mock mode or when there's no token; ['_error' => ...] if WA refuses.
$freshRecord = function () use ($members, $withMemberToken): ?array {
    if (services()->isMock('members') || empty($_SESSION['wa_token'])) {
        return null;
    }
    try {
        return $withMemberToken(fn ($token) => $members()->record($token));
    } catch (Throwable $ex) {
        error_log('[account] could not refresh WA record: ' . $ex->getMessage());
        return ['_error' => 'Could not load your Wild Apricot record (your login may have expired; log out and in again).'];
    }
};

// $adminToolsFor is defined in src/Routes/regions.php, required further down; by reference it is set by request time.
$router->get('/account', function () use ($requireMember, $events, $content, $freshRecord, $members, &$adminToolsFor) {
    $member = $requireMember();

    // Rebuild the profile from WA on each visit so it matches nsxca.org; keep
    // the login-time copy if WA can't be reached.
    $raw = $freshRecord();
    if ($raw && !isset($raw['_error']) && (string) ($raw['Id'] ?? '') === (string) $member['id']) {
        $member = $members()->fromRecord($raw);
        $_SESSION['member'] = $member;
    }

    $regs = [];
    foreach ($member['registrations'] as $r) {
        if ($e = $events()->find($r['slug'])) {
            $regs[] = $e + ['reg_status' => $r['status']];
        }
    }
    render('account', [
        'title'  => 'My account',
        'member' => $member,
        'regs'   => $regs,
        'region' => $member['region'] ? $content()->region($member['region']) : null,
        'photos' => services()->photos()->forMember($member['id']),
        'raw'    => config('debug_profile') ? $raw : null,
        'maxPhotoBytes' => services()->photos()->maxBytes(),
        'adminTools' => $adminToolsFor($member),
    ]);
});

/* ---------- Members only (active members) ---------- */

// Checked on every request, so a copied link doesn't get round it: not logged in
// goes to the login page; logged in but not active gets a "renew" page (403).
// The status is re-read from Wild Apricot when possible, so a membership that
// lapsed since login is caught too; if WA can't be reached, the status confirmed
// at login (kept server-side in the session) is used.
$requireActiveMember = function () use ($requireMember, $freshRecord, $members): array {
    $member = $requireMember();
    $raw = $freshRecord();
    if ($raw && !isset($raw['_error']) && (string) ($raw['Id'] ?? '') === (string) $member['id']) {
        $member = $members()->fromRecord($raw);
        $_SESSION['member'] = $member;
    }
    header('Cache-Control: private, no-store');
    if (!is_active_member($member)) {
        render('members-only-denied', ['title' => 'Members only', 'member' => $member], 403);
        exit;
    }
    return $member;
};

$router->get('/members-only', function () use ($requireActiveMember) {
    $member = $requireActiveMember();
    render('members-only', ['title' => 'Members only', 'member' => $member]);
});
// /members-only/nsx-driver (the magazine archive): see src/Routes/magazine.php

/* ---------- Edit profile (saved to the member's own Wild Apricot record) ---------- */

$router->get('/account/profile', function () use ($requireMember, $members, $withMemberToken) {
    $member = $requireMember();
    try {
        $fields = $withMemberToken(fn ($token) => $members()->editableProfile($token, $member));
        $error = null;
    } catch (RuntimeException $ex) {
        error_log('[profile-edit] could not load form: ' . $ex->getMessage());
        $fields = [];
        $error = $ex->getCode() === 401 ? $ex->getMessage() : 'We couldn’t load your profile from Wild Apricot right now.';
    }
    render('account-profile', ['title' => 'Edit profile', 'member' => $member, 'fields' => $fields, 'errors' => [], 'loadError' => $error]);
});

$router->post('/account/profile', function () use ($requireMember, $members, $withMemberToken) {
    csrf_check();
    $member = $requireMember();
    try {
        $fields = $withMemberToken(fn ($token) => $members()->editableProfile($token, $member));
    } catch (RuntimeException $ex) {
        error_log('[profile-edit] could not load fields for save: ' . $ex->getMessage());
        flash($ex->getCode() === 401 ? $ex->getMessage() : 'We couldn’t reach Wild Apricot. Your changes weren’t saved; please try again.');
        redirect('/account/profile');
    }

    [$changes, $errors] = NSXCA\Services\ProfileForm::changes($fields, $_POST);
    // On errors, redisplay with what the member typed.
    $withInput = function (array $fields) {
        $in = $_POST['f'] ?? [];
        foreach ($fields as &$f) {
            $f['value'] = $f['type'] === 'checkbox' ? isset($in[$f['key']]) : ($in[$f['key']] ?? ($f['type'] === 'multi' ? [] : ''));
        }
        return $fields;
    };
    if ($errors) {
        render('account-profile', ['title' => 'Edit profile', 'member' => $member, 'fields' => $withInput($fields), 'errors' => $errors, 'loadError' => null], 422);
        return;
    }
    if (!$changes) {
        flash('No changes to save.');
        redirect('/account');
    }
    try {
        $updated = $withMemberToken(fn ($token) => $members()->saveProfile($token, $member, $changes));
    } catch (RuntimeException $ex) {
        render('account-profile', ['title' => 'Edit profile', 'member' => $member, 'fields' => $withInput($fields),
            'errors' => [], 'loadError' => $ex->getMessage()], 422);
        return;
    }
    $_SESSION['member'] = $updated;
    flash('Profile updated (' . count($changes) . ' change' . (count($changes) === 1 ? '' : 's') . ').');
    redirect('/account');
});

/* ---------- NSX Driver photo submissions (replaces Beta/UPLOADFunctions.php) ---------- */

$router->post('/account/photos', function () use ($requireMember) {
    // A request over post_max_size arrives with empty $_POST/$_FILES, which
    // would otherwise look like a CSRF failure.
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > ini_bytes('post_max_size')) {
        $msg = 'That upload was too large in total. Try fewer photos at a time.';
        if (wants_json()) {
            json_response(['error' => $msg], 413);
        }
        flash($msg);
        redirect('/account#photos');
    }
    csrf_check();
    $member = current_member();
    if (!$member && wants_json()) {
        json_response(['error' => 'Your session ended. Please log in again.'], 401);
    }
    $member ??= $requireMember();
    if (!is_active_member($member)) {
        if (wants_json()) {
            json_response(['error' => 'Photo submissions are for current members.'], 403);
        }
        redirect('/account');
    }

    $store = services()->photos();
    $caption = (string) ($_POST['caption'] ?? '');
    $f = $_FILES['photos'] ?? null;
    $results = [];
    $count = is_array($f['name'] ?? null) ? count($f['name']) : 0;
    for ($i = 0; $i < min($count, 20); $i++) {
        $one = ['name' => $f['name'][$i], 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
        try {
            $p = $store->save($member, $one, $caption);
            $results[] = ['name' => $p['original'], 'ok' => true, 'id' => $p['id'], 'url' => url('/account/photos/' . $p['id'])];
        } catch (RuntimeException $ex) {
            $results[] = ['name' => basename((string) $one['name']), 'ok' => false, 'error' => $ex->getMessage()];
        }
    }
    $ok = count(array_filter($results, fn ($r) => $r['ok']));
    if (wants_json()) {
        json_response(['saved' => $ok, 'results' => $results], $count === 0 ? 400 : 200);
    }
    $failed = array_filter($results, fn ($r) => !$r['ok']);
    flash($count === 0 ? 'Choose at least one photo.' : "Sent {$ok} of {$count} photo" . ($count === 1 ? '' : 's') . ' to the NSX Driver editors.'
        . ($failed ? ' ' . implode(' ', array_map(fn ($r) => "“{$r['name']}” {$r['error']}", $failed)) : ''));
    redirect('/account#photos');
});

// Photos are stored outside public/ and only shown to the member who sent them.
$router->get('/account/photos/{id}', function (string $id) use ($requireMember) {
    $member = $requireMember();
    $p = services()->photos()->find($member['id'], $id);
    if (!$p || !is_file($p['path'])) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . $p['mime']);
    header('Content-Length: ' . filesize($p['path']));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=3600');
    header("Content-Security-Policy: default-src 'none'");
    readfile($p['path']);
    exit;
});

$router->post('/account/photos/{id}/delete', function (string $id) use ($requireMember) {
    csrf_check();
    $member = $requireMember();
    flash(services()->photos()->delete($member['id'], $id) ? 'Photo removed.' : 'That photo was already gone.');
    redirect('/account#photos');
});

$router->get('/classifieds', function () use ($content) {
    render('classifieds', ['title' => 'Member classifieds', 'items' => $content()->get('classifieds')]);
});

/* ---------- Admin (Wild Apricot account administrators only) ---------- */

$requireAdmin = function () use ($requireMember): array {
    $m = $requireMember();
    if (!is_admin($m)) {
        render('404', ['title' => 'Page not found'], 404);   // don't advertise admin pages
        exit;
    }
    return $m;
};

// Run a DB-backed admin page; show a clear error instead of a crash if the DB is unreachable.
$withBoard = function (callable $fn) {
    try {
        $repo = new BoardMembers(Db::pdo());   // throws if not configured / unreachable
        return $fn($repo);
    } catch (PDOException | NSXCA\DbUnavailable $ex) {
        error_log('[admin] database: ' . $ex->getMessage());
        render('admin', ['title' => 'Admin', 'dbError' => Db::configured()
            ? 'Couldn’t reach the site database. Check db settings in config.local.php and that the DB user is added to kirbypar_nsxca.'
            : 'The site database isn’t configured yet (db user/password in config.local.php).'], 500);
        exit;
    }
};

// /admin (dashboard) and /admin/regions: see src/Routes/regions.php
require ROOT . '/src/Routes/regions.php';
// /regions/{slug}/events/new and /admin/events (member-submitted regional events)
require ROOT . '/src/Routes/regional-events.php';
// /nsx-driver/... (NSX Driver magazine reader, PDF and cover)
require ROOT . '/src/Routes/magazine.php';
// /admin/roles (overlords give and remove site roles)
require ROOT . '/src/Routes/roles.php';
// /admin/reports (web masters: membership numbers from Wild Apricot)
require ROOT . '/src/Routes/reports.php';
// /members-only/my-album, /members-only/user-images, /admin/photos (members' photo albums)
require ROOT . '/src/Routes/albums.php';

$router->get('/admin/board', function () use ($requireAdmin, $withBoard) {
    $requireAdmin();
    $withBoard(fn (BoardMembers $b) => render('admin-board', ['title' => 'Board members', 'rows' => $b->all(), 'errors' => [], 'old' => [], 'repo' => $b]));
});

// Import from the WA "Board Members" group. Registered before /admin/board/{id}.
$boardImportList = function (BoardMembers $b) use ($members, $withMemberToken): array {
    $tidy = fn (string $s) => $s === mb_strtoupper($s) ? mb_convert_case(mb_strtolower($s), MB_CASE_TITLE) : $s;
    $have = [];
    foreach ($b->all() as $r) {
        $have[strtolower(trim((string) $r['name']))] = true;
        $have[strtolower(trim((string) $r['contact']))] = true;
    }
    $group = (string) config('board_group', 'Board Members');
    $people = $withMemberToken(fn ($token) => $members()->groupMembers($group, $token));
    foreach ($people as &$p) {
        $p['name'] = trim($tidy($p['first_name']) . ' ' . $tidy($p['last_name']));
        $p['exists'] = isset($have[strtolower($p['name'])]) || ($p['email'] !== '' && isset($have[strtolower($p['email'])]));
    }
    usort($people, fn ($a, $b) => strcasecmp($a['last_name'], $b['last_name']));
    return $people;
};

$router->get('/admin/board/import', function () use ($requireAdmin, $withBoard, $boardImportList) {
    $requireAdmin();
    $withBoard(function (BoardMembers $b) use ($boardImportList) {
        try {
            $people = $boardImportList($b);
            $error = null;
        } catch (PDOException $ex) {
            throw $ex;   // database problem: handled by $withBoard
        } catch (RuntimeException $ex) {
            error_log('[admin] board import: ' . $ex->getMessage());
            $people = [];
            $error = $ex->getCode() === 401 ? 'Your login has expired. Please log out and back in.' : 'Couldn’t read the group from Wild Apricot: ' . $ex->getMessage();
        }
        render('admin-board-import', ['title' => 'Import board members', 'people' => $people, 'error' => $error, 'group' => (string) config('board_group', 'Board Members')]);
    });
});

$router->post('/admin/board/import', function () use ($requireAdmin, $withBoard, $boardImportList) {
    csrf_check();
    $requireAdmin();
    $chosen = array_map('intval', (array) ($_POST['contacts'] ?? []));
    $withBoard(function (BoardMembers $b) use ($boardImportList, $chosen) {
        $added = [];
        try {
            $people = $boardImportList($b);
        } catch (PDOException $ex) {
            throw $ex;
        } catch (RuntimeException $ex) {
            error_log('[admin] board import: ' . $ex->getMessage());
            flash('Couldn’t read the group from Wild Apricot, so nothing was imported. Try again.');
            redirect('/admin/board/import');
        }
        // Re-read the group from WA: only import people who really are in it.
        foreach ($people as $p) {
            if (in_array($p['contact_id'], $chosen, true) && !$p['exists']) {
                $b->create(['name' => mb_substr($p['name'], 0, 48), 'title' => '', 'contact' => mb_substr($p['email'], 0, 128)]);
                $added[] = $p['name'];
            }
        }
        flash($added ? 'Imported ' . count($added) . ': ' . implode(', ', $added) . '. Add their titles below.' : 'Nothing imported.');
        redirect('/admin/board');
    });
});

// Export sections to the WA "Club Role" field. Preview first; the POST rebuilds
// the plan from live data and applies only the rows the admin ticked.
// One board row vs its WA contact: what Club Role it should get and whether that's a change.
$boardEmail = fn (?string $c) => filter_var(trim((string) $c), FILTER_VALIDATE_EMAIL) ? strtolower(trim((string) $c)) : null;
// Choice labels compare ignoring case, spaces and punctuation ("Elected  Officers." = "elected officers").
$roleKey = fn (?string $s) => preg_replace('/[^a-z0-9]/', '', strtolower((string) $s));
$roleAllowed = fn (string $role, array $choices) => !$choices || in_array($roleKey($role), array_map($roleKey, $choices), true);
$boardRowExport = function (array $r, array $field, array $wa) use ($boardEmail, $roleKey, $roleAllowed): array {
    $email = $boardEmail($r['contact']);
    $want = ($r['role'] ?? '') !== '' ? $r['role'] : 'None';
    $c = $email ? ($wa[$email] ?? null) : null;
    $allowed = $roleAllowed($want, $field['choices']);
    return ['name' => $r['name'], 'email' => $email ?? (string) $r['contact'], 'from' => $c['role'] ?? null, 'to' => $want,
            'contact_id' => $c['contact_id'] ?? null, 'source' => 'board', 'status' => match (true) {
                !$email => 'no-email',
                !$c => 'not-found',
                $roleKey($c['role']) === $roleKey($want) => 'same',
                !$allowed => 'no-choice',
                default => 'change',
            }];
};

$boardExportPlan = function (BoardMembers $b) use ($members, $withMemberToken, $boardEmail, $boardRowExport, $roleKey, $roleAllowed): array {
    $none = 'None';
    $rows = $b->all();
    $group = [];
    try {
        $group = $withMemberToken(fn ($t) => $members()->groupMembers((string) config('board_group', 'Board Members'), $t));
    } catch (RuntimeException $ex) {
        if ($ex->getCode() === 401) {
            throw $ex;
        }
        error_log('[board-export] group read failed: ' . $ex->getMessage());
    }
    $emails = array_filter(array_merge(array_map(fn ($r) => $boardEmail($r['contact']), $rows), array_column($group, 'email')));
    [$field, $wa] = $withMemberToken(fn ($t) => [$members()->memberRoleField($t), $members()->memberRoles($emails, $t)]);
    $choices = $field['choices'];
    $allowed = fn (string $role) => $roleAllowed($role, $choices);

    $plan = [];
    $seen = [];
    foreach ($rows as $r) {
        $item = $boardRowExport($r, $field, $wa);
        if ($item['contact_id']) {
            $seen[$item['contact_id']] = true;
        }
        $plan[] = $item;
    }
    // In the WA board group but no longer on the local list: clear a leftover role.
    foreach ($group as $g) {
        $c = $wa[strtolower($g['email'])] ?? null;
        if (!$c || isset($seen[$c['contact_id']])) {
            continue;
        }
        $seen[$c['contact_id']] = true;
        $has = $c['role'] !== null && $roleKey($c['role']) !== $roleKey($none);
        $plan[] = ['name' => trim($g['first_name'] . ' ' . $g['last_name']), 'email' => strtolower($g['email']), 'from' => $c['role'],
                   'to' => $has ? $none : $c['role'], 'contact_id' => $c['contact_id'], 'source' => 'group',
                   'status' => !$has ? 'same' : ($allowed($none) ? 'change' : 'no-choice')];
    }
    return ['field' => $field, 'plan' => $plan];
};

$boardExportError = function (RuntimeException $ex): string {
    error_log('[board-export] ' . $ex->getMessage());
    return match ($ex->getCode()) {
        401 => 'Your login has expired. Please log out and back in.',
        404 => $ex->getMessage(),
        default => 'Couldn’t read from Wild Apricot: ' . $ex->getMessage(),
    };
};

// Club Role status for one board member (edit page). Never throws: errors come back in 'error'.
$boardOneExport = function (array $row) use ($members, $withMemberToken, $boardEmail, $boardRowExport, $boardExportError): array {
    try {
        [$field, $wa] = $withMemberToken(fn ($t) => [$members()->memberRoleField($t),
            $members()->memberRoles(array_filter([$boardEmail($row['contact'])]), $t)]);
        return $boardRowExport($row, $field, $wa) + ['field' => $field['name'], 'choices' => $field['choices'], 'error' => null];
    } catch (RuntimeException $ex) {
        if ($ex instanceof PDOException) {
            throw $ex;
        }
        return ['status' => 'error', 'error' => $boardExportError($ex)];
    }
};

// Add a board member; "Export to Wild Apricot" also adds them to the WA board group and sets their Club Role.
$router->post('/admin/board', function () use ($requireAdmin, $withBoard, $members, $withMemberToken, $boardOneExport) {
    csrf_check();
    $admin = $requireAdmin();
    [$d, $errors] = BoardMembers::validate($_POST);
    // "Export to Wild Apricot": also add them to the WA board group (found by the email in Contact) and set their Club Role.
    $toWa = !empty($_POST['export_wa']);
    if ($toWa && !isset($errors['contact']) && !filter_var($d['contact'], FILTER_VALIDATE_EMAIL)) {
        $errors['contact'] = 'To export to Wild Apricot, enter the email on their Wild Apricot record (or untick Export to Wild Apricot).';
    }
    $withBoard(function (BoardMembers $b) use ($d, $errors, $toWa, $members, $withMemberToken, $admin, $boardOneExport) {
        if ($errors) {
            render('admin-board', ['title' => 'Board members', 'rows' => $b->all(), 'errors' => $errors, 'old' => $d + ['export_wa' => $toWa], 'repo' => $b], 422);
            return;
        }
        $id = $b->create($d);
        $message = "Added {$d['name']}.";
        if ($toWa) {
            $group = (string) config('board_group', 'Board Members');
            try {
                $r = $withMemberToken(fn ($t) => $members()->addToGroup($group, $d['contact'], $t));
                error_log("[board-add] admin {$admin['id']} added contact {$r['contact_id']} to WA group {$group}: {$r['status']}");
                $message .= $r['status'] === 'already'
                    ? " They were already in the Wild Apricot “{$group}” group."
                    : " Also added to the Wild Apricot “{$group}” group.";

                // Club Role: the same value the Export page would give them (their section, or "None" if unclassified).
                $row = $b->hasColumn('BOARD_Role') ? $b->find($id) : null;
                $p = $row ? $boardOneExport($row) : null;
                if ($p && $p['status'] === 'change') {
                    try {
                        $withMemberToken(fn ($t) => $members()->setMemberRole((int) $p['contact_id'], $p['to'], $t));
                        error_log("[board-add] admin {$admin['id']} set contact {$p['contact_id']} Club Role: " . ($p['from'] ?? 'unset') . " -> {$p['to']}");
                        $message .= " {$p['field']} set to “{$p['to']}”.";
                    } catch (PDOException $ex) {
                        throw $ex;
                    } catch (RuntimeException $ex) {
                        error_log("[board-add] contact {$p['contact_id']} Club Role failed: " . $ex->getMessage());
                        $message .= " Their {$p['field']} was NOT set: " . ($ex->getCode() === 401
                            ? 'your login has expired (log out and back in, then use Export on their Edit page).'
                            : 'Wild Apricot didn’t accept it (details in the error log). Try Export on their Edit page.');
                    }
                } elseif ($p) {
                    $message .= ' ' . match ($p['status']) {
                        'same'      => "Their {$p['field']} was already “{$p['to']}”.",
                        'no-choice' => "Their {$p['field']} was NOT set: Wild Apricot has no “{$p['to']}” choice (its choices are " . implode(', ', array_map(fn ($c) => "“{$c}”", $p['choices'])) . ').',
                        'error'     => "Their Club Role was NOT set: " . rtrim((string) $p['error'], '.') . '.',
                        default     => 'Their Club Role was NOT set.',
                    };
                }
            } catch (PDOException $ex) {
                throw $ex;
            } catch (RuntimeException $ex) {
                error_log("[board-add] WA group {$group} for {$d['contact']} failed: " . $ex->getMessage());
                $why = match ($ex->getCode()) {
                    401 => 'your login has expired (log out and back in, then try again)',
                    404, 422 => $ex->getMessage(),
                    default => 'Wild Apricot didn’t accept the change (details in the error log)',
                };
                $message .= " They were NOT added to the Wild Apricot “{$group}” group: " . rtrim($why, '.') . '.';
            }
        }
        flash($message);
        redirect('/admin/board');
    });
});

$router->get('/admin/board/export', function () use ($requireAdmin, $withBoard, $boardExportPlan, $boardExportError) {
    $requireAdmin();
    $withBoard(function (BoardMembers $b) use ($boardExportPlan, $boardExportError) {
        $data = ['field' => null, 'plan' => [], 'error' => null];
        if (!$b->hasColumn('BOARD_Role')) {
            $data['error'] = 'Add the BOARD_Role column first (sql/003_board_role.sql).';
        } else {
            try {
                $data = $boardExportPlan($b) + ['error' => null];
            } catch (PDOException $ex) {
                throw $ex;
            } catch (RuntimeException $ex) {
                $data['error'] = $boardExportError($ex);
            }
        }
        render('admin-board-export', ['title' => 'Export to Wild Apricot'] + $data);
    });
});

$router->post('/admin/board/export', function () use ($requireAdmin, $withBoard, $boardExportPlan, $boardExportError, $members, $withMemberToken) {
    csrf_check();
    $admin = $requireAdmin();
    $chosen = array_map('intval', (array) ($_POST['contacts'] ?? []));
    $withBoard(function (BoardMembers $b) use ($boardExportPlan, $boardExportError, $members, $withMemberToken, $chosen, $admin) {
        try {
            $plan = $boardExportPlan($b)['plan'];
        } catch (PDOException $ex) {
            throw $ex;
        } catch (RuntimeException $ex) {
            flash($boardExportError($ex) . ' Nothing was changed.');
            redirect('/admin/board/export');
        }
        $done = $failed = [];
        foreach ($plan as $p) {
            if ($p['status'] !== 'change' || !in_array((int) $p['contact_id'], $chosen, true)) {
                continue;
            }
            try {
                $withMemberToken(fn ($t) => $members()->setMemberRole((int) $p['contact_id'], $p['to'], $t));
                $done[] = "{$p['name']} → {$p['to']}";
                error_log("[board-export] admin {$admin['id']} set contact {$p['contact_id']} Club Role: " . ($p['from'] ?? 'unset') . " -> {$p['to']}");
            } catch (RuntimeException $ex) {
                error_log("[board-export] contact {$p['contact_id']} failed: " . $ex->getMessage());
                $failed[] = $p['name'];
                if ($ex->getCode() === 401) {
                    break;
                }
            }
        }
        flash(($done ? 'Updated in Wild Apricot: ' . implode('; ', $done) . '.' : 'Nothing was changed.')
            . ($failed ? ' Failed: ' . implode(', ', $failed) . ' (see the error log).' : ''));
        redirect($failed ? '/admin/board/export' : '/admin/board');
    });
});

$router->get('/admin/board/{id}', function (string $id) use ($requireAdmin, $withBoard, $boardOneExport) {
    $requireAdmin();
    $withBoard(function (BoardMembers $b) use ($id, $boardOneExport) {
        $row = $b->find((int) $id);
        if (!$row) {
            render('404', ['title' => 'Not found'], 404);
            return;
        }
        render('admin-board-edit', ['title' => 'Edit board member', 'row' => $row, 'errors' => [], 'photos' => $b->hasPhotoColumn(), 'repo' => $b,
            'wa' => $b->hasColumn('BOARD_Role') ? $boardOneExport($row) : null]);
    });
});

// Export just this member's section to their WA Club Role (uses the saved section).
$router->post('/admin/board/{id}/export', function (string $id) use ($requireAdmin, $withBoard, $boardOneExport, $members, $withMemberToken) {
    csrf_check();
    $admin = $requireAdmin();
    $withBoard(function (BoardMembers $b) use ($id, $boardOneExport, $members, $withMemberToken, $admin) {
        $row = $b->find((int) $id);
        if (!$row || !$b->hasColumn('BOARD_Role')) {
            render('404', ['title' => 'Not found'], 404);
            return;
        }
        $p = $boardOneExport($row);   // re-checked against live WA data
        if ($p['status'] !== 'change') {
            flash($p['error'] ?? match ($p['status']) {
                'same'      => "{$row['name']} is already “{$p['to']}” in Wild Apricot.",
                'no-email'  => 'Set Contact to their Wild Apricot email first.',
                'not-found' => "No Wild Apricot contact has the email {$p['email']}.",
                'no-choice' => "Wild Apricot’s {$p['field']} field has no “{$p['to']}” choice. Its choices are: " . implode(', ', array_map(fn ($c) => "“{$c}”", $p['choices'])) . '.',
                default     => 'Nothing was changed.',
            });
            redirect('/admin/board/' . $row['id']);
        }
        try {
            $withMemberToken(fn ($t) => $members()->setMemberRole((int) $p['contact_id'], $p['to'], $t));
            error_log("[board-export] admin {$admin['id']} set contact {$p['contact_id']} Club Role: " . ($p['from'] ?? 'unset') . " -> {$p['to']}");
            flash("Updated {$row['name']} in Wild Apricot: {$p['field']} is now “{$p['to']}”.");
        } catch (RuntimeException $ex) {
            error_log("[board-export] contact {$p['contact_id']} failed: " . $ex->getMessage());
            flash($ex->getCode() === 401 ? 'Your login has expired. Please log out and back in.' : 'Wild Apricot didn’t accept the change. Nothing was updated (details in the error log).');
        }
        redirect('/admin/board/' . $row['id']);
    });
});

$router->post('/admin/board/{id}', function (string $id) use ($requireAdmin, $withBoard) {
    // Over post_max_size the form arrives empty, which would look like a CSRF failure.
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > ini_bytes('post_max_size')) {
        flash('That photo is too large to upload. Try a smaller one.');
        redirect('/admin/board/' . (int) $id);
    }
    csrf_check();
    $requireAdmin();
    [$d, $errors] = BoardMembers::validate($_POST);
    $withBoard(function (BoardMembers $b) use ($id, $d, $errors) {
        $row = $b->find((int) $id);
        if (!$row) {
            render('404', ['title' => 'Not found'], 404);
            return;
        }
        $photos = services()->boardPhotos();
        $upload = $_FILES['photo'] ?? null;
        $hasUpload = $b->hasPhotoColumn() && $upload && (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        $newPhoto = null;
        if (!$errors && $hasUpload) {
            try {
                $newPhoto = $photos->save($row['id'], $upload);   // nothing in the DB changes if this fails
            } catch (RuntimeException $ex) {
                $errors['photo'] = $ex->getMessage();
            }
        }
        if ($errors) {
            render('admin-board-edit', ['title' => 'Edit board member', 'row' => ['id' => $row['id'], 'photo' => $row['photo']] + $d,
                'errors' => $errors, 'photos' => $b->hasPhotoColumn(), 'repo' => $b], 422);
            return;
        }

        $b->update($row['id'], $d);
        if ($newPhoto !== null) {
            $b->setPhoto($row['id'], $newPhoto);
            $photos->delete($row['photo']);           // replaced: remove the old file
        } elseif (!empty($_POST['remove_photo']) && $row['photo']) {
            $b->setPhoto($row['id'], null);
            $photos->delete($row['photo']);
        }
        flash("Saved {$d['name']}" . ($newPhoto ? ' with new photo' : '') . '.');
        redirect('/admin/board');
    });
});

// Delete a board member; "Also remove from Wild Apricot" takes them out of the WA board
// group and sets their Club Role to "None" (what the Export page would do for them).
$router->post('/admin/board/{id}/delete', function (string $id) use ($requireAdmin, $withBoard, $members, $withMemberToken, $boardEmail, $roleKey, $roleAllowed) {
    csrf_check();
    $admin = $requireAdmin();
    $fromWa = !empty($_POST['remove_wa']);
    $withBoard(function (BoardMembers $b) use ($id, $fromWa, $members, $withMemberToken, $boardEmail, $roleKey, $roleAllowed, $admin) {
        $row = $b->find((int) $id);
        $gone = $row && $b->delete($row['id']);
        if (!$gone) {
            flash('That board member was already gone.');
            redirect('/admin/board');
        }
        services()->boardPhotos()->delete($row['photo']);
        $message = "Removed {$row['name']}.";
        if ($fromWa) {
            $group = (string) config('board_group', 'Board Members');
            $email = $boardEmail($row['contact']);
            $twin = $email ? array_values(array_filter($b->all(), fn ($r) => $boardEmail($r['contact']) === $email)) : [];
            if (!$email) {
                $message .= " They were NOT removed from the Wild Apricot “{$group}” group: Contact wasn’t an email address.";
            } elseif ($twin) {
                // Someone still on the list uses the same Wild Apricot record: leave it alone.
                $message .= " Wild Apricot was left unchanged because {$twin[0]['name']} is still on the board list with the same email.";
            } else {
                try {
                    $r = $withMemberToken(fn ($t) => $members()->removeFromGroup($group, $email, $t));
                    error_log("[board-delete] admin {$admin['id']} removed contact {$r['contact_id']} from WA group {$group}: {$r['status']}");
                    $message .= $r['status'] === 'removed'
                        ? " Also removed from the Wild Apricot “{$group}” group."
                        : " They weren’t in the Wild Apricot “{$group}” group.";

                    // Clear their Club Role, as the Export page does for people no longer on the board.
                    try {
                        [$field, $wa] = $withMemberToken(fn ($t) => [$members()->memberRoleField($t), $members()->memberRoles([$email], $t)]);
                        $from = $wa[$email]['role'] ?? null;
                        if ($from !== null && $roleKey($from) !== $roleKey('None')) {
                            if (!$roleAllowed('None', $field['choices'])) {
                                $message .= " Their {$field['name']} (“{$from}”) was NOT cleared: Wild Apricot has no “None” choice.";
                            } else {
                                $withMemberToken(fn ($t) => $members()->setMemberRole((int) $r['contact_id'], 'None', $t));
                                error_log("[board-delete] admin {$admin['id']} set contact {$r['contact_id']} Club Role: {$from} -> None");
                                $message .= " {$field['name']} changed from “{$from}” to “None”.";
                            }
                        }
                    } catch (PDOException $ex) {
                        throw $ex;
                    } catch (RuntimeException $ex) {
                        error_log("[board-delete] Club Role for {$email} failed: " . $ex->getMessage());
                        $message .= ' Their Club Role was NOT cleared (details in the error log); the Export page can fix it.';
                    }
                } catch (PDOException $ex) {
                    throw $ex;
                } catch (RuntimeException $ex) {
                    error_log("[board-delete] WA group {$group} for {$email} failed: " . $ex->getMessage());
                    $why = match ($ex->getCode()) {
                        401 => 'your login has expired (log out and back in, then remove them in Wild Apricot)',
                        404, 422 => $ex->getMessage(),
                        default => 'Wild Apricot didn’t accept the change (details in the error log)',
                    };
                    $message .= " They were NOT removed from the Wild Apricot “{$group}” group: " . rtrim($why, '.') . '.';
                }
            }
        }
        flash($message);
        redirect('/admin/board');
    });
});

/* ---------- Deploy aid: /setup-check (config 'setup_check' => true) ---------- */

$router->get('/setup-check', function () use ($loginRedirectUri) {
    if (!config('setup_check')) {
        render('404', ['title' => 'Page not found'], 404);
        return;
    }
    $wa = config('wildapricot');
    $https = ($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off';
    $writable = fn ($d) => is_dir(ROOT . "/storage/$d") && is_writable(ROOT . "/storage/$d");
    $checks = [
        ['PHP 8.1 or newer', version_compare(PHP_VERSION, '8.1.0', '>='), PHP_VERSION],
        ['curl extension', extension_loaded('curl'), ''],
        ['fileinfo extension', extension_loaded('fileinfo'), ''],
        ['config.local.php present', is_file(ROOT . '/config/config.local.php'), ''],
        ['base_url set', (string) config('base_url') !== '', (string) config('base_url')],
        ['Request arrived over HTTPS', $https, ''],
        ['Request host matches base_url', strcasecmp((string) parse_url((string) config('base_url'), PHP_URL_HOST), (string) parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)) === 0, (string) ($_SERVER['HTTP_HOST'] ?? '')],
        ['Member login source', !services()->isMock('members'), services()->isMock('members') ? 'mock' : 'wildapricot'],
        ['WA client_id set', ($wa['client_id'] ?? '') !== '', ''],
        ['WA client_secret set', ($wa['client_secret'] ?? '') !== '', ''],
        ['WA account id', !empty($wa['account_id']), (string) ($wa['account_id'] ?? '')],
        ['WA api_key set (needed for full member profiles)', ($wa['api_key'] ?? '') !== '', ''],
        ['storage/sessions writable', $writable('sessions'), ''],
        ['storage/logs writable', $writable('logs'), ''],
        ['storage/cache writable', $writable('cache'), ''],
        ['storage/uploads writable', $writable('uploads'), ''],
        ['Session folder in use', session_save_path() === ROOT . '/storage/sessions', ''],
        ['upload_max_filesize ≥ 10M', ini_bytes('upload_max_filesize') >= 10 * 1048576, (string) ini_get('upload_max_filesize')],
        ['NSX Driver folder writable (magazine uploads)', is_writable((string) config('magazine.dir')), 'documents/NSXDriver'],
        ['Photo albums folder writable', is_writable((string) config('albums.dir')), 'Photos/Users'],
        ['GD image library (photo albums)', function_exists('imagecreatefromjpeg') && function_exists('imagecreatefromwebp'), extension_loaded('gd') ? 'gd loaded' : 'gd missing'],
        ['upload_max_filesize ≥ 20M (magazine PDFs)', ini_bytes('upload_max_filesize') >= 20 * 1048576, (string) ini_get('upload_max_filesize')],
        ['post_max_size ≥ 24M (magazine PDFs)', ini_bytes('post_max_size') >= 24 * 1048576, (string) ini_get('post_max_size')],
        ['debug is off', !config('debug'), ''],
        ['Database configured', Db::configured(), (string) config('db.name')],
        ['GD image library (board photos)', extension_loaded('gd'), ''],
        ['Board photo folder writable', is_writable(ROOT . '/public/assets/img/board_members'), 'public/assets/img/board_members'],
        ['BOARD_Photo column (sql/002)', (function () {
            try { return (new BoardMembers(Db::pdo()))->hasPhotoColumn(); } catch (Throwable) { return false; }
        })(), ''],
        ...(function () {
            // BOARD_Role must hold "Regional Representatives" (24 characters).
            try {
                $col = Db::pdo()->query("SHOW COLUMNS FROM nsxca_board_members LIKE 'BOARD_Role'")->fetch();
            } catch (Throwable) {
                $col = null;
            }
            $type = (string) ($col['Type'] ?? '');
            $len = preg_match('/^(var)?char\((\d+)\)/i', $type, $m) ? (int) $m[2] : (preg_match('/text/i', $type) ? 999 : 0);
            return [['BOARD_Role column holds 24+ characters', $len >= 24, $type ?: 'missing'],
                    ['BOARD_Term column (optional, sql/004)', (function () {
                        try { return (new BoardMembers(Db::pdo()))->hasColumn('BOARD_Term'); } catch (Throwable) { return false; }
                    })(), 'optional']];
        })(),
        ['Regions table nsxca_regions', (function () {
            try { Db::pdo()->query('SELECT 1 FROM nsxca_regions LIMIT 1'); return true; } catch (Throwable) { return false; }
        })(), ''],
        ['Regions: REGION_Board_ID column (sql/005)', (function () {
            try { return (new NSXCA\Repositories\Regions(Db::pdo()))->hasBoardLink(); } catch (Throwable) { return false; }
        })(), ''],
        ['Board members: BOARD_Bio column (sql/005)', (function () {
            try { return (new BoardMembers(Db::pdo()))->hasColumn('BOARD_Bio'); } catch (Throwable) { return false; }
        })(), ''],
        ['Region image folder writable', is_writable(ROOT . '/public/assets/img/regions'), 'public/assets/img/regions'],
        ['mail() available (region contact forms)', function_exists('mail'), (string) (config('mail.from') ?: 'from: default no-reply@ address')],
        ['Database reachable + board table', (function () {
            try { Db::pdo()->query('SELECT 1 FROM nsxca_board_members LIMIT 1'); return true; } catch (Throwable) { return false; }
        })(), ''],
    ];
    render('setup-check', [
        'title'    => 'Setup check',
        'checks'   => $checks,
        'redirect' => $loginRedirectUri(),
    ]);
});

$router->dispatch(
    $_SERVER['REQUEST_METHOD'] ?? 'GET',
    current_path(),
    fn () => render('404', ['title' => 'Page not found'], 404)
);
