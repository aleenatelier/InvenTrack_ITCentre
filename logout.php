<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

if (function_exists('ensureSessionStarted')) {
    ensureSessionStarted();
} elseif (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (function_exists('logoutUser')) {
    logoutUser();
} else {
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            [
                'expires'  => time() - 42000,
                'path'     => $params['path'] ?: '/',
                'domain'   => $params['domain'] ?: '',
                'secure'   => (bool) $params['secure'],
                'httponly' => (bool) $params['httponly'],
                'samesite' => $params['samesite'] ?: 'Lax',
            ]
        );
    }

    session_destroy();
}

$target = function_exists('baseUrl') ? baseUrl('login.php') : 'login.php';
header('Location: ' . $target, true, 303);
exit;