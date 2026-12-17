<?php
/** @var array $ev @var array $f @var string $region @var array $errors @var array $regions slug => region view @var bool $isAdmin */ ?>
<section class="page-head container" style="padding-bottom:28px">
    <p class="eyebrow"><a href="<?= url('/account#admin-tools') ?>">My NSXCA Admin Tools</a> · <a href="<?= url('/admin/events') ?>">Regional events</a></p>
    <h1>Edit event</h1>
    <p class="lead-dark"><?= $ev['pending'] ? 'Waiting for approval. Saving doesn’t approve it.' : 'This event is on the site. Changes show up right away.' ?></p>
</section>

<section class="container" style="padding-bottom:88px">
    <form class="form-card event-form" method="post" action="<?= url('/admin/events/' . $ev['id']) ?>">
        <?= csrf_field() ?>
        <?php if (isset($errors['form'])): ?>
            <div class="form-error"><?= e($errors['form']) ?></div>
        <?php elseif ($errors): ?>
            <div class="form-error">Please fix the highlighted fields.</div>
        <?php endif; ?>

        <?php if (count($regions) > 1): ?>
            <div class="field <?= isset($errors['region']) ? 'has-error' : '' ?>">
                <label for="ev-region">Region</label>
                <select id="ev-region" name="region">
                    <?php foreach ($regions as $slug => $r): ?>
                        <option value="<?= e($slug) ?>" <?= $slug === $region ? 'selected' : '' ?>><?= e($r['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['region'])): ?><span class="error"><?= e($errors['region']) ?></span><?php endif; ?>
            </div>
        <?php else: ?>
            <input type="hidden" name="region" value="<?= e($region) ?>">
        <?php endif; ?>

        <?= partial('partials/event-form-fields', ['f' => $f, 'errors' => $errors]) ?>

        <div class="btn-row">
            <button class="btn btn-primary" type="submit">Save changes</button>
            <a class="btn btn-ghost" href="<?= url('/admin/events') ?>">Cancel</a>
        </div>
    </form>
</section>
