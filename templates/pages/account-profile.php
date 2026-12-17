<?php
/** @var array $member @var array $fields @var array $errors @var ?string $loadError */
$portal = $member['profile_url'] ?? '#';
?>
<section class="page-head container" style="padding-bottom:28px">
    <p class="eyebrow"><a href="<?= url('/account') ?>">My account</a></p>
    <h1>Edit profile</h1>
    <p class="lead-dark">Changes are saved straight to your NSXCA membership record, the same one you see on nsxca.org.</p>
</section>

<section class="container" style="padding-bottom: 88px">
    <form class="form-card profile-form" method="post" action="<?= url('/account/profile') ?>" novalidate>
        <?= csrf_field() ?>

        <?php if ($loadError): ?>
            <div class="form-error"><?= e($loadError) ?></div>
        <?php endif; ?>
        <?php if ($errors): ?>
            <div class="form-error">Please fix the highlighted field<?= count($errors) > 1 ? 's' : '' ?> below.</div>
        <?php endif; ?>

        <div class="field">
            <label>Login email</label>
            <input type="email" value="<?= e($member['email']) ?>" disabled>
            <small class="muted">Your email is also your login, so it’s changed on <a href="<?= e($portal) ?>" target="_blank" rel="noopener">nsxca.org</a>.</small>
        </div>

        <?php if (!$fields && !$loadError): ?>
            <p class="muted">There are no fields you can edit here. You can still update your profile on <a href="<?= e($portal) ?>" target="_blank" rel="noopener">nsxca.org</a>.</p>
        <?php endif; ?>

        <?php
        $groups = [];
        foreach ($fields as $f) { $groups[$f['section'] ?? 'Profile'][] = $f; }
        foreach ($groups as $section => $groupFields): ?>
        <?php if (count($groups) > 1): ?><h3 class="profile-section" id="<?= e(strtolower(preg_replace('/\W+/', '-', $section))) ?>"><?= e($section) ?></h3><?php endif; ?>
        <div class="profile-fields">
        <?php foreach ($groupFields as $f):
            $id = 'pf-' . $f['key'];
            $name = 'f[' . $f['key'] . ']';
            $err = $errors[$f['key']] ?? null;
            $wide = in_array($f['type'], ['textarea', 'multi'], true);
        ?>
            <div class="field <?= $err ? 'has-error' : '' ?> <?= $wide ? 'span-all' : '' ?>">
                <?php if ($f['type'] === 'checkbox'): ?>
                    <label class="check-row"><input type="checkbox" id="<?= e($id) ?>" name="<?= e($name) ?>" value="1" <?= $f['value'] ? 'checked' : '' ?>> <?= e($f['label']) ?></label>
                <?php elseif ($f['type'] === 'multi'): ?>
                    <fieldset>
                        <legend><?= e($f['label']) ?></legend>
                        <?php foreach ($f['options'] as $oid => $olabel): ?>
                            <label class="check-row"><input type="checkbox" name="<?= e($name) ?>[]" value="<?= e($oid) ?>" <?= in_array((string) $oid, array_map('strval', (array) $f['value']), true) ? 'checked' : '' ?>> <?= e($olabel) ?></label>
                        <?php endforeach; ?>
                    </fieldset>
                <?php else: ?>
                    <label for="<?= e($id) ?>"><?= e($f['label']) ?></label>
                    <?php if ($f['type'] === 'textarea'): ?>
                        <textarea id="<?= e($id) ?>" name="<?= e($name) ?>" rows="3" maxlength="2000"><?= e($f['value']) ?></textarea>
                    <?php elseif ($f['type'] === 'select'): ?>
                        <select id="<?= e($id) ?>" name="<?= e($name) ?>">
                            <option value="">—</option>
                            <?php foreach ($f['options'] as $oid => $olabel): ?>
                                <option value="<?= e($oid) ?>" <?= (string) $f['value'] === (string) $oid ? 'selected' : '' ?>><?= e($olabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <input id="<?= e($id) ?>" name="<?= e($name) ?>" value="<?= e($f['value']) ?>"
                               type="<?= $f['type'] === 'date' ? 'date' : ($f['type'] === 'number' ? 'text' : 'text') ?>"
                               <?= $f['type'] === 'number' ? 'inputmode="decimal"' : '' ?> maxlength="255"
                               autocomplete="<?= e(match (true) {
                                   (bool) preg_match('/phone|mobile|cell/i', $f['label']) => 'tel',
                                   (bool) preg_match('/zip|postal/i', $f['label']) => 'postal-code',
                                   (bool) preg_match('/city/i', $f['label']) => 'address-level2',
                                   (bool) preg_match('/^state|province/i', $f['label']) => 'address-level1',
                                   (bool) preg_match('/country/i', $f['label']) => 'country-name',
                                   (bool) preg_match('/address|street/i', $f['label']) => 'street-address',
                                   default => 'off',
                               }) ?>">
                    <?php endif; ?>
                <?php endif; ?>
                <?php if ($f['help']): ?><small class="muted"><?= e($f['help']) ?></small><?php endif; ?>
                <?php if ($err): ?><span class="error"><?= e($err) ?></span><?php endif; ?>
            </div>
        <?php endforeach; ?>
        </div>
        <?php endforeach; ?>

        <div class="btn-row" style="margin-top:8px">
            <?php if ($fields): ?><button class="btn btn-primary" type="submit">Save changes</button><?php endif; ?>
            <a class="btn btn-ghost" href="<?= url('/account') ?>">Cancel</a>
        </div>
        <p class="note">Some fields can only be changed by the club. For anything not shown here, use <a href="<?= e($portal) ?>" target="_blank" rel="noopener">your profile on nsxca.org</a>.</p>
    </form>
</section>
