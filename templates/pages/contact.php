<?php /** @var bool $sent */ ?>
<section class="page-head container">
    <p class="eyebrow">Get in touch</p>
    <h1>Contact us</h1>
    <p class="lead">Questions about membership, events or the magazine? Send us a note and the right person will get back to you.</p>
</section>

<section class="container" style="padding-bottom: 88px">
    <?php if ($sent): ?>
        <div class="form-card"><h2>Thanks — message received.</h2><p class="muted">(Mockup: no email was sent.)</p></div>
    <?php else: ?>
        <form class="form-card" method="post" action="<?= url('/contact') ?>">
            <?= csrf_field() ?>
            <div class="row-2">
                <div class="field"><label for="cn">Name</label><input id="cn" name="name" autocomplete="name" required></div>
                <div class="field"><label for="ce">Email</label><input id="ce" type="email" name="email" autocomplete="email" required></div>
            </div>
            <div class="field">
                <label for="ct">Topic</label>
                <select id="ct" name="topic">
                    <option>Membership</option><option>Events / NSXPO</option><option>NSX Driver magazine</option>
                    <option>Regions</option><option>Sponsorship</option><option>Something else</option>
                </select>
            </div>
            <div class="field"><label for="cm">Message</label><textarea id="cm" name="message" rows="6" required></textarea></div>
            <button class="btn btn-primary" type="submit">Send message</button>
        </form>
    <?php endif; ?>
</section>
