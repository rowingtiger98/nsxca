<?php /** @var array $row @var array $view @var array $choices @var array $taken @var array $errors @var bool $isAdmin */
$max = NSXCA\Repositories\Regions::MAX;
$store = services()->regionImages();
$mb = (int) round($store->maxBytes() / 1048576);
$states = is_array($row['states']) ? implode(', ', $row['states']) : (string) $row['states'];
$err = fn (string $k) => isset($errors[$k]) ? '<span class="error">' . e($errors[$k]) . '</span>' : '';
$cls = fn (string $k) => isset($errors[$k]) ? 'has-error' : ''; ?>
<section class="page-head container" style="padding-bottom:28px">
    <p class="eyebrow"><a href="<?= url('/admin') ?>">Admin</a><?php if ($isAdmin): ?> · <a href="<?= url('/admin/regions') ?>">Regions</a><?php endif; ?></p>
    <h1><?= e($view['name']) ?> region</h1>
    <p class="lead-dark"><a href="<?= url('/regions/' . $view['slug']) ?>">View the region page</a></p>
</section>

<section class="container" style="padding-bottom:88px">
    <form class="panel admin-form narrow-form region-form" method="post" action="<?= url('/admin/regions/' . $row['id']) ?>" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <?php if ($errors): ?><div class="form-error">Please fix the highlighted fields.</div><?php endif; ?>

        <?php if ($isAdmin): ?>
            <div class="field <?= $cls('name') ?>">
                <label for="r-name">Name *</label>
                <input id="r-name" name="name" value="<?= e((string) $row['name']) ?>" maxlength="<?= $max['name'] ?>" required>
                <small class="muted">Also sets the page address: /regions/<?= e($view['slug']) ?></small>
                <?= $err('name') ?>
            </div>
            <div class="field <?= $cls('states') ?>">
                <label for="r-states">States / areas</label>
                <input id="r-states" name="states" value="<?= e($states) ?>" maxlength="<?= $max['states'] ?>">
                <small class="muted">Separate with commas, e.g. WA, OR, ID</small>
                <?= $err('states') ?>
            </div>
            <div class="field <?= $cls('board_id') ?>">
                <label for="r-rep">Representative</label>
                <select id="r-rep" name="board_id">
                    <option value="">None yet</option>
                    <?php foreach ($choices as $b): ?>
                        <option value="<?= (int) $b['id'] ?>" <?= (int) $row['board_id'] === (int) $b['id'] ? 'selected' : '' ?>>
                            <?= e($b['name']) ?><?= $b['title'] ? ' · ' . e($b['title']) : '' ?><?= isset($taken[$b['id']]) ? ' (rep for ' . e($taken[$b['id']]) . ')' : '' ?><?= !empty($b['not_rep']) ? ' (no longer in Regional Representatives)' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <small class="muted">Board members in the “Regional Representatives” section. Their board Contact email receives this region’s contact form, and is the login that lets them edit this region.</small>
                <?= $err('board_id') ?>
            </div>
        <?php endif; ?>

        <div class="field <?= $cls('description') ?>">
            <label for="r-description">About the region</label>
            <textarea id="r-description" name="description" rows="7" maxlength="<?= $max['description'] ?>"><?= e((string) $row['description']) ?></textarea>
            <small class="muted">Shown at the top of the region page. Leave a blank line between paragraphs. The first paragraph also appears on the Regions list.</small>
            <?= $err('description') ?>
        </div>

        <div class="field <?= $cls('image') ?>">
            <label for="r-image">Banner image</label>
            <img class="banner-preview" src="<?= asset('img/' . $view['banner']) ?>" alt="" data-photo-preview>
            <input id="r-image" type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif" data-photo-input>
            <small class="muted">A wide landscape photo works best (at least 1600 pixels across). JPG, PNG, WebP or GIF, up to <?= $mb ?> MB.</small>
            <?php if ($store->owns($row['image'])): ?>
                <label class="check-row"><input type="checkbox" name="remove_image" value="1"> Remove this banner (use the site’s default photo)</label>
            <?php endif; ?>
            <?= $err('image') ?>
        </div>

        <div class="btn-row">
            <button class="btn btn-primary" type="submit">Save</button>
            <a class="btn btn-ghost" href="<?= url($isAdmin ? '/admin/regions' : '/admin') ?>">Cancel</a>
        </div>
        <p class="note">The representative’s photo and bio are edited on their board profile<?= $isAdmin ? ' (Board members → Edit)' : ' (Admin → My board profile)' ?>.</p>
    </form>
</section>
