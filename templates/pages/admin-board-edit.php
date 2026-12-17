<?php /** @var array $row @var array $errors @var bool $photos @var NSXCA\Repositories\BoardMembers $repo */
$max = NSXCA\Repositories\BoardMembers::MAX;
$photoPath = NSXCA\Services\BoardPhotos::path($row['photo'] ?? null);
$maxMb = (int) round(services()->boardPhotos()->maxBytes() / 1048576); ?>
<section class="page-head container" style="padding-bottom:28px">
    <p class="eyebrow"><a href="<?= url('/admin') ?>">Admin</a> · <a href="<?= url('/admin/board') ?>">Board members</a></p>
    <h1>Edit board member</h1>
</section>

<section class="container" style="padding-bottom:88px">
    <form class="panel admin-form narrow-form" method="post" action="<?= url('/admin/board/' . $row['id']) ?>" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <?php if ($errors): ?><div class="form-error">Please fix the highlighted fields.</div><?php endif; ?>
        <?php foreach (['name' => 'Name', 'title' => 'Title', 'contact' => 'Contact (email or phone)'] as $k => $label): ?>
            <div class="field <?= isset($errors[$k]) ? 'has-error' : '' ?>">
                <label for="b-<?= $k ?>"><?= e($label) ?><?= $k === 'name' ? ' *' : '' ?></label>
                <input id="b-<?= $k ?>" name="<?= $k ?>" value="<?= e($row[$k] ?? '') ?>" maxlength="<?= $max[$k] ?>" <?= $k === 'name' ? 'required' : '' ?>>
                <?php if (isset($errors[$k])): ?><span class="error"><?= e($errors[$k]) ?></span><?php endif; ?>
            </div>
        <?php endforeach; ?>
        <?php if ($repo->hasColumn('BOARD_Role')): ?>
            <div class="field <?= isset($errors['role']) ? 'has-error' : '' ?>">
                <label for="b-role">Section on the About page</label>
                <select id="b-role" name="role">
                    <option value="">Not classified (hidden from About page)</option>
                    <?php foreach (NSXCA\Repositories\BoardMembers::ROLES as $role): ?>
                        <option value="<?= e($role) ?>" <?= ($row['role'] ?? '') === $role ? 'selected' : '' ?>><?= e($role) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['role'])): ?><span class="error"><?= e($errors['role']) ?></span><?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if ($repo->hasColumn('BOARD_Term')): ?>
            <div class="field <?= isset($errors['term']) ? 'has-error' : '' ?>">
                <label for="b-term">Term <span class="muted">(optional, e.g. 2024 - 2029)</span></label>
                <input id="b-term" name="term" value="<?= e($row['term'] ?? '') ?>" maxlength="32">
                <?php if (isset($errors['term'])): ?><span class="error"><?= e($errors['term']) ?></span><?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if ($repo->hasColumn('BOARD_Bio')): ?>
            <div class="field <?= isset($errors['bio']) ? 'has-error' : '' ?>">
                <label for="b-bio">Bio</label>
                <textarea id="b-bio" name="bio" rows="6" maxlength="<?= $max['bio'] ?>"><?= e($row['bio'] ?? '') ?></textarea>
                <small class="muted">Shown on their region’s page if they’re a regional representative. Leave a blank line between paragraphs.</small>
                <?php if (isset($errors['bio'])): ?><span class="error"><?= e($errors['bio']) ?></span><?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if ($photos): ?>
            <div class="field <?= isset($errors['photo']) ? 'has-error' : '' ?>">
                <label for="b-photo">Photo</label>
                <div class="photo-edit">
                    <span class="avatar avatar-lg">
                        <?php if ($photoPath): ?><img src="<?= asset('img/' . $photoPath) ?>" alt="" data-photo-preview>
                        <?php else: ?><?= icon('user') ?><img alt="" data-photo-preview hidden><?php endif; ?>
                    </span>
                    <div>
                        <input id="b-photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp,image/gif" data-photo-input>
                        <small class="muted">JPG, PNG, WebP or GIF, up to <?= $maxMb ?> MB. A head-and-shoulders shot works best; it’s shown in a circle.</small>
                        <?php if ($photoPath): ?>
                            <label class="check-row"><input type="checkbox" name="remove_photo" value="1"> Remove current photo</label>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if (isset($errors['photo'])): ?><span class="error"><?= e($errors['photo']) ?></span><?php endif; ?>
            </div>
        <?php else: ?>
            <p class="note">Photos: run <code>sql/002_board_photo.sql</code> in phpMyAdmin to turn on photo uploads.</p>
        <?php endif; ?>
        <div class="btn-row">
            <button class="btn btn-primary" type="submit">Save</button>
            <a class="btn btn-ghost" href="<?= url('/admin/board') ?>">Cancel</a>
        </div>
    </form>

    <?php if (!empty($wa)): $f = e($wa['field'] ?? 'Club Role'); ?>
    <form class="panel admin-form narrow-form" method="post" action="<?= url('/admin/board/' . $row['id'] . '/export') ?>" style="margin-top:24px">
        <?= csrf_field() ?>
        <h3>Wild Apricot <?= $f ?></h3>
        <?php if ($wa['status'] === 'error'): ?>
            <p class="muted"><?= e($wa['error']) ?></p>
        <?php elseif ($wa['status'] === 'no-email'): ?>
            <p class="muted">Set Contact to the email on their Wild Apricot record to export their section.</p>
        <?php elseif ($wa['status'] === 'not-found'): ?>
            <p class="muted">No Wild Apricot contact has the email <?= e($wa['email']) ?>.</p>
        <?php else: ?>
            <p>In Wild Apricot now: <b><?= $wa['from'] !== null ? e($wa['from']) : 'Not set' ?></b>
                <?php if ($wa['status'] === 'same'): ?><span class="tag tag-open">Up to date</span><?php endif; ?></p>
            <?php if ($wa['status'] === 'change'): ?>
                <p class="muted">Their saved section will set it to “<?= e($wa['to']) ?>”. Save any changes above first.</p>
                <button class="btn btn-primary" type="submit">Export “<?= e($wa['to']) ?>” to Wild Apricot</button>
            <?php elseif ($wa['status'] === 'no-choice'): ?>
                <p class="muted">Wild Apricot’s <?= $f ?> field has no “<?= e($wa['to']) ?>” choice. The choices Wild Apricot returned are:
                    <?= $wa['choices'] ? e(implode(', ', array_map(fn ($c) => "“{$c}”", $wa['choices']))) : 'none' ?>.</p>
            <?php endif; ?>
        <?php endif; ?>
    </form>
    <?php endif; ?>
</section>
