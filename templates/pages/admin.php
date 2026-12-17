<?php /** @var ?string $dbError @var array $myRegions @var array $myBoard */
$myRegions ??= [];
$myBoard ??= [];
$isAdmin = is_admin(); ?>
<section class="page-head container" style="padding-bottom:28px">
    <p class="eyebrow">Admin</p>
    <h1>Admin tools</h1>
    <p class="lead-dark"><?= $isAdmin
        ? 'Available because you’re a Wild Apricot account administrator.'
        : 'Available because your Club Role is ' . e((string) club_role()) . '.' ?></p>
</section>

<section class="container" style="padding-bottom:88px">
    <?php if ($dbError): ?><div class="form-error"><?= e($dbError) ?></div><?php endif; ?>
    <?= partial('partials/admin-tools', ['myRegions' => $myRegions, 'myBoard' => $myBoard]) ?>
</section>
