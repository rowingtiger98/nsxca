<?php
declare(strict_types=1);

/**
 * /admin/roles: overlords give and remove site roles (nsxca_site_roles).
 * Uses $requireMember, $members and $withMemberToken from public/index.php.
 *
 * @var NSXCA\Router $router
 */

use NSXCA\Db;
use NSXCA\Repositories\SiteRoles;

$requireOverlord = function () use ($requireMember): array {
    $m = $requireMember();
    if (!is_overlord($m)) {
        render('404', ['title' => 'Page not found'], 404);   // don't advertise it
        exit;
    }
    return $m;
};

$rolesPage = function (array $form = [], array $errors = [], int $status = 200) {
    $people = [];
    $dbError = null;
    try {
        $people = (new SiteRoles(Db::pdo()))->people();
    } catch (Throwable $ex) {
        error_log('[roles] ' . $ex->getMessage());
        $dbError = 'The site database couldn’t be read, so roles can’t be shown or changed right now.'
            . ($ex instanceof PDOException && preg_match('/denied|command denied/i', $ex->getMessage())
                ? ' The database user may not be allowed to create tables: run sql/007_nsxca_site_roles.sql in phpMyAdmin once.'
                : ' The details are in storage/logs/php-error.log (lines starting with [roles]).');
    }
    render('admin-roles', [
        'title'     => 'Site roles',
        'people'    => $people,
        'overlords' => config_overlords(),
        'form'      => $form + ['email' => '', 'role' => ''],
        'errors'    => $errors,
        'dbError'   => $dbError,
    ], $status);
};

$router->get('/admin/roles', function () use ($requireOverlord, $rolesPage) {
    $requireOverlord();
    $rolesPage();
});

$router->post('/admin/roles', function () use ($requireOverlord, $rolesPage, $members, $withMemberToken) {
    csrf_check();
    $me = $requireOverlord();
    $form = ['email' => strtolower(trim((string) ($_POST['email'] ?? ''))), 'role' => (string) ($_POST['role'] ?? '')];
    $errors = [];
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL) || str_contains($form['email'], "'")) {
        $errors['email'] = 'Enter the person’s Wild Apricot login email.';
    }
    if (!isset(SiteRoles::ROLES[$form['role']])) {
        $errors['role'] = 'Choose a role.';
    }
    if ($errors) {
        $rolesPage($form, $errors, 422);
        return;
    }

    // Only Wild Apricot contacts can log in, so the email must be one of theirs.
    try {
        $found = $withMemberToken(fn ($token) => $members()->memberRoles([$form['email']], $token))[$form['email']] ?? null;
    } catch (RuntimeException $ex) {
        error_log('[roles] contact lookup failed: ' . $ex->getMessage());
        $rolesPage($form, ['email' => 'Wild Apricot couldn’t be searched just now (' . $ex->getMessage() . '). Try again.'], 502);
        return;
    }
    if (!$found) {
        $rolesPage($form, ['email' => 'No Wild Apricot contact has that email. Use the email they log in with.'], 422);
        return;
    }

    try {
        $added = (new SiteRoles(Db::pdo()))->grant($form['email'], (int) $found['contact_id'], (string) ($found['name'] ?: $form['email']), $form['role'], (string) $me['email']);
    } catch (Throwable $ex) {
        error_log('[roles] grant failed: ' . $ex->getMessage());
        $rolesPage($form, ['email' => 'The role couldn’t be saved. The site database may be unavailable.'], 500);
        return;
    }
    $who = $found['name'] ?: $form['email'];
    flash($added ? "$who is now " . SiteRoles::label($form['role']) . '.' : "$who already has " . SiteRoles::label($form['role']) . '.');
    redirect('/admin/roles');
});

$router->post('/admin/roles/{id}/remove', function (string $id) use ($requireOverlord) {
    csrf_check();
    $me = $requireOverlord();
    try {
        $repo = new SiteRoles(Db::pdo());
        $row = ctype_digit($id) ? $repo->find((int) $id) : null;
        if (!$row) {
            flash('That role was already removed.');
            redirect('/admin/roles');
        }
        if ($row['ROLE_Role'] === 'overlord' && strcasecmp((string) $row['ROLE_Email'], trim((string) $me['email'])) === 0) {
            flash('You can’t remove your own overlord role. Ask another overlord.');
            redirect('/admin/roles');
        }
        $repo->revoke((int) $id);
    } catch (Throwable $ex) {
        error_log('[roles] remove failed: ' . $ex->getMessage());
        flash('The role couldn’t be removed. The site database may be unavailable.');
        redirect('/admin/roles');
    }
    flash('Removed ' . SiteRoles::label((string) $row['ROLE_Role']) . ' from ' . ($row['ROLE_Name'] ?: $row['ROLE_Email']) . '.');
    redirect('/admin/roles');
});
