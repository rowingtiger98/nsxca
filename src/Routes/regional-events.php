<?php
declare(strict_types=1);

/**
 * Member-submitted regional events (see NSXCA\Services\WildApricot\RegionalEvents).
 *
 *   /events/new                  the one form for creating a regional event, used
 *                                by every button and link (?region=slug picks the
 *                                region in advance; otherwise it's the member's own
 *                                region). Active members only. The event is created
 *                                in Wild Apricot hidden, and the region's
 *                                representative is emailed.
 *   /regions/{slug}/events/new   old address: forwards to /events/new?region={slug}
 *   /admin/events                the "Regional events" tool: representatives
 *                                see their regions, web admins see all. They
 *                                approve, edit and delete.
 *
 * Required from public/index.php after src/Routes/regions.php, whose closures
 * ($requireMember, $requireTools, $findPublicRegion, $publicRegions) it uses.
 */

use NSXCA\Services\WildApricot\RegionalEvents;

/** @var NSXCA\Router $router */

// Region slugs member $m may manage events for: all for web admins; for a
// representative, the regions whose rep email is their login email (the same
// rule that lets them edit the region page).
$eventRegionsFor = function (array $m) use ($publicRegions): array {
    $out = [];
    foreach ($publicRegions() as $r) {
        if (can_manage_all_events($m) || (is_region_rep($m) && $r['email'] && strcasecmp($r['email'], trim((string) $m['email'])) === 0)) {
            $out[$r['slug']] = $r;
        }
    }
    return $out;
};

$regionalEvents = function (): RegionalEvents {
    return services()->regionalEvents();
};

// "Sat Mar 6, 2027, 9:00 AM – 12:00 PM (Eastern)" for emails.
$whenText = function (array $f): string {
    $tz = new DateTimeZone(RegionalEvents::ZONES[$f['zone']][2]);
    $s = new DateTimeImmutable($f['start_date'] . ' ' . $f['start_time'], $tz);
    $e = new DateTimeImmutable($f['end_date'] . ' ' . $f['end_time'], $tz);
    $end = $s->format('Y-m-d') === $e->format('Y-m-d') ? $e->format('g:i A') : $e->format('D M j, Y, g:i A');
    return $s->format('D M j, Y, g:i A') . ' – ' . $end . ' (' . RegionalEvents::ZONES[$f['zone']][0] . ' time)';
};

// Web admins who get submissions for regions without a representative (config mail.admins).
$adminEmails = function (): array {
    $raw = config('mail')['admins'] ?? '';
    $list = is_array($raw) ? $raw : preg_split('/[\s,;]+/', (string) $raw);
    return array_values(array_filter(array_map('trim', $list), fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL)));
};

// The member's own region slug (from their Wild Apricot "Region" field), if it's one of ours.
$homeRegion = function (array $m) use ($content, $publicRegions): ?string {
    $r = $content()->region((string) ($m['region'] ?? ''));
    return $r && in_array($r['slug'], array_column($publicRegions(), 'slug'), true) ? $r['slug'] : null;
};

// Link to the event form, with the region picked in advance when known.
$newEventUrl = fn (?string $region = null): string => '/events/new' . ($region ? '?region=' . rawurlencode($region) : '');

$renderEventForm = function (array $f, array $errors = [], int $status = 200, bool $inactive = false) use ($publicRegions): void {
    $regions = [];
    foreach ($publicRegions() as $r) {
        $regions[$r['slug']] = $r;
    }
    render('region-event-new', ['title' => 'Create a regional event', 'regions' => $regions, 'f' => $f,
        'errors' => $errors, 'inactive' => $inactive], $status);
};

/* ---------- Members: create a regional event (one form for every path) ---------- */

$router->get('/regions/{slug}/events/new', function (string $slug) use ($newEventUrl) {
    redirect($newEventUrl(NSXCA\Repositories\Regions::slug($slug)));
});

$router->get('/events/new', function () use ($requireMember, $renderEventForm, $homeRegion, $findPublicRegion) {
    $m = $requireMember();
    $asked = $findPublicRegion((string) ($_GET['region'] ?? ''));
    $region = $asked['slug'] ?? $homeRegion($m) ?? '';
    $f = RegionalEvents::blank($region) + ['region' => $region];
    $renderEventForm($f, [], is_active_member($m) ? 200 : 403, !is_active_member($m));
});

$router->post('/events/new', function () use ($findPublicRegion, $requireMember, $renderEventForm, $regionalEvents, $whenText, $adminEmails) {
    csrf_check();
    $m = $requireMember();
    if (!is_active_member($m)) {   // checked again here, not just on the form page
        $renderEventForm(RegionalEvents::blank('') + ['region' => ''], [], 403, true);
        return;
    }
    [$f, $errors] = RegionalEvents::validate($_POST);
    $region = $findPublicRegion((string) ($_POST['region'] ?? ''));
    $f['region'] = $region['slug'] ?? '';
    if (!$region) {
        $errors['region'] = 'Choose the region the event is in.';
    }
    // At most 5 submissions a day per member session.
    $recent = array_filter((array) ($_SESSION['event_submits'] ?? []), fn ($t) => $t > time() - 86400);
    if (count($recent) >= 5) {
        $errors['form'] = 'You’ve submitted several events today. Please try again tomorrow, or contact your representative.';
    }
    if ($errors) {
        $renderEventForm($f, $errors, 422);
        return;
    }

    try {
        $id = $regionalEvents()->create($f, $region['slug'], $m['id']);
    } catch (Throwable $ex) {
        error_log('[regional-events] create failed: ' . $ex->getMessage());
        $renderEventForm($f, ['form' => 'Sorry, the event couldn’t be saved right now. Please try again in a few minutes.'], 500);
        return;
    }
    $recent[] = time();
    $_SESSION['event_submits'] = array_values($recent);

    $to = $region['email'] ? [$region['email']] : $adminEmails();
    $who = trim($m['first_name'] . ' ' . ($m['last_name'] ?? ''));
    $body = ($region['email'] ? '' : "The {$region['name']} region has no representative, so this came to the web admins.\n\n")
        . "{$who} submitted a new {$region['name']} event. It's in Wild Apricot but hidden until it's approved.\n\n"
        . "Event:  {$f['name']}\n"
        . 'When:   ' . $whenText($f) . "\n"
        . 'Where:  ' . implode(', ', array_filter([$f['venue'], $f['street'], $f['city'], $f['state']])) . "\n"
        . 'Sign-ups: ' . ($f['rsvp'] ? 'free RSVP' . ($f['limit'] !== '' ? ", limit {$f['limit']}" : ', no limit') : 'none') . "\n\n"
        . $f['description'] . "\n\n"
        . "Submitted by: {$who} <{$m['email']}>, member #{$m['id']}\n\n"
        . 'Approve, edit or delete it here (log in first): ' . absolute_url('/admin/events') . "\n\n"
        . "-- \nReply to this email to answer {$who} directly.\n";
    $sent = false;
    foreach ($to as $addr) {
        $sent = services()->mailer()->send($addr, "[NSXCA {$region['name']}] New event waiting for approval: {$f['name']}", $body, $m['email'], $who) || $sent;
    }
    if (!$sent) {
        error_log("[regional-events] event {$id} ({$region['slug']}) created, but no approval email went out (no rep or admin address, or mail failed)");
    }
    error_log("[regional-events] event {$id} submitted for {$region['slug']} by member {$m['id']}");
    flash('Thanks! Your event was sent to the ' . ($region['rep'] ? $region['name'] . ' representative' : 'club') . ' for approval. You’ll get an email when it’s approved.');
    redirect('/regions/' . $region['slug']);
});

/* ---------- Regional events tool ---------- */

// The event, if member $m may manage it; renders 404 and exits otherwise.
$manageableEvent = function (array $m, string $id) use ($eventRegionsFor, $regionalEvents): array {
    $ev = ctype_digit($id) ? $regionalEvents()->find((int) $id) : null;
    if (!$ev || !$ev['site'] || !isset($eventRegionsFor($m)[$ev['region'] ?? ''])) {
        render('404', ['title' => 'Event not found'], 404);
        exit;
    }
    return $ev;
};

$router->get('/admin/events', function () use ($requireTools, $eventRegionsFor, $regionalEvents) {
    $m = $requireTools();
    $regions = $eventRegionsFor($m);
    $events = [];
    $error = null;
    if ($regions) {
        try {
            $events = $regionalEvents()->list(can_manage_all_events($m) ? null : array_keys($regions));
        } catch (Throwable $ex) {
            error_log('[regional-events] list failed: ' . $ex->getMessage());
            $error = 'Couldn’t load events from Wild Apricot right now. Please try again in a few minutes.';
        }
    }
    render('admin-events', ['title' => 'Regional events', 'regions' => $regions, 'events' => $events, 'error' => $error, 'isAdmin' => can_manage_all_events($m)]);
});

$router->get('/admin/events/{id}', function (string $id) use ($requireTools, $manageableEvent, $eventRegionsFor) {
    $m = $requireTools();
    $ev = $manageableEvent($m, $id);
    render('admin-event-edit', ['title' => 'Edit event', 'ev' => $ev, 'f' => $ev['form'], 'region' => $ev['region'],
        'errors' => [], 'regions' => $eventRegionsFor($m), 'isAdmin' => can_manage_all_events($m)]);
});

$router->post('/admin/events/{id}', function (string $id) use ($requireTools, $manageableEvent, $eventRegionsFor, $regionalEvents) {
    csrf_check();
    $m = $requireTools();
    $ev = $manageableEvent($m, $id);
    $regions = $eventRegionsFor($m);
    [$f, $errors] = RegionalEvents::validate($_POST);
    $region = (string) ($_POST['region'] ?? $ev['region']);
    if (!isset($regions[$region])) {
        $errors['region'] = 'Choose one of your regions.';
        $region = $ev['region'];
    }
    if (!$errors) {
        try {
            $regionalEvents()->update($ev['id'], $f, $region !== $ev['region'] ? $region : null);
            error_log("[regional-events] event {$ev['id']} edited by member {$m['id']}");
            flash('Saved “' . $f['name'] . '”.');
            redirect('/admin/events');
        } catch (Throwable $ex) {
            error_log('[regional-events] update failed: ' . $ex->getMessage());
            $errors['form'] = 'Couldn’t save to Wild Apricot right now. Please try again in a few minutes.';
        }
    }
    render('admin-event-edit', ['title' => 'Edit event', 'ev' => $ev, 'f' => $f, 'region' => $region,
        'errors' => $errors, 'regions' => $regions, 'isAdmin' => can_manage_all_events($m)], 422);
});

$router->post('/admin/events/{id}/approve', function (string $id) use ($requireTools, $manageableEvent, $regionalEvents) {
    csrf_check();
    $m = $requireTools();
    $ev = $manageableEvent($m, $id);
    if (!$ev['pending']) {
        redirect('/admin/events');
    }
    try {
        $regionalEvents()->approve($ev['id']);
    } catch (Throwable $ex) {
        error_log('[regional-events] approve failed: ' . $ex->getMessage());
        flash('Couldn’t approve “' . $ev['name'] . '” in Wild Apricot right now. Please try again in a few minutes.');
        redirect('/admin/events');
    }
    error_log("[regional-events] event {$ev['id']} approved by member {$m['id']}");
    $mailed = false;
    if ($who = $regionalEvents()->contact($ev['submitter'])) {
        $mailed = services()->mailer()->send($who['email'], "Your NSXCA event is approved: {$ev['name']}",
            "Hi {$who['name']},\n\nGood news: your event “{$ev['name']}” has been approved and is now on the NSXCA website:\n\n"
            . absolute_url('/events/' . $ev['id']) . "\n\n"
            . ($ev['rsvp'] ? "Free sign-ups are open, and Wild Apricot will email you as people sign up.\n\n" : '')
            . "Thanks for organizing!\n\n-- \nNSX Club of America\n",
            $m['email'], trim($m['first_name'] . ' ' . ($m['last_name'] ?? '')));
    }
    flash('Approved “' . $ev['name'] . '”. It’s now on the site' . ($mailed ? ', and the member who submitted it has been emailed.' : '. (No email address on file for the member who submitted it, so they weren’t emailed.)'));
    redirect('/admin/events');
});

$router->post('/admin/events/{id}/delete', function (string $id) use ($requireTools, $manageableEvent, $regionalEvents) {
    csrf_check();
    $m = $requireTools();
    $ev = $manageableEvent($m, $id);
    $note = trim(mb_substr((string) ($_POST['note'] ?? ''), 0, 1000));
    try {
        $regionalEvents()->delete($ev['id']);
    } catch (Throwable $ex) {
        error_log('[regional-events] delete failed: ' . $ex->getMessage());
        flash('Couldn’t delete “' . $ev['name'] . '” in Wild Apricot right now. Please try again in a few minutes.');
        redirect('/admin/events');
    }
    error_log("[regional-events] event {$ev['id']} deleted by member {$m['id']}");
    $me = trim($m['first_name'] . ' ' . ($m['last_name'] ?? ''));
    $mailed = false;
    if ($who = $regionalEvents()->contact($ev['submitter'])) {
        $what = $ev['pending'] ? 'wasn’t approved' : 'has been removed from the NSXCA website';
        $mailed = services()->mailer()->send($who['email'], 'Your NSXCA event ' . ($ev['pending'] ? 'wasn’t approved' : 'was removed') . ": {$ev['name']}",
            "Hi {$who['name']},\n\nYour event “{$ev['name']}” {$what}.\n\n"
            . ($note !== '' ? "Message from {$me}:\n{$note}\n\n" : '')
            . "Reply to this email if you have questions.\n\n-- \nNSX Club of America\n",
            $m['email'], $me);
    }
    flash('Deleted “' . $ev['name'] . '”' . ($mailed ? ' and emailed the member who submitted it.' : '. (No email address on file for the member who submitted it, so they weren’t emailed.)'));
    redirect('/admin/events');
});
