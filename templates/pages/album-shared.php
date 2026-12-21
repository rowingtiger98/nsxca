<?php /** @var array $photos @var int $page @var int $pages @var int $total */ ?>
<section class="page-head container" style="padding-bottom:24px">
    <p class="eyebrow"><a href="<?= url('/members-only') ?>">Members only</a></p>
    <h1>User Images</h1>
    <p class="lead-dark">Photos from members’ albums. Want to see yours here? Share it from <a href="<?= url('/members-only/my-album') ?>">My photo album</a>.</p>
</section>

<section class="container album" style="padding-bottom:96px">
    <?php if (!$photos): ?>
        <div class="panel album-empty">
            <p>No photos here yet. Be the first: add some to <a href="<?= url('/members-only/my-album') ?>">your album</a> and share them.</p>
        </div>
    <?php else: ?>
        <ul class="album-grid">
            <?php foreach ($photos as $p): $credit = $p['credit'] ?: 'a member'; ?>
                <li class="album-card album-card-shared">
                    <a class="album-thumb" href="<?= url('/album-photo/' . $p['id'] . '/full') ?>" data-lightbox
                       data-caption="<?= e(trim($p['caption'] . ($p['caption'] ? ' · ' : '') . 'Photo by ' . $credit)) ?>">
                        <img src="<?= url('/album-photo/' . $p['id'] . '/thumb') ?>" alt="<?= e($p['caption'] ?: 'Photo by ' . $credit) ?>" loading="lazy" width="<?= $p['width'] ?>" height="<?= $p['height'] ?>">
                    </a>
                    <div class="album-card-body">
                        <?php if ($p['caption'] !== ''): ?><p class="album-caption-text"><?= e($p['caption']) ?></p><?php endif; ?>
                        <p class="album-credit">Photo by <?= e($credit) ?></p>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if ($pages > 1): ?>
            <nav class="album-pager" aria-label="Pages">
                <?php if ($page > 1): ?><a class="btn btn-ghost btn-sm" href="<?= url('/members-only/user-images?page=' . ($page - 1)) ?>">Newer photos</a><?php endif; ?>
                <span class="muted">Page <?= $page ?> of <?= $pages ?></span>
                <?php if ($page < $pages): ?><a class="btn btn-ghost btn-sm" href="<?= url('/members-only/user-images?page=' . ($page + 1)) ?>">Older photos</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
