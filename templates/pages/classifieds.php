<?php
/** @var array $items */
$member = current_member();
?>
<section class="page-head container">
    <p class="eyebrow">Members only</p>
    <h1>Classifieds</h1>
    <p class="lead">Cars and parts from fellow members. Sample listings shown.</p>
</section>

<section class="container <?= $member ? '' : 'locked' ?>" style="padding-bottom: 88px">
    <div class="card-grid">
        <?php foreach ($items as $i): $isPhoto = str_starts_with($i['image'], 'hero/'); ?>
            <article class="listing">
                <div class="listing-media"><img class="<?= $isPhoto ? 'cover' : '' ?>" src="<?= asset('img/' . $i['image']) ?>" alt="" loading="lazy"></div>
                <div>
                    <p class="eyebrow-sm"><?= e($i['kind']) ?> · <?= e($i['location']) ?></p>
                    <h3><?= e($i['title']) ?></h3>
                    <p class="price"><?= money($i['price']) ?></p>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <?php if (!$member): ?>
        <div class="locked-msg">
            <div class="panel">
                <span class="benefit-icon"><?= icon('lock') ?></span>
                <h3 style="margin-top:12px">Members only</h3>
                <p class="muted">Log in to browse and post listings.</p>
                <div class="btn-row" style="justify-content:center">
                    <a class="btn btn-primary" href="<?= url('/login?next=/classifieds') ?>">Log in</a>
                    <a class="btn btn-ghost" href="<?= url('/join') ?>">Join</a>
                </div>
            </div>
        </div>
    <?php endif; ?>
</section>
