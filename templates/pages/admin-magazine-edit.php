<?php
/** @var array $issue @var string $highlights @var array $errors */
$err = fn (string $k) => isset($errors[$k]) ? '<span class="error">' . e($errors[$k]) . '</span>' : '';
$cls = fn (string $k) => isset($errors[$k]) ? 'has-error' : ''; ?>
<section class="page-head container" style="padding-bottom:28px">
    <p class="eyebrow"><a href="<?= url('/account#admin-tools') ?>">My NSXCA Admin Tools</a> · <a href="<?= url('/admin/magazine') ?>">NSX Driver issues</a></p>
    <h1><?= e($issue['label']) ?></h1>
    <p class="lead-dark"><a href="<?= url($issue['url']) ?>">Read this issue</a>. To change the PDF itself, upload it again from <a href="<?= url('/admin/magazine') ?>">NSX Driver issues</a> and tick “replace it”.</p>
</section>

<section class="container" style="padding-bottom:88px">
    <form class="panel admin-form magazine-upload" method="post" action="<?= url('/admin/magazine/' . $issue['year'] . '/' . $issue['slug']) ?>" enctype="multipart/form-data"
          data-magazine-upload data-existing-pdf="<?= e(url($issue['pdf_url'])) ?>"
          data-lib="<?= e(asset('vendor/pdfjs/pdf.min.js')) ?>" data-worker="<?= e(asset('vendor/pdfjs/pdf.worker.min.js')) ?>">
        <?= csrf_field() ?>
        <?php if ($errors): ?><div class="form-error">Please fix the highlighted fields.</div><?php endif; ?>
        <div class="magazine-upload-grid">
            <div class="magazine-upload-fields">
                <div class="field">
                    <label for="m-highlights">Story list</label>
                    <textarea id="m-highlights" name="highlights" rows="9" data-highlights placeholder="One story per line"><?= e($highlights) ?></textarea>
                    <small class="muted" data-highlights-note>One story per line, up to <?= NSXCA\Services\Magazine::MAX_HIGHLIGHTS ?>. Shown on the home page beside the cover.</small>
                    <button class="btn btn-ghost btn-sm" type="button" data-read-contents>Fill in from the contents page</button>
                </div>
            </div>
            <div class="field magazine-cover-field <?= $cls('cover') ?>">
                <label for="m-cover">Cover</label>
                <div class="magazine-cover-preview" data-cover-preview>
                    <?php if ($issue['cover_url']): ?>
                        <img src="<?= url($issue['cover_url']) ?>" alt="Current cover" data-cover-img>
                    <?php else: ?>
                        <img alt="Cover preview" hidden data-cover-img>
                    <?php endif; ?>
                    <span class="muted" data-cover-status><?= $issue['cover_url'] ? '' : 'No cover yet.' ?></span>
                </div>
                <button class="btn btn-ghost btn-sm" type="button" data-make-cover>Make the cover from page 1</button>
                <input id="m-cover" type="file" name="cover" accept="image/jpeg,image/png,image/webp" data-cover-input>
                <small class="muted">Or choose a JPG, PNG or WebP (up to 5 MB). The current cover stays unless you change it.</small>
                <?= $err('cover') ?>
            </div>
        </div>
        <div class="btn-row">
            <button class="btn btn-primary" type="submit">Save changes</button>
            <a class="btn btn-ghost" href="<?= url('/admin/magazine') ?>">Cancel</a>
        </div>
    </form>
</section>
<script type="module" src="<?= asset('js/magazine-admin.js') ?>"></script>
