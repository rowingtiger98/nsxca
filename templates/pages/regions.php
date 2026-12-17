<?php /** @var array $regions */ ?>
<section class="page-head container">
    <p class="eyebrow">Local chapters</p>
    <h1>Regions</h1>
    <p class="lead">Every member belongs to a region with its own directors, drives and get-togethers. Find yours.</p>
</section>

<section class="container" style="padding-bottom: 88px">
    <div class="region-grid">
        <?php foreach ($regions as $r): ?>
            <a class="region-card" href="<?= url('/regions/' . $r['slug']) ?>">
                <img src="<?= asset('img/' . ($r['banner'] ?? $r['image'])) ?>" alt="" loading="lazy">
                <div>
                    <h3><?= e($r['name']) ?></h3>
                    <p><?= e($r['blurb']) ?></p>
                    <div class="state-list"><?php foreach ($r['states'] as $s): ?><span><?= e($s) ?></span><?php endforeach; ?></div>
                </div>
            </a>
        <?php endforeach; ?>
    </div>
</section>
