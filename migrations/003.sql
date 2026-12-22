ALTER TABLE exercises ADD COLUMN actual_status TEXT NOT NULL DEFAULT 'À vérifier';
CREATE TRIGGER expense_unapprove AFTER INSERT ON records WHEN NEW.kind='expense'
BEGIN UPDATE exercises SET actual_status='À vérifier' WHERE id=NEW.exercise; END;
CREATE TRIGGER expense_change AFTER UPDATE ON records WHEN NEW.kind='expense'
BEGIN UPDATE exercises SET actual_status='À vérifier' WHERE id=NEW.exercise; END;
