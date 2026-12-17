<?php /** @var ?string $error @var string $next @var bool $hosted */ ?>
<section class="container section">
    <?php if ($hosted): ?>
        <div class="form-card narrow" style="text-align:center">
            <span class="benefit-icon" style="margin:0 auto"><?= icon('lock') ?></span>
            <h1 style="font-size:2.4rem;margin-top:14px">Member login</h1>
            <p class="muted">You’ll sign in on the secure NSXCA login page with your existing email and password, then come straight back here.</p>
            <?php if ($error): ?><div class="form-error"><?= e($error) ?></div><?php endif; ?>
            <a class="btn btn-primary btn-block btn-lg" href="<?= url('/login/start?next=' . rawurlencode($next)) ?>">Log in with your NSXCA account</a>
            <p class="note" style="justify-content:center">
                <a href="<?= url('/join') ?>">Not a member? Join</a>
            </p>
        </div>
    <?php else: ?>
        <form class="form-card narrow" method="post" action="<?= url('/login') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="next" value="<?= e($next) ?>">
            <h1 style="font-size:2.4rem">Member login</h1>
            <p class="muted">Use the same email and password as your existing NSXCA account.</p>
            <div class="demo-hint">Demo mode: any email with password <b>nsx</b>. With Wild Apricot connected, this form is replaced by a button that opens the secure NSXCA login page.</div>
            <?php if ($error): ?><div class="form-error"><?= e($error) ?></div><?php endif; ?>
            <div class="field"><label for="le">Email</label><input id="le" type="email" name="email" autocomplete="off" required></div>
            <div class="field"><label for="lp">Password</label><input id="lp" type="password" name="password" autocomplete="off" required></div>
            <button class="btn btn-primary btn-block btn-lg" type="submit">Log in</button>
            <p class="note" style="justify-content:space-between">
                <span></span>
                <a href="<?= url('/join') ?>">Not a member? Join</a>
            </p>
        </form>
    <?php endif; ?>
</section>
