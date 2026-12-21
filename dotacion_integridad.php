<?php
declare(strict_types=1);

function dotacionSnapshotActa(array $colaborador, int $vigenciaId, string $periodo, string $numero, string $fecha, array $items): array
{
    $canonicalItems = [];
    foreach ($items as $item) {
        $canonicalItems[] = [
            'id' => (int)$item['id'],
            'dotacion_id' => (int)$item['dotacion_id'],
            'estado_dotacion' => (string)$item['estado_dotacion'],
            'observaciones' => $item['observaciones'],
            'talla' => $item['talla'],
            'nombre_elemento' => (string)$item['nombre_elemento'],
            'requiere_ti' => (int)$item['requiere_ti'],
            'nombre_tipo' => (string)$item['nombre_tipo'],
        ];
    }

    return [
        'colaborador' => [
            'id' => (int)$colaborador['id'],
            'cedula' => (string)$colaborador['cedula'],
            'nombre' => (string)$colaborador['nombre'],
        ],
        'vigencia_id' => $vigenciaId,
        'periodo' => $periodo,
        'numero_entrega' => $numero,
        'fecha_firma' => $fecha,
        'items' => $canonicalItems,
    ];
}

function dotacionHashSnapshot(array $snapshot): string
{
    return hash('sha256', json_encode(
        $snapshot,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
    ));
}

function dotacionHashFirmaContext(array $colaborador, int $vigenciaId, string $periodo, array $items): string
{
    return dotacionHashSnapshot(dotacionSnapshotActa($colaborador, $vigenciaId, $periodo, '', '', $items));
}
