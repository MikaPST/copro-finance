CREATE TABLE action_shares (
 exercise TEXT PRIMARY KEY REFERENCES exercises(id) ON DELETE CASCADE,
 link_id TEXT NOT NULL UNIQUE,
 token_hash TEXT NOT NULL UNIQUE,
 expires INTEGER NOT NULL,
 snapshot TEXT NOT NULL
);
