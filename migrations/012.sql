-- Un accès personnel par administrateur. Aucun secret en clair.
CREATE TABLE mcp_read_access (
    admin INTEGER PRIMARY KEY,
    grant_id TEXT NOT NULL UNIQUE,
    token_hash TEXT NOT NULL UNIQUE,
    expires INTEGER NOT NULL
);
CREATE TABLE mcp_read_scope (
    admin INTEGER NOT NULL REFERENCES mcp_read_access(admin) ON DELETE CASCADE,
    exercise TEXT NOT NULL REFERENCES exercises(id) ON DELETE CASCADE,
    PRIMARY KEY (admin, exercise)
);
