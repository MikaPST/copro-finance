CREATE TABLE IF NOT EXISTS fields (exercise TEXT, field TEXT, value TEXT, rev INTEGER, PRIMARY KEY(exercise,field));
CREATE TABLE IF NOT EXISTS history (exercise TEXT, field TEXT, value TEXT, author INTEGER, changed TEXT, rev INTEGER);
CREATE INDEX IF NOT EXISTS history_lookup ON history(exercise,field,rev);
CREATE TABLE exercises (
 id TEXT PRIMARY KEY, title TEXT NOT NULL, start TEXT, end TEXT, scope TEXT NOT NULL DEFAULT '',
 state TEXT NOT NULL DEFAULT 'Brouillon' CHECK(state IN ('Brouillon','En validation','Publié','Archivé')),
 rev INTEGER NOT NULL DEFAULT 1, initial TEXT NOT NULL CHECK(json_valid(initial)), fingerprint TEXT
);
CREATE TABLE records (
 exercise TEXT REFERENCES exercises(id), kind TEXT NOT NULL, id TEXT NOT NULL,
 data TEXT NOT NULL CHECK(json_valid(data)), rev INTEGER NOT NULL, author INTEGER NOT NULL, changed TEXT NOT NULL,
 deleted INTEGER DEFAULT 0 CHECK(deleted IN (0,1)), PRIMARY KEY(exercise,kind,id)
);
CREATE INDEX records_kind ON records(exercise,kind,deleted,changed);
CREATE TABLE files (
 id TEXT PRIMARY KEY, exercise TEXT REFERENCES exercises(id), document TEXT NOT NULL,
 sha256 TEXT NOT NULL, size INTEGER NOT NULL, changed TEXT NOT NULL
);
CREATE TABLE publications (
 exercise TEXT REFERENCES exercises(id), rev INTEGER NOT NULL, body TEXT NOT NULL CHECK(json_valid(body)),
 author INTEGER NOT NULL, changed TEXT NOT NULL, PRIMARY KEY(exercise,rev)
);
CREATE TABLE events (
 id INTEGER PRIMARY KEY, exercise TEXT NOT NULL REFERENCES exercises(id), target TEXT NOT NULL,
 before_value TEXT, after_value TEXT, rev INTEGER, author INTEGER NOT NULL, changed TEXT NOT NULL, batch TEXT
);
CREATE INDEX events_target ON events(exercise,target,id);
CREATE TABLE audit (
 id INTEGER PRIMARY KEY, exercise TEXT NOT NULL, action TEXT NOT NULL, target TEXT NOT NULL,
 rev INTEGER, author INTEGER NOT NULL, changed TEXT NOT NULL, result TEXT NOT NULL
);
CREATE INDEX audit_date ON audit(changed);
CREATE TABLE imports (
 exercise TEXT REFERENCES exercises(id), digest TEXT NOT NULL, batch TEXT UNIQUE NOT NULL, active INTEGER NOT NULL,
 PRIMARY KEY(exercise,digest)
);
