ALTER TABLE events ADD COLUMN author_name TEXT;
ALTER TABLE events ADD COLUMN author_role TEXT;
ALTER TABLE audit ADD COLUMN author_name TEXT;
ALTER TABLE audit ADD COLUMN author_role TEXT;
ALTER TABLE history ADD COLUMN author_name TEXT;
ALTER TABLE history ADD COLUMN author_role TEXT;
