<?php

include ("conexion.php");
ransaRequirePostCsrf('csrf');

$clave_actual = isset($_POST['clave_actual']) && is_string($_POST['clave_actual']) ? $_POST['clave_actual'] : '';
$clave_nueva = isset($_POST['clave_nueva']) && is_string($_POST['clave_nueva']) ? $_POST['clave_nueva'] : '';
$id = (int) $_SESSION["id"];

if ($clave_actual === '' || strlen($clave_nueva) < 12 || strlen($clave_nueva) > 72) {
	http_response_code(422);
	echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="La contraseña nueva debe tener entre 12 y 72 bytes y enviarse por POST."></div>';
	exit;
}

// Verificar contraseña actual
$eq = $dbmy->Execute('SELECT clave FROM usuarios WHERE id = ?', array($id));

if(!$eq || $eq->RecordCount() == 0)
{
	echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="ERROR: NO SE ENCONTRÓ EL USUARIO, POR FAVOR COMUNIQUE AL ADMINISTRADOR DEL SISTEMA"></div>';
	die();
	exit();
}

$clave_db = $eq->fields['clave'];

if (!password_verify($clave_actual, (string) $clave_db))
{
	echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="La contraseña actual no es correcta." data-ransa-reload="cambio.php" data-ransa-params="{}"></div>';
	die();
	exit();
}

// Actualizar contraseña
$hash = password_hash($clave_nueva, PASSWORD_DEFAULT);
if ($hash === false) {
	echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="No se pudo proteger la contraseña."></div>';
	exit;
}

$dbmy->beginTrans();
$q = 'UPDATE usuarios SET clave = ?, session_version = session_version + 1 WHERE id = ?';

if (!$dbmy->Execute($q, array($hash, $id)))
{
	echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="ERROR AL ACTUALIZAR LA CONTRASEÑA, POR FAVOR COMUNIQUE AL ADMINISTRADOR DEL SISTEMA"></div>';
	$dbmy->RollbackTrans();
	die();
	exit();
}
$verRs = $dbmy->Execute('SELECT session_version FROM usuarios WHERE id = ? LIMIT 1', array($id));
$dbmy->CommitTrans();
session_regenerate_id(true);
if ($verRs && !$verRs->EOF) {
	$_SESSION['session_version'] = (int) $verRs->fields['session_version'];
}
$_SESSION['csrf'] = bin2hex(random_bytes(32));
ransaAuditLog($dbmy, 'cambio_clave', "user=$id");

echo '<div data-ransa-server-response data-ransa-type="success" data-ransa-message="Contraseña actualizada exitosamente." data-ransa-reload="cambio.php" data-ransa-params="{}"></div>';
?>
