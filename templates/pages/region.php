<?php /** @var array $region @var array $events @var array $form @var array $errors @var bool $canEdit */
$paras = array_filter(array_map('trim', preg_split('/\n\s*\n/', trim((string) $region['description']))));
$bio = array_filter(array_map('trim', preg_split('/\n\s*\n/', trim((string) $region['rep_bio']))));
$hasContact = (bool) $region['email']; ?>
<section class="hero hero-sm region-hero">
    <img class="hero-bg" src="<?= asset('img/' . $region['banner']) ?>" alt="">
    <div class="container hero-inner">
        <p class="eyebrow"><a href="<?= url('/regions') ?>" style="text-decoration:none">Regions</a></p>
        <h1><?= e($region['name']) ?></h1>
        <?php if ($region['states']): ?>
            <div class="state-list region-states"><?php foreach ($region['states'] as $s): ?><span><?= e($s) ?></span><?php endforeach; ?></div>
        <?php endif; ?>
    </div>
</section>

<section class="section">
    <div class="container event-layout">
        <div>
            <?php if ($canEdit): ?>
                <p class="note" style="margin:0 0 20px"><?= icon('lock') ?> <a href="<?= url('/admin/regions/' . $region['id']) ?>">Edit this region’s page</a></p>
            <?php endif; ?>
            <?php if ($paras): ?>
                <div class="prose region-about">
                    <?php foreach ($paras as $p): ?><p><?= nl2br(e($p)) ?></p><?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="section-head" style="margin-top:40px">
                <div><h2>Upcoming in <?= e($region['name']) ?></h2></div>
                <a class="btn btn-primary btn-sm" href="<?= url('/events/new?region=' . rawurlencode($region['slug'])) ?>"><?= icon('calendar') ?> Create an event</a>
            </div>
            <?php if ($events): ?>
                <div class="card-grid">
                    <?php foreach ($events as $event): ?>
                        <?= partial('partials/event-card', ['event' => $event]) ?>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="empty">No events scheduled yet. Have an idea for a drive or meet? Create an event or get in touch with your representative.</p>
            <?php endif; ?>
        </div>

        <aside class="panel sticky rep-card">
            <p class="person-title">Regional Representative</p>
            <span class="avatar rep-photo">
                <?php if ($region['rep_img']): ?><img src="<?= asset('img/' . $region['rep_img']) ?>" alt="<?= e((string) $region['rep']) ?>"><?php else: ?><?= icon('user') ?><?php endif; ?>
            </span>
            <h3><?= $region['rep'] ? e($region['rep']) : 'To be announced' ?></h3>
            <?php foreach ($bio as $p): ?><p class="muted rep-bio"><?= nl2br(e($p)) ?></p><?php endforeach; ?>
            <?php if ($hasContact): ?>
                <p class="rep-contact"><?= icon('mail') ?> <a href="mailto:<?= e($region['email']) ?>"><?= e($region['email']) ?></a></p>
                <a class="btn btn-ghost btn-block" href="#contact">Send a message</a>
            <?php endif; ?>
        </aside>
    </div>
</section>

<?php if ($hasContact): ?>
<section class="section" id="contact" style="padding-top:0">
    <div class="container">
        <form class="form-card" method="post" action="<?= url('/regions/' . $region['slug'] . '/contact') ?>" novalidate>
            <?= csrf_field() ?>
            <h2 style="margin-top:0">Contact the <?= e($region['name']) ?> representative</h2>
            <p class="muted">Your message is emailed to <?= $region['rep'] ? e($region['rep']) : 'the representative' ?>, who can reply to you directly.</p>
            <?php if (isset($errors['form'])): ?><div class="form-error"><?= e($errors['form']) ?></div><?php endif; ?>
            <div class="row-2">
                <div class="field <?= isset($errors['name']) ? 'has-error' : '' ?>">
                    <label for="rc-name">Your name</label>
                    <input id="rc-name" name="name" value="<?= e($form['name']) ?>" autocomplete="name" maxlength="80" required>
                    <?php if (isset($errors['name'])): ?><span class="error"><?= e($errors['name']) ?></span><?php endif; ?>
                </div>
                <div class="field <?= isset($errors['email']) ? 'has-error' : '' ?>">
                    <label for="rc-email">Your email</label>
                    <input id="rc-email" type="email" name="email" value="<?= e($form['email']) ?>" autocomplete="email" maxlength="128" required>
                    <?php if (isset($errors['email'])): ?><span class="error"><?= e($errors['email']) ?></span><?php endif; ?>
                </div>
            </div>
            <div class="field <?= isset($errors['message']) ? 'has-error' : '' ?>">
                <label for="rc-message">Message</label>
                <textarea id="rc-message" name="message" rows="6" maxlength="5000" required><?= e($form['message']) ?></textarea>
                <?php if (isset($errors['message'])): ?><span class="error"><?= e($errors['message']) ?></span><?php endif; ?>
            </div>
            <div class="hp-field" aria-hidden="true"><label for="rc-website">Leave this empty</label><input id="rc-website" name="website" tabindex="-1" autocomplete="off"></div>
            <button class="btn btn-primary" type="submit"><?= icon('mail') ?> Send message</button>
        </form>
    </div>
</section>
<?php endif; ?>
