<?php /** @var array $sections [section title => board member rows] */
$officers = count($sections['Elected Officers'] ?? []);
$regional = count($sections['Regional Representatives'] ?? []); ?>
<section class="page-head container">
    <p class="eyebrow">About</p>
    <h1>The NSX Club of America</h1>
    <p class="lead">The NSX Club of America (NSXCA) is the official Acura NSX owners club in North America established in April 1998. It was created as a resource for owners, enthusiasts and prospective owners interested in maximizing the enjoyment of their car in a community setting. Join us and receive our glossy quarterly NSX Driver magazine, access to our annual NSXPO multi-day event, discounts from numerous vendors &amp; more!</p>
</section>

<section class="section section-tint">
    <div class="container two-col">
        <div>
            <h2>Our mission</h2>
            <p class="lead-dark">To maximise the enjoyment of the NSX in an organised community setting — through events, education, and friendships that outlast any single car.</p>
            <ul class="check-list">
                <li><?= icon('book') ?> Publishing NSX Driver, our quarterly magazine</li>
                <li><?= icon('flag') ?> Hosting NSXPO and regional events every year</li>
                <li><?= icon('heart') ?> <span>Giving back through <a href="<?= url('/cares') ?>">NSXCA Cares</a></span></li>
            </ul>
            <div class="btn-row" style="margin-top:28px">
                <a class="btn btn-ghost" href="<?= url('/cares') ?>">Learn more about NSXCA Cares</a>
            </div>
        </div>
        <img class="rounded" src="<?= asset('img/hero/camping.jpg') ?>" alt="A member and their dog on a road trip with a rooftop tent" loading="lazy">
    </div>
</section>

<section class="section" id="board">
    <div class="container">
        <div class="section-head"><div><p class="eyebrow">Leadership</p><h2>Board of directors</h2>
            <?php if ($officers || $regional): ?>
                <p class="lead-dark board-intro">The NSXCA Board of Directors is composed of <?= $officers ?> elected officer<?= $officers === 1 ? '' : 's' ?> and <?= $regional ?> Region Representative<?= $regional === 1 ? '' : 's' ?> elected by members of their region. All board members serve 3-year terms.</p>
            <?php endif; ?>
        </div></div>

        <?php foreach ($sections as $heading => $people): ?>
            <h3 class="board-heading"><?= e($heading) ?></h3>
            <div class="board">
                <?php foreach ($people as $b):
                    $contact = trim((string) ($b['contact'] ?? ''));
                    $isEmail = (bool) filter_var($contact, FILTER_VALIDATE_EMAIL); ?>
                    <div class="person">
                        <span class="avatar"><?php if ($p = NSXCA\Services\BoardPhotos::path($b['photo'] ?? null)): ?><img src="<?= asset('img/' . $p) ?>" alt="" loading="lazy"><?php else: ?><?= icon('user') ?><?php endif; ?></span>
                        <div>
                            <?php if (($b['title'] ?? '') !== ''): ?><span class="person-title"><?= e($b['title']) ?></span><?php endif; ?>
                            <b><?= e($b['name']) ?></b>
                            <?php if (($b['term'] ?? '') !== ''): ?><small><?= e($b['term']) ?></small><?php endif; ?>
                            <?php if ($contact !== ''): ?>
                                <small><?= $isEmail ? '<a href="mailto:' . e($contact) . '">' . e($contact) . '</a>' : e($contact) ?></small>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<section class="section section-tint" id="bylaws">
    <div class="container two-col" style="align-items:start">
        <div>
            <h2>Governance</h2>
            <p class="lead-dark">The NSXCA is a member-run club. Our bylaws describe how directors are elected, how the club is run and how members can get involved.</p>
        </div>
        <ul class="doc-list">
            <li><a href="#">Club bylaws (PDF placeholder) <?= icon('arrow') ?></a></li>
            <li><a href="#">Board meeting minutes (placeholder) <?= icon('arrow') ?></a></li>
            <li><a href="<?= url('/contact') ?>">Contact the board <?= icon('arrow') ?></a></li>
        </ul>
    </div>
</section>
