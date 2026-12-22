CREATE TABLE IF NOT EXISTS preferences (
    user BIGINT PRIMARY KEY, notifications TINYINT NOT NULL DEFAULT 1, mail TINYINT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS notifications (
    user BIGINT NOT NULL, exercise VARCHAR(9) NOT NULL, target VARCHAR(128) NOT NULL, due VARCHAR(32) NOT NULL,
    seen TINYINT NOT NULL DEFAULT 0, mailed TINYINT NOT NULL DEFAULT 0,
    PRIMARY KEY (user,exercise,target,due), FOREIGN KEY (exercise) REFERENCES exercises(id), INDEX notifications_due (due,mailed)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
