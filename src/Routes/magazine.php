<?php
declare(strict_types=1);

/**
 * NSX Driver magazine: the reader page, plus the PDF and cover, which live
 * outside the web folder in documents/NSXDriver and are served from here.
 *
 * @var NSXCA\Router $router
 */

use NSXCA\Services\Magazine;

$magazine = fn () => new Magazine((string) config('magazine.dir', ROOT . '/documents/NSXDriver'));

$notFound = function (): never {
    render('404', ['title' => 'Issue not found'], 404);
    exit;
};

$findIssue = function (string $year, string $issue) use ($magazine): ?array {
    return ctype_digit($year) ? $magazine()->find((int) $year, $issue) : null;
};

// URLs carry ?v=<mtime>, so covers can be cached for good. The free PDF is
// cached for a day only (it becomes members-only when the home issue changes);
// members-only PDFs stay out of shared caches.
$sendFile = function (string $path, string $mime, string $cache = 'public, max-age=31536000, immutable'): void {
    $mtime = (int) filemtime($path);
    $etag = '"' . dechex($mtime) . '-' . dechex((int) filesize($path)) . '"';
    header('Cache-Control: ' . $cache);
    header('ETag: ' . $etag);
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
    header('X-Content-Type-Options: nosniff');
    if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
        http_response_code(304);
        return;
    }
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($path));
    while (ob_get_level()) {
        ob_end_clean();
    }
    readfile($path);
};

// The issue on the home page (the newest) is free for everyone; every other issue is for
// active members (and web admins), checked on each request.
$isFreeIssue = function (array $i) use ($magazine): bool {
    $home = $magazine()->homeIssue();
    return $home !== null && $home['pdf'] === $i['pdf'];
};
$mayReadAll = fn (): bool => is_active_member(current_member()) || can_edit_magazine(current_member());

$router->get('/members-only/nsx-driver', function () use ($requireActiveMember, $magazine) {
    $requireActiveMember();
    $byYear = [];
    foreach ($magazine()->issues() as $i) {
        $byYear[$i['year']][] = $i;
    }
    foreach ($byYear as &$list) {
        usort($list, fn ($a, $b) => $a['number'] <=> $b['number']);   // 1, 2, 3 within a year
    }
    unset($list);
    render('magazine-archive', [
        'title'  => 'NSX Driver archive',
        'byYear' => $byYear,
        'home'   => $magazine()->homeIssue(),
    ]);
});

$router->get('/nsx-driver', function () use ($magazine) {
    $issue = $magazine()->homeIssue();
    $issue ? redirect($issue['url']) : redirect('/');
});

$router->get('/nsx-driver/{year}/{issue}', function (string $year, string $issue) use ($findIssue, $notFound, $isFreeIssue, $requireActiveMember) {
    $i = $findIssue($year, $issue) ?? $notFound();
    $free = $isFreeIssue($i);
    if (!$free && !can_edit_magazine(current_member())) {
        $requireActiveMember();   // log in, or the renew page
    }
    render('magazine-reader', [
        'title' => 'NSX Driver, ' . $i['label'],
        'issue' => $i,
        'membersOnly' => !$free,
    ]);
});

$router->get('/nsx-driver/{year}/{issue}/issue-pdf', function (string $year, string $issue) use ($findIssue, $sendFile, $notFound, $isFreeIssue, $mayReadAll) {
    $i = $findIssue($year, $issue) ?? $notFound();
    $free = $isFreeIssue($i);
    if (!$free && !$mayReadAll()) {
        http_response_code(403);
        header('Cache-Control: private, no-store');
        header('Content-Type: text/plain; charset=UTF-8');
        exit('This issue is for current NSXCA members. Log in to read it.');
    }
    header('Content-Disposition: inline; filename="NSX-Driver-' . $i['year'] . '-' . $i['slug'] . '.pdf"');
    header("Content-Security-Policy: default-src 'none'");
    $sendFile($i['pdf'], 'application/pdf', $free ? 'public, max-age=86400' : 'private, max-age=3600');
});

$router->get('/nsx-driver/{year}/{issue}/cover', function (string $year, string $issue) use ($findIssue, $sendFile, $notFound) {
    $i = $findIssue($year, $issue);
    if (!$i || !$i['cover']) {
        $notFound();
    }
    $types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    $sendFile($i['cover'], $types[strtolower(pathinfo($i['cover'], PATHINFO_EXTENSION))]);
});

/* ---------- Web admin: upload and manage issues ---------- */

// Web masters and NSX Driver editors.
$requireMagazineEditor = function () use ($requireMember): array {
    $m = $requireMember();
    if (!can_edit_magazine($m)) {
        render('404', ['title' => 'Page not found'], 404);
        exit;
    }
    return $m;
};

// Largest PDF we can take: the site limit, or PHP's upload limits if lower.
$magazineMaxBytes = function (): int {
    $limits = array_filter([
        (int) config('magazine.max_bytes', 40 * 1048576),
        ini_bytes('upload_max_filesize'),
        ini_bytes('post_max_size') - 1048576,   // room for the cover and form fields
    ], fn ($v) => $v > 0);
    return $limits ? min($limits) : 40 * 1048576;
};

$magazineAdminPage = function (array $form = [], array $errors = [], int $status = 200) use ($magazine, $magazineMaxBytes) {
    $writable = is_dir((string) config('magazine.dir')) && is_writable((string) config('magazine.dir'));
    render('admin-magazine', [
        'title'    => 'NSX Driver issues',
        'issues'   => $magazine()->issues(),
        'home'     => $magazine()->homeIssue(),
        'form'     => $form + ['year' => (int) date('Y'), 'number' => '', 'highlights' => ''],
        'errors'   => $errors,
        'maxBytes' => $magazineMaxBytes(),
        'writable' => $writable,
    ], $status);
};

// The posted cover (made in the browser from page 1, or chosen by hand), or null.
$postedCover = function (array &$errors): ?string {
    $f = $_FILES['cover'] ?? null;
    if (!$f || (int) $f['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ((int) $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        $errors['cover'] = 'The cover image didn’t upload. Try again.';
    } elseif ($f['size'] > 5 * 1048576) {
        $errors['cover'] = 'The cover image must be 5 MB or smaller.';
    } elseif (!Magazine::isCoverImage($f['tmp_name'])) {
        $errors['cover'] = 'The cover must be a JPG, PNG or WebP image.';
    } else {
        return $f['tmp_name'];
    }
    return null;
};

$tooLarge = function (string $back) {
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > ini_bytes('post_max_size')) {
        flash('That upload was larger than the server accepts (' . ini_get('post_max_size') . ' in total). Make the PDF smaller, or raise post_max_size and upload_max_filesize on the server.');
        redirect($back);
    }
};

$router->get('/admin/magazine', function () use ($requireMagazineEditor, $magazineAdminPage) {
    $requireMagazineEditor();
    $magazineAdminPage();
});

$router->post('/admin/magazine', function () use ($requireMagazineEditor, $magazine, $magazineAdminPage, $magazineMaxBytes, $postedCover, $tooLarge) {
    $tooLarge('/admin/magazine');
    csrf_check();
    $requireMagazineEditor();

    $form = [
        'year'       => trim((string) ($_POST['year'] ?? '')),
        'number'     => trim((string) ($_POST['number'] ?? '')),
        'highlights' => (string) ($_POST['highlights'] ?? ''),
        'replace'    => !empty($_POST['replace']),
    ];
    $errors = [];
    $maxYear = (int) date('Y') + 1;
    if (!ctype_digit($form['year']) || (int) $form['year'] < 1998 || (int) $form['year'] > $maxYear) {
        $errors['year'] = "Enter the issue’s year, 1998 to $maxYear.";
    }
    if (!ctype_digit($form['number']) || (int) $form['number'] < 1 || (int) $form['number'] > 12) {
        $errors['number'] = 'Enter the issue number, 1 to 12.';
    }

    $pdf = $_FILES['pdf'] ?? null;
    $max = $magazineMaxBytes();
    $mb = round($max / 1048576);
    if (!$pdf || (int) $pdf['error'] === UPLOAD_ERR_NO_FILE) {
        $errors['pdf'] = 'Choose the issue’s PDF file.';
    } elseif (in_array((int) $pdf['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $pdf['size'] > $max) {
        $errors['pdf'] = "The PDF is larger than $mb MB, the most this server accepts.";
    } elseif ((int) $pdf['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($pdf['tmp_name'])) {
        $errors['pdf'] = 'The PDF didn’t upload completely. Try again.';
    } elseif (!Magazine::looksLikePdf($pdf['tmp_name'])) {
        $errors['pdf'] = 'That file isn’t a PDF.';
    }
    $cover = $postedCover($errors);

    if (!$errors && !$form['replace'] && ($old = $magazine()->exists((int) $form['year'], (int) $form['number']))) {
        $errors['replace'] = $old['label'] . ' is already on the site. Tick “Replace it” to upload this one in its place.';
    }
    if ($errors) {
        $magazineAdminPage($form, $errors, 422);
        return;
    }

    try {
        $issue = $magazine()->save((int) $form['year'], (int) $form['number'], $pdf['tmp_name'], $cover, Magazine::parseHighlights($form['highlights']));
    } catch (RuntimeException $ex) {
        error_log('[magazine] upload failed: ' . $ex->getMessage());
        $magazineAdminPage($form, ['pdf' => $ex->getMessage()], 500);
        return;
    }
    flash('NSX Driver ' . $issue['label'] . ' is on the site.' . ($issue['cover'] ? '' : ' It has no cover image yet; add one from Edit.'));
    redirect('/admin/magazine');
});

$router->get('/admin/magazine/{year}/{issue}', function (string $year, string $issue) use ($requireMagazineEditor, $findIssue, $notFound) {
    $requireMagazineEditor();
    $i = $findIssue($year, $issue) ?? $notFound();
    render('admin-magazine-edit', ['title' => 'Edit ' . $i['label'], 'issue' => $i, 'highlights' => implode("\n", $i['highlights']), 'errors' => []]);
});

$router->post('/admin/magazine/{year}/{issue}', function (string $year, string $issue) use ($requireMagazineEditor, $findIssue, $notFound, $magazine, $postedCover, $tooLarge) {
    $tooLarge("/admin/magazine/$year/$issue");
    csrf_check();
    $requireMagazineEditor();
    $i = $findIssue($year, $issue) ?? $notFound();
    $errors = [];
    $cover = $postedCover($errors);
    if ($errors) {
        render('admin-magazine-edit', ['title' => 'Edit ' . $i['label'], 'issue' => $i, 'highlights' => (string) ($_POST['highlights'] ?? ''), 'errors' => $errors], 422);
        return;
    }
    try {
        $magazine()->writeHighlights($i, Magazine::parseHighlights((string) ($_POST['highlights'] ?? '')));
        if ($cover) {
            $magazine()->replaceCover($i, $cover);
        }
    } catch (RuntimeException $ex) {
        error_log('[magazine] edit failed: ' . $ex->getMessage());
        flash($ex->getMessage());
        redirect("/admin/magazine/$year/$issue");
    }
    flash('Saved ' . $i['label'] . '.');
    redirect('/admin/magazine');
});

$router->post('/admin/magazine/{year}/{issue}/delete', function (string $year, string $issue) use ($requireMagazineEditor, $findIssue, $notFound, $magazine) {
    csrf_check();
    $requireMagazineEditor();
    $i = $findIssue($year, $issue) ?? $notFound();
    $magazine()->delete($i);
    flash('Deleted NSX Driver ' . $i['label'] . ' from the site.');
    redirect('/admin/magazine');
});

