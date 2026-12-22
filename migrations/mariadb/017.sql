CREATE TABLE IF NOT EXISTS review_drafts (
    exercise VARCHAR(9) NOT NULL,
    actor BIGINT NOT NULL,
    slot CHAR(64) NOT NULL,
    revision CHAR(32) NOT NULL,
    expires BIGINT NOT NULL,
    sealed MEDIUMTEXT NOT NULL,
    PRIMARY KEY (exercise,actor,slot),
    FOREIGN KEY (exercise) REFERENCES exercises(id) ON DELETE CASCADE,
    INDEX review_drafts_expiry (expires)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
