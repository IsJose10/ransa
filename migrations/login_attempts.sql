CREATE TABLE `login_attempts` (
    `subject_type` ENUM('account', 'ip', 'mfa') NOT NULL,
    `subject_hash` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `failed_attempts` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `window_started_at` DATETIME NOT NULL,
    `last_attempt_at` DATETIME NOT NULL,
    `locked_until` DATETIME NULL,
    PRIMARY KEY (`subject_type`, `subject_hash`),
    KEY `idx_login_attempts_locked_until` (`locked_until`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
