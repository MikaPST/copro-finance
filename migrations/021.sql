CREATE TABLE IF NOT EXISTS portal_contacts (
    id TEXT PRIMARY KEY NOT NULL,
    account_id INTEGER UNIQUE,
    kind TEXT NOT NULL CHECK (kind IN ('owner','council','admin','inactive','syndic','professional')),
    details TEXT NOT NULL,
    share_council INTEGER NOT NULL DEFAULT 0,
    share_owners INTEGER NOT NULL DEFAULT 0,
    share_syndic INTEGER NOT NULL DEFAULT 0,
    binding TEXT,
    rev INTEGER NOT NULL DEFAULT 1,
    CHECK ((account_id IS NULL) = (kind IN ('syndic','professional'))),
    CHECK (share_owners = 0 OR kind IN ('council','admin')),
    CHECK (account_id IS NOT NULL OR (share_council = 0 AND share_owners = 0 AND share_syndic = 0 AND binding IS NULL))
);
