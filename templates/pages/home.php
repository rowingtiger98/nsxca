<?php
/** @var array $upcoming @var ?array $nsxpo @var array $benefits @var array $news @var array $regions */
$historyCount = count(services()->content()->get('nsxpo_history'));
$upcoming = array_slice($upcoming, 0, 3);
?>
<section class="home-hero">
    <div class="home-hero-text">
        <div>
            <img class="home-hero-logo" src="<?= asset('img/logo/nsxca-white.png') ?>" alt="NSXCA, NSX Club of America" width="1234" height="187">
            <h1>Mid-engine since 1990. Members since 1998.</h1>
            <p class="lead">The official club for NSX owners and the people who want to be one. Track days, grand tours and regional drives, run by owners.</p>
            <div class="btn-row">
                <a class="btn btn-primary btn-lg" href="<?= url('/join') ?>">Join the club</a>
                <a class="btn btn-ghost btn-lg" href="<?= url('/events') ?>">Upcoming events</a>
            </div>
        </div>
        <dl class="spec" aria-label="Club at a glance">
            <div><dt>NSXPOs held</dt><dd><?= $historyCount ?></dd></div>
            <div><dt>Regions</dt><dd><?= count($regions) ?></dd></div>
            <div><dt>Magazines a year</dt><dd>4</dd></div>
        </dl>
    </div>
    <div class="home-hero-media">
        <img src="<?= asset('img/hero/nsxr-wing.jpg') ?>" alt="Carbon-fibre NSX-R rear wing over a red tail light" fetchpriority="high">
    </div>
</section>

<section class="section home-about" id="about">
    <div class="container two-col">
        <div>
            <h2>The NSX Club of America</h2>
            <p class="lead-dark">The NSX Club of America (NSXCA) is the official Acura NSX owners club in North America, established in April 1998. It was created as a resource for owners, enthusiasts and prospective owners interested in maximizing the enjoyment of their car in a community setting. Join us and receive our glossy quarterly NSX Driver magazine, access to our annual NSXPO multi-day event, discounts from numerous vendors and more.</p>
            <ul class="check-list">
                <li><?= icon('book') ?> Publishing NSX Driver, our quarterly magazine</li>
                <li><?= icon('flag') ?> Hosting NSXPO and regional events every year</li>
                <li><?= icon('heart') ?> Giving back through NSXCA Cares</li>
            </ul>
            <div class="btn-row">
                <a class="btn btn-ghost" href="<?= url('/about') ?>">About the club</a>
                <a class="btn btn-ghost" href="<?= url('/about#board') ?>">Meet the board</a>
            </div>
        </div>
        <img class="rounded" src="<?= asset('img/hero/camping.jpg') ?>" alt="A member and their dog on a road trip with a rooftop tent" loading="lazy">
    </div>
</section>

<?php if (!empty($magazine)): ?>
<section class="section section-tint home-driver" id="nsx-driver">
    <div class="container driver-layout">
        <div class="driver-text">
            <h2>NSX Driver magazine</h2>
            <p class="lead-dark">Members get NSX Driver four times a year: drives, tech, NSXPO coverage and club news, written by owners. Browse a full issue online, free for everyone.</p>
            <?php if ($magazine['highlights']): ?>
                <h3>In <?= e($magazine['label']) ?></h3>
                <ul class="driver-contents">
                    <?php foreach ($magazine['highlights'] as $h): ?>
                        <li><?= e($h) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <div class="btn-row">
                <a class="btn btn-primary" href="<?= url($magazine['url']) ?>"><?= icon('book') ?> Read the issue</a>
                <?php if (!is_active_member(current_member())): ?>
                    <a class="btn btn-ghost" href="<?= url('/join') ?>">Join to get every issue</a>
                <?php endif; ?>
            </div>
        </div>
        <a class="driver-cover" href="<?= url($magazine['url']) ?>" aria-label="Read NSX Driver, <?= e($magazine['label']) ?>">
            <?php if ($magazine['cover']): ?>
                <img src="<?= url($magazine['cover_url']) ?>" alt="Cover of NSX Driver, <?= e($magazine['label']) ?>" width="850" height="1100" loading="lazy">
            <?php else: ?>
                <span class="driver-cover-blank"><b>NSX Driver</b><?= e($magazine['label']) ?></span>
            <?php endif; ?>
        </a>
    </div>
</section>
<?php endif; ?>

<?php if ($nsxpo): ?>
<section class="gauge-band">
    <div class="container gauge-layout">
        <?= partial('partials/tachometer', ['target' => $nsxpo['start'], 'label' => 'days to ' . $nsxpo['name']]) ?>
        <div class="gauge-text">
            <h2><?= e($nsxpo['name']) ?></h2>
            <p><?= e($nsxpo['summary']) ?></p>
            <dl class="gauge-meta">
                <div><dt>Dates</dt><dd><?= e(date_range($nsxpo['start'], $nsxpo['end'])) ?></dd></div>
                <div><dt>Where</dt><dd><?= e($nsxpo['venue'] ?: 'Host city coming soon') ?></dd></div>
            </dl>
            <div class="btn-row">
                <a class="btn btn-primary" href="<?= url('/events/' . $nsxpo['slug']) ?>">Event details</a>
                <a class="btn btn-ghost" href="<?= url('/nsxpo') ?>">NSXPO history</a>
            </div>
        </div>
    </div>
</section>
<?php endif; ?>

<section class="section">
    <div class="container">
        <div class="section-head">
            <h2>Upcoming events</h2>
            <a class="link-line" href="<?= url('/events') ?>">All events</a>
        </div>
        <?php if ($upcoming): ?>
            <div class="card-grid">
                <?php foreach ($upcoming as $event): ?>
                    <?= partial('partials/event-card', ['event' => $event]) ?>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="empty">New events are being scheduled. Check back soon, or ask your regional director what's planned.</p>
        <?php endif; ?>
    </div>
</section>

<section class="section section-rule">
    <div class="container">
        <div class="section-head">
            <h2>Find your region</h2>
            <a class="link-line" href="<?= url('/regions') ?>">All regions</a>
        </div>
        <div class="region-tiles">
            <?php foreach ($regions as $r): ?>
                <a href="<?= url('/regions/' . $r['slug']) ?>" class="region-tile">
                    <span class="region-tile-media"><img src="<?= asset('img/' . ($r['banner'] ?? $r['image'])) ?>" alt="" loading="lazy"></span>
                    <span class="region-tile-text">
                        <b><?= e($r['name']) ?></b>
                        <span><?= e(implode(' · ', array_slice($r['states'], 0, 5))) ?><?= count($r['states']) > 5 ? ' …' : '' ?></span>
                    </span>
                </a>
            <?php endforeach; ?>
            <?php if (count($regions) % 4 !== 0): ?>
                <a href="<?= url('/regions') ?>" class="region-tile region-tile-find">
                    <b>Not sure which is yours?</b>
                    <span>Look up your state</span>
                </a>
            <?php endif; ?>
        </div>
    </div>
</section>

<section class="section section-rule">
    <div class="container split">
        <div>
            <h2>Why join the NSXCA?</h2>
            <p class="lead-dark">For less than a tank of premium a month, you get the magazine, the discounts, and a club full of people who understand why you check the oil twice.</p>
            <div class="price-teaser">
                <span>From</span> <b>$65</b> <span>a year</span>
            </div>
            <div class="btn-row">
                <a class="btn btn-primary" href="<?= url('/join') ?>">Join now</a>
                <a class="btn btn-ghost" href="<?= url('/membership') ?>">Compare levels</a>
            </div>
        </div>
        <ul class="benefit-grid">
            <?php foreach ($benefits as $b): ?>
                <li>
                    <span class="benefit-icon"><?= icon($b['icon']) ?></span>
                    <h3><?= e($b['title']) ?></h3>
                    <p><?= e($b['text']) ?></p>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</section>

<section class="section section-rule">
    <div class="container">
        <div class="section-head">
            <h2>Club news</h2>
        </div>
        <div class="card-grid">
            <?php foreach ($news as $n): ?>
                <article class="news-card">
                    <img src="<?= asset('img/' . $n['image']) ?>" alt="" loading="lazy">
                    <div>
                        <p class="news-meta"><?= e($n['tag']) ?>, <?= e((new DateTimeImmutable($n['date']))->format('M j, Y')) ?></p>
                        <h3><?= e($n['title']) ?></h3>
                        <p><?= e($n['text']) ?></p>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="section section-tint">
    <div class="container video-band">
        <div>
            <h2>Relive NSXPO 2025</h2>
            <p>Missed Tacoma and Seattle, or always wondered what happens at an NSXPO? The recap video is the next best thing to being there.</p>
            <a class="btn btn-ghost" href="<?= url('/nsxpo') ?>">Explore NSXPO</a>
        </div>
        <div class="video-placeholder" role="img" aria-label="Recap video placeholder">
            <img src="<?= asset('img/hero/garage-lineup.jpg') ?>" alt="" loading="lazy">
            <span class="play"><?= icon('play') ?></span>
            <span class="video-note">YouTube embed goes here</span>
        </div>
    </div>
</section>

<section class="section">
    <div class="container cares-band">
        <span class="benefit-icon"><?= icon('heart') ?></span>
        <div>
            <h2>NSXCA Cares</h2>
            <p>Every NSXPO supports a charity partner. In 2024 members and sponsors raised <b>$38,180</b>, 127% of our goal.</p>
        </div>
        <a class="btn btn-ghost" href="<?= url('/cares') ?>">Learn more</a>
    </div>
</section>

<section class="cta-band">
    <img src="<?= asset('img/hero/red-side.jpg') ?>" alt="" loading="lazy">
    <div class="container">
        <h2>Your NSX deserves good company.</h2>
        <p>$65 a year gets you NSX Driver magazine, member pricing from NSX specialists, NSXPO registration and a region full of owners.</p>
        <a class="btn btn-primary btn-lg" href="<?= url('/join') ?>">Become a member</a>
    </div>
</section>
