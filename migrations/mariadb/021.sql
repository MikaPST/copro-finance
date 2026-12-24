CREATE TABLE IF NOT EXISTS portal_contacts (
    id CHAR(32) PRIMARY KEY NOT NULL,
    account_id BIGINT UNIQUE,
    kind VARCHAR(16) NOT NULL CHECK (kind IN ('owner','council','admin','inactive','syndic','professional')),
    details TEXT NOT NULL,
    share_council TINYINT NOT NULL DEFAULT 0,
    share_owners TINYINT NOT NULL DEFAULT 0,
    share_syndic TINYINT NOT NULL DEFAULT 0,
    binding CHAR(32),
    rev INT NOT NULL DEFAULT 1,
    CHECK ((account_id IS NULL) = (kind IN ('syndic','professional'))),
    CHECK (share_owners = 0 OR kind IN ('council','admin')),
    CHECK (account_id IS NOT NULL OR (share_council = 0 AND share_owners = 0 AND share_syndic = 0 AND binding IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
