-- Registro de módulos independientes de Dotación en `aplicaciones` (B5)
-- Idempotente: inserta cada vista si no existe y la asocia al rol Administrador (id=1).
INSERT INTO `aplicaciones` (`id`, `nombre`, `url`, `url_imagen`, `orden`, `cod_doc`)
SELECT COALESCE(MAX(`id`), 0) + 1, 'Dotación - 1. Crear Personal', 'dot_personal.html', '', COALESCE(MAX(`orden`), 0) + 1, 0
FROM `aplicaciones`
WHERE NOT EXISTS (SELECT 1 FROM `aplicaciones` WHERE `url` = 'dot_personal.html');

INSERT INTO `aplicaciones` (`id`, `nombre`, `url`, `url_imagen`, `orden`, `cod_doc`)
SELECT COALESCE(MAX(`id`), 0) + 1, 'Dotación - 2. Información Laboral', 'dot_laboral.html', '', COALESCE(MAX(`orden`), 0) + 1, 0
FROM `aplicaciones`
WHERE NOT EXISTS (SELECT 1 FROM `aplicaciones` WHERE `url` = 'dot_laboral.html');

INSERT INTO `aplicaciones` (`id`, `nombre`, `url`, `url_imagen`, `orden`, `cod_doc`)
SELECT COALESCE(MAX(`id`), 0) + 1, 'Dotación - 3. Solicitud de Dotación', 'dot_solicitud.html', '', COALESCE(MAX(`orden`), 0) + 1, 0
FROM `aplicaciones`
WHERE NOT EXISTS (SELECT 1 FROM `aplicaciones` WHERE `url` = 'dot_solicitud.html');

INSERT INTO `aplicaciones` (`id`, `nombre`, `url`, `url_imagen`, `orden`, `cod_doc`)
SELECT COALESCE(MAX(`id`), 0) + 1, 'Dotación - 4. Aprobar Dotación', 'dot_aprobacion.html', '', COALESCE(MAX(`orden`), 0) + 1, 0
FROM `aplicaciones`
WHERE NOT EXISTS (SELECT 1 FROM `aplicaciones` WHERE `url` = 'dot_aprobacion.html');

INSERT INTO `aplicaciones` (`id`, `nombre`, `url`, `url_imagen`, `orden`, `cod_doc`)
SELECT COALESCE(MAX(`id`), 0) + 1, 'Dotación - 5. Firma y Acta', 'dot_acta.html', '', COALESCE(MAX(`orden`), 0) + 1, 0
FROM `aplicaciones`
WHERE NOT EXISTS (SELECT 1 FROM `aplicaciones` WHERE `url` = 'dot_acta.html');

INSERT INTO `rol_aplicaciones` (`cod_rol`, `cod_aplicacion`)
SELECT 1, a.`id`
FROM `aplicaciones` a
WHERE a.`url` IN ('dot_personal.html', 'dot_laboral.html', 'dot_solicitud.html', 'dot_aprobacion.html', 'dot_acta.html')
  AND EXISTS (SELECT 1 FROM `rol` WHERE `id` = 1)
  AND NOT EXISTS (
    SELECT 1 FROM `rol_aplicaciones` ra WHERE ra.`cod_rol` = 1 AND ra.`cod_aplicacion` = a.`id`
  );
