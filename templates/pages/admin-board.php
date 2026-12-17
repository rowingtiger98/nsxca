<?php /** @var array $rows @var array $errors @var array $old @var NSXCA\Repositories\BoardMembers $repo */
$max = NSXCA\Repositories\BoardMembers::MAX; ?>
<section class="page-head container" style="padding-bottom:28px">
    <p class="eyebrow"><a href="<?= url('/admin') ?>">Admin</a></p>
    <h1>Board members</h1>
    <p class="lead-dark">Shown on the <a href="<?= url('/about#board') ?>">About page</a>, grouped by section and sorted by title. Members without a section are hidden there until classified.</p>
</section>

<section class="container" style="padding-bottom:88px">
    <div class="panel">
        <div class="admin-head">
            <h3><?= count($rows) ?> board member<?= count($rows) === 1 ? '' : 's' ?></h3>
            <span class="btn-row">
                <a class="btn btn-ghost btn-sm" href="<?= url('/admin/board/import') ?>"><?= icon('users') ?> Import from Wild Apricot</a>
                <?php if ($rows && $repo->hasColumn('BOARD_Role')): ?><a class="btn btn-ghost btn-sm" href="<?= url('/admin/board/export') ?>">Export to Wild Apricot</a><?php endif; ?>
            </span>
        </div>
        <?php if (!$rows): ?>
            <p class="muted">No board members yet. Import them from Wild Apricot or add them below.</p>
        <?php else: ?>
            <div class="table-wrap">
            <table class="admin-table">
                <thead><tr><th>Name</th><th>Title</th><?php if ($repo->hasColumn('BOARD_Role')): ?><th>Section</th><?php endif; ?><th>Contact</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><span class="name-cell"><span class="avatar avatar-sm"><?php if ($p = NSXCA\Services\BoardPhotos::path($r['photo'] ?? null)): ?><img src="<?= asset('img/' . $p) ?>" alt=""><?php else: ?><?= icon('user') ?><?php endif; ?></span><b><?= e($r['name']) ?></b></span></td>
                        <td><?= $r['title'] !== null && $r['title'] !== '' ? e($r['title']) : '<span class="muted">No title yet</span>' ?><?= ($r['term'] ?? '') !== '' ? '<br><small class="muted">' . e($r['term']) . '</small>' : '' ?></td>
                        <?php if ($repo->hasColumn('BOARD_Role')): ?>
                            <td><?= ($r['role'] ?? '') !== '' ? '<span class="tag">' . e($r['role']) . '</span>' : '<span class="tag tag-warn" title="Hidden from the About page">Unclassified</span>' ?></td>
                        <?php endif; ?>
                        <td class="muted"><?= e($r['contact'] ?? '') ?></td>
                        <td class="row-actions">
                            <a class="btn btn-ghost btn-sm" href="<?= url('/admin/board/' . $r['id']) ?>">Edit</a>
                            <details class="confirm">
                                <summary class="btn btn-ghost btn-sm">Delete</summary>
                                <form method="post" action="<?= url('/admin/board/' . $r['id'] . '/delete') ?>" data-busy="Removing…">
                                    <?= csrf_field() ?>
                                    <span>Remove <?= e($r['name']) ?>?</span>
                                    <button class="btn btn-primary btn-sm" type="submit">Yes, remove</button>
                                    <?php if (filter_var(trim((string) $r['contact']), FILTER_VALIDATE_EMAIL)): ?>
                                        <label class="check-row confirm-option"><input type="checkbox" name="remove_wa" value="1" checked data-busy-label="Removing from Wild Apricot…"> Also remove from the Wild Apricot “<?= e((string) config('board_group', 'Board Members')) ?>” group<?= $repo->hasColumn('BOARD_Role') ? ' and clear their Club Role' : '' ?></label>
                                    <?php endif; ?>
                                </form>
                            </details>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
    </div>

    <form class="panel admin-form" method="post" action="<?= url('/admin/board') ?>" style="margin-top:24px" data-busy="Adding…">
        <?= csrf_field() ?>
        <h3>Add a board member</h3>
        <?php if ($errors): ?><div class="form-error">Please fix the highlighted fields.</div><?php endif; ?>
        <div class="admin-fields">
            <?php foreach (['name' => 'Name', 'title' => 'Title', 'contact' => 'Contact (email or phone)'] as $k => $label): ?>
                <div class="field <?= isset($errors[$k]) ? 'has-error' : '' ?>">
                    <label for="b-<?= $k ?>"><?= e($label) ?><?= $k === 'name' ? ' *' : '' ?></label>
                    <input id="b-<?= $k ?>" name="<?= $k ?>" value="<?= e($old[$k] ?? '') ?>" maxlength="<?= $max[$k] ?>" <?= $k === 'name' ? 'required' : '' ?>>
                    <?php if (isset($errors[$k])): ?><span class="error"><?= e($errors[$k]) ?></span><?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="admin-fields">
        <?php if ($repo->hasColumn('BOARD_Role')): ?>
            <div class="field <?= isset($errors['role']) ? 'has-error' : '' ?>">
                <label for="b-role">Section on the About page</label>
                <select id="b-role" name="role">
                    <option value="">Not classified (hidden from About page)</option>
                    <?php foreach (NSXCA\Repositories\BoardMembers::ROLES as $role): ?>
                        <option value="<?= e($role) ?>" <?= ($old['role'] ?? '') === $role ? 'selected' : '' ?>><?= e($role) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['role'])): ?><span class="error"><?= e($errors['role']) ?></span><?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if ($repo->hasColumn('BOARD_Term')): ?>
            <div class="field <?= isset($errors['term']) ? 'has-error' : '' ?>">
                <label for="b-term">Term <span class="muted">(optional, e.g. 2024 - 2029)</span></label>
                <input id="b-term" name="term" value="<?= e($old['term'] ?? '') ?>" maxlength="32">
                <?php if (isset($errors['term'])): ?><span class="error"><?= e($errors['term']) ?></span><?php endif; ?>
            </div>
        <?php endif; ?>
        </div>
        <div class="field">
            <label class="check-row"><input type="checkbox" name="export_wa" value="1" data-busy-label="Adding to Wild Apricot…" <?=($old ? !empty($old['export_wa']) : true) ? 'checked' : '' ?>> Export to Wild Apricot</label>
            <small class="muted">Also adds them to the Wild Apricot “<?= e((string) config('board_group', 'Board Members')) ?>” group<?= $repo->hasColumn('BOARD_Role') ? ' and sets their Club Role to the section above (“None” if not classified)' : '' ?>, found by the email in Contact.</small>
        </div>
        <button class="btn btn-primary" type="submit">Add</button>
    </form>
</section>
