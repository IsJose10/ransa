CREATE TABLE `dot_actas` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `colaborador_id` INT UNSIGNED NOT NULL,
    `vigencia_id` INT UNSIGNED NOT NULL,
    `numero_entrega` VARCHAR(50) NOT NULL,
    `firma_id` INT UNSIGNED NOT NULL,
    `firmado_por` INT UNSIGNED NOT NULL,
    `fecha_firma` DATETIME NOT NULL,
    `snapshot_json` LONGTEXT NOT NULL,
    `hash_acta` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_dot_acta_colaborador_vigencia` (`colaborador_id`, `vigencia_id`),
    UNIQUE KEY `uq_dot_acta_firma` (`firma_id`),
    KEY `idx_dot_acta_firmado_por` (`firmado_por`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE `firmas`
    ADD COLUMN `usuario_id` INT UNSIGNED NULL,
    ADD COLUMN `colaborador_id` INT UNSIGNED NULL,
    ADD COLUMN `vigencia_id` INT UNSIGNED NULL,
    ADD COLUMN `snapshot_hash` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    ADD COLUMN `imagen_hash` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    ADD COLUMN `acta_id` INT UNSIGNED NULL,
    ADD UNIQUE KEY `uq_firmas_acta` (`acta_id`);

ALTER TABLE `dot_asignaciones_entregas`
    ADD COLUMN `acta_id` INT UNSIGNED NULL,
    ADD COLUMN `firma_usuario_id` INT UNSIGNED NULL,
    ADD KEY `idx_dot_entregas_acta` (`acta_id`);

DELIMITER $$

CREATE TRIGGER `trg_dot_actas_no_update`
BEFORE UPDATE ON `dot_actas`
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Las actas firmadas son inmutables';
END$$

CREATE TRIGGER `trg_dot_actas_no_delete`
BEFORE DELETE ON `dot_actas`
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Las actas firmadas no se pueden eliminar';
END$$

CREATE TRIGGER `trg_dot_entregas_firmadas_no_update`
BEFORE UPDATE ON `dot_asignaciones_entregas`
FOR EACH ROW
BEGIN
    IF OLD.`acta_id` IS NOT NULL OR (
        NEW.`acta_id` IS NOT NULL AND (
            NOT (NEW.`colaborador_id` <=> OLD.`colaborador_id`) OR
            NOT (NEW.`dotacion_id` <=> OLD.`dotacion_id`) OR
            NOT (NEW.`vigencia_id` <=> OLD.`vigencia_id`) OR
            NOT (NEW.`estado_dotacion` <=> OLD.`estado_dotacion`) OR
            NOT (NEW.`estado_dotacion_epp` <=> OLD.`estado_dotacion_epp`) OR
            NOT (NEW.`observaciones` <=> OLD.`observaciones`) OR
            NOT (NEW.`talla_asignada` <=> OLD.`talla_asignada`) OR
            NOT (NEW.`motivo_rechazo` <=> OLD.`motivo_rechazo`) OR
            NOT EXISTS (
                SELECT 1 FROM `dot_actas`
                WHERE `id` = NEW.`acta_id`
                  AND `colaborador_id` = NEW.`colaborador_id`
                  AND `vigencia_id` = NEW.`vigencia_id`
            )
        )
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Las asignaciones firmadas son inmutables';
    END IF;
END$$

CREATE TRIGGER `trg_dot_entregas_no_insert_for_signed_period`
BEFORE INSERT ON `dot_asignaciones_entregas`
FOR EACH ROW
BEGIN
    IF EXISTS (
        SELECT 1 FROM `dot_actas`
        WHERE `colaborador_id` = NEW.`colaborador_id`
          AND `vigencia_id` = NEW.`vigencia_id`
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La vigencia ya tiene un acta firmada';
    END IF;
END$$

CREATE TRIGGER `trg_dot_entregas_firmadas_no_delete`
BEFORE DELETE ON `dot_asignaciones_entregas`
FOR EACH ROW
BEGIN
    IF OLD.`acta_id` IS NOT NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Las asignaciones firmadas no se pueden eliminar';
    END IF;
END$$

CREATE TRIGGER `trg_firmas_asociadas_no_update`
BEFORE UPDATE ON `firmas`
FOR EACH ROW
BEGIN
    IF OLD.`acta_id` IS NOT NULL OR (
        NEW.`acta_id` IS NOT NULL AND (
            NOT (NEW.`usuario_id` <=> OLD.`usuario_id`) OR
            NOT (NEW.`colaborador_id` <=> OLD.`colaborador_id`) OR
            NOT (NEW.`vigencia_id` <=> OLD.`vigencia_id`) OR
            NOT (NEW.`snapshot_hash` <=> OLD.`snapshot_hash`) OR
            NOT (NEW.`imagen_hash` <=> OLD.`imagen_hash`) OR
            NOT (NEW.`imagen` <=> OLD.`imagen`) OR
            NOT (NEW.`tipo_mime` <=> OLD.`tipo_mime`) OR
            NOT (NEW.`tamano_bytes` <=> OLD.`tamano_bytes`) OR
            NOT EXISTS (
                SELECT 1 FROM `dot_actas`
                WHERE `id` = NEW.`acta_id`
                  AND `firma_id` = NEW.`id`
                  AND `firmado_por` = NEW.`usuario_id`
                  AND `colaborador_id` = NEW.`colaborador_id`
                  AND `vigencia_id` = NEW.`vigencia_id`
            )
        )
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Las firmas asociadas a actas son inmutables';
    END IF;
END$$

CREATE TRIGGER `trg_firmas_asociadas_no_delete`
BEFORE DELETE ON `firmas`
FOR EACH ROW
BEGIN
    IF OLD.`acta_id` IS NOT NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Las firmas asociadas a actas no se pueden eliminar';
    END IF;
END$$

DELIMITER ;
