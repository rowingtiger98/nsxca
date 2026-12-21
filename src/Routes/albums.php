<?php
declare(strict_types=1);

/**
 * Members' photo albums.
 *   /members-only/my-album      a member's own album: upload, caption, share, delete
 *   /members-only/user-images   photos reviewers approved, credited to the member
 *   /album-photo/{id}/{size}    the image itself, after checking who may see it
 *   /admin/photos               reviewers (web masters for now): approve or deny, grant more space
 *
 * @var NSXCA\Router $router
 */

use NSXCA\Repositories\AlbumPhotos;

// The album tables, or a friendly error page when the database can't be used.
$albumDb = function (): AlbumPhotos {
    try {
        return services()->albums();
    } catch (Throwable $ex) {
        error_log('[albums] database: ' . $ex->getMessage());
        render('error', ['title' => 'Photo albums unavailable', 'message' => 'The photo albums can’t be opened right now because the site database couldn’t be reached. Please try again later.'], 503);
        exit;
    }
};

$albumQuota = function (?array $owner): int {
    return (int) (($owner['quota_mb'] ?? null) ?? config('albums.quota_mb', 100)) * 1048576;
};

$creditName = fn (array $m): string => trim(($m['first_name'] ?? '') . ' ' . ($m['last_name'] ?? '')) ?: (string) ($m['name'] ?? 'Member');

// One of the member's own photos, or 404.
$ownPhoto = function (AlbumPhotos $db, array $member, string $id): array {
    $p = ctype_digit($id) ? $db->find((int) $id) : null;
    if (!$p || $p['contact_id'] !== (int) $member['id']) {
        render('404', ['title' => 'Page not found'], 404);
        exit;
    }
    return $p;
};

$requireReviewer = function () use ($requireMember): array {
    $m = $requireMember();
    if (!can_review_photos($m)) {
        render('404', ['title' => 'Page not found'], 404);
        exit;
    }
    header('Cache-Control: private, no-store');
    return $m;
};

/* ---------- My album ---------- */

$router->get('/members-only/my-album', function () use ($requireMember, $albumDb, $albumQuota, $creditName) {
    $member = $requireMember();   // lapsed members can still see and delete their photos
    header('Cache-Control: private, no-store');
    $db = $albumDb();
    $id = (int) $member['id'];
    $db->touchOwner($id, $creditName($member), (string) ($member['email'] ?? ''));
    $owner = $db->owner($id);
    render('album-mine', [
        'title'   => 'My photo album',
        'member'  => $member,
        'active'  => is_active_member($member),
        'photos'  => $db->forOwner($id),
        'used'    => $db->usedBytes($id),
        'quota'   => $albumQuota($owner),
        'owner'   => $owner,
        'maxFile' => services()->albumStore()->maxUploadBytes(),
    ]);
});

$router->post('/members-only/my-album', function () use ($requireMember, $albumDb, $albumQuota, $creditName) {
    // An upload over post_max_size arrives with empty $_POST and $_FILES.
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > ini_bytes('post_max_size')) {
        flash('That upload was too large in total. Try fewer photos at a time.');
        redirect('/members-only/my-album');
    }
    csrf_check();
    $member = $requireMember();
    if (!is_active_member($member)) {
        flash('Adding photos is for current members. Renew your membership to add more.');
        redirect('/members-only/my-album');
    }
    $db = $albumDb();
    $store = services()->albumStore();
    $id = (int) $member['id'];
    $db->touchOwner($id, $creditName($member), (string) ($member['email'] ?? ''));
    $quota = $albumQuota($db->owner($id));
    $status = !empty($_POST['share']) ? 'pending' : 'private';
    $caption = (string) ($_POST['caption'] ?? '');

    $f = $_FILES['photos'] ?? null;
    $count = is_array($f['name'] ?? null) ? count($f['name']) : 0;
    $saved = 0;
    $problems = [];
    for ($i = 0; $i < min($count, 20); $i++) {
        $one = ['name' => $f['name'][$i], 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
        $name = mb_substr(basename((string) $one['name']), 0, 80);
        if ($db->usedBytes($id) >= $quota) {
            $problems[] = "“{$name}” wasn’t added: your album is full.";
            continue;
        }
        try {
            $s = $store->store($id, $one);
            if ($db->usedBytes($id) + $s['bytes'] > $quota) {
                $store->remove($id, $s['file']);
                $problems[] = "“{$name}” wasn’t added: it doesn’t fit in the space left in your album.";
                continue;
            }
            $db->add($id, $s['file'], $s['width'], $s['height'], $s['bytes'], $caption, $status);
            $saved++;
        } catch (RuntimeException $ex) {
            $problems[] = "“{$name}” " . $ex->getMessage();
        }
    }
    if ($count > 20) {
        $problems[] = 'Only the first 20 photos were added; add the rest in another batch.';
    }
    $msg = $count === 0 ? 'Choose at least one photo.'
        : ($saved === 0 ? 'No photos were added.' : "Added {$saved} photo" . ($saved === 1 ? '' : 's') . ' to your album.'
            . ($status === 'pending' ? ' ' . ($saved === 1 ? 'It’s' : 'They’re') . ' waiting for approval for User Images.' : ''));
    flash(trim($msg . ' ' . implode(' ', $problems)));
    redirect('/members-only/my-album');
});

$router->post('/members-only/my-album/request-space', function () use ($requireMember, $albumDb, $albumQuota, $creditName) {
    csrf_check();
    $member = $requireMember();
    $db = $albumDb();
    $id = (int) $member['id'];
    $db->touchOwner($id, $creditName($member), (string) ($member['email'] ?? ''));
    $mb = (int) ($_POST['mb'] ?? 0);
    $options = array_filter((array) config('albums.request_options', []), fn ($o) => $o * 1048576 > $albumQuota($db->owner($id)));
    if (!is_active_member($member) || !in_array($mb, $options, true)) {
        flash('Choose how much space you’d like.');
        redirect('/members-only/my-album#space');
    }
    $db->requestSpace($id, $mb, (string) ($_POST['note'] ?? ''));
    flash('Request sent. You’ll see the answer here on your album page.');
    redirect('/members-only/my-album');
});

$router->post('/members-only/my-album/{id}/caption', function (string $id) use ($requireMember, $albumDb, $ownPhoto) {
    csrf_check();
    $member = $requireMember();
    $db = $albumDb();
    $p = $ownPhoto($db, $member, $id);
    $caption = AlbumPhotos::cleanCaption((string) ($_POST['caption'] ?? ''));
    if ($caption === $p['caption']) {
        redirect('/members-only/my-album#photo-' . $p['id']);
    }
    $db->setCaption($p['id'], $caption);
    // Others see the caption, so a changed caption on a shared photo is reviewed again.
    if ($p['status'] === 'approved') {
        $db->setStatus($p['id'], 'pending');
        flash('Caption saved. The photo is off User Images until it’s approved again with the new caption.');
    } else {
        flash('Caption saved.');
    }
    redirect('/members-only/my-album#photo-' . $p['id']);
});

$router->post('/members-only/my-album/{id}/share', function (string $id) use ($requireMember, $albumDb, $ownPhoto) {
    csrf_check();
    $member = $requireMember();
    $db = $albumDb();
    $p = $ownPhoto($db, $member, $id);
    if (is_active_member($member) && in_array($p['status'], ['private', 'denied'], true)) {
        $db->setStatus($p['id'], 'pending');
        flash('Sent for approval. It will appear on User Images once it’s approved.');
    }
    redirect('/members-only/my-album#photo-' . $p['id']);
});

$router->post('/members-only/my-album/{id}/unshare', function (string $id) use ($requireMember, $albumDb, $ownPhoto) {
    csrf_check();
    $member = $requireMember();
    $db = $albumDb();
    $p = $ownPhoto($db, $member, $id);
    if (in_array($p['status'], ['pending', 'approved'], true)) {
        $db->setStatus($p['id'], 'private');
        flash($p['status'] === 'approved' ? 'Removed from User Images. It’s still in your album.' : 'No longer waiting for approval. It’s still in your album.');
    }
    redirect('/members-only/my-album#photo-' . $p['id']);
});

$router->post('/members-only/my-album/{id}/delete', function (string $id) use ($requireMember, $albumDb, $ownPhoto) {
    csrf_check();
    $member = $requireMember();
    $db = $albumDb();
    $p = $ownPhoto($db, $member, $id);
    $db->delete($p['id']);
    services()->albumStore()->remove($p['contact_id'], $p['file']);
    flash('Photo deleted' . ($p['status'] === 'approved' ? ' from your album and from User Images.' : '.'));
    redirect('/members-only/my-album');
});

/* ---------- User Images (shared) ---------- */

$router->get('/members-only/user-images', function () use ($requireActiveMember, $albumDb) {
    $requireActiveMember();
    $db = $albumDb();
    $per = 24;
    $total = $db->countStatus('approved');
    $pages = max(1, (int) ceil($total / $per));
    $page = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
    render('album-shared', [
        'title'  => 'User Images',
        'photos' => $db->withStatus('approved', $per, ($page - 1) * $per),
        'page'   => $page,
        'pages'  => $pages,
        'total'  => $total,
    ]);
});

/* ---------- The image files ---------- */

// Owner and reviewers see every photo; current members see approved ones.
$router->get('/album-photo/{id}/{size}', function (string $id, string $size) use ($albumDb) {
    $member = current_member();
    $p = $member && ctype_digit($id) && in_array($size, ['full', 'thumb'], true) ? $albumDb()->find((int) $id) : null;
    $allowed = $p && ($p['contact_id'] === (int) $member['id'] || can_review_photos($member)
        || ($p['status'] === 'approved' && is_active_member($member)));
    $path = $allowed ? services()->albumStore()->path($p['contact_id'], $p['file'], $size === 'thumb') : '';
    if (!$allowed || !is_file($path)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Not found';
        exit;
    }
    // A stored file never changes (an edit is a new upload), so it can be cached.
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . filesize($path));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=604800');
    header("Content-Security-Policy: default-src 'none'");
    readfile($path);
    exit;
});

/* ---------- Review (web masters for now: see can_review_photos) ---------- */

$router->get('/admin/photos', function () use ($requireReviewer, $albumDb) {
    $requireReviewer();
    $db = $albumDb();
    $tab = in_array($_GET['show'] ?? '', ['approved', 'denied'], true) ? $_GET['show'] : 'pending';
    render('admin-photos', [
        'title'    => 'Photo reviews',
        'tab'      => $tab,
        'photos'   => $db->withStatus($tab, 120),
        'counts'   => ['pending' => $db->countStatus('pending'), 'approved' => $db->countStatus('approved'), 'denied' => $db->countStatus('denied')],
        'requests' => $db->spaceRequests(),
        'quotaMb'  => (int) config('albums.quota_mb', 100),
    ]);
});

$router->post('/admin/photos/{id}/review', function (string $id) use ($requireReviewer, $albumDb) {
    csrf_check();
    $m = $requireReviewer();
    $db = $albumDb();
    $p = ctype_digit($id) ? $db->find((int) $id) : null;
    $decision = (string) ($_POST['decision'] ?? '');
    $back = '/admin/photos' . (in_array($_POST['tab'] ?? '', ['approved', 'denied'], true) ? '?show=' . $_POST['tab'] : '');
    if (!$p || !in_array($decision, ['approved', 'denied'], true)) {
        flash('That photo is no longer there.');
        redirect($back);
    }
    // The owner may have deleted or unshared it meanwhile.
    if ($p['status'] === 'private') {
        flash('The owner took that photo back, so it wasn’t changed.');
        redirect($back);
    }
    $db->setStatus($p['id'], $decision, strtolower((string) ($m['email'] ?? '')), (string) ($_POST['note'] ?? ''));
    flash($decision === 'approved' ? 'Approved: it’s on User Images.' : 'Not approved. The owner sees your note in their album.');
    redirect($back);
});

$router->post('/admin/photos/space/{contact}', function (string $contact) use ($requireReviewer, $albumDb) {
    csrf_check();
    $m = $requireReviewer();
    $db = $albumDb();
    $owner = ctype_digit($contact) ? $db->owner((int) $contact) : null;
    if (!$owner || $owner['request_mb'] === null) {
        flash('That request was already answered.');
        redirect('/admin/photos');
    }
    $grant = ($_POST['decision'] ?? '') === 'grant';
    $db->decideSpace($owner['contact_id'], $grant ? $owner['request_mb'] : null, strtolower((string) ($m['email'] ?? '')), (string) ($_POST['note'] ?? ''));
    flash($grant ? "{$owner['name']} now has " . human_bytes($owner['request_mb'] * 1048576) . '.' : "Turned down {$owner['name']}’s request.");
    redirect('/admin/photos');
});
