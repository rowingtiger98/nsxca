<?php
// NSXCA Cares, 2026 campaign. Content from nsxca.org/NSXCA-Cares-2026.
// Each year: update these figures, the partner section and the images in img/cares/.
$raised    = 12467;          // total after NSXPO 2026, incl. a $500 cash donation
$raisedAsOf = 'Oct 28, 2026';
$goal      = 15000;
$sinceTotal = '$72,000';     // raised 2023–2025, before this year
$pct       = (int) round($raised / $goal * 100);
$donateUrl = 'https://basecampchildrenscancerfoundation-bloom.kindful.com/?campaign=1413258';
?>
<section class="page-head container">
    <p class="eyebrow">Giving back</p>
    <h1>NSXCA Cares</h1>
    <p class="lead">In 2022 the NSXCA committed to partnering with a charity at each year’s NSXPO, with a focus both inside and outside the car community. Since the official campaign began in 2023, NSXCA Cares has raised more than <?= e($sinceTotal) ?> for charity.</p>
</section>

<section class="container cares-intro">
    <blockquote class="cares-quote">
        <p>“We are more than just a group of car owners. We are a collective of people who care about our communities.”</p>
        <footer>Jhae Pfenning, NSXCA President</footer>
    </blockquote>
</section>

<section class="section section-tint">
    <div class="container cares-partner">
        <div class="cares-logo"><img src="<?= asset('img/cares/base-camp-logo.png') ?>" alt="BASE Camp Children’s Cancer Foundation logo" width="480" height="460" loading="lazy"></div>
        <div>
            <p class="eyebrow">2026 charity partner</p>
            <h2>BASE Camp Children’s Cancer Foundation</h2>
            <p class="muted">BASE (Believe, Achieve, Support, Educate) Camp, Winter Park, Florida</p>
            <h3 class="cares-event">BASE Camp Goes Racing, November 7–8, 2026</h3>
            <p>For 2026 the NSXCA has partnered with BASE Camp For Kids of central Florida to help give kids with cancer a weekend without pain. Chin Track Days has worked with BASE Camp many times before, which made this year’s partner an easy choice.</p>
            <p>For 24 years, BASE Camp Goes Racing has given children with cancer a weekend of joy and relief. On November 7 and 8 at Sebring International Raceway it welcomes 30 children with cancer and their families. A cancer diagnosis takes time, financial stability and moments together away from a family; your support gives some of that time back.</p>
            <a class="link-line" href="https://youtube.com/shorts/xHN3yZA2ckk?feature=share" target="_blank" rel="noopener">Watch the BASE Camp charity video</a>
        </div>
    </div>
</section>

<section class="section">
    <div class="container two-col" style="align-items:start">
        <div>
            <h2>What your support provides</h2>
            <p class="lead-dark">Each family receives:</p>
            <ul class="check-list">
                <li><?= icon('check') ?> Hotel accommodations at the Seven Hotel</li>
                <li><?= icon('check') ?> A Friday evening family dinner with games and entertainment</li>
                <li><?= icon('check') ?> All meals on Saturday in the Gallery of Legends</li>
                <li><?= icon('check') ?> High-speed track rides with specially selected drivers, every ride over 100 mph</li>
                <li><?= icon('check') ?> Sunday breakfast and another hour of rides</li>
                <li><?= icon('check') ?> A weekend to smile, laugh and forget cancer for a while</li>
            </ul>
            <p class="cares-free">Thanks to supporters like you, the weekend is completely free for families.</p>
        </div>

        <div class="panel cares-total">
            <p class="eyebrow">2026 campaign</p>
            <h2>$<?= number_format($raised) ?> raised</h2>
            <div class="progress" role="img" aria-label="<?= $pct ?>% of the $<?= number_format($goal) ?> goal"><span style="width:<?= min(100, $pct) ?>%"></span></div>
            <p class="muted"><?= $pct ?>% of our $<?= number_format($goal) ?> goal for BASE Camp. Total after NSXPO 2026, including a $500 cash donation, as of <?= e($raisedAsOf) ?>.</p>
            <a class="btn btn-primary btn-lg" href="<?= e($donateUrl) ?>" target="_blank" rel="noopener">Donate to BASE Camp</a>
        </div>
    </div>
</section>

<section class="section section-tint" id="donate">
    <div class="container cares-ways">
        <div class="panel">
            <h3>Donate online</h3>
            <p class="muted">Give through the NSXCA campaign page at BASE Camp, or scan the code with your phone.</p>
            <a href="<?= e($donateUrl) ?>" target="_blank" rel="noopener" class="cares-qr"><img src="<?= asset('img/cares/base-camp-donate-qr.png') ?>" alt="QR code: donate to the NSXCA campaign for BASE Camp" width="433" height="411" loading="lazy"></a>
        </div>
        <div class="panel">
            <h3>Mail a check</h3>
            <address class="cares-address">Bob Turnage<br>Re: NSXCA campaign<br>7 Trilby Branch<br>Longwood, FL 32779</address>
        </div>
        <div class="panel">
            <h3>Questions or volunteer to drive</h3>
            <p class="muted">To ask a question or volunteer as a driver, contact:</p>
            <dl class="kv">
                <dt>Bob Turnage</dt><dd><a href="tel:+14073103761">407-310-3761</a></dd>
                <dt>Victor Leo</dt><dd><a href="tel:+17862772782">786-277-2782</a></dd>
            </dl>
            <a class="link-line" href="https://www.basecamp.org/about" target="_blank" rel="noopener">Learn more about BASE Camp</a>
        </div>
    </div>
    <p class="container cares-note">BASE Camp Children’s Cancer Foundation is a 501(c)(3) organization. All donations are tax-deductible.</p>
</section>
