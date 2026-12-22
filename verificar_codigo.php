<?php
require_once __DIR__ . '/sesion.php';
require_once __DIR__ . '/conexion_sin.php';
require_once __DIR__ . '/login_security.php';

function mostrarFormularioCodigo(string $mensaje = '', int $status = 200): void
{
	global $isLocalDevelopment;
	http_response_code($status);
	$mensajeSeguro = htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8');
	$csrf = htmlspecialchars($_SESSION['pending_admin_mfa']['csrf'], ENT_QUOTES, 'UTF-8');
	echo '<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
	echo '<title>Verificación de seguridad | SIAC</title><main><h1>Verificación de seguridad</h1>';
	if ($mensaje !== '') echo '<p role="alert">' . $mensajeSeguro . '</p>';
	echo '<p>Ingresa el código de verificación. Vence en 5 minutos.</p>';
	if ($isLocalDevelopment && !empty($_SESSION['pending_admin_mfa']['local_code'])) {
		echo '<p role="status">Código local de desarrollo: <strong>' .
			htmlspecialchars($_SESSION['pending_admin_mfa']['local_code'], ENT_QUOTES, 'UTF-8') . '</strong></p>';
	}
	echo '<form method="post" action="verificar_codigo.php">';
	echo '<input type="hidden" name="csrf" value="' . $csrf . '">';
	echo '<label for="code">Código de seis dígitos</label> ';
	echo '<input id="code" name="code" inputmode="numeric" pattern="[0-9]{6}" minlength="6" maxlength="6" autocomplete="one-time-code" required>';
	echo '<button type="submit">Verificar</button></form></main></html>';
}

$pending = $_SESSION['pending_admin_mfa'] ?? null;
if (!is_array($pending) || !isset($pending['user_id'], $pending['account_hash'], $pending['code_hash'], $pending['expires_at'], $pending['attempts'], $pending['csrf'], $pending['email_hash'])) {
	header('Location: login.html?status=error');
	exit;
}

if (time() >= (int) $pending['expires_at']) {
	unset($_SESSION['pending_admin_mfa']);
	header('Location: login.html?status=error');
	exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'GET') {
	mostrarFormularioCodigo();
	exit;
}
if ($method !== 'POST') {
	header('Allow: GET, POST');
	http_response_code(405);
	exit;
}

$csrf = isset($_POST['csrf']) && is_string($_POST['csrf']) ? $_POST['csrf'] : '';
if (!hash_equals((string) $pending['csrf'], $csrf)) {
	mostrarFormularioCodigo('La sesión de verificación venció. Recarga el formulario.', 403);
	exit;
}

$rateLimitKey = getLoginRateLimitKey($isLocalDevelopment);
$remoteAddress = $_SERVER['REMOTE_ADDR'] ?? '';
if ($rateLimitKey === null || !filter_var($remoteAddress, FILTER_VALIDATE_IP)) {
	error_log('Login security configuration is missing or invalid.');
	http_response_code(503);
	exit('La verificación no está disponible temporalmente.');
}

$accountHash = (string) $pending['account_hash'];
$ipHash = hashLoginSubject('ip', $remoteAddress, $rateLimitKey);
$mfaHash = hashLoginSubject('mfa', (string) $pending['user_id'] . ':' . $remoteAddress, $rateLimitKey);
$blocked = areLoginSubjectsBlocked($dbmy, array(
	array('account', $accountHash),
	array('ip', $ipHash),
	array('mfa', $mfaHash),
));
if ($blocked === null) {
	error_log('No se pudo consultar el bloqueo de la verificación de inicio de sesión.');
	http_response_code(503);
	exit('La verificación no está disponible temporalmente.');
}
if ($blocked) {
	unset($_SESSION['pending_admin_mfa']);
	header('Location: login.html?status=error');
	exit;
}

$code = isset($_POST['code']) && is_string($_POST['code']) ? $_POST['code'] : '';
$pending['attempts'] = (int) $pending['attempts'] + 1;
$_SESSION['pending_admin_mfa'] = $pending;
if (!preg_match('/^[0-9]{6}$/', $code) || !password_verify($code, (string) $pending['code_hash'])) {
	if (!recordLoginFailure($dbmy, 'account', $accountHash) ||
		!recordLoginFailure($dbmy, 'ip', $ipHash) ||
		!recordLoginFailure($dbmy, 'mfa', $mfaHash)) {
		error_log('No se pudo registrar un intento fallido de segundo factor.');
		http_response_code(503);
		exit('La verificación no está disponible temporalmente.');
	}
	if ($pending['attempts'] >= 5) {
		unset($_SESSION['pending_admin_mfa']);
		header('Location: login.html?status=error');
		exit;
	}
	mostrarFormularioCodigo('El código no es válido.', 403);
	exit;
}

if (!clearLoginFailure($dbmy, 'account', $accountHash) ||
	!clearLoginFailure($dbmy, 'mfa', $mfaHash)) {
	error_log('No se pudo limpiar el contador del segundo factor.');
	http_response_code(503);
	exit('No se pudo completar la verificación. Inténtalo más tarde.');
}

$user = $dbmy->Execute(
	'SELECT u.id, u.nombre, u.nit, u.email, u.session_version FROM usuarios u
	WHERE u.id = ? AND u.estado = 1
	AND EXISTS (
		SELECT 1 FROM rol r
		INNER JOIN rol_usuarios ru ON ru.cod_rol = r.id
		WHERE ru.cod_usuario = u.id AND r.es_administrador = 1
	)
	LIMIT 1',
	array((int) $pending['user_id'])
);
if ($user === false) {
	error_log('No se pudo revalidar la cuenta después del segundo factor.');
	http_response_code(503);
	exit('No se pudo completar la verificación. Inténtalo más tarde.');
}
if ($user->EOF || !hash_equals((string) $pending['email_hash'], hash('sha256', strtolower((string) $user->fields['email'])))) {
	unset($_SESSION['pending_admin_mfa']);
	header('Location: login.html?status=error');
	exit;
}

session_regenerate_id(true);
unset($_SESSION['pending_admin_mfa']);
$_SESSION['id'] = (int) $user->fields['id'];
$_SESSION['nombre'] = $user->fields['nombre'];
$_SESSION['nit'] = $user->fields['nit'];
$_SESSION['email'] = $user->fields['email'];
$_SESSION['autentificado'] = 'SI';
$_SESSION['ultimoAcceso'] = date('Y-n-j H:i:s');
$_SESSION['session_version'] = (int) $user->fields['session_version'];
$_SESSION['csrf'] = bin2hex(random_bytes(32));
ransaAuditLog($dbmy, 'login_success');

header('Location: contexto.php');
exit;
