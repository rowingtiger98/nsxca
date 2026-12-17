<?php /** @var array $rows @var bool $isAdmin */ ?>
<section class="page-head container" style="padding-bottom:28px">
    <p class="eyebrow"><a href="<?= url('/admin') ?>">Admin</a></p>
    <h1>Regions</h1>
    <p class="lead-dark">Each region has its own page off the <a href="<?= url('/regions') ?>">Regions page</a>. Its representative is a board member in the “Regional Representatives” section; their name, email, photo and bio come from <a href="<?= url('/admin/board') ?>">Board members</a>.</p>
</section>

<section class="container" style="padding-bottom:88px">
    <div class="panel">
        <?php if (!$rows && $isAdmin): ?>
            <h3>No regions yet</h3>
            <p class="muted">Create the seven regions the site shows today (names, states, short descriptions and banners). Each is linked to the board member in the Regional Representatives section whose title is the region’s name, e.g. “NorthWest”.</p>
            <form method="post" action="<?= url('/admin/regions/seed') ?>">
                <?= csrf_field() ?>
                <button class="btn btn-primary" type="submit">Create the regions</button>
            </form>
        <?php elseif (!$rows): ?>
            <p class="muted">You’re not the representative of a region yet. Ask a site administrator to choose you on your region.</p>
        <?php else: ?>
            <div class="table-wrap">
            <table class="admin-table">
                <thead><tr><th>Region</th><th>Representative</th><th>States</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><b><?= e($r['name']) ?></b></td>
                        <td>
                            <?php if ($r['rep']): ?>
                                <span class="name-cell"><span class="avatar avatar-sm"><?php if ($r['rep_img']): ?><img src="<?= asset('img/' . $r['rep_img']) ?>" alt=""><?php else: ?><?= icon('user') ?><?php endif; ?></span><?= e($r['rep']) ?></span>
                                <?php if (!$r['email']): ?><br><span class="tag tag-warn" title="Their board Contact isn't an email: no contact form, and they can't edit">No email</span><?php endif; ?>
                            <?php else: ?>
                                <span class="tag tag-warn">None</span>
                            <?php endif; ?>
                        </td>
                        <td class="muted"><?= e(implode(', ', $r['states'])) ?></td>
                        <td class="row-actions">
                            <a class="btn btn-ghost btn-sm" href="<?= url('/regions/' . $r['slug']) ?>">View</a>
                            <a class="btn btn-ghost btn-sm" href="<?= url('/admin/regions/' . $r['id']) ?>">Edit</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
    </div>
</section>
