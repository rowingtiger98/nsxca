<?php
/**
 * Site configuration.
 *
 * Copy secrets into config/config.local.php (git-ignored) rather than editing
 * this file. Anything returned there overrides the values below.
 */
$config = [
    'site_name' => 'NSX Club of America',
    // Full public URL of the site, no trailing slash. Empty for local dev.
    // A path here (e.g. https://nsxmeetup.com/nsxca) means the site runs in
    // that sub-folder; links and routing adjust automatically.
    'base_url'  => '',

    // Show PHP errors in the browser. Never true in production.
    'debug' => false,

    // Where each kind of data comes from:
    //   'mock'        -> JSON in data/mock (no network, no credentials)
    //   'wildapricot' -> live Wild Apricot API v2.2
    // 'members' = login + member profile (needs client_id/secret).
    // 'events' and 'levels' need the server api_key.
    'sources' => [
        'members' => 'mock',
        'events'  => 'mock',
        'levels'  => 'mock',
    ],

    // Temporarily true while mapping WA custom fields: the account page shows
    // the signed-in member their own raw Wild Apricot record. Turn off after.
    'debug_profile' => false,

    // Wild Apricot group whose members can be imported on /admin/board.
    'board_group' => 'Board Members',

    // /setup-check page for deploys. Off unless turned on in config.local.php.
    'setup_check' => false,

    'wildapricot' => [
        // Admin > Settings > Integration > Authorized applications.
        // api_key: server app, read-only use (events, levels, full member profile).
        'api_key'       => '',
        // client_id/secret: the app used for member login (OAuth "authorization
        // code" flow, same as Beta/fredlogin.php). Members type their password on
        // the Wild Apricot login page; this site never sees it.
        'client_id'     => '',
        'client_secret' => '',
        // Must be on the app's list of trusted redirect domains in WA.
        // Empty = base_url (or current host) + /auth/callback.
        'redirect_uri'  => '',
        'account_id'    => 401223,   // NSXCA's Wild Apricot account
        'cache_ttl'     => 300,      // seconds; the WA API is slow and rate limited
        // Hosted WA pages we still hand off to (payments live there).
        'portal_url'    => 'https://nsxca.org',
    ],

    'cache_dir' => __DIR__ . '/../storage/cache',

    // MySQL (Bluehost cPanel > MySQL Databases). Same user as the NSXMeetup
    // site's config.php; that user must also be added to this database.
    // 'dsn' overrides the rest (e.g. 'sqlite:/path/test.db' for local testing).
    'db' => [
        'dsn'  => '',
        'host' => 'localhost',
        'name' => 'kirbypar_nsxca',
        'user' => '',
        'pass' => '',
    ],

    // Logged-in members are signed out after this many idle seconds.
    'session_idle' => 1800,

    // NSX Driver photo submissions. Stored outside the web root.
    // Outgoing email (region contact forms). 'from' should be a real mailbox on
    // the site's domain (e.g. no-reply@nsxmeetup.com) or messages may land in spam.
    // transport 'log' writes messages to the error log instead of sending.
    'mail' => [
        'transport' => 'mail',
        'from'      => '',
        'from_name' => 'NSX Club of America',
        // Web admins: get new regional event submissions for regions with no
        // representative. Comma-separated, e.g. 'webmaster@nsxca.org, president@nsxca.org'.
        'admins'    => '',
    ],

    'uploads' => [
        'dir'            => __DIR__ . '/../storage/uploads',
        'max_bytes'      => 15 * 1024 * 1024,   // per photo (php.ini limits also apply)
        'max_per_member' => 100,
    ],

    // Members' photo albums: Photos/Users/<Wild Apricot contact id>/ (outside public/).
    // quota_mb is each member's default allowance; reviewers can grant more on request.
    'albums' => [
        'dir'              => __DIR__ . '/../Photos/Users',
        'quota_mb'         => 100,
        'max_upload_bytes' => 25 * 1024 * 1024,   // per photo before resizing (php.ini limits also apply)
        'max_px'           => 2048,               // longest side of the stored photo
        'request_options'  => [250, 500, 1000],   // allowances a member can ask for, in MB
    ],

    // Permanent overlords: login emails that can give and remove site roles on
    // /admin/roles, and can't be removed there. Set it in config.local.php on the
    // server (this file is public in the repository), e.g.
    //   'overlords' => 'someone@example.com, other@example.com',
    'overlords' => '',

    // NSX Driver issues: PDFs live in documents/NSXDriver/<year>/. The home
    // page shows the newest issue (highest year, then highest issue number).
    'magazine' => [
        'dir'  => __DIR__ . '/../documents/NSXDriver',
        // Largest PDF a web admin can upload (PHP's upload_max_filesize and
        // post_max_size must also allow it).
        'max_bytes' => 40 * 1024 * 1024,
    ],
];

$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
    $config = array_replace_recursive($config, require $local);
}

// Local testing only: one more settings file on top, named by the server's
// NSXCA_CONFIG_EXTRA environment variable (e.g. to send email to the log).
$extra = getenv('NSXCA_CONFIG_EXTRA');
if ($extra && is_file($extra)) {
    $config = array_replace_recursive($config, require $extra);
}

return $config;
