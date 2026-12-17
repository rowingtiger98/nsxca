<?php /** @var array $checks @var string $redirect */ ?>
<section class="container section narrow-col">
    <p class="eyebrow">Deploy aid</p>
    <h1>Setup check</h1>
    <p class="muted">Turn this page off (<code>'setup_check' => false</code>) once everything is green. It never shows secret values.</p>
    <table class="debug-table">
        <tbody>
        <?php foreach ($checks as [$label, $ok, $detail]): ?>
            <tr><td><?= $ok ? '✅' : '❌' ?></td><td><?= e($label) ?></td><td class="muted"><?= e($detail) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <p><b>Login callback (Wild Apricot sends members back here):</b><br><code><?= e($redirect) ?></code></p>
    <p class="muted">Its domain must be in the authorized app's trusted redirect domains.</p>
</section>
