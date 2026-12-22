CREATE TABLE mcp_settings (
    id INTEGER PRIMARY KEY CHECK (id = 1),
    enabled INTEGER NOT NULL CHECK (enabled IN (0, 1)),
    destination TEXT,
    rev INTEGER NOT NULL
);

CREATE TABLE mcp_previews (
    author INTEGER PRIMARY KEY,
    token_hash TEXT NOT NULL,
    expires INTEGER NOT NULL,
    settings_rev INTEGER NOT NULL,
    exercises TEXT NOT NULL,
    proposals TEXT NOT NULL
);
