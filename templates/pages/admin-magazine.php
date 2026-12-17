<?php
/** @var array $issues @var ?array $home @var array $form @var array $errors @var int $maxBytes @var bool $writable */
$mb = (int) floor($maxBytes / 1048576);
$byYear = [];
foreach ($issues as $i) {
    $byYear[$i['year']][] = $i;
}
$err = fn (string $k) => isset($errors[$k]) ? '<span class="error">' . e($errors[$k]) . '</span>' : '';
$cls = fn (string $k) => isset($errors[$k]) ? 'has-error' : ''; ?>
<section class="page-head container" style="padding-bottom:28px">
    <p class="eyebrow"><a href="<?= url('/account#admin-tools') ?>">My NSXCA Admin Tools</a></p>
    <h1>NSX Driver issues</h1>
    <p class="lead-dark">The newest issue (highest year, then highest issue number) is shown on the home page and free for everyone. Members can read every issue in the NSX Driver archive.</p>
</section>

<section class="container magazine-admin" style="padding-bottom:88px">
    <form class="panel admin-form magazine-upload" method="post" action="<?= url('/admin/magazine') ?>" enctype="multipart/form-data"
          data-magazine-upload data-max-bytes="<?= $maxBytes ?>"
          data-lib="<?= e(asset('vendor/pdfjs/pdf.min.js')) ?>" data-worker="<?= e(asset('vendor/pdfjs/pdf.worker.min.js')) ?>">
        <?= csrf_field() ?>
        <h2>Upload an issue</h2>
        <?php if (!$writable): ?>
            <div class="form-error">The folder documents/NSXDriver on the server isn’t writable, so uploads will fail. Set its permissions to 755 (or ask the host).</div>
        <?php elseif ($errors): ?>
            <div class="form-error">Please fix the highlighted fields.<?= isset($errors['pdf']) || isset($errors['cover']) ? ' Choose the PDF again before uploading.' : '' ?></div>
        <?php endif; ?>

        <div class="magazine-upload-grid">
            <div class="magazine-upload-fields">
                <div class="field <?= $cls('pdf') ?>">
                    <label for="m-pdf">PDF of the issue *</label>
                    <input id="m-pdf" type="file" name="pdf" accept="application/pdf,.pdf" required data-pdf-input>
                    <small class="muted">Up to <?= $mb ?> MB. Choosing it fills in the cover, year, issue number and story list below; check them before uploading.</small>
                    <?= $err('pdf') ?>
                </div>

                <div class="field-row">
                    <div class="field <?= $cls('year') ?>">
                        <label for="m-year">Year *</label>
                        <input id="m-year" type="number" name="year" min="1998" max="<?= (int) date('Y') + 1 ?>" value="<?= e((string) $form['year']) ?>" required data-year>
                        <?= $err('year') ?>
                    </div>
                    <div class="field <?= $cls('number') ?>">
                        <label for="m-number">Issue number *</label>
                        <input id="m-number" type="number" name="number" min="1" max="12" value="<?= e((string) $form['number']) ?>" required data-number>
                        <?= $err('number') ?>
                    </div>
                </div>
                <small class="muted field-note">The issue is filed under its year in documents/NSXDriver and named, for example, <?= e((string) ((int) $form['year'] ?: date('Y'))) ?>-NSXDriver-Issue1.pdf.</small>

                <div class="field <?= $cls('highlights') ?>">
                    <label for="m-highlights">Story list</label>
                    <textarea id="m-highlights" name="highlights" rows="7" data-highlights placeholder="One story per line"><?= e($form['highlights']) ?></textarea>
                    <small class="muted" data-highlights-note>One story per line, up to <?= NSXCA\Services\Magazine::MAX_HIGHLIGHTS ?>. Shown on the home page beside the cover. Filled in from the issue’s contents page when it can be found.</small>
                    <?= $err('highlights') ?>
                </div>

                <div class="field <?= $cls('replace') ?>">
                    <label class="check-row"><input type="checkbox" name="replace" value="1" <?= !empty($form['replace']) ? 'checked' : '' ?>> If this issue is already on the site, replace it</label>
                    <?= $err('replace') ?>
                </div>
            </div>

            <div class="field magazine-cover-field <?= $cls('cover') ?>">
                <label for="m-cover">Cover</label>
                <div class="magazine-cover-preview" data-cover-preview>
                    <img alt="Cover preview" hidden data-cover-img>
                    <span class="muted" data-cover-status>Made from page 1 when you choose the PDF.</span>
                </div>
                <input id="m-cover" type="file" name="cover" accept="image/jpeg,image/png,image/webp" data-cover-input>
                <small class="muted">To use a different picture, choose a JPG, PNG or WebP here (up to 5 MB).</small>
                <?= $err('cover') ?>
            </div>
        </div>

        <div class="btn-row">
            <button class="btn btn-primary" type="submit" data-upload-btn><?= icon('upload') ?> Upload issue</button>
            <span class="muted" data-upload-status role="status"></span>
        </div>
    </form>

    <h2 class="magazine-list-head">Issues on the site</h2>
    <?php if (!$issues): ?>
        <p class="muted">No issues yet.</p>
    <?php endif; ?>
    <?php foreach ($byYear as $year => $list): ?>
        <h3 class="magazine-year"><?= (int) $year ?></h3>
        <ul class="magazine-issues">
            <?php foreach ($list as $i): $isHome = $home && $home['pdf'] === $i['pdf']; ?>
                <li class="panel magazine-issue">
                    <?php if ($i['cover_url']): ?>
                        <img src="<?= url($i['cover_url']) ?>" alt="" width="72" height="93" loading="lazy">
                    <?php else: ?>
                        <span class="magazine-nocover">No cover</span>
                    <?php endif; ?>
                    <div>
                        <h4><?= e($i['label']) ?></h4>
                        <p class="muted">
                            <?= count($i['highlights']) ? count($i['highlights']) . ' ' . (count($i['highlights']) === 1 ? 'story' : 'stories') . ' listed' : 'No story list' ?>,
                            <?= round(filesize($i['pdf']) / 1048576, 1) ?> MB
                        </p>
                        <?php if ($isHome): ?><span class="tag tag-national">On the home page</span><?php endif; ?>
                    </div>
                    <div class="magazine-issue-actions">
                        <a class="btn btn-ghost btn-sm" href="<?= url($i['url']) ?>">Read</a>
                        <a class="btn btn-ghost btn-sm" href="<?= url('/admin/magazine/' . $i['year'] . '/' . $i['slug']) ?>">Edit</a>
                        <details class="event-delete">
                            <summary class="btn btn-ghost btn-sm">Delete</summary>
                            <form method="post" action="<?= url('/admin/magazine/' . $i['year'] . '/' . $i['slug'] . '/delete') ?>">
                                <?= csrf_field() ?>
                                <p class="note">This removes the PDF, cover and story list from the server. It can’t be undone; keep your own copy of the PDF.</p>
                                <button class="btn btn-danger btn-sm" type="submit">Delete <?= e($i['label']) ?></button>
                            </form>
                        </details>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endforeach; ?>
</section>
<script type="module" src="<?= asset('js/magazine-admin.js') ?>"></script>
