<?php
/** @var array $issue @var bool $membersOnly */
$membersOnly ??= false;
$inArchive = is_active_member(current_member());
$pdfUrl = url($issue['pdf_url']);
?>
<section class="reader" data-reader
         data-pdf="<?= e($pdfUrl) ?>"
         data-lib="<?= e(asset('vendor/pdfjs/pdf.min.js')) ?>"
         data-worker="<?= e(asset('vendor/pdfjs/pdf.worker.min.js')) ?>"
         data-label="<?= e($issue['label']) ?>">
    <div class="container reader-head">
        <div>
            <?php if ($inArchive): ?>
                <a class="reader-back" href="<?= url('/members-only/nsx-driver#y' . $issue['year']) ?>"><?= icon('arrow', 'icon icon-flip') ?> NSX Driver archive</a>
            <?php else: ?>
                <a class="reader-back" href="<?= url('/#nsx-driver') ?>"><?= icon('arrow', 'icon icon-flip') ?> Back to the home page</a>
            <?php endif; ?>
            <h1>NSX Driver, <?= e($issue['label']) ?></h1>
        </div>
        <?php if (!$inArchive): ?>
            <p class="reader-join">Members get every issue in print and can read the whole archive. <a href="<?= url('/join') ?>">Join the club</a></p>
        <?php endif; ?>
    </div>

    <div class="reader-stage" data-stage>
        <button class="reader-turn reader-prev" type="button" data-prev aria-label="Previous page" disabled><?= icon('chevron') ?></button>
        <div class="reader-viewport" data-viewport tabindex="0" aria-label="Magazine pages. Use the left and right arrow keys to turn pages.">
            <div class="reader-book" data-book hidden>
                <div class="reader-page reader-left" data-side="left"><canvas role="img"></canvas></div>
                <div class="reader-page reader-right" data-side="right"><canvas role="img"></canvas></div>
                <div class="reader-leaf" data-leaf hidden>
                    <div class="leaf-face leaf-front"><canvas></canvas></div>
                    <div class="leaf-face leaf-back"><canvas></canvas></div>
                </div>
            </div>
            <div class="reader-status" data-status role="status">
                <span class="reader-spinner" aria-hidden="true"></span>
                <span data-status-text>Loading the issue…</span>
            </div>
        </div>
        <button class="reader-turn reader-next" type="button" data-next aria-label="Next page" disabled><?= icon('chevron') ?></button>
    </div>

    <div class="container reader-bar" data-bar hidden>
        <output class="reader-count" data-count aria-live="polite"></output>
        <label class="reader-scrub">
            <span class="sr-only">Go to page</span>
            <input type="range" min="1" max="1" value="1" step="1" data-scrub>
        </label>
        <div class="reader-tools">
            <button class="btn btn-ghost btn-sm" type="button" data-zoom aria-pressed="false">Zoom in</button>
            <button class="btn btn-ghost btn-sm" type="button" data-fullscreen hidden>Full screen</button>
        </div>
    </div>

    <noscript>
        <div class="container"><p class="reader-error">The page-turn reader needs JavaScript. Turn it on in your browser to read this issue.</p></div>
    </noscript>
</section>
<script type="module" src="<?= asset('js/reader.js') ?>"></script>
