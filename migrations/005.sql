CREATE TABLE syndic_exchanges (
 id TEXT PRIMARY KEY NOT NULL,
 exercise TEXT NOT NULL REFERENCES exercises(id) ON DELETE CASCADE,
 topic TEXT NOT NULL,
 title TEXT NOT NULL,
 question TEXT NOT NULL,
 status TEXT NOT NULL CHECK(status IN ('open','answered','closed','withdrawn')),
 answer TEXT,
 rev INTEGER NOT NULL CHECK(rev>0),
 changed TEXT NOT NULL,
 UNIQUE(exercise,topic)
);
CREATE TABLE syndic_answers (
 exercise TEXT NOT NULL,
 topic TEXT NOT NULL,
 rev INTEGER NOT NULL CHECK(rev>0),
 question TEXT NOT NULL,
 answer TEXT NOT NULL,
 changed TEXT NOT NULL,
 PRIMARY KEY(exercise,topic,rev),
 FOREIGN KEY(exercise,topic) REFERENCES syndic_exchanges(exercise,topic) ON DELETE CASCADE
);
