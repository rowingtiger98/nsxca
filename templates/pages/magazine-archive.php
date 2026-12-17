<?php
/** @var array $byYear year => issues (newest first) @var ?array $home */
$count = array_sum(array_map('count', $byYear)); ?>
<section class="page-head container" style="padding-bottom:12px">
    <p class="eyebrow"><a href="<?= url('/members-only') ?>">Members only</a></p>
    <h1>NSX Driver archive</h1>
    <p class="lead-dark">
        <?php if ($count): ?>
            <?= $count ?> issue<?= $count === 1 ? '' : 's' ?> of the club magazine, newest first. Choose a cover to read it with page turns.
        <?php else: ?>
            No issues are on the site yet. Check back soon.
        <?php endif; ?>
    </p>
    <?php if (count($byYear) > 1): ?>
        <nav class="archive-years" aria-label="Jump to a year">
            <?php foreach (array_keys($byYear) as $y): ?>
                <a href="#y<?= (int) $y ?>"><?= (int) $y ?></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>
</section>

<section class="container archive" style="padding-bottom:96px">
    <?php foreach ($byYear as $year => $issues): ?>
        <section class="archive-year" id="y<?= (int) $year ?>" aria-labelledby="yh<?= (int) $year ?>">
            <h2 class="archive-year-num" id="yh<?= (int) $year ?>"><?= (int) $year ?></h2>
            <ul class="archive-shelf">
                <?php foreach ($issues as $i): ?>
                    <li>
                        <a class="archive-issue" href="<?= url($i['url']) ?>">
                            <span class="archive-cover">
                                <?php if ($i['cover_url']): ?>
                                    <img src="<?= url($i['cover_url']) ?>" alt="" width="850" height="1100" loading="lazy">
                                <?php else: ?>
                                    <span class="archive-cover-blank"><b>NSX Driver</b><?= e($i['label']) ?></span>
                                <?php endif; ?>
                            </span>
                            <span class="archive-label"><?= $i['number'] ? 'Issue ' . (int) $i['number'] : e($i['label']) ?></span>
                            <?php if ($i['highlights']): ?>
                                <span class="archive-stories"><?= implode('<br>', array_map('e', array_slice($i['highlights'], 0, 3))) ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endforeach; ?>
</section>
