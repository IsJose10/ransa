<?php
include 'conexion.php';
ransaRequireAdministrator($dbmy);
ransaRequirePostCsrf('csrf');

$op = isset($_POST['op']) && is_string($_POST['op']) ? strtoupper(trim($_POST['op'])) : '';
$id = filter_input(INPUT_POST, 'codigo', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$nombre = isset($_POST['nombre']) && is_string($_POST['nombre']) ? trim($_POST['nombre']) : '';

if (!in_array($op, ['I', 'M', 'E'], true) || ($op !== 'E' && (strlen($nombre) < 2 || strlen($nombre) > 80)) || ($op !== 'I' && $id <= 0)) {
	http_response_code(422);
	echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="Datos del rol no válidos."></div>';
	exit;
}

$dbmy->beginTrans();
if ($op === 'I') {
	$id_usuario = (int) ($_SESSION['id'] ?? 0);
	if ($id_usuario <= 0 || !$dbmy->Execute('INSERT INTO rol (nombre) VALUES (?)', [$nombre])) {
		$dbmy->RollbackTrans();
		echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="No se pudo crear el rol."></div>';
		exit;
	}
	$id_rol = (int) $dbmy->Insert_ID();
	if ($id_rol <= 0 || !$dbmy->Execute('INSERT INTO rol_usuarios (cod_rol, cod_usuario) VALUES (?, ?)', [$id_rol, $id_usuario])) {
		$dbmy->RollbackTrans();
		echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="No se pudo asignar el rol."></div>';
		exit;
	}
} elseif ($op === 'M') {
	if (!$dbmy->Execute('UPDATE rol SET nombre = ? WHERE id = ?', [$nombre, $id])) {
		$dbmy->RollbackTrans();
		echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="No se pudo modificar el rol."></div>';
		exit;
	}
} elseif ($op === 'E') {
	foreach (['DELETE FROM rol_aplicaciones WHERE cod_rol = ?', 'DELETE FROM rol_usuarios WHERE cod_rol = ?', 'DELETE FROM rol WHERE id = ?'] as $q) {
		if (!$dbmy->Execute($q, [$id])) {
			$dbmy->RollbackTrans();
			echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="No se pudo eliminar el rol."></div>';
			exit;
		}
	}
}
$dbmy->CommitTrans();
ransaAuditLog($dbmy, "rol_$op", "id=$id nombre=$nombre");

echo '<div data-ransa-server-response data-ransa-type="success" data-ransa-message="Transacción exitosa" data-ransa-reload="roles.php" data-ransa-params="{}" data-ransa-refresh-sidebar="true"></div>';
