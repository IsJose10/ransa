<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/dotacion_integridad.php';

const DOT_TALLAS = ['S', 'M', 'L', 'XL', 'XXL', '28', '30', '32', '34', '35', '36', '37', '38', '39', '40', '41', '42', '43', '44', 'Única'];

$dbmy->SetFetchMode(ADODB_FETCH_ASSOC);
$dbmy->Execute('SET NAMES utf8mb4');

function res(int $code, array $data): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function fail(int $code, string $msg): void { res($code, ['ok' => false, 'message' => $msg]); }
function failTrans($db, int $code, string $msg): void {
    $db->FailTrans();
    $db->CompleteTrans();
    fail($code, $msg);
}
function txt(array $s, string $k, int $max): ?string {
    if (!isset($s[$k]) || $s[$k] === '') return null;
    if (!is_scalar($s[$k])) fail(422, "Formato inválido en $k.");
    $v = trim((string)$s[$k]);
    if (mb_strlen($v, 'UTF-8') > $max) fail(422, "Longitud excedida en $k.");
    return $v === '' ? null : $v;
}
function fecha(array $s, string $k): ?string {
    $v = txt($s, $k, 10);
    if ($v === null) return null;
    $d = DateTime::createFromFormat('!Y-m-d', $v);
    return ($d && $d->format('Y-m-d') === $v) ? $v : fail(422, "Fecha inválida en $k.");
}
function q($db, string $sql, array $p = []) {
    $r = $p ? $db->Execute($sql, $p) : $db->Execute($sql);
    if ($r === false) throw new RuntimeException('Error en consulta.');
    return $r;
}
function rows($db, string $sql, array $p = []): array { return q($db, $sql, $p)->GetRows(); }
function colList($db, string $sql, array $base = []): array {
    foreach (rows($db, $sql) as $r) {
        $v = trim((string)current($r));
        if ($v !== '' && !in_array($v, $base, true)) $base[] = $v;
    }
    sort($base, SORT_NATURAL | SORT_FLAG_CASE);
    return array_values($base);
}
function cargarItemsActa($db, int $cid, int $vid, ?int $actaId = null): array {
    $select = "SELECT ae.id, ae.dotacion_id, ae.estado_dotacion, ae.observaciones, ae.talla_asignada AS talla, dd.nombre_elemento, dd.requiere_ti, td.nombre_tipo
        FROM dot_asignaciones_entregas ae
        JOIN dot_dotacion dd ON dd.id=ae.dotacion_id
        JOIN dot_tipo_dotacion td ON td.id=dd.tipo_dotacion_id";
    if ($actaId !== null) {
        return rows($db, $select . ' WHERE ae.acta_id=? ORDER BY td.id, ae.id', [$actaId]);
    }
    return rows($db, $select . " WHERE ae.colaborador_id=? AND ae.vigencia_id=? AND ae.estado_dotacion='Aprobado' AND ae.acta_id IS NULL ORDER BY td.id, ae.id", [$cid, $vid]);
}

function buildActa($db, int $cid, int $vid): array {
    $acta = q($db, 'SELECT id, firma_id, firmado_por, numero_entrega, fecha_firma, snapshot_json, hash_acta FROM dot_actas WHERE colaborador_id=? AND vigencia_id=?', [$cid, $vid]);
    if ($acta->EOF) {
        $c = q($db, 'SELECT id, cedula, nombre FROM dot_colaboradores WHERE id=?', [$cid]);
        if ($c->EOF) fail(404, 'Colaborador no encontrado.');
        if (!q($db, "SELECT id FROM dot_asignaciones_entregas WHERE colaborador_id=? AND vigencia_id=? AND estado_dotacion='Aprobado' AND (NULLIF(TRIM(firma), '') IS NOT NULL OR fecha_firma IS NOT NULL) LIMIT 1", [$cid, $vid])->EOF) {
            fail(409, 'Esta vigencia contiene entregas firmadas antes de la migración y requiere revisión manual.');
        }
        $items = cargarItemsActa($db, $cid, $vid);
        $vigencia = q($db, 'SELECT periodo FROM dot_vigencias WHERE id=?', [$vid]);
        if ($vigencia->EOF) fail(404, 'Vigencia no encontrada.');
        $periodo = (string)$vigencia->fields['periodo'];
        $snapshot = dotacionSnapshotActa($c->fields, $vid, $periodo, '', '', $items);
        $firmaUrl = $fechaFirma = $num = $hash = null;
        $firmadoPor = null;
        $contenidoHash = dotacionHashFirmaContext($c->fields, $vid, $periodo, $items);
    } else {
        $snapshot = json_decode((string)$acta->fields['snapshot_json'], true);
        $hash = (string)$acta->fields['hash_acta'];
        if (!is_array($snapshot) || !hash_equals($hash, dotacionHashSnapshot($snapshot)) ||
            (int)($snapshot['colaborador']['id'] ?? 0) !== $cid ||
            (int)($snapshot['vigencia_id'] ?? 0) !== $vid ||
            (int)($snapshot['firma_id'] ?? 0) !== (int)$acta->fields['firma_id'] ||
            (int)($snapshot['firmado_por'] ?? 0) !== (int)$acta->fields['firmado_por'] ||
            (string)($snapshot['numero_entrega'] ?? '') !== (string)$acta->fields['numero_entrega'] ||
            (string)($snapshot['fecha_firma'] ?? '') !== (string)$acta->fields['fecha_firma']) {
            fail(409, 'El contenido del acta cambió después de la firma. Contacta al administrador.');
        }
        $contenidoHash = dotacionHashFirmaContext(
            $snapshot['colaborador'],
            $vid,
            (string)$snapshot['periodo'],
            $snapshot['items']
        );
        $firma = q($db, 'SELECT usuario_id, colaborador_id, vigencia_id, acta_id, snapshot_hash, imagen, imagen_hash FROM firmas WHERE id=?', [(int)$acta->fields['firma_id']]);
        $firmaHash = $firma->EOF ? '' : hash('sha256', (string)$firma->fields['imagen']);
        if ($firma->EOF || (int)$firma->fields['usuario_id'] !== (int)$acta->fields['firmado_por'] ||
            (int)$firma->fields['colaborador_id'] !== $cid || (int)$firma->fields['vigencia_id'] !== $vid ||
            (int)$firma->fields['acta_id'] !== (int)$acta->fields['id'] ||
            !hash_equals((string)($snapshot['firma_sha256'] ?? ''), $firmaHash) ||
            !hash_equals((string)$firma->fields['imagen_hash'], $firmaHash) ||
            !hash_equals((string)$firma->fields['snapshot_hash'], $contenidoHash)) {
            fail(409, 'La firma almacenada no coincide con el acta. Contacta al administrador.');
        }
        $num = (string)$snapshot['numero_entrega'];
        $fechaFirma = (string)$snapshot['fecha_firma'];
        $firmaUrl = 'guardar_firma.php?id=' . (int)$acta->fields['firma_id'];
        $firmadoPor = (int)$acta->fields['firmado_por'];
    }
    $ley = $epp = $tallas = [];
    foreach ($snapshot['items'] as $r) {
        if (!empty($r['talla']) && !in_array($r['talla'], $tallas, true)) $tallas[] = $r['talla'];
        if ($r['nombre_tipo'] === 'Dotación EPP' || $r['nombre_tipo'] === 'Equipo TI' || (int)$r['requiere_ti'] === 1) $epp[] = $r; else $ley[] = $r;
    }
    return ['colaborador' => $snapshot['colaborador'], 'vigencia_id' => $vid, 'periodo' => $snapshot['periodo'], 'firmado_por' => $firmadoPor, 'tallas_resumen' => $tallas ? implode(', ', $tallas) : 'Sin especificar', 'dotacion_ley' => $ley, 'dotacion_epp' => $epp, 'firma_url' => $firmaUrl, 'fecha_firma' => $fechaFirma, 'numero_entrega' => $num, 'hash_acta' => $hash, 'contenido_hash' => $contenidoHash];
}

function exigirAplicacionDotacion($applicationUrl): void {
    global $dbmy;
    $access = ransaHasApplicationAccess($dbmy, $_SESSION['id'] ?? 0, $applicationUrl);
    if ($access === null) {
        error_log('[dotacion_api] No se pudieron verificar los permisos de la aplicación.');
        fail(500, 'No se pudieron verificar los permisos.');
    }
    if ($access !== true) fail(403, 'No tienes permiso para esta acción de dotación.');
}

function urlVistaDotacion(string $vista): string {
    return [
        'personal' => 'dot_personal.html',
        'laboral' => 'dot_laboral.html',
        'solicitud' => 'dot_solicitud.html',
        'aprobacion' => 'dot_aprobacion.html',
        'acta' => 'dot_acta.html',
    ][$vista] ?? 'colaboradores_dotacion.html';
}

function exigirAprobadorDotacion(): void {
    global $dbmy;
    $isApprover = ransaIsDotacionApprover($dbmy, $_SESSION['id'] ?? 0);
    if ($isApprover === null) {
        error_log('[dotacion_api] No se pudo verificar el rol aprobador de dotación.');
        fail(500, 'No se pudieron verificar los permisos de aprobación.');
    }
    if ($isApprover !== true) fail(403, 'Se requiere el rol Aprobador de Dotación.');
}

$_SESSION['colaboradores_dotacion_csrf'] ??= bin2hex(random_bytes(32));
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    if ($method === 'GET') {
        $act = $_GET['accion'] ?? 'bootstrap';
        if ($act === 'bootstrap' || $act === 'colaborador') {
            exigirAplicacionDotacion(urlVistaDotacion((string)($_GET['vista'] ?? '')));
        }
        if ($act === 'bootstrap') {
            res(200, ['ok' => true, 'csrf_token' => $_SESSION['colaboradores_dotacion_csrf'], 'catalogos' => [
                'generos' => colList($dbmy, 'SELECT DISTINCT genero FROM dot_colaboradores WHERE genero IS NOT NULL', ['FEMENINO', 'MASCULINO']),
                'cargos' => colList($dbmy, 'SELECT DISTINCT cargo FROM dot_areas_departamentos WHERE cargo IS NOT NULL'),
                'gerencias' => colList($dbmy, 'SELECT DISTINCT gerencia FROM dot_areas_departamentos WHERE gerencia IS NOT NULL'),
                'procesos' => colList($dbmy, 'SELECT DISTINCT proceso FROM dot_areas_departamentos WHERE proceso IS NOT NULL'),
                'centros_costo' => colList($dbmy, 'SELECT DISTINCT centro_costo FROM dot_areas_departamentos WHERE centro_costo IS NOT NULL'),
                'centros_costo_detalle' => rows($dbmy, "SELECT DISTINCT centro_costo, nombre_centro_costo, tipo_costo FROM dot_areas_departamentos WHERE centro_costo IS NOT NULL AND TRIM(centro_costo) <> '' ORDER BY centro_costo"),
                'nombres_centro_costo' => colList($dbmy, 'SELECT DISTINCT nombre_centro_costo FROM dot_areas_departamentos WHERE nombre_centro_costo IS NOT NULL'),
                'tipos_costo' => colList($dbmy, 'SELECT DISTINCT tipo_costo FROM dot_areas_departamentos WHERE tipo_costo IS NOT NULL'),
                'empresas' => colList($dbmy, 'SELECT DISTINCT empresa FROM dot_info_laboral WHERE empresa IS NOT NULL', ['RANSA', 'CARGO', 'WCARGO']),
                'agencias' => colList($dbmy, 'SELECT DISTINCT agencia FROM dot_info_laboral WHERE agencia IS NOT NULL'),
                'plataformas' => colList($dbmy, 'SELECT DISTINCT plataforma FROM dot_info_laboral WHERE plataforma IS NOT NULL', ['FRIO', 'SECO']),
                'tipos_contrato' => [
                    ['value' => 'TEMPORAL', 'label' => 'Temporal'],
                    ['value' => 'DIRECTO', 'label' => 'Directo'],
                ],
                'estados' => colList($dbmy, 'SELECT DISTINCT estado FROM dot_info_laboral WHERE estado IS NOT NULL', ['ACTIVO', 'RETIRADO']),
                'tipos_dotacion' => rows($dbmy, 'SELECT id, nombre_tipo FROM dot_tipo_dotacion ORDER BY id'),
                'elementos_dotacion' => rows($dbmy, 'SELECT d.id, d.tipo_dotacion_id, t.nombre_tipo, d.nombre_elemento FROM dot_dotacion d JOIN dot_tipo_dotacion t ON t.id=d.tipo_dotacion_id ORDER BY t.id, d.nombre_elemento'),
                'vigencias' => rows($dbmy, 'SELECT id, periodo, estado_vigencia FROM dot_vigencias ORDER BY id DESC'),
                'colaboradores' => rows($dbmy, 'SELECT id, cedula, nombre, genero, nacimiento FROM dot_colaboradores ORDER BY nombre'),
                'tallas' => DOT_TALLAS,
            ]]);
        }
        if ($act === 'colaborador') {
            $id = (int)($_GET['id'] ?? 0); $ced = trim((string)($_GET['cedula'] ?? ''));
            if ($id <= 0 && $ced === '') fail(400, 'Indica un colaborador.');
            $rs = q($dbmy, $id > 0 ? 'SELECT * FROM dot_colaboradores WHERE id=?' : 'SELECT * FROM dot_colaboradores WHERE cedula=?', [$id > 0 ? $id : $ced]);
            if ($rs->EOF) fail(404, 'Colaborador no encontrado.');
            $lab = q($dbmy, 'SELECT il.*, ad.gerencia, ad.proceso, ad.cargo, ad.funcion, ad.centro_costo, ad.nombre_centro_costo, ad.tipo_costo FROM dot_info_laboral il JOIN dot_areas_departamentos ad ON ad.id=il.area_id WHERE il.colaborador_id=? ORDER BY il.id DESC LIMIT 1', [(int)$rs->fields['id']]);
            res(200, ['ok' => true, 'colaborador' => $rs->fields, 'info_laboral' => $lab->EOF ? null : $lab->fields]);
        }
        if ($act === 'aprobaciones') {
            exigirAplicacionDotacion(['colaboradores_dotacion.html', 'dot_aprobacion.html']);
            exigirAprobadorDotacion();
            $qTxt = trim((string)($_GET['q'] ?? '')); $est = trim((string)($_GET['estado'] ?? ''));
            $w = []; $p = [];
            if ($qTxt !== '') {
                $w[] = '(c.cedula LIKE ? OR c.nombre LIKE ? OR EXISTS (SELECT 1 FROM dot_asignaciones_entregas ae_match JOIN dot_dotacion dd_match ON dd_match.id=ae_match.dotacion_id WHERE ae_match.colaborador_id=ae.colaborador_id AND COALESCE(ae_match.vigencia_id,0)=COALESCE(ae.vigencia_id,0) AND dd_match.nombre_elemento LIKE ?))';
                array_push($p, "%$qTxt%", "%$qTxt%", "%$qTxt%");
            }
            if ($est !== '' && strcasecmp($est, 'Todos') !== 0) {
                $w[] = 'EXISTS (SELECT 1 FROM dot_asignaciones_entregas ae_match WHERE ae_match.colaborador_id=ae.colaborador_id AND COALESCE(ae_match.vigencia_id,0)=COALESCE(ae.vigencia_id,0) AND ae_match.estado_dotacion=?)';
                $p[] = $est;
            }
            $wSql = $w ? 'WHERE ' . implode(' AND ', $w) : '';
            $counts = rows($dbmy, "SELECT COUNT(DISTINCT CASE WHEN estado_dotacion='Pendiente' THEN CONCAT(colaborador_id, '-', COALESCE(vigencia_id,0)) END) AS pendientes, COUNT(DISTINCT CASE WHEN estado_dotacion='Aprobado' THEN CONCAT(colaborador_id, '-', COALESCE(vigencia_id,0)) END) AS aprobadas, COUNT(DISTINCT CASE WHEN estado_dotacion='Rechazado' THEN CONCAT(colaborador_id, '-', COALESCE(vigencia_id,0)) END) AS rechazadas FROM dot_asignaciones_entregas")[0];
            $kpis = ['Pendiente' => (int)$counts['pendientes'], 'Aprobado' => (int)$counts['aprobadas'], 'Rechazado' => (int)$counts['rechazadas']];
            $list = rows($dbmy, "SELECT ae.id, ae.vigencia_id, v.periodo, ae.colaborador_id, ae.estado_dotacion, ae.motivo_rechazo, ae.observaciones, ae.talla_asignada, c.cedula, c.nombre, COALESCE(ad.nombre_centro_costo, ad.centro_costo, 'Sin asignar') AS centro_costo, dd.nombre_elemento, td.nombre_tipo, EXISTS(SELECT 1 FROM dot_actas da WHERE da.colaborador_id=ae.colaborador_id AND da.vigencia_id=ae.vigencia_id) AS acta_firmada FROM dot_asignaciones_entregas ae JOIN dot_colaboradores c ON c.id=ae.colaborador_id LEFT JOIN dot_vigencias v ON v.id=ae.vigencia_id LEFT JOIN dot_info_laboral il ON il.id=(SELECT MAX(id) FROM dot_info_laboral WHERE colaborador_id=c.id) LEFT JOIN dot_areas_departamentos ad ON ad.id=il.area_id JOIN dot_dotacion dd ON dd.id=ae.dotacion_id JOIN dot_tipo_dotacion td ON td.id=dd.tipo_dotacion_id $wSql ORDER BY CASE ae.estado_dotacion WHEN 'Pendiente' THEN 0 WHEN 'Aprobado' THEN 1 ELSE 2 END, ae.id DESC LIMIT 150", $p);
            $solicitudes = [];
            foreach ($list as $item) {
                $key = $item['colaborador_id'] . '-' . ($item['vigencia_id'] ?? 0);
                if (!isset($solicitudes[$key])) {
                    $solicitudes[$key] = [
                        'ids' => [],
                        'colaborador_id' => $item['colaborador_id'],
                        'vigencia_id' => $item['vigencia_id'],
                        'nombre' => $item['nombre'],
                        'cedula' => $item['cedula'],
                        'centro_costo' => $item['centro_costo'],
                        'periodo' => $item['periodo'],
                        'estado_dotacion' => $item['estado_dotacion'],
                        'acta_firmada' => (int)$item['acta_firmada'] === 1,
                        'observaciones' => $item['observaciones'],
                        'motivo_rechazo' => $item['motivo_rechazo'],
                        'items' => [],
                    ];
                }
                $solicitudes[$key]['ids'][] = $item['id'];
                $solicitudes[$key]['items'][] = [
                    'id' => $item['id'],
                    'nombre_elemento' => $item['nombre_elemento'],
                    'nombre_tipo' => $item['nombre_tipo'],
                    'estado_dotacion' => $item['estado_dotacion'],
                    'talla_asignada' => $item['talla_asignada'],
                ];
                if ($solicitudes[$key]['estado_dotacion'] !== $item['estado_dotacion']) {
                    $solicitudes[$key]['estado_dotacion'] = 'Mixta';
                }
                if (!$solicitudes[$key]['observaciones'] && $item['observaciones']) {
                    $solicitudes[$key]['observaciones'] = $item['observaciones'];
                }
                if (!$solicitudes[$key]['motivo_rechazo'] && $item['motivo_rechazo']) {
                    $solicitudes[$key]['motivo_rechazo'] = $item['motivo_rechazo'];
                }
            }
            res(200, ['ok' => true, 'kpis' => $kpis, 'solicitudes' => array_values($solicitudes)]);
        }
        if ($act === 'acta') {
            exigirAplicacionDotacion(['colaboradores_dotacion.html', 'dot_acta.html']);
            exigirAprobadorDotacion();
            $cid = (int)($_GET['colaborador_id'] ?? 0); $vid = (int)($_GET['vigencia_id'] ?? 0);
            if ($cid <= 0 || $vid <= 0) fail(400, 'Selecciona colaborador y vigencia.');
            res(200, ['ok' => true, 'acta' => buildActa($dbmy, $cid, $vid)]);
        }
        fail(400, 'Acción GET no válida.');
    }

    if ($method !== 'POST') fail(405, 'Método no permitido.');
    if (!hash_equals($_SESSION['colaboradores_dotacion_csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) fail(403, 'Sesión expirada.');
    $p = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($p)) fail(400, 'JSON inválido.');
    $act = (string)($p['accion'] ?? '');

    if ($act === 'guardar_personal') {
        exigirAplicacionDotacion(['colaboradores_dotacion.html', 'dot_personal.html']);
        $id = (int)($p['id'] ?? 0); $ced = txt($p, 'cedula', 20); $nom = txt($p, 'nombre', 150);
        if (!$ced || !$nom) fail(422, 'Nombre y cédula son obligatorios.');
        $gen = txt($p, 'genero', 20); $nac = fecha($p, 'nacimiento');
        if ($id > 0) {
            if (!q($dbmy, 'SELECT id FROM dot_colaboradores WHERE cedula=? AND id<>?', [$ced, $id])->EOF) fail(422, 'Cédula duplicada.');
            q($dbmy, 'UPDATE dot_colaboradores SET cedula=?, nombre=?, genero=?, nacimiento=? WHERE id=?', [$ced, $nom, $gen, $nac, $id]);
        } else {
            q($dbmy, 'INSERT INTO dot_colaboradores (cedula, nombre, genero, nacimiento) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE nombre=VALUES(nombre), genero=COALESCE(VALUES(genero),genero), nacimiento=COALESCE(VALUES(nacimiento),nacimiento)', [$ced, $nom, $gen, $nac]);
        }
        res(200, ['ok' => true, 'message' => 'Personal guardado correctamente.', 'colaborador' => q($dbmy, 'SELECT id, cedula, nombre, genero, nacimiento FROM dot_colaboradores WHERE cedula=?', [$ced])->fields]);
    }

    if ($act === 'guardar_laboral') {
        exigirAplicacionDotacion(['colaboradores_dotacion.html', 'dot_laboral.html']);
        $cid = (int)($p['colaborador_id'] ?? 0);
        if ($cid <= 0 || q($dbmy, 'SELECT id FROM dot_colaboradores WHERE id=?', [$cid])->EOF) fail(422, 'Selecciona un colaborador válido.');
        $av = [txt($p, 'gerencia', 100), txt($p, 'proceso', 100), txt($p, 'cargo', 100), txt($p, 'funcion', 500), txt($p, 'centro_costo', 50), txt($p, 'nombre_centro_costo', 150), txt($p, 'tipo_costo', 50)];
        $jefe = !empty($p['jefe_inmediato_id']) && (int)$p['jefe_inmediato_id'] !== $cid ? (int)$p['jefe_inmediato_id'] : null;
        $tipoContrato = txt($p, 'tipo_contrato', 80);
        if ($tipoContrato !== null) {
            $tipoContrato = strtoupper($tipoContrato);
            if (!in_array($tipoContrato, ['TEMPORAL', 'DIRECTO'], true)) fail(422, 'El tipo de contrato debe ser Temporal o Directo.');
        }
        $dbmy->StartTrans();
        $aRs = q($dbmy, "SELECT id FROM dot_areas_departamentos WHERE COALESCE(gerencia,'')=COALESCE(?,'') AND COALESCE(proceso,'')=COALESCE(?,'') AND COALESCE(cargo,'')=COALESCE(?,'') AND COALESCE(funcion,'')=COALESCE(?,'') AND COALESCE(centro_costo,'')=COALESCE(?,'') AND COALESCE(nombre_centro_costo,'')=COALESCE(?,'') AND COALESCE(tipo_costo,'')=COALESCE(?,'') LIMIT 1", $av);
        $areaId = $aRs->EOF ? (q($dbmy, 'INSERT INTO dot_areas_departamentos (gerencia,proceso,cargo,funcion,centro_costo,nombre_centro_costo,tipo_costo) VALUES (?,?,?,?,?,?,?)', $av) ? (int)$dbmy->Insert_ID() : 0) : (int)$aRs->fields['id'];
        $lv = [$areaId, $jefe, txt($p, 'empresa', 100), txt($p, 'agencia', 100), txt($p, 'plataforma', 100), $tipoContrato, txt($p, 'estado', 50) ?? 'ACTIVO', fecha($p, 'ingreso'), txt($p, 'motivo_retiro', 255)];
        $lRs = q($dbmy, 'SELECT id FROM dot_info_laboral WHERE colaborador_id=? ORDER BY id DESC LIMIT 1', [$cid]);
        $lRs->EOF
            ? q($dbmy, 'INSERT INTO dot_info_laboral (colaborador_id,area_id,jefe_inmediato_id,empresa,agencia,plataforma,tipo_contrato,estado,ingreso,motivo_retiro) VALUES (?,?,?,?,?,?,?,?,?,?)', array_merge([$cid], $lv))
            : q($dbmy, 'UPDATE dot_info_laboral SET area_id=?,jefe_inmediato_id=?,empresa=?,agencia=?,plataforma=?,tipo_contrato=?,estado=?,ingreso=?,motivo_retiro=? WHERE id=?', array_merge($lv, [(int)$lRs->fields['id']]));
        if (!$dbmy->CompleteTrans()) fail(500, 'No se pudo guardar la información laboral.');
        res(200, ['ok' => true, 'message' => 'Información laboral guardada.', 'area_id' => $areaId]);
    }

    if ($act === 'guardar_solicitud') {
        exigirAplicacionDotacion(['colaboradores_dotacion.html', 'dot_solicitud.html']);
        $cid = (int)($p['colaborador_id'] ?? 0); $vid = (int)($p['vigencia_id'] ?? 0); $items = $p['items'] ?? [];
        if ($cid <= 0 || $vid <= 0 || !is_array($items) || !$items || count($items) > 100) fail(422, 'Faltan datos válidos para la solicitud.');
        $dbmy->StartTrans();
        if (q($dbmy, 'SELECT id FROM dot_colaboradores WHERE id=? FOR UPDATE', [$cid])->EOF ||
            q($dbmy, "SELECT id FROM dot_vigencias WHERE id=? AND UPPER(estado_vigencia)='ACTIVA' FOR UPDATE", [$vid])->EOF) {
            failTrans($dbmy, 422, 'Selecciona un colaborador y una vigencia activa.');
        }
        if (!q($dbmy, 'SELECT id FROM dot_actas WHERE colaborador_id=? AND vigencia_id=?', [$cid, $vid])->EOF) {
            failTrans($dbmy, 409, 'Ya existe un acta firmada para este colaborador y vigencia.');
        }
        $obsGral = txt($p, 'observaciones', 1000);
        $seenItems = [];
        foreach ($items as $it) {
            if (!is_array($it)) failTrans($dbmy, 422, 'Formato de elemento inválido.');
            $did = (int)($it['dotacion_id'] ?? 0);
            if ($did <= 0 || isset($seenItems[$did])) failTrans($dbmy, 422, 'Elemento inválido o repetido.');
            $seenItems[$did] = true;
            $dRs = q($dbmy, 'SELECT td.nombre_tipo FROM dot_dotacion dd JOIN dot_tipo_dotacion td ON td.id=dd.tipo_dotacion_id WHERE dd.id=?', [$did]);
            if ($dRs->EOF) failTrans($dbmy, 422, 'Elemento inválido.');
            $esEpp = ($dRs->fields['nombre_tipo'] === 'Dotación EPP');
            $obsItem = txt($it, 'observaciones', 1000) ?? $obsGral;
            $tallaItem = txt($it, 'talla_asignada', 50);
            if ($tallaItem !== null && !in_array($tallaItem, DOT_TALLAS, true)) failTrans($dbmy, 422, 'La talla seleccionada no es válida.');
            q($dbmy, 'INSERT INTO dot_asignaciones_entregas (colaborador_id,dotacion_id,vigencia_id,estado_dotacion,estado_dotacion_epp,observaciones,talla_asignada) VALUES (?,?,?,?,?,?,?)', [$cid, $did, $vid, 'Pendiente', $esEpp ? 'Pendiente' : null, $obsItem, $tallaItem]);
        }
        if (!$dbmy->CompleteTrans()) fail(500, 'Error al registrar solicitud.');
        res(201, ['ok' => true, 'message' => 'Solicitud registrada con ' . count($items) . ' elemento(s).', 'creados' => count($items)]);
    }

    if ($act === 'resolver_aprobacion') {
        exigirAplicacionDotacion(['colaboradores_dotacion.html', 'dot_aprobacion.html']);
        exigirAprobadorDotacion();
        $est = txt($p, 'estado_dotacion', 50); $mot = txt($p, 'motivo_rechazo', 255);
        $rawIds = $p['ids'] ?? (isset($p['id']) ? [$p['id']] : []);
        if (!is_array($rawIds) || !$rawIds || count($rawIds) > 150 || !in_array($est, ['Aprobado', 'Rechazado', 'Pendiente'], true)) fail(422, 'Datos inválidos.');
        $ids = [];
        foreach ($rawIds as $rawId) {
            if (!is_scalar($rawId) || (int)$rawId <= 0) fail(422, 'Asignación inválida.');
            $ids[] = (int)$rawId;
        }
        $ids = array_values(array_unique($ids));
        if ($est === 'Rechazado' && $mot === null) fail(422, 'Indica el motivo de rechazo.');
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $items = rows($dbmy, "SELECT ae.id, ae.colaborador_id, ae.vigencia_id, ae.acta_id, ae.firma, ae.fecha_firma, td.nombre_tipo FROM dot_asignaciones_entregas ae JOIN dot_dotacion dd ON dd.id=ae.dotacion_id JOIN dot_tipo_dotacion td ON td.id=dd.tipo_dotacion_id WHERE ae.id IN ($placeholders)", $ids);
        if (count($items) !== count($ids)) fail(404, 'Solicitud o asignación no encontrada.');
        foreach ($items as $item) {
            if ($item['colaborador_id'] != $items[0]['colaborador_id'] || $item['vigencia_id'] != $items[0]['vigencia_id']) fail(422, 'Los elementos deben pertenecer a la misma solicitud.');
            if (!empty($item['acta_id']) || !empty($item['firma']) || !empty($item['fecha_firma'])) fail(409, 'El acta firmada no se puede modificar.');
        }
        if (!q($dbmy, 'SELECT id FROM dot_actas WHERE colaborador_id=? AND vigencia_id=?', [(int)$items[0]['colaborador_id'], (int)$items[0]['vigencia_id']])->EOF) {
            fail(409, 'Ya existe un acta firmada para esta vigencia.');
        }
        $tallas = is_array($p['tallas'] ?? null) ? $p['tallas'] : [];
        $dbmy->StartTrans();
        foreach ($items as $item) {
            $itemId = (int)$item['id'];
            $talla = txt(['talla' => $tallas[(string)$itemId] ?? $p['talla_asignada'] ?? ''], 'talla', 50);
            q($dbmy, 'UPDATE dot_asignaciones_entregas SET estado_dotacion=?, estado_dotacion_epp=?, talla_asignada=?, observaciones=?, motivo_rechazo=? WHERE id=?',
                [$est, ($item['nombre_tipo'] === 'Dotación EPP') ? $est : null, $talla, txt($p, 'observaciones', 1000), $est === 'Aprobado' ? null : $mot, $itemId]);
        }
        if (!$dbmy->CompleteTrans()) fail(500, 'No se pudo resolver la solicitud.');
        ransaAuditLog($dbmy, "dotacion_$est", 'ids=' . implode(',', $ids));
        res(200, ['ok' => true, 'message' => count($items) > 1
            ? ($est === 'Aprobado' ? 'Solicitud aprobada.' : 'Solicitud rechazada.')
            : ($est === 'Aprobado' ? 'Dotación aprobada.' : 'Dotación rechazada.')]);
    }

    if ($act === 'firmar_acta') {
        exigirAplicacionDotacion(['colaboradores_dotacion.html', 'dot_acta.html']);
        exigirAprobadorDotacion();
        $cid = (int)($p['colaborador_id'] ?? 0); $vid = (int)($p['vigencia_id'] ?? 0); $fid = (int)($p['firma_id'] ?? 0);
        $expectedHash = is_string($p['contenido_hash'] ?? null) ? $p['contenido_hash'] : '';
        if ($cid <= 0 || $vid <= 0 || $fid <= 0 || !preg_match('/^[a-f0-9]{64}$/', $expectedHash)) {
            fail(422, 'Colaborador, vigencia, contenido o firma inválida. Recarga el acta.');
        }
        $dbmy->StartTrans();
        try {
            $c = q($dbmy, 'SELECT id, cedula, nombre FROM dot_colaboradores WHERE id=? FOR UPDATE', [$cid]);
            if ($c->EOF) failTrans($dbmy, 404, 'Colaborador no encontrado.');
            $vigencia = q($dbmy, 'SELECT periodo FROM dot_vigencias WHERE id=?', [$vid]);
            if ($vigencia->EOF) failTrans($dbmy, 404, 'Vigencia no encontrada.');
            if (!q($dbmy, 'SELECT id FROM dot_actas WHERE colaborador_id=? AND vigencia_id=?', [$cid, $vid])->EOF) {
                failTrans($dbmy, 409, 'Ya existe un acta para este colaborador y vigencia.');
            }
            $aprobados = rows($dbmy, "SELECT id, firma, fecha_firma FROM dot_asignaciones_entregas WHERE colaborador_id=? AND vigencia_id=? AND estado_dotacion='Aprobado' AND acta_id IS NULL FOR UPDATE", [$cid, $vid]);
            if (!$aprobados) failTrans($dbmy, 422, 'No hay elementos aprobados para esta vigencia.');
            foreach ($aprobados as $item) {
                if (!empty($item['firma']) || !empty($item['fecha_firma'])) failTrans($dbmy, 409, 'Una asignación ya tiene datos de firma; no se puede reutilizar.');
            }
            $firma = q($dbmy, 'SELECT id, usuario_id, colaborador_id, vigencia_id, snapshot_hash, imagen, imagen_hash, acta_id FROM firmas WHERE id=? FOR UPDATE', [$fid]);
            if ($firma->EOF || (int)$firma->fields['usuario_id'] !== (int)$_SESSION['id'] ||
                (int)$firma->fields['colaborador_id'] !== $cid || (int)$firma->fields['vigencia_id'] !== $vid ||
                $firma->fields['acta_id'] !== null) {
                failTrans($dbmy, 403, 'La firma no pertenece a este aprobador, colaborador o vigencia.');
            }
            $count = (int)q($dbmy, 'SELECT COUNT(DISTINCT numero_entrega) AS n FROM dot_asignaciones_entregas WHERE colaborador_id=? AND numero_entrega IS NOT NULL', [$cid])->fields['n'];
            $num = 'ENT-' . str_pad((string)($count + 1), 4, '0', STR_PAD_LEFT);
            $fecha = (new DateTimeImmutable('now', new DateTimeZone('America/Bogota')))->format('Y-m-d H:i:s');
            $items = cargarItemsActa($dbmy, $cid, $vid);
            $periodo = (string)$vigencia->fields['periodo'];
            $contextHash = dotacionHashFirmaContext($c->fields, $vid, $periodo, $items);
            if (!hash_equals($expectedHash, $contextHash)) {
                failTrans($dbmy, 409, 'El contenido aprobado cambió. Recarga el acta y captura nuevamente la firma.');
            }
            if (!is_string($firma->fields['snapshot_hash']) || !hash_equals($contextHash, (string)$firma->fields['snapshot_hash'])) {
                failTrans($dbmy, 409, 'La firma se capturó para otro contenido. Recarga el acta y captura nuevamente la firma.');
            }
            $imageHash = hash('sha256', (string)$firma->fields['imagen']);
            if (!is_string($firma->fields['imagen_hash']) || !hash_equals($imageHash, (string)$firma->fields['imagen_hash'])) {
                failTrans($dbmy, 409, 'La imagen de firma no supera la verificación de integridad.');
            }
            $snapshot = dotacionSnapshotActa($c->fields, $vid, $periodo, $num, $fecha, $items);
            $snapshot['firma_id'] = $fid;
            $snapshot['firmado_por'] = (int)$_SESSION['id'];
            $snapshot['firma_sha256'] = $imageHash;
            $snapshotJson = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            if ($snapshotJson === false) failTrans($dbmy, 500, 'No se pudo preparar el contenido del acta.');
            $hash = dotacionHashSnapshot($snapshot);
            q($dbmy, 'INSERT INTO dot_actas (colaborador_id, vigencia_id, numero_entrega, firma_id, firmado_por, fecha_firma, snapshot_json, hash_acta) VALUES (?,?,?,?,?,?,?,?)',
                [$cid, $vid, $num, $fid, (int)$_SESSION['id'], $fecha, $snapshotJson, $hash]);
            $actaId = (int)$dbmy->Insert_ID();
            q($dbmy, 'UPDATE firmas SET acta_id=? WHERE id=? AND usuario_id=? AND colaborador_id=? AND acta_id IS NULL',
                [$actaId, $fid, (int)$_SESSION['id'], $cid]);
            if ((int)$dbmy->Affected_Rows() !== 1) failTrans($dbmy, 409, 'La firma ya fue utilizada.');
            q($dbmy, "UPDATE dot_asignaciones_entregas SET acta_id=?, firma_usuario_id=?, numero_entrega=?, firma=?, fecha_firma=? WHERE colaborador_id=? AND vigencia_id=? AND estado_dotacion='Aprobado' AND acta_id IS NULL",
                [$actaId, (int)$_SESSION['id'], $num, 'guardar_firma.php?id=' . $fid, $fecha, $cid, $vid]);
            if ((int)$dbmy->Affected_Rows() !== count($aprobados)) failTrans($dbmy, 409, 'Las asignaciones cambiaron; no se pudo firmar el acta.');
            if (!$dbmy->CompleteTrans()) fail(500, 'No se pudo guardar el acta firmada.');
        } catch (Throwable $e) {
            $dbmy->FailTrans();
            $dbmy->CompleteTrans();
            throw $e;
        }
        ransaAuditLog($dbmy, 'firmar_acta', "colab=$cid vig=$vid entrega=$num firma=$fid");
        res(200, ['ok' => true, 'message' => "Acta firmada ($num).", 'acta' => buildActa($dbmy, $cid, $vid)]);
    }

    fail(400, 'Acción no reconocida.');
} catch (Throwable $e) {
    error_log('[dotacion_api] ' . $e->getMessage());
    fail(500, 'Error procesando la solicitud.');
}
