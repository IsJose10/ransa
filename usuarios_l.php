<?php
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
	http_response_code(405);
	exit;
}

require_once __DIR__ . '/conexion.php';

function userError($message)
{
	echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '"></div>';
	exit;
}

$administrador = ransaIsAdministrator($dbmy, $_SESSION['id']);
if ($administrador !== true) {
	userError($administrador === null
		? 'No se pudo verificar el rol Administrador.'
		: 'Solo un usuario con el rol Administrador puede crear usuarios.');
}
ransaRequirePostCsrf('csrf_usuario');

$usuario = isset($_POST['usuario']) ? trim($_POST['usuario']) : '';
$nombre = isset($_POST['nombre']) ? trim($_POST['nombre']) : '';
$clave = isset($_POST['clave']) ? (string) $_POST['clave'] : '';
$tipo = isset($_POST['tipo_identificacion']) ? trim($_POST['tipo_identificacion']) : '';
$nit = isset($_POST['nit']) ? trim($_POST['nit']) : '';
$email = isset($_POST['email']) ? trim($_POST['email']) : '';
$rol_raw = isset($_POST['rol']) ? trim($_POST['rol']) : '';
$rol = $rol_raw === '' ? 0 : filter_var($rol_raw, FILTER_VALIDATE_INT);

if (!$usuario || strlen($usuario) > 200 || !$nombre || strlen($nombre) > 200 ||
	!$tipo || strlen($tipo) > 500 || !$nit || strlen($nit) > 500 ||
	strlen($clave) < 12 || strlen($clave) > 72 ||
	($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 500)) ||
	$rol === false || $rol < 0) {
	userError('Revise los campos requeridos y sus longitudes.');
}

$existing = $dbmy->Execute("select id from usuarios where usuario=" . $dbmy->qstr($usuario) . " limit 1");
if (!$existing) userError('No se pudo validar el nombre de usuario.');
if ($existing->RecordCount() > 0) userError('Ese nombre de usuario ya existe.');
if ($rol > 0) {
	$role = $dbmy->Execute("select id from rol where id=$rol");
	if (!$role) userError('No se pudo validar el rol seleccionado.');
	if ($role->RecordCount() <= 0) userError('El rol seleccionado no existe.');
}

$hash = password_hash($clave, PASSWORD_DEFAULT);
if ($hash === false) userError('No se pudo proteger la contraseña.');

$dbmy->beginTrans();
$q = "insert into usuarios
	(usuario,nombre,clave,estado,tipo_identificacion,nit,ccn,fecha_nacimiento,dir_residencia,tel_residencia,celular,email,fecha_expedicion,cliente,asesor,asesor_telefono,asesor_correo)
	values (" . implode(',', array(
	$dbmy->qstr($usuario), $dbmy->qstr($nombre), $dbmy->qstr($hash), '1',
	$dbmy->qstr($tipo), $dbmy->qstr($nit), $dbmy->qstr(''), $dbmy->qstr(''),
	$dbmy->qstr(''), $dbmy->qstr(''), $dbmy->qstr(''), $dbmy->qstr($email),
	$dbmy->qstr(''), '0', $dbmy->qstr(''), $dbmy->qstr(''), $dbmy->qstr('')
)) . ")";

if (!$dbmy->Execute($q)) {
	$dbmy->RollbackTrans();
	userError('No se pudo crear el usuario.');
}
$id_usuario = (int) $dbmy->Insert_ID();
if ($id_usuario <= 0 || ($rol > 0 && !$dbmy->Execute("insert into rol_usuarios(cod_rol,cod_usuario) values($rol,$id_usuario)"))) {
	$dbmy->RollbackTrans();
	userError('No se pudo guardar el usuario con su rol inicial.');
}
$dbmy->CommitTrans();
ransaAuditLog($dbmy, 'usuario_creado', 'id=' . $id_usuario);
unset($_SESSION['csrf_usuario']);

echo '<div data-ransa-server-response data-ransa-type="success" data-ransa-message="Usuario creado correctamente" data-ransa-reload="apli_roles.php" data-ransa-params="' .
	htmlspecialchars(json_encode(array('rol' => $id_usuario)), ENT_QUOTES, 'UTF-8') . '"></div>';
?>
