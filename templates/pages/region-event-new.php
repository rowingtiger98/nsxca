<?php
/** The one "Create a regional event" form (GET/POST /events/new).
 *  @var array $regions slug => region view  @var array $f form values incl. 'region'  @var array $errors @var bool $inactive */
use NSXCA\Services\WildApricot\RegionalEvents;

$picked = $regions[$f['region']] ?? null;
$back = $picked ? url('/regions/' . $picked['slug']) : url('/events'); ?>
<section class="page-head container" style="padding-bottom:28px">
    <p class="eyebrow"><a href="<?= url('/events') ?>">Events</a></p>
    <h1>Create a regional event</h1>
    <p class="lead-dark">Plan a drive, meet or tech day for your region. Your regional representative reviews it, and it appears on the site once it’s approved.</p>
</section>

<section class="container" style="padding-bottom:88px">
    <?php if ($inactive): ?>
        <div class="form-card">
            <h2 style="margin-top:0">For current members</h2>
            <p class="muted">Creating events is open to members with an active membership. Your membership status is <b><?= e(current_member()['status'] ?? 'not active') ?></b>.</p>
            <div class="btn-row">
                <a class="btn btn-primary" href="<?= url('/membership') ?>">Renew membership</a>
                <a class="btn btn-ghost" href="<?= url('/events') ?>">Back to events</a>
            </div>
        </div>
    <?php else: ?>
        <form class="form-card event-form" method="post" action="<?= url('/events/new') ?>">
            <?= csrf_field() ?>
            <?php if (isset($errors['form'])): ?>
                <div class="form-error"><?= e($errors['form']) ?></div>
            <?php elseif ($errors): ?>
                <div class="form-error">Please fix the highlighted fields.</div>
            <?php endif; ?>

            <fieldset>
                <legend>Region</legend>
                <div class="field <?= isset($errors['region']) ? 'has-error' : '' ?>">
                    <label for="ev-region">Which region is the event in? *</label>
                    <select id="ev-region" name="region" required data-region-zones="<?= e(json_encode(RegionalEvents::REGION_ZONE)) ?>">
                        <option value="" <?= $picked ? '' : 'selected' ?> disabled>Choose a region</option>
                        <?php foreach ($regions as $slug => $r): ?>
                            <option value="<?= e($slug) ?>" <?= $picked && $picked['slug'] === $slug ? 'selected' : '' ?>>
                                <?= e($r['name']) ?><?= $r['rep'] ? ' (representative: ' . e($r['rep']) . ')' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small class="muted">The region’s representative approves the event.</small>
                    <?php if (isset($errors['region'])): ?><span class="error"><?= e($errors['region']) ?></span><?php endif; ?>
                </div>
            </fieldset>

            <?= partial('partials/event-form-fields', ['f' => $f, 'errors' => $errors]) ?>

            <div class="btn-row">
                <button class="btn btn-primary btn-lg" type="submit">Submit event for approval</button>
                <a class="btn btn-ghost btn-lg" href="<?= $back ?>">Cancel</a>
            </div>
            <p class="note">Your event is saved in the club’s Wild Apricot calendar but stays hidden until it’s approved. We’ll email you when it goes live.</p>
        </form>
    <?php endif; ?>
</section>
