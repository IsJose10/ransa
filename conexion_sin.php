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

$bd_host = getenv('RANSA_DB_HOST') ?: 'localhost';
$bd_usuario = getenv('RANSA_DB_USER');
$bd_password = getenv('RANSA_DB_PASSWORD');
$bd_base = getenv('RANSA_DB_NAME') ?: 'demo';
$hostOnly = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
$remoteAddr = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$isLocalDevelopment = PHP_SAPI !== 'cli'
	&& getenv('RANSA_APP_ENV') !== 'production'
	&& empty($_SERVER['HTTP_X_FORWARDED_FOR'])
	&& in_array($remoteAddr, array('127.0.0.1', '::1'), true)
	&& in_array($hostOnly, array('localhost', '127.0.0.1', '[::1]'), true);

if ($isLocalDevelopment && !$bd_usuario && !$bd_password) {
	$bd_usuario = 'root';
	$bd_password = '';
}
if (!$bd_usuario || ($bd_password === false && !$isLocalDevelopment) ||
	($bd_password === '' && !$isLocalDevelopment)) {
	error_log('RANSA database credentials are not configured in the process environment.');
	http_response_code(500);
	exit('Falta configurar la base de datos. Revisa las variables RANSA_DB_* del entorno de Apache.');
}
$bd_password = $bd_password === false ? '' : $bd_password;
$tiempo_sesion = 1800;

$dbmy = NewADOConnection('mysqli');
$ok_conn = @$dbmy->Connect($bd_host, $bd_usuario, $bd_password, $bd_base);
if (!$ok_conn || !$dbmy->_connectionID) {
	error_log('[RANSA DB] ' . $dbmy->ErrorMsg());
	http_response_code(500);
	exit('Error de conexión con la base de datos.');
}

function ransaAuditLog($dbmy, string $accion, string $detalle = '', ?int $userId = null): void
{
	$uid = $userId ?? (int) ($_SESSION['id'] ?? 0);
	$ip = $_SERVER['REMOTE_ADDR'] ?? '';
	error_log("[SIAC_AUDIT] user=$uid ip=$ip action=$accion");
	try {
		$result = $dbmy->Execute(
			'INSERT INTO auditoria_seguridad (usuario_id, accion, detalle, ip_origen) VALUES (?, ?, ?, ?)',
			array($uid > 0 ? $uid : null, substr($accion, 0, 80), substr($detalle, 0, 255), substr($ip, 0, 45))
		);
		if ($result === false) error_log('[SIAC_AUDIT] Database insert returned false.');
	} catch (Throwable $e) {
		error_log('[SIAC_AUDIT] Database insert threw ' . get_class($e) . '.');
	}
}
