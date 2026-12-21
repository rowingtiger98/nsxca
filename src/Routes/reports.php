<?php
declare(strict_types=1);

/**
 * Reports (web masters only for now): /admin/reports and its reports.
 * Data comes from Wild Apricot with the server API key.
 *
 * @var NSXCA\Router $router
 */

use NSXCA\Services\WildApricot\MembershipReport;

// Who may see reports. One place to widen later (e.g. a Treasurer role).
$requireReports = function () use ($requireMember): array {
    $m = $requireMember();
    if (!is_admin($m)) {
        render('404', ['title' => 'Page not found'], 404);
        exit;
    }
    header('Cache-Control: private, no-store');   // member names and emails
    return $m;
};

$router->get('/admin/reports', function () use ($requireReports) {
    $requireReports();
    render('admin-reports', ['title' => 'Reports']);
});

$router->get('/admin/reports/membership', function () use ($requireReports) {
    $requireReports();
    try {
        $data = services()->membershipReport()->members();
    } catch (RuntimeException $ex) {
        error_log('[reports] membership: ' . $ex->getMessage());
        render('admin-report-membership', ['title' => 'Membership report', 'error' => $ex->getMessage()], 502);
        return;
    }
    render('admin-report-membership', [
        'title'   => 'Membership report',
        'r'       => MembershipReport::summarize($data['rows'], new DateTimeImmutable('today')),
        'fetched' => (int) $data['fetched'],
        'error'   => null,
    ]);
});

$router->post('/admin/reports/membership/refresh', function () use ($requireReports) {
    csrf_check();
    $requireReports();
    try {
        services()->membershipReport()->members(true);
        flash('Membership numbers refreshed from Wild Apricot.');
    } catch (RuntimeException $ex) {
        error_log('[reports] membership refresh: ' . $ex->getMessage());
        flash('Couldn’t refresh from Wild Apricot: ' . $ex->getMessage());
    }
    redirect('/admin/reports/membership');
});

// CSV of one of the report's lists: renewing (next 90 days), lapsed (last 6 months) or current.
$router->get('/admin/reports/membership/export', function () use ($requireReports) {
    $requireReports();
    $list = (string) ($_GET['list'] ?? '');
    $data = services()->membershipReport()->members();
    $r = MembershipReport::summarize($data['rows'], new DateTimeImmutable('today'));
    $rows = match ($list) {
        'renewing' => $r['renewing'],
        'lapsed'   => $r['lapsedRecent'],
        'current'  => array_values(array_filter($data['rows'], fn ($x) => in_array($x['status'], MembershipReport::CURRENT, true))),
        default    => null,
    };
    if ($rows === null) {
        render('404', ['title' => 'Page not found'], 404);
        return;
    }
    // Spreadsheets treat a cell starting with = + - @ as a formula: neutralise it.
    $cell = fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="nsxca-members-' . $list . '-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");   // so Excel reads the UTF-8 names correctly
    fputcsv($out, ['Name', 'Email', 'Level', 'Status', 'Renewal due', 'Member since', 'Region', 'State', 'Country']);
    foreach ($rows as $x) {
        fputcsv($out, array_map($cell, [$x['name'], $x['email'], $x['level'], $x['status'], $x['renewal'], $x['joined'], $x['region'], $x['state'], $x['country']]));
    }
    fclose($out);
});
