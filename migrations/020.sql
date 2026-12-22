CREATE TABLE IF NOT EXISTS exercise_reopen_access (
    exercise TEXT NOT NULL REFERENCES exercises(id) ON DELETE CASCADE,
    member INTEGER NOT NULL,
    PRIMARY KEY (exercise, member)
);
