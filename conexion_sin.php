<?php
ini_set('display_errors', '0');
error_reporting(E_ALL);

if (PHP_SAPI !== 'cli' && !headers_sent()) {
	header('X-Content-Type-Options: nosniff');
	header('X-Frame-Options: SAMEORIGIN');
	header('Referrer-Policy: strict-origin-when-cross-origin');
	header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
	header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; frame-ancestors 'self'");
	if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
		header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
	}
}

require_once __DIR__ . '/bases_datos/adodb/adodb.inc.php';
require_once __DIR__ . '/bases_datos/usb_defglobales.inc';

$dbmy = NewADOConnection('mysqli');
$ok_conn = @$dbmy->Connect($bd_host, $bd_usuario, $bd_password, $bd_base);
if (!$ok_conn || !$dbmy->_connectionID) {
	error_log('[RANSA DB] ' . $dbmy->ErrorMsg());
	http_response_code(500);
	exit('Error de conexión con la base de datos.');
}
