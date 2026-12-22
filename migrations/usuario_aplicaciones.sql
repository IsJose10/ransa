-- Tabla de excepciones de aplicaciones por usuario (B5)
-- Permite conceder o revocar aplicaciones individuales sin alterar rol_aplicaciones.
CREATE TABLE IF NOT EXISTS `usuario_aplicaciones` (
  `cod_usuario` INT NOT NULL,
  `cod_aplicacion` INT NOT NULL,
  `permitido` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`cod_usuario`, `cod_aplicacion`),
  KEY `idx_usuario_aplicaciones_app` (`cod_aplicacion`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
