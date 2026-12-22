CREATE TABLE IF NOT EXISTS review_drafts (
    exercise TEXT NOT NULL REFERENCES exercises(id) ON DELETE CASCADE,
    actor INTEGER NOT NULL,
    slot TEXT NOT NULL,
    revision TEXT NOT NULL,
    expires INTEGER NOT NULL,
    sealed TEXT NOT NULL,
    PRIMARY KEY (exercise,actor,slot)
);
CREATE INDEX IF NOT EXISTS review_drafts_expiry ON review_drafts(expires);
