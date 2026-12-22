CREATE TABLE IF NOT EXISTS document_redactions (
    `key` VARCHAR(64) PRIMARY KEY CHECK (CHAR_LENGTH(`key`)=64 AND `key` NOT REGEXP '[^a-f0-9]'),
    code VARCHAR(16) NOT NULL CHECK (code IN ('representative','identity')),
    enabled TINYINT NOT NULL CHECK (enabled IN (0,1)),
    rev BIGINT NOT NULL CHECK (rev>0),
    year VARCHAR(9) NOT NULL,
    changed VARCHAR(32) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
