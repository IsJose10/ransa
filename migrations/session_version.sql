-- Versión de sesión por usuario para invalidar sesiones previas tras cambio de clave (B7)
-- Idempotente: agrega `session_version` solo si no existe.
SET @col_sv_exists = (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'usuarios'
    AND COLUMN_NAME = 'session_version'
);

SET @sql_add_sv = IF(
  @col_sv_exists = 0,
  'ALTER TABLE `usuarios` ADD COLUMN `session_version` INT UNSIGNED NOT NULL DEFAULT 1',
  'SELECT 1'
);
PREPARE stmt_add_sv FROM @sql_add_sv;
EXECUTE stmt_add_sv;
DEALLOCATE PREPARE stmt_add_sv;
