<?php
/** @var array $event */
$loc = trim(implode(', ', array_filter([$event['city'] ?? '', $event['state'] ?? ''])));
$style = $event['image_style'] ?? 'photo';
$typeLabel = ['nsxpo' => 'NSXPO', 'national' => 'National', 'regional' => 'Regional', 'social' => 'Social', 'track' => 'Track'][$event['type']] ?? 'Event';
$start = new DateTimeImmutable($event['start']);
?>
<article class="event-card" data-region="<?= e($event['region'] ?? 'national') ?>" data-type="<?= e($event['type']) ?>">
    <a class="event-card-media media-<?= e($style) ?>" href="<?= url('/events/' . $event['slug']) ?>" tabindex="-1" aria-hidden="true">
        <img src="<?= asset('img/' . $event['image']) ?>" alt="" loading="lazy">
        <span class="date-chip"><b><?= $start->format('M') ?></b><?= $start->format('j') ?></span>
    </a>
    <div class="event-card-body">
        <div class="eyebrow-row">
            <span class="tag tag-<?= e($event['type']) ?>"><?= e($typeLabel) ?></span>
            <?php if (!empty($event['registration']['open'])): ?><span class="tag tag-open">Registration open</span><?php endif; ?>
        </div>
        <h3><a href="<?= url('/events/' . $event['slug']) ?>"><?= e($event['name']) ?></a></h3>
        <p class="meta"><?= icon('calendar') ?> <?= e(date_range($event['start'], $event['end'])) ?></p>
        <?php if ($loc): ?><p class="meta"><?= icon('pin') ?> <?= e($loc) ?></p><?php endif; ?>
        <p class="summary"><?= e($event['summary']) ?></p>
    </div>
</article>
