<?php
/** @var array $people @var array $overlords @var array $form @var array $errors @var ?string $dbError */
use NSXCA\Repositories\SiteRoles;

$me = strtolower(trim((string) (current_member()['email'] ?? '')));
$err = fn (string $k) => isset($errors[$k]) ? '<span class="error">' . e($errors[$k]) . '</span>' : '';
$cls = fn (string $k) => isset($errors[$k]) ? 'has-error' : ''; ?>
<section class="page-head container" style="padding-bottom:28px">
    <p class="eyebrow"><a href="<?= url('/account#admin-tools') ?>">My NSXCA Admin Tools</a></p>
    <h1>Site roles</h1>
    <p class="lead-dark">Give people admin tools on this site. Wild Apricot still grants two roles on its own: its account administrators are web masters, and members whose Club Role is Regional Representatives are representatives.</p>
</section>

<section class="container roles-admin" style="padding-bottom:88px">
    <?php if ($dbError): ?>
        <div class="form-error"><?= e($dbError) ?></div>
    <?php else: ?>
        <div class="roles-layout">
            <form class="panel admin-form roles-form" method="post" action="<?= url('/admin/roles') ?>">
                <?= csrf_field() ?>
                <h2>Give a role</h2>
                <div class="field <?= $cls('email') ?>">
                    <label for="r-email">Their login email *</label>
                    <input id="r-email" type="email" name="email" value="<?= e($form['email']) ?>" required autocomplete="off">
                    <small class="muted">The email they use to log in to Wild Apricot.</small>
                    <?= $err('email') ?>
                </div>
                <fieldset class="field roles-choices <?= $cls('role') ?>">
                    <legend>Role *</legend>
                    <?php foreach (SiteRoles::ROLES as $key => [$label, $desc]): ?>
                        <label class="role-choice">
                            <input type="radio" name="role" value="<?= e($key) ?>" <?= $form['role'] === $key ? 'checked' : '' ?> required>
                            <span><b><?= e($label) ?></b><small><?= e($desc) ?></small></span>
                        </label>
                    <?php endforeach; ?>
                    <?= $err('role') ?>
                </fieldset>
                <button class="btn btn-primary" type="submit">Give role</button>
            </form>

            <div class="roles-people">
                <h2>Who has a role</h2>
                <ul class="roles-list">
                    <?php foreach ($overlords as $email): ?>
                        <li class="panel role-person">
                            <div>
                                <h3><?= e($email) ?><?= $email === $me ? ' (you)' : '' ?></h3>
                                <div class="role-chips"><span class="role-chip is-fixed">Overlord <small>set in server config</small></span></div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                    <?php foreach ($people as $p): ?>
                        <li class="panel role-person">
                            <div>
                                <h3><?= e($p['name'] ?: $p['email']) ?><?= $p['email'] === $me ? ' (you)' : '' ?></h3>
                                <?php if ($p['name'] && $p['name'] !== $p['email']): ?><p class="muted"><?= e($p['email']) ?></p><?php endif; ?>
                                <div class="role-chips">
                                    <?php foreach ($p['roles'] as $r): ?>
                                        <span class="role-chip" title="Given by <?= e($r['granted_by'] ?: 'unknown') ?> on <?= e(substr($r['granted_at'], 0, 10)) ?>">
                                            <?= e($r['label']) ?>
                                            <?php if (!($r['role'] === 'overlord' && $p['email'] === $me)): ?>
                                                <form method="post" action="<?= url('/admin/roles/' . $r['id'] . '/remove') ?>">
                                                    <?= csrf_field() ?>
                                                    <button type="submit" aria-label="Remove <?= e($r['label']) ?> from <?= e($p['name'] ?: $p['email']) ?>" title="Remove"><?= icon('close') ?></button>
                                                </form>
                                            <?php endif; ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                    <?php if (!$people && !$overlords): ?>
                        <li class="muted">Nobody has a site role yet.</li>
                    <?php endif; ?>
                </ul>
                <p class="muted roles-note">Representatives also need to be chosen as the representative on their region (Regions tool) before they can edit it. Hover over a role to see who gave it and when.</p>
            </div>
        </div>
    <?php endif; ?>
</section>
