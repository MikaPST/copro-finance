CREATE TABLE IF NOT EXISTS document_redactions (
    `key` TEXT PRIMARY KEY NOT NULL CHECK(length(`key`)=64 AND `key` NOT GLOB '*[^a-f0-9]*'),
    code TEXT NOT NULL CHECK(code IN ('representative','identity')),
    enabled INTEGER NOT NULL CHECK(enabled IN (0,1)),
    rev INTEGER NOT NULL CHECK(rev>0),
    year TEXT NOT NULL,
    changed TEXT NOT NULL
);
