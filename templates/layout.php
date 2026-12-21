<?php
/** @var string $content */
$title = $title ?? 'NSX Club of America';
$member = current_member();
// A value that is an array is a drop-down: [label, [href => label, ...]].
$nav = [
    '/about'      => ['About', ['/about' => 'About the NSXCA', '/cares' => 'NSXCA Cares']],
    '/regions'    => 'Regions',
    '/events'     => 'Events',
    '/membership' => 'Membership',
];
if (is_active_member($member)) {   // the pages themselves check again: see /members-only and /events/new
    $nav['/members-only'] = ['Members Only', ['/members-only' => 'Members Only area', '/members-only/nsx-driver' => 'NSX Driver archive', '/members-only/user-images' => 'User Images', '/members-only/my-album' => 'My photo album', '/events/new' => 'Create a regional event']];
}
$nav['/nsxpo'] = 'NSXPO';
// Pages reached from a drop-down (e.g. /events/new): only the drop-down is highlighted, not "Events" too.
$dropPaths = [];
foreach ($nav as $item) {
    if (is_array($item)) {
        $dropPaths = array_merge($dropPaths, array_keys($item[1]));
    }
}
$msg = flash();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark">
    <meta name="theme-color" content="#000000">
    <title><?= e($title === 'NSX Club of America' ? $title : $title . ' · NSXCA') ?></title>
    <meta name="description" content="The NSX Club of America — the official Acura/Honda NSX owners club since 1998. Events, NSXPO, regional chapters and membership.">
    <link rel="icon" href="<?= asset('img/favicon.svg') ?>" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Archivo:wdth,wght@62..125,400..800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= asset('css/site.css') ?>">
    <script src="<?= asset('js/site.js') ?>" defer></script>
</head>
<body>

<header class="site-header" data-header>
    <div class="container header-inner">
        <a class="brand" href="<?= url('/') ?>" aria-label="NSX Club of America home">
            <img src="<?= asset('img/logo/nsxca-white.png') ?>" alt="NSXCA — NSX Club of America" width="200" height="30">
        </a>

        <nav class="main-nav" id="main-nav" data-nav aria-label="Main">
            <ul>
                <?php foreach ($nav as $href => $label): ?>
                    <?php if (is_array($label)):
                        [$dropLabel, $items] = $label;
                        $dropActive = (bool) array_filter(array_keys($items), 'is_active'); ?>
                        <li class="nav-drop">
                            <details data-nav-drop>
                                <summary class="<?= $dropActive ? 'is-active' : '' ?>"><?= e($dropLabel) ?> <?= icon('chevron', 'icon nav-chevron') ?></summary>
                                <ul>
                                    <?php foreach ($items as $subHref => $subLabel): ?>
                                        <li><a href="<?= url($subHref) ?>" class="<?= current_path() === $subHref || (is_active($subHref) && !in_array(current_path(), $dropPaths, true)) ? 'is-active' : '' ?>"><?= e($subLabel) ?></a></li>
                                    <?php endforeach; ?>
                                </ul>
                            </details>
                        </li>
                    <?php else: ?>
                        <li><a href="<?= url($href) ?>" class="<?= is_active($href) && !in_array(current_path(), $dropPaths, true) ? 'is-active' : '' ?>"><?= e($label) ?></a></li>
                    <?php endif; ?>
                <?php endforeach; ?>
            </ul>
            <div class="nav-actions">
                <?php if ($member): ?>
                    <a class="btn btn-ghost" href="<?= url('/account') ?>"><?= icon('user') ?> <?= e($member['first_name']) ?></a>
                    <form method="post" action="<?= url('/logout') ?>">
                        <?= csrf_field() ?>
                        <button class="btn btn-ghost" type="submit" title="Log out"><?= icon('logout') ?> Log out</button>
                    </form>
                <?php else: ?>
                    <a class="btn btn-ghost" href="<?= url('/login') ?>">Log in</a>
                    <a class="btn btn-primary" href="<?= url('/join') ?>">Join</a>
                <?php endif; ?>
            </div>
        </nav>

        <button class="nav-toggle" type="button" aria-controls="main-nav" aria-expanded="false" data-nav-toggle>
            <span class="sr-only">Menu</span><?= icon('menu', 'icon icon-open') ?><?= icon('close', 'icon icon-close') ?>
        </button>
    </div>
</header>

<?php if ($msg): ?>
    <div class="container"><div class="flash" role="status"><?= icon('check') ?> <?= e($msg) ?></div></div>
<?php endif; ?>

<main id="main">
    <?= $content ?>
</main>

<footer class="site-footer">
    <div class="container footer-grid">
        <div class="footer-brand">
            <img src="<?= asset('img/logo/nsxca-white.png') ?>" alt="NSXCA" width="180" height="27">
            <p>The official Acura/Honda NSX owners club. Bringing owners, enthusiasts and future owners together since 1998.</p>
            <a class="btn btn-primary btn-sm" href="<?= url('/join') ?>">Become a member</a>
        </div>
        <div>
            <h4>Club</h4>
            <ul>
                <li><a href="<?= url('/about') ?>">About & board</a></li>
                <li><a href="<?= url('/about#bylaws') ?>">Bylaws</a></li>
                <li><a href="<?= url('/cares') ?>">NSXCA Cares</a></li>
                <li><a href="<?= url('/contact') ?>">Contact</a></li>
            </ul>
        </div>
        <div>
            <h4>Get involved</h4>
            <ul>
                <li><a href="<?= url('/events') ?>">Events</a></li>
                <li><a href="<?= url('/nsxpo') ?>">NSXPO</a></li>
                <li><a href="<?= url('/regions') ?>">Regions</a></li>
                <li><a href="<?= url('/classifieds') ?>">Classifieds</a></li>
            </ul>
        </div>
        <div>
            <h4>Members</h4>
            <ul>
                <li><a href="<?= url('/membership') ?>">Membership levels</a></li>
                <li><a href="<?= url('/login') ?>">Log in</a></li>
                <li><a href="<?= url('/account') ?>">My account</a></li>
            </ul>
            <div class="socials">
                <a href="#" aria-label="Facebook (placeholder)">f</a>
                <a href="#" aria-label="Instagram (placeholder)">ig</a>
                <a href="#" aria-label="YouTube (placeholder)"><?= icon('play') ?></a>
            </div>
        </div>
    </div>
    <div class="container footer-legal">
        <span>© <?= date('Y') ?> NSX Club of America, Inc. All rights reserved.</span>
        <span>NSX is a trademark of Honda Motor Co. The NSXCA is an independent owners club.</span>
    </div>
</footer>
</body>
</html>
