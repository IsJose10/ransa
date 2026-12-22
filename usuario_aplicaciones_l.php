<?php
include ("conexion.php");

$administrador = ransaIsAdministrator($dbmy, $_SESSION['id']);
if ($administrador !== true) {
	$message = $administrador === null
		? 'No se pudo verificar el rol Administrador.'
		: 'Solo un usuario con el rol Administrador puede cambiar aplicaciones por usuario.';
	echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '"></div>';
	exit;
}
ransaRequirePostCsrf('csrf_aplicaciones');

$op = isset($_POST['op']) && is_string($_POST['op']) ? strtoupper(trim($_POST['op'])) : '';
$user = filter_input(INPUT_POST, 'cod_usuario', FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
$app = filter_input(INPUT_POST, 'cod_aplicacion', FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
$allowedRaw = $_POST['permitido'] ?? null;
$allowed = is_scalar($allowedRaw) ? trim((string) $allowedRaw) : '';
if (!in_array($op, array('S', 'D'), true) || !$user || !$app ||
	($op === 'S' && !in_array($allowed, array('0', '1'), true))) {
	http_response_code(422);
	echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="Los datos del permiso individual no son válidos."></div>';
	exit;
}

$dbmy->beginTrans();
$ok = $op === 'S'
	? $dbmy->Execute('INSERT INTO usuario_aplicaciones (cod_usuario, cod_aplicacion, permitido) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE permitido = VALUES(permitido)', array((int) $user, (int) $app, (int) $allowed))
	: $dbmy->Execute('DELETE FROM usuario_aplicaciones WHERE cod_usuario = ? AND cod_aplicacion = ?', array((int) $user, (int) $app));
if (!$ok) {
	$dbmy->RollbackTrans();
	echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="No se pudo actualizar el permiso de aplicación."></div>';
	exit;
}
$dbmy->CommitTrans();
ransaAuditLog($dbmy, 'usuario_aplicaciones_' . $op, "user=$user app=$app allowed=$allowed");

$refresh = (int) $_SESSION['id'] === (int) $user ? ' data-ransa-refresh-sidebar="true"' : '';
echo '<div data-ransa-server-response data-ransa-type="success" data-ransa-message="Aplicaciones del usuario actualizadas" data-ransa-reload="apli_roles.php" data-ransa-params="' .
	htmlspecialchars(json_encode(array('rol' => (int) $user)), ENT_QUOTES, 'UTF-8') . '"' . $refresh . '></div>';
?>
