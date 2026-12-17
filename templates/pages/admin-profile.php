<?php /** @var ?array $row @var array $errors @var bool $hasBio */
$photoPath = NSXCA\Services\BoardPhotos::path($row['photo'] ?? null);
$maxMb = (int) round(services()->boardPhotos()->maxBytes() / 1048576); ?>
<section class="page-head container" style="padding-bottom:28px">
    <p class="eyebrow"><a href="<?= url('/admin') ?>">Admin</a></p>
    <h1>My board profile</h1>
    <p class="lead-dark">Your photo and bio as they appear on the <a href="<?= url('/about#board') ?>">About page</a><?= is_region_rep() ? ' and your region’s page' : '' ?>.</p>
</section>

<section class="container" style="padding-bottom:88px">
    <?php if (!$row): ?>
        <div class="panel">
            <p class="muted">No board member on the site has your login email (<?= e(current_member()['email'] ?? '') ?>) as their Contact. Ask a site administrator to set it on your board member entry.</p>
        </div>
    <?php else: ?>
    <form class="panel admin-form narrow-form" method="post" action="<?= url('/admin/profile') ?>" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <?php if ($errors): ?><div class="form-error">Please fix the highlighted fields.</div><?php endif; ?>
        <p><b><?= e($row['name']) ?></b><?= $row['title'] ? ' · ' . e($row['title']) : '' ?><br>
            <small class="muted">To change your name, title or email, ask a site administrator.</small></p>

        <div class="field <?= isset($errors['photo']) ? 'has-error' : '' ?>">
            <label for="p-photo">Photo</label>
            <div class="photo-edit">
                <span class="avatar avatar-lg">
                    <?php if ($photoPath): ?><img src="<?= asset('img/' . $photoPath) ?>" alt="" data-photo-preview>
                    <?php else: ?><?= icon('user') ?><img alt="" data-photo-preview hidden><?php endif; ?>
                </span>
                <div>
                    <input id="p-photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp,image/gif" data-photo-input>
                    <small class="muted">JPG, PNG, WebP or GIF, up to <?= $maxMb ?> MB. A head-and-shoulders shot works best; it’s shown in a circle.</small>
                    <?php if ($photoPath): ?>
                        <label class="check-row"><input type="checkbox" name="remove_photo" value="1"> Remove current photo</label>
                    <?php endif; ?>
                </div>
            </div>
            <?php if (isset($errors['photo'])): ?><span class="error"><?= e($errors['photo']) ?></span><?php endif; ?>
        </div>

        <?php if ($hasBio): ?>
            <div class="field <?= isset($errors['bio']) ? 'has-error' : '' ?>">
                <label for="p-bio">Bio</label>
                <textarea id="p-bio" name="bio" rows="7" maxlength="<?= NSXCA\Repositories\BoardMembers::MAX['bio'] ?>"><?= e((string) ($row['bio'] ?? '')) ?></textarea>
                <small class="muted">A few sentences about you: your NSX, how long you’ve been a member, what you enjoy organising. Leave a blank line between paragraphs.</small>
                <?php if (isset($errors['bio'])): ?><span class="error"><?= e($errors['bio']) ?></span><?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="btn-row">
            <button class="btn btn-primary" type="submit">Save</button>
            <a class="btn btn-ghost" href="<?= url('/admin') ?>">Cancel</a>
        </div>
    </form>
    <?php endif; ?>
</section>
