<?php /** @var string $message */ ?>
<section class="page-head container" style="padding-bottom:96px">
    <h1><?= e($title ?? 'Something went wrong') ?></h1>
    <p class="lead-dark"><?= e($message ?? 'Please try again later.') ?></p>
    <p><a class="btn btn-ghost" href="<?= url('/') ?>">Back to the home page</a></p>
</section>
