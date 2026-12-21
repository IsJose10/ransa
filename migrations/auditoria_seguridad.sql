-- Tabla de auditoría de eventos de seguridad (M4)
CREATE TABLE IF NOT EXISTS `auditoria_seguridad` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `usuario_id` INT NULL,
  `accion` VARCHAR(80) NOT NULL,
  `detalle` VARCHAR(255) NULL,
  `ip_origen` VARCHAR(45) NULL,
  `creado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_auditoria_usuario` (`usuario_id`),
  KEY `idx_auditoria_creado` (`creado_en`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
