CREATE TABLE IF NOT EXISTS portal_modules (
 id INTEGER PRIMARY KEY CHECK(id=1),
 disabled TEXT NOT NULL CHECK(json_valid(disabled)),
 rev INTEGER NOT NULL,
 changed TEXT NOT NULL,
 author INTEGER NOT NULL
);
