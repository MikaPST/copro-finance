CREATE TABLE mcp_destinations (
    id TEXT PRIMARY KEY,
    label TEXT NOT NULL,
    url TEXT NOT NULL UNIQUE,
    secret TEXT,
    rev INTEGER NOT NULL
);
