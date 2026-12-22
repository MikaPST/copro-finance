-- Aucun droit supplémentaire sur les accès existants.
CREATE TABLE mcp_grant_options (
    admin INTEGER PRIMARY KEY REFERENCES mcp_read_access(admin) ON DELETE CASCADE,
    issuer INTEGER NOT NULL,
    delegated INTEGER NOT NULL,
    claimed INTEGER NOT NULL,
    policy TEXT NOT NULL
);
CREATE TABLE mcp_draft_requests (
    id TEXT PRIMARY KEY,
    admin INTEGER NOT NULL,
    exercise TEXT NOT NULL,
    request_key TEXT NOT NULL UNIQUE,
    fingerprint TEXT NOT NULL,
    state TEXT NOT NULL,
    kind TEXT NOT NULL,
    payload TEXT NOT NULL,
    created TEXT NOT NULL,
    FOREIGN KEY (admin, exercise) REFERENCES mcp_read_scope(admin, exercise) ON DELETE CASCADE
);
