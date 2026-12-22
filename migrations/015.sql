CREATE TABLE oidc_accounts (
 id INTEGER PRIMARY KEY,
 issuer TEXT NOT NULL,
 subject TEXT NOT NULL,
 wp_id INTEGER NOT NULL,
 last_role TEXT NOT NULL,
 UNIQUE(issuer,subject)
);
CREATE TABLE oidc_sessions (
 digest TEXT PRIMARY KEY,
 account INTEGER NOT NULL REFERENCES oidc_accounts(id) ON DELETE CASCADE,
 expires INTEGER NOT NULL,
 role TEXT NOT NULL,
 secret TEXT NOT NULL
);
CREATE INDEX oidc_expiry ON oidc_sessions(expires);
