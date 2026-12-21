<?php
/** The admin tool tiles for the signed-in member. Used on the account page.
 *  @var array $myRegions regions this member represents  @var array $myBoard their board record(s) */
$myRegions ??= [];
$myBoard ??= [];
$hasTools ??= true;
$createEvent ??= null;   // ['region' => slug|null, 'name' => ...] for active members
$isAdmin = is_admin(); ?>
<div class="admin-tools">
    <?php if ($createEvent): ?>
        <a class="panel admin-tool" href="<?= url('/events/new' . ($createEvent['region'] ? '?region=' . rawurlencode($createEvent['region']) : '')) ?>">
            <span class="benefit-icon"><?= icon('flag') ?></span>
            <div><h3>Create a regional event</h3><p class="muted">Plan a drive, meet or tech day<?= $createEvent['name'] ? ' in ' . e($createEvent['name']) : ' in your region' ?>. Your regional representative approves it before it goes on the site.</p></div>
        </a>
    <?php endif; ?>
    <?php if (is_overlord()): ?>
        <a class="panel admin-tool" href="<?= url('/admin/roles') ?>">
            <span class="benefit-icon"><?= icon('users') ?></span>
            <div><h3>Site roles</h3><p class="muted">Give people roles on this site, such as web master, events coordinator or NSX Driver editor, and take them away.</p></div>
        </a>
    <?php endif; ?>
    <?php if ($isAdmin): ?>
        <a class="panel admin-tool" href="<?= url('/admin/reports') ?>">
            <span class="benefit-icon"><?= icon('chart') ?></span>
            <div><h3>Reports</h3><p class="muted">Club numbers from Wild Apricot: membership by level, region and state, who joined when, renewals due and lapsed members.</p></div>
        </a>
        <a class="panel admin-tool" href="<?= url('/admin/board') ?>">
            <span class="benefit-icon"><?= icon('users') ?></span>
            <div><h3>Board members</h3><p class="muted">Add, edit and remove board members shown on the About page, including their photos and bios. Import from the Wild Apricot “<?= e(config('board_group', 'Board Members')) ?>” group.</p></div>
        </a>
        <a class="panel admin-tool" href="<?= url('/admin/regions') ?>">
            <span class="benefit-icon"><?= icon('pin') ?></span>
            <div><h3>Regions</h3><p class="muted">Each region’s page: banner, description, states and its representative.</p></div>
        </a>
    <?php endif; ?>
    <?php if (can_review_photos()):
        try { $waitingPhotos = services()->albums()->countStatus('pending'); } catch (Throwable) { $waitingPhotos = null; } ?>
        <a class="panel admin-tool" href="<?= url('/admin/photos') ?>">
            <span class="benefit-icon"><?= icon('image') ?></span>
            <div><h3>Photo reviews<?php if ($waitingPhotos): ?> <span class="tag tag-wait"><?= $waitingPhotos ?> waiting</span><?php endif; ?></h3><p class="muted">Approve members’ photos for User Images, and answer requests for more album space.</p></div>
        </a>
    <?php endif; ?>
    <?php if (can_edit_magazine()): ?>
        <a class="panel admin-tool" href="<?= url('/admin/magazine') ?>">
            <span class="benefit-icon"><?= icon('book') ?></span>
            <div><h3>NSX Driver issues</h3><p class="muted">Upload new issues of the magazine and edit their covers and story lists. The newest issue appears on the home page.</p></div>
        </a>
    <?php endif; ?>
    <?php if (can_manage_all_events() || $myRegions): ?>
        <a class="panel admin-tool" href="<?= url('/admin/events') ?>">
            <span class="benefit-icon"><?= icon('calendar') ?></span>
            <div><h3>Regional events</h3><p class="muted">Approve, edit and delete events members submit<?= can_manage_all_events() ? ' in every region' : ' in your region' ?>.</p></div>
        </a>
    <?php endif; ?>
    <?php foreach ($myRegions as $r): ?>
        <a class="panel admin-tool" href="<?= url('/admin/regions/' . $r['id']) ?>">
            <span class="benefit-icon"><?= icon('pin') ?></span>
            <div><h3>My region: <?= e($r['name']) ?></h3><p class="muted">Update your region’s page: its description and banner image.</p></div>
        </a>
    <?php endforeach; ?>
    <?php if ($myBoard): ?>
        <a class="panel admin-tool" href="<?= url('/admin/profile') ?>">
            <span class="benefit-icon"><?= icon('user') ?></span>
            <div><h3>My board profile</h3><p class="muted">Your photo and bio, shown on the About page<?= is_region_rep() ? ' and your region’s page' : '' ?>.</p></div>
        </a>
    <?php endif; ?>
    <?php if (!$hasTools): ?>
        <?php /* active member without admin tools: just the event tile */ ?>
    <?php elseif (!$isAdmin && is_region_rep() && !$myBoard): ?>
        <div class="panel">
            <h3>Not linked to the board list yet</h3>
            <p class="muted">No board member on the site has your login email (<?= e(current_member()['email'] ?? '') ?>) as their Contact. Ask a site administrator to set it on your board member entry.</p>
        </div>
    <?php elseif (!$isAdmin && is_region_rep() && !$myRegions): ?>
        <div class="panel">
            <h3>No region linked to you yet</h3>
            <p class="muted">Ask a site administrator to choose you as the representative on your region.</p>
        </div>
    <?php endif; ?>
</div>
