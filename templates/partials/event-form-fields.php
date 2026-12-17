<?php
/** Event fields shared by the member's form and the admin edit form.
 *  @var array $f form values (RegionalEvents::blank / validate)  @var array $errors */
use NSXCA\Services\WildApricot\RegionalEvents;

$max = RegionalEvents::MAX;
$err = fn (string $k) => isset($errors[$k]) ? '<span class="error">' . e($errors[$k]) . '</span>' : '';
$cls = fn (string $k) => isset($errors[$k]) ? 'has-error' : ''; ?>
<fieldset>
    <legend>The event</legend>
    <div class="field <?= $cls('name') ?>">
        <label for="ev-name">Event name *</label>
        <input id="ev-name" name="name" value="<?= e($f['name']) ?>" maxlength="<?= $max['name'] ?>" required placeholder="e.g. Blue Ridge Parkway morning drive">
        <?= $err('name') ?>
    </div>
    <div class="field <?= $cls('description') ?>">
        <label for="ev-description">Description *</label>
        <textarea id="ev-description" name="description" rows="7" maxlength="<?= $max['description'] ?>" required><?= e($f['description']) ?></textarea>
        <small class="muted">What’s planned, where to meet, anything people should bring. Leave a blank line between paragraphs.</small>
        <?= $err('description') ?>
    </div>
</fieldset>

<fieldset>
    <legend>When</legend>
    <div class="row-2">
        <div class="field <?= $cls('start_date') ?>">
            <label for="ev-start-date">Date *</label>
            <input id="ev-start-date" type="date" name="start_date" value="<?= e($f['start_date']) ?>" required>
            <?= $err('start_date') ?>
        </div>
        <div class="field <?= $cls('zone') ?>">
            <label for="ev-zone">Time zone *</label>
            <select id="ev-zone" name="zone">
                <?php foreach (RegionalEvents::ZONES as $k => [$label]): ?>
                    <option value="<?= e($k) ?>" <?= $f['zone'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
            <?= $err('zone') ?>
        </div>
    </div>
    <div class="row-2">
        <div class="field">
            <label for="ev-start-time">Starts *</label>
            <input id="ev-start-time" type="time" name="start_time" value="<?= e($f['start_time']) ?>" required>
        </div>
        <div class="field <?= $cls('end_time') ?>">
            <label for="ev-end-time">Ends *</label>
            <input id="ev-end-time" type="time" name="end_time" value="<?= e($f['end_time']) ?>" required>
            <?= $err('end_time') ?>
        </div>
    </div>
    <div class="field">
        <label for="ev-end-date">End date <span class="muted">(only if it runs past the start date)</span></label>
        <input id="ev-end-date" type="date" name="end_date" value="<?= e($f['end_date'] !== $f['start_date'] ? $f['end_date'] : '') ?>">
    </div>
</fieldset>

<fieldset>
    <legend>Where</legend>
    <div class="field <?= $cls('venue') ?>">
        <label for="ev-venue">Venue or meeting spot *</label>
        <input id="ev-venue" name="venue" value="<?= e($f['venue']) ?>" maxlength="<?= $max['venue'] ?>" required placeholder="e.g. Starbucks Reserve parking lot">
        <?= $err('venue') ?>
    </div>
    <div class="field <?= $cls('street') ?>">
        <label for="ev-street">Street address</label>
        <input id="ev-street" name="street" value="<?= e($f['street']) ?>" maxlength="<?= $max['street'] ?>">
        <?= $err('street') ?>
    </div>
    <div class="row-2">
        <div class="field <?= $cls('city') ?>">
            <label for="ev-city">City *</label>
            <input id="ev-city" name="city" value="<?= e($f['city']) ?>" maxlength="<?= $max['city'] ?>" required>
            <?= $err('city') ?>
        </div>
        <div class="field <?= $cls('state') ?>">
            <label for="ev-state">State or province *</label>
            <input id="ev-state" name="state" value="<?= e($f['state']) ?>" maxlength="<?= $max['state'] ?>" required placeholder="e.g. NC">
            <?= $err('state') ?>
        </div>
    </div>
</fieldset>

<fieldset>
    <legend>Sign-ups</legend>
    <label class="check-row"><input type="checkbox" name="rsvp" value="1" <?= $f['rsvp'] ? 'checked' : '' ?> data-rsvp-toggle> Take free sign-ups (RSVP) through Wild Apricot</label>
    <div class="field <?= $cls('limit') ?>" style="margin-top:12px" data-rsvp-limit>
        <label for="ev-limit">Attendee limit <span class="muted">(optional)</span></label>
        <input id="ev-limit" type="number" name="limit" min="1" max="2000" inputmode="numeric" value="<?= e($f['limit']) ?>" style="max-width:160px">
        <small class="muted">Leave empty for no limit.</small>
        <?= $err('limit') ?>
    </div>
</fieldset>
