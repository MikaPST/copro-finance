CREATE TABLE action_labels (
 exercise TEXT NOT NULL REFERENCES exercises(id) ON DELETE CASCADE,
 label_key TEXT NOT NULL,
 name TEXT NOT NULL,
 color TEXT NOT NULL,
 PRIMARY KEY(exercise,label_key)
);
