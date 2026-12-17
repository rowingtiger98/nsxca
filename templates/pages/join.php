<?php
/** @var array $levels @var array $regions @var int $chosen @var array $errors @var array $old */
$chosen = $chosen ?: (int) ($levels[1]['id'] ?? $levels[0]['id']);
$val = fn (string $k) => e($old[$k] ?? '');
$err = fn (string $k) => isset($errors[$k]) ? '<span class="error">' . e($errors[$k]) . '</span>' : '';
$cls = fn (string $k) => isset($errors[$k]) ? 'field has-error' : 'field';
?>
<section class="page-head container">
    <p class="breadcrumb"><a href="<?= url('/membership') ?>">Membership</a> / Join</p>
    <h1>Join the NSXCA</h1>
    <p class="lead">Takes about two minutes. You'll finish payment on our secure checkout.</p>
</section>

<section class="container" style="padding-bottom: 88px">
    <form class="form-card" method="post" action="<?= url('/join') ?>" novalidate>
        <?= csrf_field() ?>
        <ol class="steps">
            <li class="is-current">Plan & details</li>
            <li>Secure payment</li>
            <li>Welcome!</li>
        </ol>

        <?php if ($errors): ?><div class="form-error">Please fix the highlighted fields.</div><?php endif; ?>

        <fieldset>
            <legend>Choose your membership</legend>
            <div class="level-options">
                <?php foreach ($levels as $l): ?>
                    <label class="level-option">
                        <input type="radio" name="level" value="<?= (int) $l['id'] ?>" <?= (int) $l['id'] === $chosen ? 'checked' : '' ?>>
                        <span class="lo-main">
                            <b><?= e($l['name']) ?></b>
                            <small><?= e($l['description']) ?></small>
                        </span>
                        <span class="lo-price"><?= money($l['price']) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <?= $err('level') ?>
        </fieldset>

        <fieldset>
            <legend>About you</legend>
            <div class="row-2">
                <div class="<?= $cls('first_name') ?>"><label for="fn">First name</label><input id="fn" name="first_name" autocomplete="given-name" value="<?= $val('first_name') ?>" required><?= $err('first_name') ?></div>
                <div class="<?= $cls('last_name') ?>"><label for="ln">Last name</label><input id="ln" name="last_name" autocomplete="family-name" value="<?= $val('last_name') ?>" required><?= $err('last_name') ?></div>
            </div>
            <div class="<?= $cls('email') ?>"><label for="em">Email</label><input id="em" type="email" name="email" autocomplete="email" value="<?= $val('email') ?>" required><?= $err('email') ?></div>
            <div class="row-2">
                <div class="field">
                    <label for="rg">Region</label>
                    <select id="rg" name="region">
                        <option value="">Not sure</option>
                        <?php foreach ($regions as $r): ?>
                            <option value="<?= e($r['slug']) ?>" <?= ($old['region'] ?? '') === $r['slug'] ? 'selected' : '' ?>><?= e($r['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="car">Your NSX <span class="muted">(optional)</span></label>
                    <input id="car" name="car" placeholder="e.g. 1991 Formula Red" value="<?= $val('car') ?>">
                </div>
            </div>
        </fieldset>

        <button class="btn btn-primary btn-lg btn-block" type="submit">Continue to secure payment <?= icon('arrow') ?></button>
        <p class="note"><?= icon('lock') ?> Your account and payment are managed by our secure membership platform.</p>
    </form>
</section>
