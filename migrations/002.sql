CREATE TABLE preferences (
 user INTEGER PRIMARY KEY, notifications INTEGER NOT NULL DEFAULT 1, mail INTEGER NOT NULL DEFAULT 0
);
CREATE TABLE notifications (
 user INTEGER NOT NULL, exercise TEXT REFERENCES exercises(id), target TEXT NOT NULL, due TEXT NOT NULL,
 seen INTEGER NOT NULL DEFAULT 0, mailed INTEGER NOT NULL DEFAULT 0,
 PRIMARY KEY(user,exercise,target,due)
);
CREATE INDEX notifications_due ON notifications(due,mailed);
