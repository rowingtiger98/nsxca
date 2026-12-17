<?php
/**
 * NSXPO countdown drawn as an NSX tachometer: 0–9 ×1000 r/min, redline from 8.
 * The needle climbs as the event gets closer (a year out = 0, event day = 9).
 * Rendered server-side so it works without JS; site.js keeps the number and needle live.
 *
 * @var string $target ISO start date/time of the event
 * @var string $label  text under the day count
 */
$max = 9; $redline = 8;
$a0 = -210; $a1 = 30;                       // sweep, degrees (0 = 3 o'clock)
$cx = 260; $cy = 260; $R = 230;
$days = max(0, (int) floor(((new DateTimeImmutable($target))->getTimestamp() - time()) / 86400));
$angle = fn (float $v): float => $a0 + ($a1 - $a0) * $v / $max;
$pt = fn (float $r, float $deg): array => [round($cx + $r * cos(deg2rad($deg)), 2), round($cy + $r * sin(deg2rad($deg)), 2)];
$arc = function (float $r, float $from, float $to) use ($pt): string {
    [$x1, $y1] = $pt($r, $from); [$x2, $y2] = $pt($r, $to);
    return sprintf('M%s %sA%s %s 0 %d 1 %s %s', $x1, $y1, $r, $r, ($to - $from) > 180 ? 1 : 0, $x2, $y2);
};
$needleDeg = $angle($max * max(0, min(1, 1 - $days / 365)));
?>
<div class="tach" data-countdown="<?= e($target) ?>" data-tach="<?= $a0 ?>,<?= $a1 ?>,<?= $max ?>">
    <svg viewBox="0 0 520 520" aria-hidden="true">
        <circle class="tach-face" cx="<?= $cx ?>" cy="<?= $cy ?>" r="<?= $R + 18 ?>"/>
        <path class="tach-track" d="<?= $arc($R - 6, $a0, $a1) ?>"/>
        <path class="tach-redzone" d="<?= $arc($R - 14, $angle($redline), $a1) ?>"/>
        <?php for ($i = 0; $i <= $max * 5; $i++):
            $v = $i / 5; $major = $i % 5 === 0; $d = $angle($v);
            [$x1, $y1] = $pt($R - 6, $d); [$x2, $y2] = $pt($R - ($major ? 36 : 20), $d); ?>
            <line class="<?= $major ? 'tick-major' : 'tick' ?><?= $v >= $redline ? ' is-red' : '' ?>" x1="<?= $x1 ?>" y1="<?= $y1 ?>" x2="<?= $x2 ?>" y2="<?= $y2 ?>"/>
            <?php if ($major): [$tx, $ty] = $pt($R - 66, $d); ?>
                <text class="tach-num<?= $v >= $redline ? ' is-red' : '' ?>" x="<?= $tx ?>" y="<?= $ty + 11 ?>"><?= (int) $v ?></text>
            <?php endif; ?>
        <?php endfor; ?>
        <text class="tach-unit" x="<?= $cx ?>" y="<?= $cy - 64 ?>">×1000 r/min</text>
        <line class="tach-needle" data-needle x1="<?= $cx - 26 ?>" y1="<?= $cy ?>" x2="<?= $cx + $R - 28 ?>" y2="<?= $cy ?>"
              transform="rotate(<?= round($needleDeg, 2) ?> <?= $cx ?> <?= $cy ?>)"/>
        <circle class="tach-hub" cx="<?= $cx ?>" cy="<?= $cy ?>" r="20"/>
    </svg>
    <p class="tach-read"><b data-d><?= $days ?></b><span><?= e($label) ?></span></p>
</div>
