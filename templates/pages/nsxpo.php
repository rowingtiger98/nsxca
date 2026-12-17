<?php /** @var ?array $next @var array $history */ ?>
<section class="hero hero-sm">
    <img class="hero-bg" src="<?= asset('img/hero/garage-lineup.jpg') ?>" alt="Five first-generation NSXs lined up in a parking structure">
    <div class="container hero-inner">
        <p class="eyebrow">The annual gathering · since 1997</p>
        <h1>NSXPO</h1>
        <p class="lead">The single largest gathering of NSX owners, drivers and enthusiasts outside of Japan. Track days, scenic drives, industry guests, vendors and friends — every year, somewhere new.</p>
    </div>
</section>

<?php if ($next): ?>
<section class="section">
    <div class="container">
        <div class="feature-card">
            <div class="feature-media"><img src="<?= asset('img/' . $next['image']) ?>" alt="" loading="lazy"></div>
            <div class="feature-body">
                <p class="eyebrow">Next up</p>
                <h2><?= e($next['name']) ?></h2>
                <p class="meta-lg"><?= icon('calendar') ?> <?= e(date_range($next['start'], $next['end'])) ?> <span class="muted">(placeholder)</span></p>
                <p class="meta-lg"><?= icon('pin') ?> <?= e($next['venue']) ?></p>
                <div class="countdown" data-countdown="<?= e($next['start']) ?>">
                    <div><b data-d>–</b><span>days</span></div>
                    <div><b data-h>–</b><span>hours</span></div>
                    <div><b data-m>–</b><span>min</span></div>
                </div>
                <a class="btn btn-dark" href="<?= url('/events/' . $next['slug']) ?>">Event details</a>
            </div>
        </div>
    </div>
</section>
<?php endif; ?>

<section class="section section-tint">
    <div class="container two-col">
        <div>
            <p class="eyebrow">What happens at NSXPO</p>
            <h2>A long weekend, built around the car</h2>
            <ul class="check-list">
                <li><?= icon('flag') ?> HPDE track sessions for every experience level</li>
                <li><?= icon('car') ?> Group drives on the region's best roads</li>
                <li><?= icon('users') ?> Industry guests, vendors and tech talks</li>
                <li><?= icon('heart') ?> NSXCA Cares charity auction and banquet</li>
            </ul>
        </div>
        <img class="rounded" src="<?= asset('img/hero/group-red-oak.jpg') ?>" alt="NSXCA members group photo" loading="lazy">
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="section-head">
            <div><p class="eyebrow">Archive</p><h2><?= count($history) ?> years of NSXPO</h2></div>
        </div>
        <ol class="timeline">
            <?php foreach ($history as $h): ?>
                <li>
                    <b><?= (int) $h['year'] ?></b>
                    <?php if (!empty($h['slug'])): ?>
                        <a href="<?= url('/events/' . $h['slug']) ?>"><span><?= e($h['city']) ?></span><small><?= e($h['venue']) ?></small></a>
                    <?php else: ?>
                        <div><span><?= e($h['city']) ?></span><small><?= e($h['venue']) ?></small></div>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ol>
    </div>
</section>
