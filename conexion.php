<?php
require_once __DIR__ . '/sesion.php';
require_once __DIR__ . '/conexion_sin.php';

if (($_SESSION['autentificado'] ?? '') !== 'SI') {
	header('Location: login.html?status=session');
	exit;
}

$fechaGuardada = $_SESSION['ultimoAcceso'] ?? '';
$ahora = date('Y-n-j H:i:s');
if ((strtotime($ahora) - strtotime($fechaGuardada)) >= $tiempo_sesion) {
	$_SESSION = array();
	session_unset();
	session_destroy();
	header('Location: login.html?status=session');
	exit;
}
$_SESSION['ultimoAcceso'] = $ahora;
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

$activeUser = $dbmy->Execute('SELECT estado FROM usuarios WHERE id = ? LIMIT 1', array((int) $_SESSION['id']));
if (!$activeUser) {
	error_log('No se pudo verificar el estado de la cuenta autenticada.');
	http_response_code(503);
	exit('No se pudo verificar el estado de la cuenta.');
}
if ($activeUser->EOF || (int) $activeUser->fields['estado'] !== 1) {
	$_SESSION = array();
	session_unset();
	session_destroy();
	header('Location: login.html?status=session');
	exit;
}

function ransaAuditLog($dbmy, string $accion, string $detalle = ''): void
{
	$uid = (int) ($_SESSION['id'] ?? 0);
	$ip = $_SERVER['REMOTE_ADDR'] ?? '';
	error_log("[SIAC_AUDIT] user=$uid ip=$ip action=$accion detail=$detalle");
	try {
		@$dbmy->Execute(
			'INSERT INTO auditoria_seguridad (usuario_id, accion, detalle, ip_origen) VALUES (?, ?, ?, ?)',
			array($uid > 0 ? $uid : null, substr($accion, 0, 80), substr($detalle, 0, 255), substr($ip, 0, 45))
		);
	} catch (Throwable $e) {
		// No interrumpir flujo si la tabla aún no fue migrada
	}
}

function ransaRequirePostCsrf(string $sessionKey = 'csrf', bool $json = false): void
{
	$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
	if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_SESSION[$sessionKey]) || !hash_equals($_SESSION[$sessionKey], (string) $token)) {
		http_response_code(403);
		exit($json
			? json_encode(array('ok' => false, 'message' => 'La sesión de seguridad venció. Recarga la página.'))
			: '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="La sesión de seguridad venció. Recarga la página."></div>');
	}
}

function ransaIsAdministrator($dbmy, $userId)
{
	$userId = (int) $userId;
	if ($userId <= 0) return false;
	$result = $dbmy->Execute(
		'SELECT 1 FROM rol r INNER JOIN rol_usuarios ru ON ru.cod_rol = r.id WHERE ru.cod_usuario = ? AND r.es_administrador = 1 LIMIT 1',
		array($userId)
	);
	return $result ? $result->RecordCount() > 0 : null;
}

function ransaIsDotacionApprover($dbmy, $userId)
{
	$userId = (int) $userId;
	if ($userId <= 0) return false;
	$result = $dbmy->Execute(
		'SELECT 1 FROM rol r INNER JOIN rol_usuarios ru ON ru.cod_rol = r.id WHERE ru.cod_usuario = ? AND r.es_aprobador_dotacion = 1 LIMIT 1',
		array($userId)
	);
	return $result ? $result->RecordCount() > 0 : null;
}

function ransaHasApplicationAccess($dbmy, $userId, $applicationUrls)
{
	$userId = (int) $userId;
	if ($userId <= 0) return false;
	$urls = is_array($applicationUrls) ? array_values($applicationUrls) : array($applicationUrls);
	if (!$urls) return false;
	$placeholders = implode(',', array_fill(0, count($urls), '?'));
	$params = array_merge($urls, array($userId, $userId, $userId));
	$result = $dbmy->Execute(
		"SELECT 1 FROM aplicaciones a
		WHERE a.url IN ($placeholders)
		AND (
			(EXISTS (
				SELECT 1 FROM rol_usuarios ru
				INNER JOIN rol_aplicaciones ra ON ra.cod_rol = ru.cod_rol
				WHERE ru.cod_usuario = ? AND ra.cod_aplicacion = a.id
			) AND NOT EXISTS (
				SELECT 1 FROM usuario_aplicaciones ua
				WHERE ua.cod_usuario = ? AND ua.cod_aplicacion = a.id AND ua.permitido = 0
			))
			OR EXISTS (
				SELECT 1 FROM usuario_aplicaciones ua
				WHERE ua.cod_usuario = ? AND ua.cod_aplicacion = a.id AND ua.permitido = 1
			)
		)
		LIMIT 1",
		$params
	);
	return $result ? $result->RecordCount() > 0 : null;
}

function ransaRequireAdministrator($dbmy)
{
	$userId = isset($_SESSION['id']) ? (int) $_SESSION['id'] : 0;
	if (ransaIsAdministrator($dbmy, $userId) !== true) {
		http_response_code(403);
		echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="Se requieren permisos de administrador para esta operación."></div>';
		exit;
	}
}

function ransaTogglePivot($dbmy, string $table, string $colA, string $colB, string $postA, string $postB, string $reloadUrl, string $reloadKey, string $okMsg, bool $refreshSelf = false): void
{
	$op = isset($_POST['op']) && is_string($_POST['op']) ? $_POST['op'] : '';
	$valA = filter_input(INPUT_POST, $postA, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
	$valB = filter_input(INPUT_POST, $postB, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
	if (!in_array($op, array('I', 'E'), true) || !$valA || !$valB) {
		http_response_code(422);
		echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="La operación o los identificadores no son válidos."></div>';
		exit;
	}
	$sql = $op === 'I'
		? "INSERT INTO $table ($colA, $colB) VALUES (?, ?)"
		: "DELETE FROM $table WHERE $colA = ? AND $colB = ?";
	$dbmy->beginTrans();
	if (!$dbmy->Execute($sql, array($valA, $valB))) {
		$dbmy->RollbackTrans();
		echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="No se pudo actualizar la asociación."></div>';
		exit;
	}
	$dbmy->CommitTrans();
	ransaAuditLog($dbmy, "pivot_$table", "op=$op $colA=$valA $colB=$valB");
	$refresh = ($refreshSelf || (int) ($_SESSION['id'] ?? 0) === (int) $valB) ? ' data-ransa-refresh-sidebar="true"' : '';
	echo '<div data-ransa-server-response data-ransa-type="info" data-ransa-message="' . htmlspecialchars($okMsg, ENT_QUOTES, 'UTF-8') . '" data-ransa-reload="' . $reloadUrl . '" data-ransa-params="' . htmlspecialchars(json_encode(array($reloadKey => (int) ($reloadKey === 'rol' && $postB === 'cod_usuario' ? $valB : $valA))), ENT_QUOTES, 'UTF-8') . '"' . $refresh . '></div>';
}
