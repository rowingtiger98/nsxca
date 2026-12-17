<?php
/** @var array $member @var array $regs @var ?array $region @var array $photos @var int $maxPhotoBytes @var ?array $raw @var ?array $adminTools */
$fmt = function (?string $d, string $f): string {
    if (!$d) { return '—'; }
    if (preg_match('/^\d{4}$/', $d)) { return $d; }   // just a year: PHP would read "1999" as a time
    try { return (new DateTimeImmutable($d))->format($f); } catch (Exception) { return $d; }
};
$active = is_active_member($member);
?>
<section class="page-head container" style="padding-bottom:28px">
    <p class="eyebrow">My account</p>
    <h1>Hi, <?= e($member['first_name']) ?></h1>
    <p><span class="status-pill <?= $active ? '' : 'is-lapsed' ?>"><?= e($member['status']) ?> member</span></p>
</section>

<section class="container account-grid" style="padding-bottom: 88px">
    <div class="panel">
        <h3>Membership</h3>
        <dl class="kv">
            <dt>Level</dt><dd><?= e($member['level']) ?></dd>
            <dt>Member since</dt><dd><?= e($fmt($member['member_since'], 'F Y')) ?></dd>
            <dt>Renews</dt><dd><?= e($fmt($member['renewal_due'], 'M j, Y')) ?><?= !empty($member['renewal_type']) ? ' <small class="muted">(' . e($member['renewal_type']) . ')</small>' : '' ?></dd>
            <?php if (!empty($member['member_number'])): ?><dt>Member number</dt><dd><?= e($member['member_number']) ?></dd><?php endif; ?>
            <dt>Region</dt><dd><?= $region ? '<a href="' . url('/regions/' . $region['slug']) . '">' . e($region['name']) . '</a>' : e($member['region'] ?? '—') ?></dd>
            <dt>Email</dt><dd><?= e($member['email']) ?></dd>
        </dl>
        <?php if (empty($member['profile'])): /* no profile panel to hold the button */ ?>
            <div class="btn-row" style="margin-top:20px">
                <a class="btn btn-primary btn-sm" href="<?= url('/account/profile') ?>">Edit profile</a>
            </div>
        <?php endif; ?>
    </div>

    <div class="panel">
        <h3>My events</h3>
        <?php if ($regs): ?>
            <ul class="reg-list">
                <?php foreach ($regs as $r): ?>
                    <li>
                        <div><a href="<?= url('/events/' . $r['slug']) ?>"><?= e($r['name']) ?></a><br><small class="muted"><?= e(date_range($r['start'], $r['end'])) ?></small></div>
                        <span class="tag <?= $r['reg_status'] === 'Confirmed' ? 'tag-open' : '' ?>"><?= e($r['reg_status']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="muted">No registrations yet.</p>
        <?php endif; ?>
        <a class="link-arrow" href="<?= url('/events') ?>">Find events <?= icon('arrow') ?></a>
    </div>

    <?php if (!empty($member['profile'])): ?>
        <div class="panel span-2">
            <h3>My NSXCA profile</h3>
            <?php foreach ($member['profile'] as $sec): ?>
                <?php if (count($member['profile']) > 1): ?><h4 class="profile-section"><?= e($sec['title']) ?></h4><?php endif; ?>
                <dl class="kv profile-grid">
                    <?php foreach ($sec['rows'] as $label => $value): ?>
                        <div><dt><?= e($label) ?></dt><dd><?= nl2br(e($value)) ?></dd></div>
                    <?php endforeach; ?>
                </dl>
            <?php endforeach; ?>
            <div class="btn-row" style="margin-top:20px">
                <a class="btn btn-primary btn-sm" href="<?= url('/account/profile') ?>">Edit profile</a>
            </div>
            <p class="note">Edit profile changes your contact details. Anything else can be changed on <a href="<?= e($member['profile_url'] ?? '#') ?>" target="_blank" rel="noopener">nsxca.org</a>.</p>
        </div>
    <?php endif; ?>

    <?php if (!empty($adminTools)): ?>
        <div class="panel span-2" id="admin-tools">
            <h3>My NSXCA Admin Tools</h3>
            <?php if ($roles = role_labels($member)): ?>
                <p class="muted my-roles">Your roles: <?= e(implode(', ', $roles)) ?></p>
            <?php endif; ?>
            <?= partial('partials/admin-tools', $adminTools) ?>
        </div>
    <?php endif; ?>

    <div class="panel span-2">
        <h3>My garage</h3>
        <div class="garage">
            <?php foreach ($member['cars'] as $c): ?>
                <div class="car-card">
                    <img src="<?= asset('img/' . $c['image']) ?>" alt="">
                    <b><?= e(trim(($c['year'] ?? '') . ' ' . $c['model'])) ?></b>
                    <small><?= e(implode(' · ', array_filter([$c['color'] ?? null, !empty($c['interior']) ? $c['interior'] . ' interior' : null]))) ?></small>
                </div>
            <?php endforeach; ?>
            <a class="car-card add" href="<?= url('/account/profile#my-nsx') ?>"><?= $member['cars'] ? 'Edit my NSX' : '+ Add my NSX' ?></a>
        </div>
        <?php if (!empty($member['car_notes'])): ?>
            <p class="car-notes"><?= nl2br(e($member['car_notes'])) ?></p>
        <?php endif; ?>
    </div>

    <div class="panel span-2" id="photos">
        <h3><?= icon('image') ?> Send photos to NSX Driver</h3>
        <?php if (!$active): ?>
            <p class="muted">Photo submissions are open to current members. Your membership status is <b><?= e($member['status']) ?></b>.</p>
            <a class="btn btn-primary btn-sm" href="<?= url('/membership') ?>">Renew membership</a>
        <?php else: ?>
            <p class="muted">Got a great shot of your NSX, a drive or an event? Send it to the magazine editors. JPG, PNG, GIF or WebP, up to <?= (int) round($maxPhotoBytes / 1048576) ?> MB each. By sending a photo you confirm you took it and are happy for the NSXCA to publish it.</p>
            <form class="uploader" method="post" action="<?= url('/account/photos') ?>" enctype="multipart/form-data" data-uploader data-max-bytes="<?= (int) $maxPhotoBytes ?>">
                <?= csrf_field() ?>
                <label class="dropzone">
                    <input type="file" name="photos[]" accept="<?= e(NSXCA\Services\PhotoStore::acceptAttr()) ?>" multiple>
                    <span class="dropzone-icon"><?= icon('upload') ?></span>
                    <b>Drag photos here or <u>browse</u></b>
                    <small class="muted" data-chosen>No photos chosen</small>
                </label>
                <div class="field" style="margin:14px 0 0"><label for="caption">Caption <span class="muted">(optional, applies to this batch)</span></label>
                    <input id="caption" name="caption" maxlength="500" placeholder="e.g. Tail of the Dragon, NSXPO 2026"></div>
                <div class="btn-row" style="margin-top:14px"><button class="btn btn-primary" type="submit"><?= icon('upload') ?> Send photos</button></div>
                <ul class="upload-status" data-status aria-live="polite"></ul>
            </form>
        <?php endif; ?>

        <h4 class="photo-head">Your submissions <span class="muted" data-photo-count>(<?= count($photos) ?>)</span></h4>
        <div class="photo-grid" data-photo-grid>
            <?php foreach ($photos as $p): ?>
                <figure class="photo">
                    <img src="<?= url('/account/photos/' . $p['id']) ?>" alt="<?= e($p['caption'] ?: $p['original']) ?>" loading="lazy">
                    <figcaption>
                        <span title="<?= e($p['original']) ?>"><?= e($p['caption'] ?: $p['original']) ?></span>
                        <small class="muted"><?= e((new DateTimeImmutable($p['uploaded_at']))->format('M j, Y')) ?></small>
                    </figcaption>
                    <form method="post" action="<?= url('/account/photos/' . $p['id'] . '/delete') ?>">
                        <?= csrf_field() ?>
                        <button class="photo-remove" type="submit" aria-label="Remove <?= e($p['original']) ?>"><?= icon('close') ?></button>
                    </form>
                </figure>
            <?php endforeach; ?>
        </div>
        <p class="muted" data-photo-empty <?= $photos ? 'hidden' : '' ?>>Nothing sent yet.</p>
    </div>

    <div class="panel">
        <h3>NSX Driver archive</h3>
        <p class="muted">Past issues of the magazine, available to members.</p>
        <a class="btn btn-ghost btn-sm" href="#"><?= icon('book') ?> Browse issues (placeholder)</a>
    </div>
    <div class="panel">
        <h3>Classifieds</h3>
        <p class="muted">Buy and sell cars and parts with other members.</p>
        <a class="btn btn-ghost btn-sm" href="<?= url('/classifieds') ?>"><?= icon('tag') ?> View listings</a>
    </div>

    <?php if ($raw !== null): ?>
        <div class="panel span-2 debug-panel">
            <h3>Raw Wild Apricot profile <span class="tag">debug_profile is on</span></h3>
            <p class="muted">Only you can see this: it's your own record as Wild Apricot returns it, used to map fields into the profile. Turn <code>debug_profile</code> off when done.</p>
            <?php if (isset($raw['_error'])): ?>
                <div class="form-error"><?= e($raw['_error']) ?></div>
            <?php else: ?>
                <table class="debug-table">
                    <thead><tr><th>Field</th><th>System code</th><th>Value</th></tr></thead>
                    <tbody>
                    <?php foreach ($raw['FieldValues'] ?? [] as $f): ?>
                        <tr><td><?= e($f['FieldName']) ?></td><td><code><?= e($f['SystemCode'] ?? '') ?></code></td>
                            <td><?= e(is_scalar($f['Value']) || $f['Value'] === null ? var_export($f['Value'], true) : json_encode($f['Value'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <details open><summary>Layout, safe to share (names only, no values)</summary>
                    <pre><?= e(NSXCA\Services\WildApricot\WaMemberService::layout($raw)) ?></pre>
                </details>
                <details><summary>Top-level JSON</summary>
                    <pre><?= e(json_encode(array_diff_key($raw, ['FieldValues' => 1]), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?></pre>
                </details>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <form class="span-2" method="post" action="<?= url('/logout') ?>">
        <?= csrf_field() ?>
        <button class="btn btn-ghost btn-sm" type="submit">Log out</button>
    </form>
</section>
