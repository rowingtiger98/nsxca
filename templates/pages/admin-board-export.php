<?php /** @var ?array $field @var array $plan @var ?string $error */
$changes = array_filter($plan, fn ($p) => $p['status'] === 'change');
$fieldName = $field['name'] ?? 'Club Role';
$label = [
    'same'      => ['Up to date', 'tag-open'],
    'no-email'  => ['No email to match', 'tag-warn'],
    'not-found' => ['Not found in Wild Apricot', 'tag-warn'],
    'no-choice' => ['Choice missing in Wild Apricot', 'tag-warn'],
]; ?>
<section class="page-head container" style="padding-bottom:28px">
    <p class="eyebrow"><a href="<?= url('/admin') ?>">Admin</a> · <a href="<?= url('/admin/board') ?>">Board members</a></p>
    <h1>Export to Wild Apricot</h1>
    <p class="lead-dark">Copies each board member’s section into the “<?= e($fieldName) ?>” field of their Wild Apricot record, matched by the email in Contact. Unclassified members, and people in the Wild Apricot board group who are no longer on this list, are set to “None”. Nothing changes until you press Export.</p>
</section>

<section class="container" style="padding-bottom:88px">
    <?php if ($error): ?><div class="form-error"><?= e($error) ?></div><?php endif; ?>
    <?php if ($plan): ?>
        <form class="panel" method="post" action="<?= url('/admin/board/export') ?>">
            <?= csrf_field() ?>
            <div class="table-wrap">
            <table class="admin-table">
                <thead><tr><th></th><th>Name</th><th>In Wild Apricot now</th><th>Will become</th></tr></thead>
                <tbody>
                <?php foreach ($plan as $p): $change = $p['status'] === 'change'; ?>
                    <tr class="<?= $change ? '' : 'is-dim' ?>">
                        <td><?php if ($change): ?>
                            <input type="checkbox" name="contacts[]" value="<?= (int) $p['contact_id'] ?>" checked aria-label="Export <?= e($p['name']) ?>">
                        <?php else: [$text, $cls] = $label[$p['status']]; ?>
                            <span class="tag <?= $cls ?>"><?= e($text) ?></span>
                        <?php endif; ?></td>
                        <td><b><?= e($p['name']) ?></b><br><small class="muted"><?= e($p['email'] ?: 'no contact') ?><?= $p['source'] === 'group' ? ' · in WA board group, not on this list' : '' ?></small></td>
                        <td><?= $p['from'] !== null ? e($p['from']) : '<span class="muted">Not set</span>' ?></td>
                        <td><?= $p['status'] === 'same' ? '<span class="muted">No change</span>' : ($p['contact_id'] ? '<b>' . e((string) $p['to']) . '</b>' : '<span class="muted">—</span>') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <div class="btn-row" style="margin-top:18px">
                <?php if ($changes): ?><button class="btn btn-primary" type="submit">Export <?= count($changes) ?> change<?= count($changes) === 1 ? '' : 's' ?></button><?php endif; ?>
                <a class="btn btn-ghost" href="<?= url('/admin/board') ?>"><?= $changes ? 'Cancel' : 'Back' ?></a>
            </div>
            <?php if (!$changes): ?><p class="note">Wild Apricot already matches the board list.</p><?php endif; ?>
            <?php if (array_filter($plan, fn ($p) => in_array($p['status'], ['no-email', 'not-found'], true))): ?>
                <p class="note">To export someone marked “No email” or “Not found”, set their Contact to the email on their Wild Apricot record.</p>
            <?php endif; ?>
            <?php if (array_filter($plan, fn ($p) => $p['status'] === 'no-choice')): ?>
                <p class="note">The “<?= e($fieldName) ?>” field in Wild Apricot is missing a choice used here. Its choices are: <?= e(implode(', ', $field['choices'] ?? [])) ?>.</p>
            <?php endif; ?>
        </form>
    <?php endif; ?>
</section>
