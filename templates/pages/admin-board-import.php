<?php /** @var array $people @var ?string $error @var string $group */
$new = array_filter($people, fn ($p) => !$p['exists']); ?>
<section class="page-head container" style="padding-bottom:28px">
    <p class="eyebrow"><a href="<?= url('/admin') ?>">Admin</a> · <a href="<?= url('/admin/board') ?>">Board members</a></p>
    <h1>Import from Wild Apricot</h1>
    <p class="lead-dark">Members of the “<?= e($group) ?>” group. Imports name and email; Wild Apricot doesn’t store board titles, so add those after.</p>
</section>

<section class="container" style="padding-bottom:88px">
    <?php if ($error): ?><div class="form-error"><?= e($error) ?></div><?php endif; ?>
    <?php if ($people): ?>
        <form class="panel" method="post" action="<?= url('/admin/board/import') ?>">
            <?= csrf_field() ?>
            <div class="table-wrap">
            <table class="admin-table">
                <thead><tr><th></th><th>Name</th><th>Email</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($people as $p): ?>
                    <tr class="<?= $p['exists'] ? 'is-dim' : '' ?>">
                        <td><?php if ($p['exists']): ?><span class="tag">On board</span><?php else: ?>
                            <input type="checkbox" name="contacts[]" value="<?= (int) $p['contact_id'] ?>" checked aria-label="Import <?= e($p['name']) ?>"><?php endif; ?></td>
                        <td><b><?= e($p['name']) ?></b></td>
                        <td class="muted"><?= e($p['email']) ?></td>
                        <td><span class="tag <?= $p['status'] === 'Active' ? 'tag-open' : '' ?>"><?= e($p['status']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <div class="btn-row" style="margin-top:18px">
                <?php if ($new): ?><button class="btn btn-primary" type="submit">Import selected</button><?php endif; ?>
                <a class="btn btn-ghost" href="<?= url('/admin/board') ?>"><?= $new ? 'Cancel' : 'Back' ?></a>
            </div>
            <?php if (!$new): ?><p class="note">Everyone in the group is already on the board list.</p><?php endif; ?>
        </form>
    <?php endif; ?>
</section>
