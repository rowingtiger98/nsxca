<?php /** @var array $member  A logged-in member whose membership isn't active. */ ?>
<section class="page-head container" style="padding-bottom:88px">
    <p class="eyebrow">Members only</p>
    <h1>This page is for current members</h1>
    <p class="lead-dark">Your membership status is <b><?= e($member['status'] ?? 'not active') ?></b>. Renew to get back into the members-only area.</p>
    <div class="btn-row" style="margin-top:20px">
        <a class="btn btn-primary" href="<?= url('/membership') ?>">Renew membership</a>
        <a class="btn btn-ghost" href="<?= url('/account') ?>">My account</a>
    </div>
</section>
