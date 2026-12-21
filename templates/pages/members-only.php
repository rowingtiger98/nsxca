<?php /** @var array $member  Only rendered for active members: see the /members-only route. */ ?>
<section class="page-head container" style="padding-bottom:28px">
    <p class="eyebrow">Members only</p>
    <h1>Welcome back, <?= e($member['first_name']) ?></h1>
    <p class="lead-dark">Everything here is for current NSXCA members.</p>
</section>

<section class="container" style="padding-bottom:88px">
    <div class="admin-tools">
        <a class="panel admin-tool" href="<?= url('/members-only/nsx-driver') ?>">
            <span class="benefit-icon"><?= icon('book') ?></span>
            <div><h3>NSX Driver archive</h3><p class="muted">Every issue of the club magazine on the site, to read online with page turns.</p></div>
        </a>
        <a class="panel admin-tool" href="<?= url('/members-only/user-images') ?>">
            <span class="benefit-icon"><?= icon('image') ?></span>
            <div><h3>User Images</h3><p class="muted">Photos from members’ albums: cars, drives and events.</p></div>
        </a>
        <a class="panel admin-tool" href="<?= url('/members-only/my-album') ?>">
            <span class="benefit-icon"><?= icon('image') ?></span>
            <div><h3>My photo album</h3><p class="muted">Keep your own NSX photos here, and share the best ones on User Images.</p></div>
        </a>
        <a class="panel admin-tool" href="<?= url('/events/new') ?>">
            <span class="benefit-icon"><?= icon('flag') ?></span>
            <div><h3>Create a regional event</h3><p class="muted">Plan a drive, meet or tech day. Your regional representative approves it before it goes on the site.</p></div>
        </a>
        <a class="panel admin-tool" href="<?= url('/classifieds') ?>">
            <span class="benefit-icon"><?= icon('tag') ?></span>
            <div><h3>Classifieds</h3><p class="muted">Buy and sell cars and parts with other members.</p></div>
        </a>
        <a class="panel admin-tool" href="<?= url('/account#photos') ?>">
            <span class="benefit-icon"><?= icon('image') ?></span>
            <div><h3>Send photos to NSX Driver</h3><p class="muted">Share shots of your NSX, a drive or an event with the magazine editors.</p></div>
        </a>
    </div>
</section>
