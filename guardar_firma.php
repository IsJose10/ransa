<?php
declare(strict_types=1);

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/dotacion_integridad.php';
$dbmy->SetFetchMode(ADODB_FETCH_ASSOC);

function responderFirma(int $status, array $data): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$applicationAccess = ransaHasApplicationAccess($dbmy, $_SESSION['id'] ?? 0, [
    'colaboradores_dotacion.html', 'dot_personal.html', 'dot_laboral.html', 'dot_solicitud.html', 'dot_aprobacion.html', 'dot_acta.html'
]);
if ($applicationAccess === null) {
    error_log('[guardar_firma] No se pudieron verificar los permisos de la aplicación.');
    responderFirma(500, ['ok' => false, 'mensaje' => 'No se pudieron verificar los permisos.']);
}
if ($applicationAccess !== true) {
    responderFirma(403, ['ok' => false, 'mensaje' => 'No tienes permiso para acceder al módulo de dotación.']);
}

$isApprover = ransaIsDotacionApprover($dbmy, $_SESSION['id'] ?? 0);
if ($isApprover === null) {
    error_log('[guardar_firma] No se pudo verificar el rol aprobador de dotación.');
    responderFirma(500, ['ok' => false, 'mensaje' => 'No se pudieron verificar los permisos.']);
}
if ($isApprover !== true) {
    responderFirma(403, ['ok' => false, 'mensaje' => 'Se requiere el rol Aprobador de Dotación.']);
}

// GET sin ID: devuelve solo los datos necesarios para llenar la lista.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_GET['id'])) {
    $consulta = $dbmy->Execute(
        'SELECT f.id, f.tipo_mime, f.tamano_bytes, f.creado_en, f.colaborador_id, f.vigencia_id, f.snapshot_hash, c.nombre AS colaborador, v.periodo
         FROM firmas f
         JOIN dot_colaboradores c ON c.id = f.colaborador_id
         JOIN dot_vigencias v ON v.id = f.vigencia_id
         WHERE f.usuario_id = ? AND f.acta_id IS NULL
         ORDER BY f.creado_en DESC, f.id DESC',
        [(int) $_SESSION['id']]
    );

    if ($consulta === false) {
        responderFirma(500, ['ok' => false, 'mensaje' => 'No se pudo cargar la lista.']);
    }

    $firmas = [];
    while (!$consulta->EOF) {
        $firmas[] = [
            'id' => (int) $consulta->fields['id'],
            'tipo_mime' => (string) $consulta->fields['tipo_mime'],
            'tamano_bytes' => (int) $consulta->fields['tamano_bytes'],
            'creado_en' => (string) $consulta->fields['creado_en'],
            'colaborador_id' => (int) $consulta->fields['colaborador_id'],
            'vigencia_id' => (int) $consulta->fields['vigencia_id'],
            'snapshot_hash' => (string) $consulta->fields['snapshot_hash'],
            'colaborador' => (string) $consulta->fields['colaborador'],
            'periodo' => (string) $consulta->fields['periodo'],
        ];
        $consulta->MoveNext();
    }

    responderFirma(200, ['ok' => true, 'firmas' => $firmas]);
}

// GET con ID: devuelve la imagen para mostrarla o descargarla.
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if (!$id || $id < 1) {
        responderFirma(400, ['ok' => false, 'mensaje' => 'ID no valido.']);
    }

    $consulta = $dbmy->Execute(
        'SELECT imagen, tipo_mime, acta_id, imagen_hash FROM firmas
         WHERE id = ? AND (usuario_id = ? OR acta_id IS NOT NULL)',
        [$id, (int) $_SESSION['id']]
    );
    if ($consulta === false) {
        responderFirma(500, ['ok' => false, 'mensaje' => 'No se pudo obtener la firma.']);
    }

    if ($consulta->EOF) {
        responderFirma(404, ['ok' => false, 'mensaje' => 'La firma no existe.']);
    }

    $imagen = $consulta->fields['imagen'];
    $tipoMime = $consulta->fields['tipo_mime'];
    if ($consulta->fields['acta_id'] !== null &&
        !hash_equals((string)$consulta->fields['imagen_hash'], hash('sha256', (string)$imagen))) {
        responderFirma(409, ['ok' => false, 'mensaje' => 'La imagen de firma no supera la verificación de integridad.']);
    }
    $imageInfo = getimagesizefromstring($imagen);
    $expectedType = $tipoMime === 'image/png' ? IMAGETYPE_PNG : ($tipoMime === 'image/jpeg' ? IMAGETYPE_JPEG : false);
    if ($imageInfo === false || $expectedType === false || $imageInfo[2] !== $expectedType) {
        responderFirma(415, ['ok' => false, 'mensaje' => 'El formato de la firma almacenada no es válido.']);
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: ' . $tipoMime);
    header('Content-Disposition: inline; filename="firma-electronica-' . $id . '.png"');
    header('Content-Length: ' . strlen($imagen));
    echo $imagen;
    exit;
}

// Solo se acepta POST para guardar una nueva firma.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responderFirma(405, ['ok' => false, 'mensaje' => 'Metodo no permitido.']);
}

$csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (empty($_SESSION['colaboradores_dotacion_csrf']) ||
    !hash_equals($_SESSION['colaboradores_dotacion_csrf'], $csrfToken)) {
    responderFirma(403, ['ok' => false, 'mensaje' => 'La sesión de seguridad venció. Recarga la página.']);
}

$contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
if ($contentLength > 3000000) {
    responderFirma(413, ['ok' => false, 'mensaje' => 'La solicitud supera el tamaño permitido.']);
}

// El navegador envía la imagen como texto Base64 dentro de un JSON.
$entrada = json_decode(file_get_contents('php://input') ?: '', true);
$firma = is_array($entrada) ? ($entrada['firma'] ?? '') : '';
$colaboradorId = is_array($entrada) && isset($entrada['colaborador_id']) &&
    (is_int($entrada['colaborador_id']) || is_string($entrada['colaborador_id']))
    ? filter_var($entrada['colaborador_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;
$vigenciaId = is_array($entrada) && isset($entrada['vigencia_id']) &&
    (is_int($entrada['vigencia_id']) || is_string($entrada['vigencia_id']))
    ? filter_var($entrada['vigencia_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;
$clientSnapshotHash = is_array($entrada) && is_string($entrada['snapshot_hash'] ?? null)
    ? $entrada['snapshot_hash']
    : '';
if ($colaboradorId === false || $vigenciaId === false || !preg_match('/^[a-f0-9]{64}$/', $clientSnapshotHash)) {
    responderFirma(422, ['ok' => false, 'mensaje' => 'Selecciona un colaborador y una vigencia válidos.']);
}

$colaborador = $dbmy->Execute('SELECT id, cedula, nombre FROM dot_colaboradores WHERE id = ?', [$colaboradorId]);
$vigencia = $dbmy->Execute('SELECT periodo FROM dot_vigencias WHERE id = ?', [$vigenciaId]);
$legacySigned = $dbmy->Execute(
    "SELECT id FROM dot_asignaciones_entregas
     WHERE colaborador_id = ? AND vigencia_id = ? AND estado_dotacion = 'Aprobado'
       AND (NULLIF(TRIM(firma), '') IS NOT NULL OR fecha_firma IS NOT NULL)
     LIMIT 1",
    [$colaboradorId, $vigenciaId]
);
$itemsResult = $dbmy->Execute(
    "SELECT ae.id, ae.dotacion_id, ae.estado_dotacion, ae.observaciones, ae.talla_asignada AS talla, dd.nombre_elemento, dd.requiere_ti, td.nombre_tipo
     FROM dot_asignaciones_entregas ae
     JOIN dot_dotacion dd ON dd.id = ae.dotacion_id
     JOIN dot_tipo_dotacion td ON td.id = dd.tipo_dotacion_id
     WHERE ae.colaborador_id = ? AND ae.vigencia_id = ? AND ae.estado_dotacion = 'Aprobado' AND ae.acta_id IS NULL
     ORDER BY td.id, ae.id",
    [$colaboradorId, $vigenciaId]
);
if ($colaborador === false || $vigencia === false || $legacySigned === false || $itemsResult === false) {
    responderFirma(500, ['ok' => false, 'mensaje' => 'No se pudo verificar el contenido aprobado.']);
}
if ($colaborador->EOF || $vigencia->EOF) {
    responderFirma(422, ['ok' => false, 'mensaje' => 'El colaborador o la vigencia no son válidos.']);
}
if (!$legacySigned->EOF) {
    responderFirma(409, ['ok' => false, 'mensaje' => 'Esta vigencia contiene entregas firmadas antes de la migración y requiere revisión manual.']);
}
if ($itemsResult->EOF) {
    responderFirma(422, ['ok' => false, 'mensaje' => 'No hay dotaciones aprobadas para el colaborador y la vigencia seleccionados.']);
}
$snapshotHash = dotacionHashFirmaContext(
    $colaborador->fields,
    (int)$vigenciaId,
    (string)$vigencia->fields['periodo'],
    $itemsResult->GetRows()
);
if (!hash_equals($clientSnapshotHash, $snapshotHash)) {
    responderFirma(409, ['ok' => false, 'mensaje' => 'El contenido aprobado cambió. Recarga el acta antes de capturar la firma.']);
}

if (!is_string($firma) || !preg_match(
    '/^data:(image\/png|image\/jpeg);base64,([A-Za-z0-9+\/=\r\n]+)$/',
    $firma,
    $partes
)) {
    responderFirma(422, ['ok' => false, 'mensaje' => 'Imagen Base64 no valida.']);
}

// Se quita el prefijo Base64 y se guardan los bytes reales en el BLOB.
$imagen = base64_decode($partes[2], true);
if ($imagen === false || $imagen === '') {
    responderFirma(422, ['ok' => false, 'mensaje' => 'La imagen esta vacia.']);
}

$tipoMime = $partes[1];
$tamanoBytes = strlen($imagen);
if ($tamanoBytes > 2000000) {
    responderFirma(422, ['ok' => false, 'mensaje' => 'La imagen supera el tamaño permitido.']);
}
$imageInfo = getimagesizefromstring($imagen);
$expectedType = $tipoMime === 'image/png' ? IMAGETYPE_PNG : IMAGETYPE_JPEG;
if ($imageInfo === false || $imageInfo[2] !== $expectedType) {
    responderFirma(422, ['ok' => false, 'mensaje' => 'El formato de la firma no es válido.']);
}
$imageHash = hash('sha256', $imagen);

$stmt = mysqli_prepare(
    $dbmy->_connectionID,
    'INSERT INTO firmas (usuario_id, colaborador_id, vigencia_id, snapshot_hash, imagen_hash, imagen, tipo_mime, tamano_bytes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
);

if (!$stmt) {
    responderFirma(500, ['ok' => false, 'mensaje' => 'No se pudo guardar la firma.']);
}

$null = null;
$usuarioId = (int) $_SESSION['id'];
mysqli_stmt_bind_param($stmt, 'iiissbsi', $usuarioId, $colaboradorId, $vigenciaId, $snapshotHash, $imageHash, $null, $tipoMime, $tamanoBytes);
mysqli_stmt_send_long_data($stmt, 5, $imagen);
$ok = mysqli_stmt_execute($stmt);
$nuevoId = (int) mysqli_insert_id($dbmy->_connectionID);
mysqli_stmt_close($stmt);

if (!$ok || $nuevoId <= 0) {
    responderFirma(500, ['ok' => false, 'mensaje' => 'No se pudo guardar la firma.']);
}

responderFirma(201, [
    'ok' => true,
    'mensaje' => 'Firma guardada correctamente.',
    'id' => $nuevoId,
    'snapshot_hash' => $snapshotHash,
]);
