<?php
/**
 * Region pages (/regions, /regions/{slug}), the region contact form, and the
 * tools under /admin for admins and regional representatives.
 *
 * Included from public/index.php, so $router, $events, $content,
 * $requireMember and $requireAdmin come from there.
 *
 * A region's representative is a board member (REGION_Board_ID). Their name,
 * email (BOARD_Contact), photo and bio come from the board record.
 *
 * Who can edit a region: Wild Apricot account administrators (everything), and
 * a member whose Club Role is "Regional Representatives" AND whose login email
 * is the Contact email of the board member linked to that region (description
 * and banner). Reps edit their own photo and bio under "My board profile".
 */
declare(strict_types=1);

use NSXCA\Db;
use NSXCA\Repositories\BoardMembers;
use NSXCA\Repositories\Regions;
use NSXCA\Services\BoardPhotos;

/** @var NSXCA\Router $router */

// Regions repo, or null when the database or table isn't there (public pages fall back to JSON).
$regionsRepo = function (): ?Regions {
    try {
        $r = new Regions(Db::pdo());
        $r->count();
        return $r;
    } catch (PDOException | NSXCA\DbUnavailable $ex) {
        error_log('[regions] database: ' . $ex->getMessage());
        return null;
    }
};

// Board members by id ([] if the board table can't be read).
$boardById = function (): array {
    try {
        $out = [];
        foreach ((new BoardMembers(Db::pdo()))->all() as $b) {
            $out[$b['id']] = $b;
        }
        return $out;
    } catch (Throwable $ex) {
        error_log('[regions] board members: ' . $ex->getMessage());
        return [];
    }
};

$validEmail = fn (?string $e) => filter_var(trim((string) $e), FILTER_VALIDATE_EMAIL) ? trim((string) $e) : null;

// Public shape used by the templates. Images are paths relative to assets/img/.
$regionView = function (array $r, array $board) use ($content, $validEmail): array {
    $legacy = $content()->region($r['slug']);
    $image = match (true) {
        services()->regionImages()->owns($r['image']) => 'regions/' . $r['image'],
        // Paths to the site's own images (e.g. "hero/red-side.jpg", set when the regions were created).
        (bool) preg_match('#^[a-z0-9_\-]+(/[a-z0-9_\-]+)*\.(jpe?g|png|webp)$#i', (string) $r['image'])
            && is_file(ROOT . '/public/assets/img/' . $r['image']) => $r['image'],
        default => $legacy['image'] ?? 'hero/red-side.jpg',
    };
    $rep = $r['board_id'] ? ($board[$r['board_id']] ?? null) : null;
    $first = trim(strtok(trim((string) $r['description']), "\n") ?: '');
    return $r + [
        'banner'  => $image,
        'blurb'   => mb_strlen($first) > 170 ? rtrim(mb_substr($first, 0, mb_strrpos(mb_substr($first, 0, 170), ' ') ?: 170), ' ,.;') . '…' : $first,
        'rep'     => $rep['name'] ?? null,
        'email'   => $validEmail($rep['contact'] ?? null),
        'rep_bio' => $rep['bio'] ?? null,
        'rep_img' => BoardPhotos::path($rep['photo'] ?? null),
    ];
};

// All regions for public pages: database first, else data/content/regions.json.
$publicRegions = function () use ($regionsRepo, $regionView, $boardById, $content): array {
    $repo = $regionsRepo();
    if ($repo && $repo->count() > 0) {
        $board = $boardById();
        return array_map(fn ($r) => $regionView($r, $board), $repo->all());
    }
    return array_map(fn ($r) => [
        'id' => null, 'slug' => $r['slug'], 'name' => $r['name'], 'states' => $r['states'], 'board_id' => null,
        'description' => $r['blurb'], 'blurb' => $r['blurb'], 'banner' => $r['image'], 'image' => $r['image'],
        'rep' => null, 'email' => null, 'rep_bio' => null, 'rep_img' => null,
    ], $content()->get('regions'));
};

$findPublicRegion = function (string $slug) use ($publicRegions): ?array {
    foreach ($publicRegions() as $r) {
        if ($r['slug'] === Regions::slug($slug)) {
            return $r;
        }
    }
    return null;
};

// Can member $m edit region $view (a $regionView row, which carries the rep's email)?
$canEditRegion = fn (?array $m, array $view): bool => $m !== null && (is_admin($m)
    || (is_region_rep($m) && $view['email'] && strcasecmp($view['email'], trim((string) $m['email'])) === 0));

$renderRegion = function (array $region, array $form = [], array $errors = [], int $status = 200) use ($events, $canEditRegion): void {
    $m = current_member();
    $_SESSION['region_form_at'] = time();   // bots post instantly; people take a few seconds
    render('region', [
        'title'   => $region['name'] . ' Region',
        'region'  => $region,
        'canEdit' => $region['id'] && $canEditRegion($m, $region),
        'events'  => array_values(array_filter($events()->upcoming(), fn ($e) => Regions::slug((string) ($e['region'] ?? '')) === $region['slug'])),
        'form'    => $form + ['name' => $m ? trim($m['first_name'] . ' ' . $m['last_name']) : '', 'email' => $m['email'] ?? '', 'message' => ''],
        'errors'  => $errors,
    ], $status);
};

/* ---------- Public ---------- */

$router->get('/regions', function () use ($publicRegions) {
    render('regions', ['title' => 'Regions', 'regions' => $publicRegions()]);
});

$router->get('/regions/{slug}', function (string $slug) use ($findPublicRegion, $renderRegion) {
    $region = $findPublicRegion($slug);
    if (!$region) {
        render('404', ['title' => 'Region not found'], 404);
        return;
    }
    $renderRegion($region);
});

// Contact form: emailed to the representative's board Contact address.
$router->post('/regions/{slug}/contact', function (string $slug) use ($findPublicRegion, $renderRegion) {
    csrf_check();
    $region = $findPublicRegion($slug);
    if (!$region) {
        render('404', ['title' => 'Region not found'], 404);
        return;
    }
    $back = '/regions/' . $region['slug'] . '#contact';
    $form = [];
    foreach (['name' => 80, 'email' => 128, 'message' => 5000] as $k => $max) {
        $v = str_replace("\r\n", "\n", (string) ($_POST[$k] ?? ''));
        $form[$k] = trim((string) preg_replace($k === 'message' ? '/[^\P{C}\n]/u' : '/\p{C}/u', '', mb_substr($v, 0, $max + 1)));
    }

    // Spam traps: hidden field filled in, or posted within 3 seconds of the page loading. Look successful.
    $tooFast = time() - (int) ($_SESSION['region_form_at'] ?? 0) < 3;
    if (trim((string) ($_POST['website'] ?? '')) !== '' || $tooFast) {
        error_log('[region-contact] dropped likely spam for ' . $region['slug'] . ($tooFast ? ' (too fast)' : ' (honeypot)'));
        flash('Thanks, your message has been sent.');
        redirect($back);
    }

    $errors = [];
    if ($form['name'] === '') {
        $errors['name'] = 'Please enter your name.';
    } elseif (mb_strlen($form['name']) > 80) {
        $errors['name'] = 'Keep this under 80 characters.';
    }
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address so the rep can reply.';
    }
    if (mb_strlen($form['message']) < 10) {
        $errors['message'] = 'Please write a little more.';
    } elseif (mb_strlen($form['message']) > 5000) {
        $errors['message'] = 'Keep your message under 5,000 characters.';
    }
    $to = (string) ($region['email'] ?? '');
    if ($to === '') {
        $errors['form'] = 'This region doesn’t have a representative yet. Please use the main contact page instead.';
    }
    // At most 5 messages an hour per visitor session.
    $recent = array_filter((array) ($_SESSION['region_contact_sent'] ?? []), fn ($t) => $t > time() - 3600);
    if (count($recent) >= 5) {
        $errors['form'] = 'You’ve sent several messages recently. Please try again later.';
    }
    if ($errors) {
        $renderRegion($region, $form, $errors, 422);
        return;
    }

    $m = current_member();
    $body = "New message from the {$region['name']} region page on " . absolute_url('/regions/' . $region['slug']) . "\n\n"
        . "From:  {$form['name']} <{$form['email']}>\n"
        . ($m ? 'Signed in as NSXCA member #' . $m['id'] . ' (' . ($m['status'] ?? '?') . ")\n" : "Not signed in (not verified as a member)\n")
        . "\n" . $form['message'] . "\n\n-- \nReply to this email to answer {$form['name']} directly.\n";
    $sent = services()->mailer()->send($to, "[NSXCA {$region['name']}] Message from {$form['name']}", $body, $form['email'], $form['name']);
    if (!$sent) {
        $renderRegion($region, $form, ['form' => 'Sorry, the message couldn’t be sent right now. Please try again later.'], 500);
        return;
    }
    $recent[] = time();
    $_SESSION['region_contact_sent'] = array_values($recent);
    error_log("[region-contact] message for {$region['slug']} sent to the representative");
    flash('Thanks, your message has been sent to the ' . $region['name'] . ' representative.');
    redirect($back);
});

// Creating an event in a region: see src/Routes/regional-events.php

/* ---------- Tools (/admin) ---------- */

$requireTools = function () use ($requireMember): array {
    $m = $requireMember();
    if (!has_tools($m)) {
        render('404', ['title' => 'Page not found'], 404);
        exit;
    }
    return $m;
};

// Run with both repos; show a clear error instead of a crash if the DB/tables aren't there.
$withRegions = function (callable $fn) {
    try {
        $regions = new Regions(Db::pdo());
        $regions->count();   // throws if the table is missing
        if (!$regions->hasBoardLink()) {
            throw new PDOException('nsxca_regions has no REGION_Board_ID column');
        }
        return $fn($regions, new BoardMembers(Db::pdo()));
    } catch (PDOException | NSXCA\DbUnavailable $ex) {
        error_log('[admin] regions database: ' . $ex->getMessage());
        render('admin', ['title' => 'Admin', 'dbError' => 'Couldn’t read the nsxca_regions table (it needs the REGION_Board_ID column). Check it in phpMyAdmin.',
            'myRegions' => [], 'myBoard' => []], 500);
        exit;
    }
};

// The signed-in member's own board record(s), matched by Contact email.
$myBoard = function (array $m): array {
    try {
        return (new BoardMembers(Db::pdo()))->forEmail((string) $m['email']);
    } catch (Throwable) {
        return [];
    }
};

// What the "My NSXCA Admin Tools" panel on /account needs, or null when the member has no tools.
// Every active member gets "Create a regional event"; admins and reps also get their tools.
$adminToolsFor = function (array $m) use ($regionsRepo, $myBoard, $content): ?array {
    $active = is_active_member($m);
    if (!has_tools($m) && !$active) {
        return null;
    }
    $home = $content()->region((string) ($m['region'] ?? ''));
    $createEvent = $active ? ['region' => $home['slug'] ?? null, 'name' => $home['name'] ?? null] : null;
    if (!has_tools($m)) {
        return ['myRegions' => [], 'myBoard' => [], 'hasTools' => false, 'createEvent' => $createEvent];
    }
    $mine = $myBoard($m);
    $repo = $regionsRepo();
    $myRegions = [];
    if ($repo && is_region_rep($m)) {
        try {
            $myRegions = $repo->forBoardIds(array_column($mine, 'id'));
        } catch (PDOException) {
        }
    }
    return ['myRegions' => $myRegions, 'myBoard' => $mine, 'hasTools' => true, 'createEvent' => $createEvent];
};

// The tools now live on the account page; keep /admin (and its breadcrumbs) working.
$router->get('/admin', function () use ($requireTools) {
    $requireTools();
    redirect('/account#admin-tools');
});

$router->get('/admin/regions', function () use ($requireTools, $withRegions, $regionView, $boardById, $myBoard) {
    $m = $requireTools();
    $withRegions(function (Regions $repo) use ($m, $regionView, $boardById, $myBoard) {
        $board = $boardById();
        $rows = is_admin($m) ? $repo->all() : (is_region_rep($m) ? $repo->forBoardIds(array_column($myBoard($m), 'id')) : []);
        if (!is_admin($m) && count($rows) === 1) {
            redirect('/admin/regions/' . $rows[0]['id']);
        }
        render('admin-regions', ['title' => 'Regions', 'rows' => array_map(fn ($r) => $regionView($r, $board), $rows), 'isAdmin' => is_admin($m)]);
    });
});

// First run: create the regions the site already shows (data/content/regions.json),
// linking each to the regional rep board member whose title is the region name.
$router->post('/admin/regions/seed', function () use ($requireAdmin, $withRegions, $content) {
    csrf_check();
    $admin = $requireAdmin();
    $withRegions(function (Regions $repo, BoardMembers $boardRepo) use ($content, $admin) {
        if ($repo->count() > 0) {
            flash('The regions already exist.');
            redirect('/admin/regions');
        }
        $bySlug = [];
        foreach ($boardRepo->regionalReps() as $b) {
            $bySlug[Regions::slug((string) $b['title'])] ??= $b['id'];
        }
        foreach ($content()->get('regions') as $r) {
            $repo->create(['name' => $r['name'], 'states' => $r['states'], 'description' => $r['blurb'], 'image' => $r['image'],
                           'board_id' => $bySlug[$r['slug']] ?? null]);
        }
        error_log("[admin] admin {$admin['id']} created the regions");
        flash('Created ' . $repo->count() . ' regions. Check each one’s representative.');
        redirect('/admin/regions');
    });
});

$regionEditData = function (Regions $repo, BoardMembers $boardRepo, array $row, array $board) use ($regionView): array {
    // Dropdown: board members in the Regional Representatives section, plus whoever is linked now.
    $choices = [];
    foreach ($boardRepo->regionalReps() as $b) {
        $choices[$b['id']] = $b;
    }
    if ($row['board_id'] && isset($board[$row['board_id']])) {
        $choices[$row['board_id']] ??= $board[$row['board_id']] + ['not_rep' => true];
    }
    // Which region each rep is already linked to (a rep normally has one).
    $taken = [];
    foreach ($repo->all() as $r) {
        if ($r['board_id'] && $r['id'] !== $row['id']) {
            $taken[$r['board_id']] = $r['name'];
        }
    }
    return ['row' => $row, 'view' => $regionView($row, $board), 'choices' => $choices, 'taken' => $taken];
};

$router->get('/admin/regions/{id}', function (string $id) use ($requireTools, $withRegions, $canEditRegion, $regionView, $boardById, $regionEditData) {
    $m = $requireTools();
    $withRegions(function (Regions $repo, BoardMembers $boardRepo) use ($id, $m, $canEditRegion, $regionView, $boardById, $regionEditData) {
        $row = $repo->find((int) $id);
        $board = $boardById();
        if (!$row || !$canEditRegion($m, $regionView($row, $board))) {
            render('404', ['title' => 'Page not found'], 404);
            return;
        }
        render('admin-region-edit', ['title' => 'Edit ' . $row['name'], 'errors' => [], 'isAdmin' => is_admin($m)]
            + $regionEditData($repo, $boardRepo, $row, $board));
    });
});

$router->post('/admin/regions/{id}', function (string $id) use ($requireTools, $withRegions, $canEditRegion, $regionView, $boardById, $regionEditData) {
    csrf_check();
    $m = $requireTools();
    $withRegions(function (Regions $repo, BoardMembers $boardRepo) use ($id, $m, $canEditRegion, $regionView, $boardById, $regionEditData) {
        $row = $repo->find((int) $id);
        $board = $boardById();
        if (!$row || !$canEditRegion($m, $regionView($row, $board))) {
            render('404', ['title' => 'Page not found'], 404);
            return;
        }
        $admin = is_admin($m);
        [$d, $errors] = Regions::validate($_POST, $admin);
        $edit = $regionEditData($repo, $boardRepo, $row, $board);
        if ($admin && $d['board_id'] !== null && !isset($edit['choices'][$d['board_id']])) {
            $errors['board_id'] = 'Choose a board member from the list.';
        }

        $store = services()->regionImages();
        $new = null;
        if (!$errors && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                $new = $store->save($row['id'], $_FILES['image']);
            } catch (RuntimeException $ex) {
                $errors['image'] = $ex->getMessage();
            }
        }
        if ($errors) {
            render('admin-region-edit', ['title' => 'Edit ' . $row['name'], 'errors' => $errors, 'isAdmin' => $admin]
                + ['row' => $d + $row] + $edit, 422);
            return;
        }

        $repo->update($row['id'], $d);
        if ($new !== null) {
            $repo->setImage($row['id'], $new);
            $store->delete($row['image']);   // replaced (only deletes files the store created)
        } elseif (!empty($_POST['remove_image']) && $row['image']) {
            $repo->setImage($row['id'], null);
            $store->delete($row['image']);
        }
        error_log("[admin] member {$m['id']} (" . ($admin ? 'admin' : 'regional rep') . ") updated region {$row['id']} {$row['name']}");
        flash('Saved the ' . ($d['name'] ?? $row['name']) . ' region.');
        redirect('/admin/regions/' . $row['id']);
    });
});

/* ---------- My board profile: a board member edits their own photo and bio ---------- */

$router->get('/admin/profile', function () use ($requireTools, $myBoard) {
    $m = $requireTools();
    $mine = $myBoard($m);
    try {
        $hasBio = (new BoardMembers(Db::pdo()))->hasColumn('BOARD_Bio');
    } catch (Throwable) {
        $hasBio = false;
    }
    render('admin-profile', ['title' => 'My board profile', 'row' => $mine[0] ?? null, 'errors' => [], 'hasBio' => $hasBio]);
});

$router->post('/admin/profile', function () use ($requireTools, $myBoard) {
    csrf_check();
    $m = $requireTools();
    $row = $myBoard($m)[0] ?? null;
    if (!$row) {
        redirect('/admin/profile');
    }
    $repo = new BoardMembers(Db::pdo());
    $hasBio = $repo->hasColumn('BOARD_Bio');
    $errors = [];
    $bio = BoardMembers::cleanBio((string) ($_POST['bio'] ?? ''));
    if ($hasBio && mb_strlen($bio) > BoardMembers::MAX['bio']) {
        $errors['bio'] = 'Keep this under ' . number_format(BoardMembers::MAX['bio']) . ' characters.';
    }
    $photos = services()->boardPhotos();
    $new = null;
    if (!$errors && $repo->hasPhotoColumn() && ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        try {
            $new = $photos->save($row['id'], $_FILES['photo']);
        } catch (RuntimeException $ex) {
            $errors['photo'] = $ex->getMessage();
        }
    }
    if ($errors) {
        render('admin-profile', ['title' => 'My board profile', 'row' => ['bio' => $bio] + $row, 'errors' => $errors, 'hasBio' => $hasBio], 422);
        return;
    }
    if ($hasBio) {
        $repo->setBio($row['id'], $bio);
    }
    if ($new !== null) {
        $repo->setPhoto($row['id'], $new);
        $photos->delete($row['photo']);
    } elseif (!empty($_POST['remove_photo']) && $row['photo']) {
        $repo->setPhoto($row['id'], null);
        $photos->delete($row['photo']);
    }
    error_log("[admin] member {$m['id']} updated their board profile (board id {$row['id']})");
    flash('Saved your board profile.');
    redirect('/admin/profile');
});
