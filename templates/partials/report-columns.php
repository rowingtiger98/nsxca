<?php
/** Columns over time that are also a table (screen readers and print get the numbers).
 *  @var array $cols label => count  @var string $caption  @var ?callable $fmt label formatter */
$fmt ??= fn ($l) => (string) $l;
$max = max(1, ...array_values($cols ?: [0])); ?>
<figure class="report-columns">
    <figcaption><?= e($caption) ?></figcaption>
    <ol class="report-cols" aria-hidden="true">
        <?php foreach ($cols as $label => $n): ?>
            <li>
                <span class="report-col-value"><?= number_format($n) ?></span>
                <span class="report-col" style="height: <?= round($n / $max * 100, 1) ?>%"></span>
                <span class="report-col-label"><?= e($fmt($label)) ?></span>
            </li>
        <?php endforeach; ?>
    </ol>
    <table class="sr-only">
        <caption><?= e($caption) ?></caption>
        <tr><th scope="col">Period</th><th scope="col">Members</th></tr>
        <?php foreach ($cols as $label => $n): ?><tr><th scope="row"><?= e($fmt($label)) ?></th><td><?= $n ?></td></tr><?php endforeach; ?>
    </table>
</figure>
