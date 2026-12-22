CREATE TABLE IF NOT EXISTS exercise_reopen_access (
    exercise VARCHAR(9) NOT NULL,
    member BIGINT NOT NULL,
    PRIMARY KEY (exercise, member),
    FOREIGN KEY (exercise) REFERENCES exercises(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
