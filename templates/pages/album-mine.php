<?php
/** @var array $member @var bool $active @var array $photos @var int $used @var int $quota @var ?array $owner @var int $maxFile */
$pct = $quota > 0 ? min(100, round($used / $quota * 100)) : 100;
$full = $used >= $quota;
$options = array_values(array_filter((array) config('albums.request_options', []), fn ($o) => $o * 1048576 > $quota));
$asked = $owner['request_mb'] ?? null;
$day = fn (string $d) => $d ? date('M j, Y', strtotime($d)) : ''; ?>
<section class="page-head container" style="padding-bottom:24px">
    <p class="eyebrow"><a href="<?= url('/members-only') ?>">Members only</a></p>
    <h1>My photo album</h1>
    <p class="lead-dark">Only you can see the photos here. Share a photo and, once a club reviewer approves it, it appears on <a href="<?= url('/members-only/user-images') ?>">User Images</a> for other members, with your name under it.</p>
</section>

<section class="container album" style="padding-bottom:96px">
    <div class="album-top">
        <?php if ($active): ?>
            <form class="panel album-upload" method="post" action="<?= url('/members-only/my-album') ?>" enctype="multipart/form-data" data-album-upload data-busy="Adding photos…">
                <?= csrf_field() ?>
                <h2>Add photos</h2>
                <?php if ($full): ?>
                    <p class="form-error">Your album is full. Delete some photos or ask for more space.</p>
                <?php else: ?>
                    <div class="field">
                        <label for="a-photos">Photos</label>
                        <input id="a-photos" type="file" name="photos[]" accept="<?= e(NSXCA\Services\AlbumStore::acceptAttr()) ?>" multiple required>
                        <small class="muted">JPG, PNG, GIF or WebP, up to <?= human_bytes($maxFile) ?> each and 20 at a time. Large photos are resized to 2048 pixels, and location data from your camera is removed.</small>
                    </div>
                    <div class="field">
                        <label for="a-caption">Caption <span class="muted">(optional)</span></label>
                        <input id="a-caption" type="text" name="caption" maxlength="300" placeholder="Where, when, whose car">
                        <small class="muted">Used for every photo in this batch. You can change each one afterwards.</small>
                    </div>
                    <label class="check-row"><input type="checkbox" name="share" value="1" checked> Share on User Images once approved</label>
                    <div class="btn-row"><button class="btn btn-primary" type="submit">Add to my album</button></div>
                <?php endif; ?>
            </form>
        <?php else: ?>
            <div class="panel album-upload">
                <h2>Your membership has lapsed</h2>
                <p class="muted">You can still see and delete your photos. <a href="<?= url('/membership') ?>">Renew your membership</a> to add photos or share them.</p>
            </div>
        <?php endif; ?>

        <div class="panel album-space" id="space">
            <h2>Space</h2>
            <div class="album-meter" role="meter" aria-valuemin="0" aria-valuemax="<?= $quota ?>" aria-valuenow="<?= $used ?>" aria-label="Album space used">
                <span style="width: <?= $pct ?>%" class="<?= $pct >= 90 ? 'is-high' : '' ?>"></span>
            </div>
            <p><strong><?= human_bytes($used) ?></strong> of <?= human_bytes($quota) ?> used · <?= count($photos) ?> photo<?= count($photos) === 1 ? '' : 's' ?></p>
            <?php if ($asked): ?>
                <p class="muted">You asked for <?= human_bytes($asked * 1048576) ?> on <?= e($day($owner['requested_at'])) ?>. A reviewer will answer here.</p>
            <?php else: ?>
                <?php if (!empty($owner['decided_at']) && $owner['decision_note'] !== ''): ?>
                    <p class="muted">Reviewer’s note (<?= e($day($owner['decided_at'])) ?>): <?= e($owner['decision_note']) ?></p>
                <?php endif; ?>
                <?php if ($active && $options): ?>
                    <details class="album-request" <?= $full ? 'open' : '' ?>>
                        <summary>Ask for more space</summary>
                        <form method="post" action="<?= url('/members-only/my-album/request-space') ?>">
                            <?= csrf_field() ?>
                            <div class="field">
                                <label for="a-mb">How much space would you like in total?</label>
                                <select id="a-mb" name="mb">
                                    <?php foreach ($options as $o): ?><option value="<?= $o ?>"><?= human_bytes($o * 1048576) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="a-note">What’s it for? <span class="muted">(optional)</span></label>
                                <textarea id="a-note" name="note" rows="2" maxlength="500" placeholder="For example: photos from NSXPO"></textarea>
                            </div>
                            <button class="btn btn-ghost btn-sm" type="submit">Send request</button>
                        </form>
                    </details>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$photos): ?>
        <div class="panel album-empty">
            <p>No photos yet.<?= $active ? ' Add some above.' : '' ?></p>
        </div>
    <?php else: ?>
        <ul class="album-grid album-grid-mine">
            <?php foreach ($photos as $p): $base = '/members-only/my-album/' . $p['id']; ?>
                <li class="album-card" id="photo-<?= $p['id'] ?>">
                    <a class="album-thumb" href="<?= url('/album-photo/' . $p['id'] . '/full') ?>" data-lightbox data-caption="<?= e($p['caption']) ?>">
                        <img src="<?= url('/album-photo/' . $p['id'] . '/thumb') ?>" alt="<?= e($p['caption'] ?: 'Photo') ?>" loading="lazy" width="<?= $p['width'] ?>" height="<?= $p['height'] ?>">
                    </a>
                    <div class="album-card-body">
                        <?= partial('partials/album-status', ['p' => $p]) ?>
                        <?php if ($p['status'] === 'denied' && $p['note'] !== ''): ?>
                            <p class="album-note">Reviewer’s note: <?= e($p['note']) ?></p>
                        <?php endif; ?>
                        <form class="album-caption" method="post" action="<?= url($base . '/caption') ?>">
                            <?= csrf_field() ?>
                            <label class="sr-only" for="c-<?= $p['id'] ?>">Caption</label>
                            <input id="c-<?= $p['id'] ?>" type="text" name="caption" maxlength="300" value="<?= e($p['caption']) ?>" placeholder="Add a caption">
                            <button class="btn btn-ghost btn-sm" type="submit">Save</button>
                        </form>
                        <div class="album-actions">
                            <?php if ($active && in_array($p['status'], ['private', 'denied'], true)): ?>
                                <form method="post" action="<?= url($base . '/share') ?>"><?= csrf_field() ?><button class="link-btn" type="submit"><?= $p['status'] === 'denied' ? 'Send for approval again' : 'Share on User Images' ?></button></form>
                            <?php elseif ($p['status'] === 'pending'): ?>
                                <form method="post" action="<?= url($base . '/unshare') ?>"><?= csrf_field() ?><button class="link-btn" type="submit">Don’t share</button></form>
                            <?php elseif ($p['status'] === 'approved'): ?>
                                <form method="post" action="<?= url($base . '/unshare') ?>"><?= csrf_field() ?><button class="link-btn" type="submit">Remove from User Images</button></form>
                            <?php endif; ?>
                            <form method="post" action="<?= url($base . '/delete') ?>" data-confirm="Delete this photo? This can’t be undone."><?= csrf_field() ?><button class="link-btn link-danger" type="submit">Delete</button></form>
                        </div>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
