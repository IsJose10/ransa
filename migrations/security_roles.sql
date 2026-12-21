ALTER TABLE `rol`
    ADD COLUMN `es_administrador` TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN `es_aprobador_dotacion` TINYINT(1) NOT NULL DEFAULT 0;

UPDATE `rol`
SET `es_administrador` = 1
WHERE LOWER(TRIM(`nombre`)) = 'administrador';

UPDATE `rol`
SET `es_aprobador_dotacion` = 1
WHERE LOWER(TRIM(`nombre`)) = 'aprobador de dotación';

INSERT INTO `rol` (`nombre`, `es_administrador`, `es_aprobador_dotacion`)
SELECT 'Aprobador de Dotación', 0, 1
WHERE NOT EXISTS (
    SELECT 1 FROM `rol`
    WHERE LOWER(TRIM(`nombre`)) = 'aprobador de dotación'
);

INSERT INTO `rol_aplicaciones` (`cod_rol`, `cod_aplicacion`)
SELECT r.`id`, a.`id`
FROM `rol` r
INNER JOIN `aplicaciones` a ON a.`url` = 'colaboradores_dotacion.html'
WHERE r.`es_aprobador_dotacion` = 1
  AND NOT EXISTS (
      SELECT 1 FROM `rol_aplicaciones` ra
      WHERE ra.`cod_rol` = r.`id` AND ra.`cod_aplicacion` = a.`id`
  );
