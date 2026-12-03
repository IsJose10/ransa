<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/conexion.php';

$dbmy->SetFetchMode(ADODB_FETCH_ASSOC);
$dbmy->Execute('SET NAMES utf8mb4');

function res(int $code, array $data): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function fail(int $code, string $msg): void {
    res($code, ['ok' => false, 'message' => $msg]);
}

function txt(array $src, string $key, int $max): ?string {
    if (!isset($src[$key]) || $src[$key] === '') return null;
    if (!is_scalar($src[$key])) fail(422, "Formato inválido en $key.");
    $val = trim((string) $src[$key]);
    if (mb_strlen($val, 'UTF-8') > $max) fail(422, "Longitud excedida en $key.");
    return $val === '' ? null : $val;
}

function fecha(array $src, string $key): ?string {
    $val = txt($src, $key, 10);
    if ($val === null) return null;
    $d = DateTime::createFromFormat('!Y-m-d', $val);
    if (!$d || $d->format('Y-m-d') !== $val) fail(422, "Fecha inválida en $key.");
    return $val;
}

function q($db, string $sql, array $params = []) {
    $r = $params ? $db->Execute($sql, $params) : $db->Execute($sql);
    if ($r === false) throw new RuntimeException('Error en consulta.');
    return $r;
}

function allRows($db, string $sql, array $params = []): array {
    return q($db, $sql, $params)->GetRows();
}

function uniqCol($db, string $sql, array $base = []): array {
    foreach (allRows($db, $sql) as $row) {
        $v = trim((string) current($row));
        if ($v !== '' && !in_array($v, $base, true)) $base[] = $v;
    }
    sort($base, SORT_NATURAL | SORT_FLAG_CASE);
    return array_values($base);
}

function buildActa($db, int $colabId): array {
    $colab = q($db,
        'SELECT c.id, c.cedula, c.nombre, c.genero, c.nacimiento, ad.cargo, ad.gerencia, ad.centro_costo, ad.nombre_centro_costo
         FROM dot_colaboradores c
         LEFT JOIN dot_info_laboral il ON il.id = (SELECT MAX(id) FROM dot_info_laboral WHERE colaborador_id = c.id)
         LEFT JOIN dot_areas_departamentos ad ON ad.id = il.area_id
         WHERE c.id = ?', [$colabId]
    );
    if ($colab->EOF) fail(404, 'Colaborador no encontrado.');

    $rows = allRows($db,
        "SELECT ae.id, ae.numero_entrega, ae.firma, ae.fecha_firma, ae.observaciones, ae.talla_asignada AS talla,
                dd.nombre_elemento, dd.requiere_ti, td.nombre_tipo, v.periodo
         FROM dot_asignaciones_entregas ae
         JOIN dot_dotacion dd ON dd.id = ae.dotacion_id
         JOIN dot_tipo_dotacion td ON td.id = dd.tipo_dotacion_id
         JOIN dot_vigencias v ON v.id = ae.vigencia_id
         WHERE ae.colaborador_id = ? AND ae.estado_dotacion = 'Aprobado'
         ORDER BY td.id ASC, ae.id ASC", [$colabId]
    );

    $ley = $epp = $tallas = [];
    $firmaUrl = $fechaFirma = $numEntrega = null;
    foreach ($rows as $r) {
        if (!empty($r['talla']) && !in_array($r['talla'], $tallas, true)) $tallas[] = $r['talla'];
        if ($r['nombre_tipo'] === 'Dotación EPP' || $r['nombre_tipo'] === 'Equipo TI' || (int) $r['requiere_ti'] === 1) {
            $epp[] = $r;
        } else {
            $ley[] = $r;
        }
        if (!empty($r['firma'])) $firmaUrl = $r['firma'];
        if (!empty($r['fecha_firma'])) $fechaFirma = $r['fecha_firma'];
        if (!empty($r['numero_entrega'])) $numEntrega = $r['numero_entrega'];
    }

    return [
        'colaborador' => $colab->fields,
        'tallas_resumen' => $tallas ? implode(', ', $tallas) : 'Sin especificar',
        'dotacion_ley' => $ley,
        'dotacion_epp' => $epp,
        'firma_url' => $firmaUrl,
        'fecha_firma' => $fechaFirma,
        'numero_entrega' => $numEntrega,
    ];
}

$_SESSION['colaboradores_dotacion_csrf'] ??= bin2hex(random_bytes(32));
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    if ($method === 'GET') {
        $accion = $_GET['accion'] ?? 'bootstrap';

        if ($accion === 'bootstrap') {
            res(200, [
                'ok' => true,
                'csrf_token' => $_SESSION['colaboradores_dotacion_csrf'],
                'catalogos' => [
                    'generos' => uniqCol($dbmy, 'SELECT DISTINCT genero FROM dot_colaboradores WHERE genero IS NOT NULL', ['FEMENINO', 'MASCULINO']),
                    'cargos' => uniqCol($dbmy, 'SELECT DISTINCT cargo FROM dot_areas_departamentos WHERE cargo IS NOT NULL'),
                    'gerencias' => uniqCol($dbmy, 'SELECT DISTINCT gerencia FROM dot_areas_departamentos WHERE gerencia IS NOT NULL'),
                    'procesos' => uniqCol($dbmy, 'SELECT DISTINCT proceso FROM dot_areas_departamentos WHERE proceso IS NOT NULL'),
                    'centros_costo' => uniqCol($dbmy, 'SELECT DISTINCT centro_costo FROM dot_areas_departamentos WHERE centro_costo IS NOT NULL'),
                    'nombres_centro_costo' => uniqCol($dbmy, 'SELECT DISTINCT nombre_centro_costo FROM dot_areas_departamentos WHERE nombre_centro_costo IS NOT NULL'),
                    'tipos_costo' => uniqCol($dbmy, 'SELECT DISTINCT tipo_costo FROM dot_areas_departamentos WHERE tipo_costo IS NOT NULL'),
                    'empresas' => uniqCol($dbmy, 'SELECT DISTINCT empresa FROM dot_info_laboral WHERE empresa IS NOT NULL', ['RANSA', 'CARGO', 'WCARGO']),
                    'agencias' => uniqCol($dbmy, 'SELECT DISTINCT agencia FROM dot_info_laboral WHERE agencia IS NOT NULL'),
                    'plataformas' => uniqCol($dbmy, 'SELECT DISTINCT plataforma FROM dot_info_laboral WHERE plataforma IS NOT NULL', ['FRIO', 'SECO']),
                    'tipos_contrato' => uniqCol($dbmy, 'SELECT DISTINCT tipo_contrato FROM dot_info_laboral WHERE tipo_contrato IS NOT NULL', ['DIRECTO', 'ADECCO', 'JOB & TALENT']),
                    'estados' => uniqCol($dbmy, 'SELECT DISTINCT estado FROM dot_info_laboral WHERE estado IS NOT NULL', ['ACTIVO', 'RETIRADO']),
                    'tipos_dotacion' => allRows($dbmy, 'SELECT id, nombre_tipo, descripcion FROM dot_tipo_dotacion ORDER BY id ASC'),
                    'elementos_dotacion' => allRows($dbmy, 'SELECT d.id, d.tipo_dotacion_id, t.nombre_tipo, d.nombre_elemento, d.requiere_ti FROM dot_dotacion d JOIN dot_tipo_dotacion t ON t.id = d.tipo_dotacion_id ORDER BY t.id, d.nombre_elemento'),
                    'vigencias' => allRows($dbmy, 'SELECT id, periodo, estado_vigencia FROM dot_vigencias ORDER BY id DESC'),
                    'colaboradores' => allRows($dbmy, 'SELECT id, cedula, nombre, genero, nacimiento FROM dot_colaboradores ORDER BY nombre ASC'),
                    'tallas' => ['S', 'M', 'L', 'XL', 'XXL', '28', '30', '32', '34', '35', '36', '37', '38', '39', '40', '41', '42', '43', '44', 'Única'],
                ],
            ]);
        }

        if ($accion === 'colaborador') {
            $id = (int) ($_GET['id'] ?? 0);
            $ced = trim((string) ($_GET['cedula'] ?? ''));
            if ($id <= 0 && $ced === '') fail(400, 'Indica un colaborador.');
            $rs = q($dbmy, $id > 0 ? 'SELECT * FROM dot_colaboradores WHERE id = ?' : 'SELECT * FROM dot_colaboradores WHERE cedula = ?', [$id > 0 ? $id : $ced]);
            if ($rs->EOF) fail(404, 'Colaborador no encontrado.');
            $lab = q($dbmy, 'SELECT il.*, ad.gerencia, ad.proceso, ad.cargo, ad.funcion, ad.centro_costo, ad.nombre_centro_costo, ad.tipo_costo FROM dot_info_laboral il JOIN dot_areas_departamentos ad ON ad.id = il.area_id WHERE il.colaborador_id = ? ORDER BY il.id DESC LIMIT 1', [(int) $rs->fields['id']]);
            res(200, ['ok' => true, 'colaborador' => $rs->fields, 'info_laboral' => $lab->EOF ? null : $lab->fields]);
        }

        if ($accion === 'aprobaciones') {
            $qTxt = trim((string) ($_GET['q'] ?? ''));
            $estado = trim((string) ($_GET['estado'] ?? ''));
            $where = [];
            $params = [];
            if ($qTxt !== '') {
                $where[] = '(c.cedula LIKE ? OR c.nombre LIKE ? OR dd.nombre_elemento LIKE ?)';
                array_push($params, "%$qTxt%", "%$qTxt%", "%$qTxt%");
            }
            if ($estado !== '' && strcasecmp($estado, 'Todos') !== 0) {
                $where[] = 'ae.estado_dotacion = ?';
                $params[] = $estado;
            }
            $wSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
            $rows = allRows($dbmy,
                "SELECT ae.id, ae.colaborador_id, ae.estado_dotacion, ae.motivo_rechazo, ae.observaciones, ae.talla_asignada,
                        c.cedula, c.nombre, COALESCE(ad.nombre_centro_costo, ad.centro_costo, 'Sin asignar') AS centro_costo,
                        dd.nombre_elemento, td.nombre_tipo
                 FROM dot_asignaciones_entregas ae
                 JOIN dot_colaboradores c ON c.id = ae.colaborador_id
                 LEFT JOIN dot_info_laboral il ON il.id = (SELECT MAX(id) FROM dot_info_laboral WHERE colaborador_id = c.id)
                 LEFT JOIN dot_areas_departamentos ad ON ad.id = il.area_id
                 JOIN dot_dotacion dd ON dd.id = ae.dotacion_id
                 JOIN dot_tipo_dotacion td ON td.id = dd.tipo_dotacion_id
                 $wSql
                 ORDER BY CASE ae.estado_dotacion WHEN 'Pendiente' THEN 0 WHEN 'Aprobado' THEN 1 ELSE 2 END, ae.id DESC
                 LIMIT 150", $params
            );
            res(200, ['ok' => true, 'asignaciones' => $rows]);
        }

        if ($accion === 'acta') {
            $cid = (int) ($_GET['colaborador_id'] ?? 0);
            if ($cid <= 0) fail(400, 'Selecciona un colaborador.');
            res(200, ['ok' => true, 'acta' => buildActa($dbmy, $cid)]);
        }

        fail(400, 'Acción GET no válida.');
    }

    if ($method !== 'POST') fail(405, 'Método no permitido.');
    if (!hash_equals($_SESSION['colaboradores_dotacion_csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) fail(403, 'Sesión expirada.');
    $p = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($p)) fail(400, 'JSON inválido.');
    $accion = (string) ($p['accion'] ?? '');

    if ($accion === 'guardar_personal') {
        $id = (int) ($p['id'] ?? 0);
        $ced = txt($p, 'cedula', 20);
        $nom = txt($p, 'nombre', 150);
        if (!$ced || !$nom) fail(422, 'Nombre y cédula son obligatorios.');
        $gen = txt($p, 'genero', 20);
        $nac = fecha($p, 'nacimiento');
        if ($id > 0) {
            if (!q($dbmy, 'SELECT id FROM dot_colaboradores WHERE cedula = ? AND id <> ?', [$ced, $id])->EOF) fail(422, 'Cédula duplicada.');
            q($dbmy, 'UPDATE dot_colaboradores SET cedula=?, nombre=?, genero=?, nacimiento=? WHERE id=?', [$ced, $nom, $gen, $nac, $id]);
        } else {
            q($dbmy, 'INSERT INTO dot_colaboradores (cedula, nombre, genero, nacimiento) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE nombre=VALUES(nombre), genero=COALESCE(VALUES(genero),genero), nacimiento=COALESCE(VALUES(nacimiento),nacimiento)', [$ced, $nom, $gen, $nac]);
        }
        $saved = q($dbmy, 'SELECT id, cedula, nombre, genero, nacimiento FROM dot_colaboradores WHERE cedula = ?', [$ced])->fields;
        res(200, ['ok' => true, 'message' => 'Personal guardado correctamente.', 'colaborador' => $saved]);
    }

    if ($accion === 'guardar_laboral') {
        $cid = (int) ($p['colaborador_id'] ?? 0);
        if ($cid <= 0 || q($dbmy, 'SELECT id FROM dot_colaboradores WHERE id = ?', [$cid])->EOF) fail(422, 'Selecciona un colaborador válido.');
        $areaVals = [txt($p, 'gerencia', 100), txt($p, 'proceso', 100), txt($p, 'cargo', 100), txt($p, 'funcion', 500), txt($p, 'centro_costo', 50), txt($p, 'nombre_centro_costo', 150), txt($p, 'tipo_costo', 50)];
        $jefe = !empty($p['jefe_inmediato_id']) && (int) $p['jefe_inmediato_id'] !== $cid ? (int) $p['jefe_inmediato_id'] : null;

        $dbmy->StartTrans();
        $aRs = q($dbmy, "SELECT id FROM dot_areas_departamentos WHERE COALESCE(gerencia,'')=COALESCE(?,'') AND COALESCE(proceso,'')=COALESCE(?,'') AND COALESCE(cargo,'')=COALESCE(?,'') AND COALESCE(funcion,'')=COALESCE(?,'') AND COALESCE(centro_costo,'')=COALESCE(?,'') AND COALESCE(nombre_centro_costo,'')=COALESCE(?,'') AND COALESCE(tipo_costo,'')=COALESCE(?,'') LIMIT 1", $areaVals);
        if ($aRs->EOF) {
            q($dbmy, 'INSERT INTO dot_areas_departamentos (gerencia,proceso,cargo,funcion,centro_costo,nombre_centro_costo,tipo_costo) VALUES (?,?,?,?,?,?,?)', $areaVals);
            $areaId = (int) $dbmy->Insert_ID();
        } else {
            $areaId = (int) $aRs->fields['id'];
        }
        $labVals = [$areaId, $jefe, txt($p, 'empresa', 100), txt($p, 'agencia', 100), txt($p, 'plataforma', 100), txt($p, 'tipo_contrato', 80), txt($p, 'estado', 50) ?? 'ACTIVO', fecha($p, 'ingreso'), txt($p, 'motivo_retiro', 255)];
        $lRs = q($dbmy, 'SELECT id FROM dot_info_laboral WHERE colaborador_id = ? ORDER BY id DESC LIMIT 1', [$cid]);
        if ($lRs->EOF) {
            q($dbmy, 'INSERT INTO dot_info_laboral (colaborador_id,area_id,jefe_inmediato_id,empresa,agencia,plataforma,tipo_contrato,estado,ingreso,motivo_retiro) VALUES (?,?,?,?,?,?,?,?,?,?)', array_merge([$cid], $labVals));
        } else {
            q($dbmy, 'UPDATE dot_info_laboral SET area_id=?,jefe_inmediato_id=?,empresa=?,agencia=?,plataforma=?,tipo_contrato=?,estado=?,ingreso=?,motivo_retiro=? WHERE id=?', array_merge($labVals, [(int) $lRs->fields['id']]));
        }
        if (!$dbmy->CompleteTrans()) fail(500, 'No se pudo guardar la información laboral.');
        res(200, ['ok' => true, 'message' => 'Información laboral guardada.', 'area_id' => $areaId]);
    }

    if ($accion === 'guardar_solicitud') {
        $cid = (int) ($p['colaborador_id'] ?? 0);
        $vid = (int) ($p['vigencia_id'] ?? 0);
        $items = $p['items'] ?? [];
        if ($cid <= 0 || $vid <= 0 || !is_array($items) || !$items) fail(422, 'Faltan datos para la solicitud.');
        $obsGral = txt($p, 'observaciones', 1000);

        $dbmy->StartTrans();
        $creados = 0;
        foreach ($items as $it) {
            $did = (int) ($it['dotacion_id'] ?? 0);
            $dRs = q($dbmy, 'SELECT td.nombre_tipo FROM dot_dotacion dd JOIN dot_tipo_dotacion td ON td.id = dd.tipo_dotacion_id WHERE dd.id = ?', [$did]);
            if ($dRs->EOF) fail(422, 'Elemento inválido.');
            $esEpp = ($dRs->fields['nombre_tipo'] === 'Dotación EPP');
            $obs = trim((string) ($it['observaciones'] ?? '')) ?: $obsGral;
            $talla = trim((string) ($it['talla_asignada'] ?? '')) ?: null;
            q($dbmy, 'INSERT INTO dot_asignaciones_entregas (colaborador_id,dotacion_id,vigencia_id,estado_dotacion,estado_dotacion_epp,observaciones,talla_asignada) VALUES (?,?,?,?,?,?,?)', [$cid, $did, $vid, 'Pendiente', $esEpp ? 'Pendiente' : null, $obs, $talla]);
            $creados++;
        }
        if (!$dbmy->CompleteTrans() || $creados === 0) fail(500, 'Error al registrar solicitud.');
        res(201, ['ok' => true, 'message' => "$creados solicitud(es) registradas.", 'creados' => $creados]);
    }

    if ($accion === 'resolver_aprobacion') {
        $id = (int) ($p['id'] ?? 0);
        $est = txt($p, 'estado_dotacion', 50);
        $motivo = txt($p, 'motivo_rechazo', 255);
        if ($id <= 0 || !in_array($est, ['Aprobado', 'Rechazado', 'Pendiente'], true)) fail(422, 'Datos inválidos.');
        if ($est === 'Rechazado' && $motivo === null) fail(422, 'Indica el motivo de rechazo.');
        $r = q($dbmy, 'SELECT td.nombre_tipo FROM dot_asignaciones_entregas ae JOIN dot_dotacion dd ON dd.id=ae.dotacion_id JOIN dot_tipo_dotacion td ON td.id=dd.tipo_dotacion_id WHERE ae.id=?', [$id]);
        if ($r->EOF) fail(404, 'Asignación no encontrada.');
        $eppEst = ($r->fields['nombre_tipo'] === 'Dotación EPP') ? $est : null;
        q($dbmy, 'UPDATE dot_asignaciones_entregas SET estado_dotacion=?, estado_dotacion_epp=?, talla_asignada=?, observaciones=?, motivo_rechazo=? WHERE id=?',
            [$est, $eppEst, txt($p, 'talla_asignada', 50), txt($p, 'observaciones', 1000), $est === 'Aprobado' ? null : $motivo, $id]);
        res(200, ['ok' => true, 'message' => $est === 'Aprobado' ? 'Dotación aprobada.' : 'Dotación rechazada.']);
    }

    if ($accion === 'firmar_acta') {
        $cid = (int) ($p['colaborador_id'] ?? 0);
        $fid = (int) ($p['firma_id'] ?? 0);
        if ($cid <= 0 || $fid <= 0 || q($dbmy, 'SELECT id FROM firmas WHERE id=?', [$fid])->EOF) fail(422, 'Colaborador o firma inválida.');
        $aprob = allRows($dbmy, "SELECT id, firma FROM dot_asignaciones_entregas WHERE colaborador_id=? AND estado_dotacion='Aprobado'", [$cid]);
        if (!$aprob) fail(422, 'No hay elementos aprobados para este colaborador.');
        $ids = array_column(array_filter($aprob, fn($x) => empty($x['firma'])) ?: $aprob, 'id');
        $cnt = (int) q($dbmy, 'SELECT COUNT(DISTINCT numero_entrega) AS n FROM dot_asignaciones_entregas WHERE colaborador_id=? AND numero_entrega IS NOT NULL', [$cid])->fields['n'];
        $num = 'ENT-' . str_pad((string) ($cnt + 1), 4, '0', STR_PAD_LEFT);
        $fecha = (new DateTimeImmutable('now', new DateTimeZone('America/Bogota')))->format('Y-m-d H:i:s');
        $ph = implode(',', array_fill(0, count($ids), '?'));
        q($dbmy, "UPDATE dot_asignaciones_entregas SET firma=?, fecha_firma=?, numero_entrega=COALESCE(numero_entrega,?) WHERE id IN ($ph)", array_merge(["guardar_firma.php?id=$fid", $fecha, $num], $ids));
        res(200, ['ok' => true, 'message' => "Acta firmada ($num).", 'acta' => buildActa($dbmy, $cid)]);
    }

    fail(400, 'Acción no reconocida.');
} catch (Throwable $e) {
    error_log('[dotacion_api] ' . $e->getMessage());
    fail(500, 'Error procesando la solicitud.');
}
