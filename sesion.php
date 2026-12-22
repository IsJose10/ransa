<?php
$isHttps = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
$hostOnly = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
$remoteAddr = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$isLocalDev = getenv('RANSA_APP_ENV') !== 'production'
    && empty($_SERVER['HTTP_X_FORWARDED_FOR'])
    && in_array($remoteAddr, ['127.0.0.1', '::1'], true)
    && in_array($hostOnly, ['localhost', '127.0.0.1', '[::1]'], true);

if (PHP_SAPI !== 'cli' && !$isHttps && !$isLocalDev) {
    http_response_code(426);
    exit('Se requiere HTTPS para usar el sistema.');
}

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.use_trans_sid', '0');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
