<?php
/** @var string $tab @var array $photos @var array $counts @var array $requests @var int $quotaMb */
$day = fn (string $d) => $d ? date('M j, Y', strtotime($d)) : '';
$tabs = ['pending' => 'Waiting', 'approved' => 'On User Images', 'denied' => 'Not approved']; ?>
<section class="page-head container" style="padding-bottom:24px">
    <p class="eyebrow"><a href="<?= url('/account#admin-tools') ?>">My NSXCA Admin Tools</a></p>
    <h1>Photo reviews</h1>
    <p class="lead-dark">Members’ photos waiting to go on <a href="<?= url('/members-only/user-images') ?>">User Images</a>, and requests for more album space. A note you add when you don’t approve a photo is shown to its owner.</p>
</section>

<section class="container album" style="padding-bottom:96px">
    <?php if ($requests): ?>
        <div class="panel album-requests">
            <h2>Requests for more space</h2>
            <ul>
                <?php foreach ($requests as $r): ?>
                    <li>
                        <div>
                            <strong><?= e($r['name'] ?: $r['email']) ?></strong>
                            <span class="muted">asked for <?= human_bytes($r['request_mb'] * 1048576) ?> on <?= e($day($r['requested_at'])) ?>.
                                Uses <?= human_bytes($r['used']) ?> of <?= human_bytes((($r['quota_mb'] ?? null) ?? $quotaMb) * 1048576) ?>.</span>
                            <?php if ($r['request_note'] !== ''): ?><p class="album-note">“<?= e($r['request_note']) ?>”</p><?php endif; ?>
                        </div>
                        <form method="post" action="<?= url('/admin/photos/space/' . $r['contact_id']) ?>" class="album-review">
                            <?= csrf_field() ?>
                            <label class="sr-only" for="sn-<?= $r['contact_id'] ?>">Note to the member</label>
                            <input id="sn-<?= $r['contact_id'] ?>" type="text" name="note" maxlength="300" placeholder="Note to the member (optional)">
                            <button class="btn btn-primary btn-sm" type="submit" name="decision" value="grant">Give <?= human_bytes($r['request_mb'] * 1048576) ?></button>
                            <button class="btn btn-ghost btn-sm" type="submit" name="decision" value="deny">Turn down</button>
                        </form>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <nav class="album-tabs" aria-label="Photos">
        <?php foreach ($tabs as $k => $label): ?>
            <a href="<?= url('/admin/photos' . ($k === 'pending' ? '' : '?show=' . $k)) ?>" class="<?= $tab === $k ? 'is-active' : '' ?>" <?= $tab === $k ? 'aria-current="page"' : '' ?>><?= $label ?> <span class="album-count"><?= $counts[$k] ?></span></a>
        <?php endforeach; ?>
    </nav>

    <?php if (!$photos): ?>
        <div class="panel album-empty"><p><?= $tab === 'pending' ? 'Nothing waiting for review.' : 'No photos here.' ?></p></div>
    <?php else: ?>
        <ul class="album-grid album-grid-review">
            <?php foreach ($photos as $p): ?>
                <li class="album-card">
                    <a class="album-thumb" href="<?= url('/album-photo/' . $p['id'] . '/full') ?>" data-lightbox data-caption="<?= e(trim($p['caption'] . ' · ' . ($p['credit'] ?: 'Member'), ' ·')) ?>">
                        <img src="<?= url('/album-photo/' . $p['id'] . '/thumb') ?>" alt="<?= e($p['caption'] ?: 'Photo') ?>" loading="lazy" width="<?= $p['width'] ?>" height="<?= $p['height'] ?>">
                    </a>
                    <div class="album-card-body">
                        <p class="album-credit"><?= e($p['credit'] ?: 'Unknown member') ?> · <?= e($day($p['uploaded_at'])) ?></p>
                        <p class="album-caption-text"><?= $p['caption'] !== '' ? e($p['caption']) : '<span class="muted">No caption</span>' ?></p>
                        <?php if ($tab !== 'pending' && $p['reviewed_by'] !== ''): ?>
                            <p class="album-note"><?= $tab === 'approved' ? 'Approved' : 'Not approved' ?> by <?= e($p['reviewed_by']) ?> on <?= e($day($p['reviewed_at'])) ?><?= $p['note'] !== '' ? ': “' . e($p['note']) . '”' : '' ?></p>
                        <?php endif; ?>
                        <form method="post" action="<?= url('/admin/photos/' . $p['id'] . '/review') ?>" class="album-review">
                            <?= csrf_field() ?>
                            <input type="hidden" name="tab" value="<?= e($tab) ?>">
                            <?php if ($tab !== 'denied'): ?>
                                <label class="sr-only" for="n-<?= $p['id'] ?>">Reason, if you don’t approve it</label>
                                <input id="n-<?= $p['id'] ?>" type="text" name="note" maxlength="300" placeholder="Reason, if not approved (owner sees it)">
                            <?php endif; ?>
                            <?php if ($tab !== 'approved'): ?>
                                <button class="btn btn-primary btn-sm" type="submit" name="decision" value="approved">Approve</button>
                            <?php endif; ?>
                            <?php if ($tab !== 'denied'): ?>
                                <button class="btn btn-ghost btn-sm" type="submit" name="decision" value="denied"><?= $tab === 'approved' ? 'Take off User Images' : 'Don’t approve' ?></button>
                            <?php endif; ?>
                        </form>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
