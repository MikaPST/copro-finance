CREATE TABLE syndic_documents (
 id TEXT PRIMARY KEY NOT NULL,
 exchange TEXT NOT NULL REFERENCES syndic_exchanges(id) ON DELETE CASCADE,
 file TEXT NOT NULL REFERENCES files(id) ON DELETE CASCADE,
 title TEXT NOT NULL,
 page INTEGER NOT NULL CHECK(page BETWEEN 1 AND 100000),
 UNIQUE(exchange,file,page)
);
CREATE TABLE syndic_uploads (
 file TEXT PRIMARY KEY NOT NULL REFERENCES files(id) ON DELETE CASCADE,
 exercise TEXT NOT NULL,
 topic TEXT NOT NULL,
 exchange TEXT NOT NULL,
 rev INTEGER NOT NULL,
 title TEXT NOT NULL,
 FOREIGN KEY(exercise,topic,rev) REFERENCES syndic_answers(exercise,topic,rev) ON DELETE CASCADE
);
CREATE INDEX syndic_uploads_answer ON syndic_uploads(exercise,topic,rev);
