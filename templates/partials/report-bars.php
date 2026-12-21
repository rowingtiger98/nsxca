<?php
/** A bar chart that is also a table: one row per label, the bar shows its count.
 *  @var array $bars label => count (already in display order)  @var string $caption  @var ?int $of total for the percentage column (optional) */
$of ??= null;
$max = max(1, ...array_values($bars ?: [0])); ?>
<table class="report-bars">
    <caption><?= e($caption) ?></caption>
    <thead class="sr-only"><tr><th scope="col">Group</th><th scope="col">Members</th><?php if ($of): ?><th scope="col">Share</th><?php endif; ?></tr></thead>
    <tbody>
        <?php foreach ($bars as $label => $n): ?>
            <tr>
                <th scope="row"><?= e((string) $label) ?></th>
                <td class="report-bar-cell">
                    <span class="report-bar" style="width: <?= round($n / $max * 100, 1) ?>%"></span>
                    <span class="report-bar-value"><?= number_format($n) ?></span>
                </td>
                <?php if ($of): ?><td class="report-share"><?= $of ? round($n / $of * 100) : 0 ?>%</td><?php endif; ?>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>
