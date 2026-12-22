CREATE TABLE IF NOT EXISTS mcp_grant_options (
    admin BIGINT PRIMARY KEY,
    issuer BIGINT NOT NULL,
    delegated TINYINT NOT NULL,
    claimed TINYINT NOT NULL,
    policy LONGTEXT NOT NULL,
    FOREIGN KEY (admin) REFERENCES mcp_read_access(admin) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS mcp_draft_requests (
    id VARCHAR(32) PRIMARY KEY,
    admin BIGINT NOT NULL,
    exercise VARCHAR(9) NOT NULL,
    request_key VARCHAR(64) NOT NULL UNIQUE,
    fingerprint VARCHAR(64) NOT NULL,
    state VARCHAR(20) NOT NULL,
    kind VARCHAR(32) NOT NULL,
    payload LONGTEXT NOT NULL,
    created VARCHAR(32) NOT NULL,
    FOREIGN KEY (admin, exercise) REFERENCES mcp_read_scope(admin, exercise) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
