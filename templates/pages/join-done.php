<?php /** @var array $level @var string $name */ ?>
<section class="container section">
    <div class="form-card" style="margin-inline:auto;text-align:center">
        <span class="benefit-icon" style="margin-bottom:16px"><?= icon('check') ?></span>
        <h1 style="font-size:2.6rem">Thanks, <?= e($name) ?>!</h1>
        <p class="lead-dark">Next you'd be taken to the secure checkout to pay <b><?= money($level['price']) ?></b> for <b><?= e($level['name']) ?></b>.</p>
        <div class="demo-hint">Mockup: in production this step creates a pending member in Wild Apricot and redirects to its hosted payment page. Nothing was saved.</div>
        <div class="btn-row" style="justify-content:center">
            <a class="btn btn-dark" href="<?= url('/') ?>">Back to home</a>
            <a class="btn btn-ghost" href="<?= url('/login') ?>">Try the member area</a>
        </div>
    </div>
</section>
