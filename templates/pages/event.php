<?php
/** @var array $event @var ?array $region @var bool $isPast */
$reg = $event['registration'];
$style = $event['image_style'] ?? 'photo';
$loc = trim(implode(', ', array_filter([$event['city'], $event['state']])));
$member = current_member();
?>
<div class="event-hero media-<?= e(isset($event['banner']) ? 'photo' : $style) ?>">
    <img src="<?= asset('img/' . ($event['banner'] ?? $event['image'])) ?>" alt="">
</div>

<section class="container page-head" style="padding-bottom: 24px">
    <p class="breadcrumb"><a href="<?= url('/events') ?>">Events</a> / <?= e($event['name']) ?></p>
    <h1><?= e($event['name']) ?></h1>
    <p class="lead"><?= e($event['summary']) ?></p>
</section>

<section class="container event-layout" style="padding-bottom: 88px">
    <div class="prose">
        <?php foreach ($event['description'] as $p): ?>
            <p><?= e($p) ?></p>
        <?php endforeach; ?>

        <?php if ($region): ?>
            <div class="panel" style="margin-top: 32px">
                <h3>Hosted by the <?= e($region['name']) ?> region</h3>
                <p class="muted" style="margin:0 0 12px"><?= e($region['blurb']) ?></p>
                <a class="link-arrow" href="<?= url('/regions/' . $region['slug']) ?>">More from <?= e($region['name']) ?> <?= icon('arrow') ?></a>
            </div>
        <?php endif; ?>
    </div>

    <aside class="panel sticky" id="register">
        <h3><?= $isPast ? 'Event details' : 'Registration' ?></h3>
        <dl>
            <div><dt>When</dt><dd><?= e(date_range($event['start'], $event['end'])) ?></dd></div>
            <div><dt>Where</dt><dd><?= e($event['venue']) ?><?= $loc ? '<br><span class="muted">' . e($loc) . '</span>' : '' ?></dd></div>
            <?php if (!$isPast && $reg['spots_left'] !== null): ?>
                <div><dt>Availability</dt><dd><?= (int) $reg['spots_left'] ?> spots left</dd></div>
            <?php endif; ?>
        </dl>

        <?php if (!$isPast && $reg['member_price'] !== null): ?>
            <div class="price-rows">
                <div><span>Member</span><b><?= $reg['member_price'] ? money($reg['member_price']) : 'Free' ?></b></div>
                <div><span>Guest</span><b><?= $reg['guest_price'] ? money($reg['guest_price']) : 'Free' ?></b></div>
            </div>
        <?php endif; ?>

        <?php if ($isPast): ?>
            <p class="muted">This event has finished. Thanks to everyone who came out!</p>
        <?php elseif ($reg['open'] && $member): ?>
            <form method="post" action="<?= url('/events/' . $event['slug'] . '/register') ?>">
                <?= csrf_field() ?>
                <button class="btn btn-primary btn-block btn-lg" type="submit">Register now</button>
            </form>
        <?php elseif ($reg['open']): ?>
            <a class="btn btn-primary btn-block btn-lg" href="<?= url('/login?next=' . rawurlencode('/events/' . $event['slug'])) ?>">Log in to register</a>
            <p class="note">Not a member? <a href="<?= url('/join') ?>">Join first</a> for member pricing.</p>
        <?php else: ?>
            <button class="btn btn-ghost btn-block" type="button" disabled>Registration opens soon</button>
            <p class="note"><?= icon('mail') ?> Members are emailed the moment registration opens.</p>
        <?php endif; ?>

        <?php if (!$isPast && $reg['open']): ?>
            <p class="note"><?= icon('lock') ?> Payment is completed on our secure membership checkout.</p>
        <?php endif; ?>
    </aside>
</section>
