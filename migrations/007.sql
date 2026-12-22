CREATE TABLE smtp_settings (
 id INTEGER PRIMARY KEY CHECK(id=1),
 config TEXT NOT NULL CHECK(json_valid(config)),
 secret TEXT,
 rev INTEGER NOT NULL
);
