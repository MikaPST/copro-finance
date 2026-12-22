CREATE TABLE IF NOT EXISTS fields (
    exercise VARCHAR(9) NOT NULL, field VARCHAR(512) NOT NULL, value LONGTEXT, rev BIGINT,
    PRIMARY KEY (exercise,field)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS history (
    exercise VARCHAR(9), field VARCHAR(512), value LONGTEXT, author BIGINT, changed VARCHAR(32), rev BIGINT,
    INDEX history_lookup (exercise,field,rev)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS exercises (
    id VARCHAR(9) PRIMARY KEY, title TEXT NOT NULL, start VARCHAR(10), end VARCHAR(10), scope TEXT NOT NULL DEFAULT '',
    state VARCHAR(32) NOT NULL DEFAULT 'Brouillon' CHECK (state IN ('Brouillon','En validation','Publié','Archivé')),
    rev BIGINT NOT NULL DEFAULT 1, initial LONGTEXT NOT NULL CHECK (JSON_VALID(initial)), fingerprint VARCHAR(64)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS records (
    exercise VARCHAR(9) NOT NULL, kind VARCHAR(64) NOT NULL, id VARCHAR(128) NOT NULL,
    data LONGTEXT NOT NULL CHECK (JSON_VALID(data)), rev BIGINT NOT NULL, author BIGINT NOT NULL, changed VARCHAR(32) NOT NULL,
    deleted TINYINT DEFAULT 0 CHECK (deleted IN (0,1)), rowid BIGINT NOT NULL AUTO_INCREMENT UNIQUE,
    PRIMARY KEY (exercise,kind,id), FOREIGN KEY (exercise) REFERENCES exercises(id),
    INDEX records_kind (exercise,kind,deleted,changed)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS files (
    id VARCHAR(64) PRIMARY KEY, exercise VARCHAR(9), document VARCHAR(128) NOT NULL, sha256 VARCHAR(64) NOT NULL,
    size BIGINT NOT NULL, changed VARCHAR(32) NOT NULL, FOREIGN KEY (exercise) REFERENCES exercises(id),
    INDEX files_hash (sha256), INDEX files_document (exercise,document)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS publications (
    exercise VARCHAR(9) NOT NULL, rev BIGINT NOT NULL, body LONGTEXT NOT NULL CHECK (JSON_VALID(body)),
    author BIGINT NOT NULL, changed VARCHAR(32) NOT NULL, PRIMARY KEY (exercise,rev),
    FOREIGN KEY (exercise) REFERENCES exercises(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS events (
    id BIGINT PRIMARY KEY AUTO_INCREMENT, exercise VARCHAR(9) NOT NULL, target VARCHAR(540) NOT NULL,
    before_value LONGTEXT, after_value LONGTEXT, rev BIGINT, author BIGINT NOT NULL, changed VARCHAR(32) NOT NULL,
    batch VARCHAR(128), FOREIGN KEY (exercise) REFERENCES exercises(id), INDEX events_target (exercise,target,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS audit (
    id BIGINT PRIMARY KEY AUTO_INCREMENT, exercise VARCHAR(9) NOT NULL, action TEXT NOT NULL, target TEXT NOT NULL,
    rev BIGINT, author BIGINT NOT NULL, changed VARCHAR(32) NOT NULL, result TEXT NOT NULL,
    INDEX audit_date (changed), INDEX audit_exercise (exercise,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS imports (
    exercise VARCHAR(9) NOT NULL, digest VARCHAR(128) NOT NULL, batch VARCHAR(128) NOT NULL UNIQUE, active TINYINT NOT NULL,
    PRIMARY KEY (exercise,digest), FOREIGN KEY (exercise) REFERENCES exercises(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS accounts_users (
    id BIGINT PRIMARY KEY, name TEXT NOT NULL, email VARCHAR(254) NOT NULL UNIQUE, role VARCHAR(64) NOT NULL,
    enabled TINYINT NOT NULL DEFAULT 1, rev BIGINT NOT NULL DEFAULT 1,
    password_hash VARCHAR(255) NOT NULL, temporary_until BIGINT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS accounts_sessions (
    digest VARCHAR(64) PRIMARY KEY, account BIGINT NOT NULL, rev BIGINT NOT NULL, created BIGINT NOT NULL, last_seen BIGINT NOT NULL,
    FOREIGN KEY (account) REFERENCES accounts_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS accounts_attempts (
    bucket VARCHAR(64) PRIMARY KEY, attempts BIGINT NOT NULL, expires BIGINT NOT NULL, INDEX attempts_expiry (expires)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
