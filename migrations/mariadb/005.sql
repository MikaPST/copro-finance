CREATE TABLE IF NOT EXISTS syndic_exchanges (
    id VARCHAR(64) PRIMARY KEY, exercise VARCHAR(9) NOT NULL, topic VARCHAR(240) NOT NULL, title TEXT NOT NULL,
    question LONGTEXT NOT NULL, status VARCHAR(16) NOT NULL CHECK (status IN ('open','answered','closed','withdrawn')),
    answer LONGTEXT, rev BIGINT NOT NULL CHECK (rev>0), changed VARCHAR(32) NOT NULL,
    FOREIGN KEY (exercise) REFERENCES exercises(id) ON DELETE CASCADE, UNIQUE (exercise,topic)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS syndic_answers (
    exercise VARCHAR(9) NOT NULL, topic VARCHAR(240) NOT NULL, rev BIGINT NOT NULL CHECK (rev>0),
    question LONGTEXT NOT NULL, answer LONGTEXT NOT NULL, changed VARCHAR(32) NOT NULL, PRIMARY KEY (exercise,topic,rev),
    FOREIGN KEY (exercise,topic) REFERENCES syndic_exchanges(exercise,topic) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
