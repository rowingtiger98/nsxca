<?php
/** @var array $regions slug => region view (the regions this person manages) @var array $events @var ?string $error @var bool $isAdmin */
$byRegion = [];
foreach ($events as $ev) {
    $byRegion[$ev['region']][] = $ev;
}
$pendingCount = count(array_filter($events, fn ($ev) => $ev['pending']));
$when = function (array $ev): string {
    $s = new DateTimeImmutable($ev['start']);
    $e = new DateTimeImmutable($ev['end']);
    return $s->format('D M j, Y, g:i A') . ($s->format('Y-m-d') === $e->format('Y-m-d') ? '–' . $e->format('g:i A') : ' to ' . $e->format('M j'));
}; ?>
<section class="page-head container" style="padding-bottom:28px">
    <p class="eyebrow"><a href="<?= url('/account#admin-tools') ?>">My NSXCA Admin Tools</a></p>
    <h1>Regional events</h1>
    <p class="lead-dark">
        <?php if (!$regions): ?>
            You’re not the representative of a region yet.
        <?php elseif ($pendingCount): ?>
            <?= $pendingCount ?> event<?= $pendingCount === 1 ? ' is' : 's are' ?> waiting for approval.
        <?php else: ?>
            Nothing is waiting for approval.
        <?php endif; ?>
        <?= $isAdmin ? 'You can manage events in every region.' : '' ?>
    </p>
</section>

<section class="container" style="padding-bottom:88px">
    <?php if ($error): ?><div class="form-error"><?= e($error) ?></div><?php endif; ?>

    <?php if (!$regions): ?>
        <div class="panel"><p class="muted">Ask a site administrator to choose you as the representative on your region. Your board Contact email must be the email you log in with.</p></div>
    <?php endif; ?>

    <?php
    $empty = array_diff_key($regions, $byRegion);
    foreach (array_intersect_key($regions, $byRegion) as $slug => $r): $list = $byRegion[$slug]; ?>
        <div class="panel event-admin-region">
            <div class="event-admin-head">
                <h2><?= e($r['name']) ?></h2>
                <a class="link-line" href="<?= url('/regions/' . $slug) ?>">Region page</a>
            </div>
            <?php foreach ($list as $ev): ?>
                <article class="event-admin <?= $ev['pending'] ? 'is-pending' : '' ?>">
                    <div class="event-admin-main">
                        <div class="eyebrow-row">
                            <?php if ($ev['pending']): ?>
                                <span class="tag tag-warn">Waiting for approval</span>
                            <?php elseif ($ev['hidden']): ?>
                                <span class="tag">Hidden in Wild Apricot</span>
                            <?php else: ?>
                                <span class="tag tag-open">On the site</span>
                            <?php endif; ?>
                            <?php if ($ev['open'] || ($ev['pending'] && $ev['rsvp'])): ?>
                                <span class="tag">Free RSVP<?= $ev['limit'] ? ', limit ' . $ev['limit'] : '' ?></span>
                            <?php endif; ?>
                        </div>
                        <h3><?= $ev['pending'] || $ev['hidden'] ? e($ev['name']) : '<a href="' . url('/events/' . $ev['id']) . '">' . e($ev['name']) . '</a>' ?></h3>
                        <p class="meta"><?= icon('calendar') ?> <?= e($when($ev)) ?></p>
                        <?php if ($ev['location'] !== ''): ?><p class="meta"><?= icon('pin') ?> <?= e($ev['location']) ?></p><?php endif; ?>
                        <?php if (!$ev['pending'] && $ev['open']): ?><p class="meta"><?= icon('users') ?> <?= $ev['going'] ?> signed up</p><?php endif; ?>
                    </div>
                    <div class="event-admin-actions">
                        <?php if ($ev['site']): ?>
                            <?php if ($ev['pending']): ?>
                                <form method="post" action="<?= url('/admin/events/' . $ev['id'] . '/approve') ?>">
                                    <?= csrf_field() ?>
                                    <button class="btn btn-primary btn-sm" type="submit"><?= icon('check') ?> Approve</button>
                                </form>
                            <?php endif; ?>
                            <a class="btn btn-ghost btn-sm" href="<?= url('/admin/events/' . $ev['id']) ?>">Edit</a>
                            <details class="event-delete">
                                <summary class="btn btn-ghost btn-sm">Delete</summary>
                                <form method="post" action="<?= url('/admin/events/' . $ev['id'] . '/delete') ?>">
                                    <?= csrf_field() ?>
                                    <label for="note-<?= $ev['id'] ?>">Message to the member who submitted it <span class="muted">(optional)</span></label>
                                    <textarea id="note-<?= $ev['id'] ?>" name="note" rows="3" maxlength="1000" placeholder="<?= $ev['pending'] ? 'e.g. This clashes with the region’s spring drive. Could you pick another date?' : '' ?>"></textarea>
                                    <button class="btn btn-danger btn-sm" type="submit">Delete this event</button>
                                    <p class="note">This removes it from Wild Apricot<?= $ev['going'] ? ', including its ' . $ev['going'] . ' sign-up' . ($ev['going'] === 1 ? '' : 's') : '' ?>. It can’t be undone.</p>
                                </form>
                            </details>
                        <?php else: ?>
                            <p class="note">Created in Wild Apricot. Edit it there.</p>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>

    <?php if ($empty): ?>
        <p class="muted event-admin-empty">No upcoming events in
            <?= implode(', ', array_map(fn ($slug, $r) => '<a href="' . url('/regions/' . $slug) . '">' . e($r['name']) . '</a>', array_keys($empty), $empty)) ?>.</p>
    <?php endif; ?>
</section>
