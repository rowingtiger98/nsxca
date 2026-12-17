<?php
/** @var array $levels @var array $benefits @var array $faq */
$included = ['4 issues of NSX Driver magazine', 'Vendor & dealership discounts', 'Member pricing for NSXPO & events', 'Regional events & member classifieds'];
// Pair the manual / auto-renew levels for each region.
$groups = ['us' => [], 'intl' => []];
foreach ($levels as $l) {
    $groups[$l['international'] ? 'intl' : 'us'][] = $l;
}
?>
<section class="page-head container">
    <p class="eyebrow">Membership</p>
    <h1>Join the club</h1>
    <p class="lead">One simple annual membership. Choose auto-renew so you never miss an issue or an event window — or renew manually each year.</p>
</section>

<section class="container" style="padding-bottom: 72px">
    <div class="toggle" role="group" aria-label="Where do you live?" data-plan-toggle>
        <button type="button" data-region="us" aria-pressed="true">United States</button>
        <button type="button" data-region="intl" aria-pressed="false">International</button>
    </div>

    <?php foreach ($groups as $key => $group): ?>
        <div class="plans" data-plan-region="<?= $key ?>" <?= $key === 'intl' ? 'hidden' : '' ?>>
            <?php foreach ($group as $l): ?>
                <div class="plan <?= $l['auto_renew'] ? 'is-featured' : '' ?>">
                    <?php if ($l['auto_renew']): ?><span class="badge">Most popular</span><?php endif; ?>
                    <h3><?= $l['auto_renew'] ? 'Auto-renew' : 'Renew manually' ?></h3>
                    <p class="muted" style="margin:0"><?= e($l['name']) ?></p>
                    <div class="price"><?= money($l['price']) ?> <small>/ year</small></div>
                    <ul>
                        <?php foreach ($included as $i): ?><li><?= icon('check') ?> <?= e($i) ?></li><?php endforeach; ?>
                        <?php if ($l['auto_renew']): ?><li><?= icon('check') ?> Hassle-free yearly renewal</li><?php endif; ?>
                        <?php if ($l['international']): ?><li><?= icon('globe') ?> International magazine shipping</li><?php endif; ?>
                    </ul>
                    <a class="btn <?= $l['auto_renew'] ? 'btn-primary' : 'btn-ghost' ?> btn-block" href="<?= url('/join?level=' . $l['id']) ?>">Choose this plan</a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>
</section>

<section class="section section-tint">
    <div class="container">
        <div class="section-head"><div><p class="eyebrow">What you get</p><h2>Member benefits</h2></div></div>
        <ul class="benefit-grid" style="grid-template-columns: repeat(auto-fill, minmax(min(100%, 300px), 1fr))">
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

<section class="section">
    <div class="container">
        <div class="section-head"><div><p class="eyebrow">Questions</p><h2>FAQ</h2></div></div>
        <div class="faq">
            <?php foreach ($faq as $f): ?>
                <details><summary><?= e($f['q']) ?></summary><p><?= e($f['a']) ?></p></details>
            <?php endforeach; ?>
        </div>
    </div>
</section>
