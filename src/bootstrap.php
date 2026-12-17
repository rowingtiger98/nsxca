<?php
declare(strict_types=1);

define('ROOT', dirname(__DIR__));

spl_autoload_register(function (string $class): void {
    $prefix = 'NSXCA\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = ROOT . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require ROOT . '/src/helpers.php';

$GLOBALS['config'] = require ROOT . '/config/config.php';

// Errors: shown only in debug; otherwise logged to storage/logs.
$debug = (bool) config('debug', false);
ini_set('display_errors', $debug ? '1' : '0');
ini_set('log_errors', '1');
if (is_dir(ROOT . '/storage/logs') && is_writable(ROOT . '/storage/logs')) {
    ini_set('error_log', ROOT . '/storage/logs/php-error.log');
}
error_reporting(E_ALL);
if (!$debug) {
    set_exception_handler(function (Throwable $ex): void {
        error_log('[uncaught] ' . $ex::class . ': ' . $ex->getMessage() . ' @ ' . $ex->getFile() . ':' . $ex->getLine());
        if (!headers_sent()) {
            http_response_code(500);
        }
        echo '<!doctype html><meta charset="utf-8"><title>Something went wrong</title>'
            . '<p style="font:16px system-ui;margin:3rem auto;max-width:32rem">Sorry, something went wrong on our end. Please try again shortly.</p>';
    });
}

if (PHP_SAPI !== 'cli') {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

if (session_status() !== PHP_SESSION_ACTIVE && PHP_SAPI !== 'cli') {
    $https = str_starts_with((string) config('base_url'), 'https://')
        || (($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off');
    // Own session folder: shared hosting /tmp is shared and cleaned unpredictably.
    $sessDir = ROOT . '/storage/sessions';
    if (is_dir($sessDir) && is_writable($sessDir)) {
        session_save_path($sessDir);
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');
        ini_set('session.gc_maxlifetime', '86400');
    }
    session_name('nsxca_sess');   // don't collide with the Beta's PHPSESSID on the same domain
    session_start([
        'cookie_path'      => (base_path() ?: '') . '/',
        'cookie_httponly'  => true,
        'cookie_secure'    => $https,
        'cookie_samesite'  => 'Lax',
        'use_strict_mode'  => true,
    ]);
}

// Idle timeout for signed-in members (Beta/fredmember.php did this per page).
if (isset($_SESSION['member'])) {
    $idle = (int) config('session_idle', 1800);
    if (isset($_SESSION['last_activity']) && time() - $_SESSION['last_activity'] > $idle) {
        unset($_SESSION['member'], $_SESSION['wa_token'], $_SESSION['wa_refresh']);
        session_regenerate_id(true);
        $_SESSION['flash'] = 'You were logged out after a period of inactivity.';
    }
    $_SESSION['last_activity'] = time();
}
