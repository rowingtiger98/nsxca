<?php /** @var array $upcoming @var array $past @var array $regions */
$me = current_member();
$canCreate = is_active_member($me);
$home = $me ? services()->content()->region((string) ($me['region'] ?? '')) : null; ?>
<section class="page-head container">
    <p class="eyebrow">Calendar</p>
    <h1>Events</h1>
    <p class="lead">Track days, drives, tech sessions and dinners — national and in your region. Registration and payment are handled securely with your member account.</p>
</section>

<section class="container" style="padding-bottom: 72px">
    <div class="filters" role="group" aria-label="Filter events" data-filter-group="#upcoming" data-empty="#no-events">
        <button class="filter-btn" type="button" data-filter="all" aria-pressed="true">All</button>
        <button class="filter-btn" type="button" data-filter="nsxpo" aria-pressed="false">NSXPO</button>
        <button class="filter-btn" type="button" data-filter="social" aria-pressed="false">Social</button>
        <?php foreach ($regions as $r): ?>
            <button class="filter-btn" type="button" data-filter="<?= e($r['slug']) ?>" aria-pressed="false"><?= e($r['name']) ?></button>
        <?php endforeach; ?>
    </div>

    <div class="card-grid" id="upcoming">
        <?php foreach ($upcoming as $event): ?>
            <?= partial('partials/event-card', ['event' => $event]) ?>
        <?php endforeach; ?>
    </div>
    <p class="empty" id="no-events" <?= $upcoming ? 'hidden' : '' ?>>Nothing scheduled here yet. Know a great road or venue? <a href="#organize">Organize an event in your region.</a></p>
</section>

<section class="container organize" id="organize">
    <div class="organize-inner">
        <div>
            <h2>Organize an event in your region</h2>
            <p class="lead-dark">Most NSXCA events are planned by members. If your membership is active, you can put together a drive, a cars and coffee, a tech day or a dinner for your region, working with your regional representative.</p>
            <?php if ($canCreate): ?>
                <div class="btn-row" style="margin-top:24px">
                    <a class="btn btn-primary" href="<?= url('/events/new' . ($home ? '?region=' . rawurlencode($home['slug']) : '')) ?>">Create a regional event</a>
                    <a class="btn btn-ghost" href="<?= url('/regions') ?>">Find your representative</a>
                </div>
            <?php elseif (!$me): ?>
                <p class="note" style="margin-top:20px"><a href="<?= url('/login?next=' . rawurlencode('/events/new')) ?>">Log in</a> to create an event, or <a href="<?= url('/join') ?>">join the club</a>.</p>
            <?php else: ?>
                <p class="note" style="margin-top:20px"><a href="<?= url('/membership') ?>">Renew your membership</a> to create events.</p>
            <?php endif; ?>
        </div>
        <ol class="organize-steps">
            <li><b>Talk it over</b><span>Share your idea with your <a href="<?= url('/regions') ?>">regional representative</a>. They know what’s already planned nearby.</span></li>
            <li><b>Submit the details</b><span>Fill in the event form: when, where and what’s planned, and whether you want free sign-ups.</span></li>
            <li><b>Approved and posted</b><span>Your representative approves it, it goes on the calendar, and you get an email.</span></li>
        </ol>
    </div>
</section>

<?php if ($past): ?>
<section class="section section-tint">
    <div class="container">
        <div class="section-head">
            <div><p class="eyebrow">Recently</p><h2>Past events</h2></div>
            <a class="link-arrow" href="<?= url('/nsxpo') ?>">NSXPO archive <?= icon('arrow') ?></a>
        </div>
        <div class="card-grid">
            <?php foreach ($past as $event): ?>
                <?= partial('partials/event-card', ['event' => $event]) ?>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>
