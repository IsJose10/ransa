<?php
if (PHP_SAPI !== 'cli' && (empty($_SERVER['HTTPS']) || strtolower((string) $_SERVER['HTTPS']) === 'off')) {
    http_response_code(426);
    exit('Se requiere HTTPS para usar el sistema.');
}

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.use_trans_sid', '0');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => true,
    'httponly' => true,
    'samesite' => 'Lax',
]);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
