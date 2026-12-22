<?php
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
	http_response_code(405);
	exit;
}

require_once __DIR__ . '/sesion.php';
require_once __DIR__ . '/conexion_sin.php';
require_once __DIR__ . '/login_security.php';

function rejectLogin(): void
{
	header('Location: login.html?status=error');
	exit;
}

$username = isset($_POST['us']) && is_string($_POST['us']) ? trim($_POST['us']) : '';
$password = isset($_POST['pa']) && is_string($_POST['pa']) ? $_POST['pa'] : '';
$rateLimitKey = getLoginRateLimitKey($isLocalDevelopment);
$remoteAddress = $_SERVER['REMOTE_ADDR'] ?? '';

if ($rateLimitKey === null || !filter_var($remoteAddress, FILTER_VALIDATE_IP)) {
	error_log('Login security configuration is missing or invalid.');
	http_response_code(503);
	exit('El inicio de sesión no está disponible temporalmente.');
}

$normalizedUsername = function_exists('mb_strtolower')
	? mb_strtolower($username, 'UTF-8')
	: strtolower($username);
$accountHash = hashLoginSubject('account', $normalizedUsername, $rateLimitKey);
$ipHash = hashLoginSubject('ip', $remoteAddress, $rateLimitKey);

$blocked = areLoginSubjectsBlocked($dbmy, array(
	array('account', $accountHash),
	array('ip', $ipHash),
));
if ($blocked === null) {
	error_log('No se pudo consultar el bloqueo de intentos de inicio de sesión.');
	http_response_code(503);
	exit('El inicio de sesión no está disponible temporalmente.');
}
if ($blocked) {
	rejectLogin();
}

$user = $dbmy->Execute(
	'SELECT u.id, u.nombre, u.nit, u.email, u.clave, u.session_version,
		EXISTS (
			SELECT 1 FROM rol r
			INNER JOIN rol_usuarios ru ON ru.cod_rol = r.id
			WHERE ru.cod_usuario = u.id AND r.es_administrador = 1
		) AS es_administrador
	FROM usuarios u
	WHERE u.usuario = ? AND u.estado = 1
	LIMIT 1',
	array($username)
);

if ($user === false) {
	error_log('No se pudo consultar la cuenta durante el inicio de sesión.');
	http_response_code(503);
	exit('El inicio de sesión no está disponible temporalmente.');
}

$passwordHash = $user && !$user->EOF ? (string) $user->fields['clave'] : '';
if ($passwordHash === '' || !password_verify($password, $passwordHash)) {
	if (!recordLoginFailure($dbmy, 'account', $accountHash) ||
		!recordLoginFailure($dbmy, 'ip', $ipHash)) {
		error_log('No se pudo registrar un intento fallido de inicio de sesión.');
		http_response_code(503);
		exit('El inicio de sesión no está disponible temporalmente.');
	}
	ransaAuditLog($dbmy, 'login_failed', 'account_hash=' . $accountHash);
	rejectLogin();
}

if (!clearLoginFailure($dbmy, 'account', $accountHash)) {
	error_log('No se pudo limpiar el contador de fallos de la cuenta autenticada.');
	http_response_code(503);
	exit('El inicio de sesión no está disponible temporalmente.');
}

$userId = (int) $user->fields['id'];
if ((int) $user->fields['es_administrador'] === 1) {
	$email = (string) $user->fields['email'];
	$from = getenv('RANSA_MAIL_FROM');
	if (!$isLocalDevelopment &&
		(!filter_var($email, FILTER_VALIDATE_EMAIL) || $from === false || !filter_var($from, FILTER_VALIDATE_EMAIL))) {
		error_log('No se pudo iniciar el segundo factor: correo del usuario o remitente no configurado.');
		http_response_code(503);
		exit('No se pudo iniciar la verificación de seguridad. Contacta al administrador.');
	}

	$code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
	$codeHash = password_hash($code, PASSWORD_DEFAULT);
	if ($codeHash === false) {
		http_response_code(503);
		exit('No se pudo iniciar la verificación de seguridad.');
	}

	session_regenerate_id(true);
	$subject = 'Código de verificación SIAC';
	$message = "Tu código de verificación es: $code\n\nVence en 5 minutos. Si no solicitaste este código, contacta al administrador.";
	$headers = "From: SIAC <$from>\r\nContent-Type: text/plain; charset=UTF-8";
	if (!$isLocalDevelopment && !mail($email, $subject, $message, $headers)) {
		error_log('No se pudo enviar el segundo factor por correo.');
		http_response_code(503);
		exit('No se pudo enviar el código de verificación. Contacta al administrador.');
	}

	$_SESSION['pending_admin_mfa'] = array(
		'user_id' => $userId,
		'account_hash' => $accountHash,
		'code_hash' => $codeHash,
		'expires_at' => time() + 300,
		'attempts' => 0,
		'csrf' => bin2hex(random_bytes(32)),
		'email_hash' => hash('sha256', strtolower($email)),
		'local_code' => $isLocalDevelopment ? $code : '',
	);
	ransaAuditLog($dbmy, 'admin_mfa_requested', '', $userId);
	header('Location: verificar_codigo.php');
	exit;
}

session_regenerate_id(true);
$_SESSION['id'] = $userId;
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
