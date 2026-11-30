CREATE TABLE IF NOT EXISTS device_mqtt_enrollments (
    device_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    enrollment_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    factory_mac CHAR(17) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    token_expires_at DATETIME(3) NOT NULL,
    password_box VARCHAR(256) CHARACTER SET ascii COLLATE ascii_bin NULL,
    status ENUM('issued','claimed','ready','installed') NOT NULL DEFAULT 'issued',
    issued_by BIGINT UNSIGNED NULL,
    issued_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    claimed_at DATETIME(3) NULL,
    ready_at DATETIME(3) NULL,
    INDEX idx_mqtt_enrollment_status (status,claimed_at),
    FOREIGN KEY (device_id) REFERENCES devices(device_id) ON DELETE CASCADE,
    FOREIGN KEY (issued_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
