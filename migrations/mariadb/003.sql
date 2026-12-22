ALTER TABLE exercises ADD COLUMN IF NOT EXISTS actual_status VARCHAR(32) NOT NULL DEFAULT 'À vérifier';

CREATE TRIGGER IF NOT EXISTS expense_unapprove AFTER INSERT ON records FOR EACH ROW
    UPDATE exercises SET actual_status='À vérifier' WHERE NEW.kind='expense' AND id=NEW.exercise;

CREATE TRIGGER IF NOT EXISTS expense_change AFTER UPDATE ON records FOR EACH ROW
    UPDATE exercises SET actual_status='À vérifier' WHERE NEW.kind='expense' AND id=NEW.exercise;
