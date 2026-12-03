-- Registro de los 5 formularios independientes como aplicaciones asignables por rol
SET NAMES utf8mb4;

INSERT INTO `aplicaciones` (`id`, `nombre`, `url`, `url_imagen`, `orden`, `cod_doc`)
SELECT COALESCE((SELECT MAX(a2.id) FROM `aplicaciones` a2), 0) + 1, 'Dotación - 1. Crear Personal', 'dot_personal.html', '', 10, 0
WHERE NOT EXISTS (SELECT 1 FROM `aplicaciones` WHERE `url` = 'dot_personal.html');

INSERT INTO `aplicaciones` (`id`, `nombre`, `url`, `url_imagen`, `orden`, `cod_doc`)
SELECT COALESCE((SELECT MAX(a2.id) FROM `aplicaciones` a2), 0) + 1, 'Dotación - 2. Información Laboral', 'dot_laboral.html', '', 11, 0
WHERE NOT EXISTS (SELECT 1 FROM `aplicaciones` WHERE `url` = 'dot_laboral.html');

INSERT INTO `aplicaciones` (`id`, `nombre`, `url`, `url_imagen`, `orden`, `cod_doc`)
SELECT COALESCE((SELECT MAX(a2.id) FROM `aplicaciones` a2), 0) + 1, 'Dotación - 3. Solicitud de Dotación', 'dot_solicitud.html', '', 12, 0
WHERE NOT EXISTS (SELECT 1 FROM `aplicaciones` WHERE `url` = 'dot_solicitud.html');

INSERT INTO `aplicaciones` (`id`, `nombre`, `url`, `url_imagen`, `orden`, `cod_doc`)
SELECT COALESCE((SELECT MAX(a2.id) FROM `aplicaciones` a2), 0) + 1, 'Dotación - 4. Aprobar Dotación', 'dot_aprobacion.html', '', 13, 0
WHERE NOT EXISTS (SELECT 1 FROM `aplicaciones` WHERE `url` = 'dot_aprobacion.html');

INSERT INTO `aplicaciones` (`id`, `nombre`, `url`, `url_imagen`, `orden`, `cod_doc`)
SELECT COALESCE((SELECT MAX(a2.id) FROM `aplicaciones` a2), 0) + 1, 'Dotación - 5. Firma y Acta', 'dot_acta.html', '', 14, 0
WHERE NOT EXISTS (SELECT 1 FROM `aplicaciones` WHERE `url` = 'dot_acta.html');

-- Asignar automáticamente las 5 aplicaciones al rol Administrador (id = 1) si existe
INSERT INTO `rol_aplicaciones` (`cod_rol`, `cod_aplicacion`)
SELECT 1, a.`id`
FROM `aplicaciones` a
WHERE a.`url` IN ('dot_personal.html', 'dot_laboral.html', 'dot_solicitud.html', 'dot_aprobacion.html', 'dot_acta.html')
  AND EXISTS (SELECT 1 FROM `rol` r WHERE r.`id` = 1)
  AND NOT EXISTS (
    SELECT 1 FROM `rol_aplicaciones` ra WHERE ra.`cod_rol` = 1 AND ra.`cod_aplicacion` = a.`id`
  );
