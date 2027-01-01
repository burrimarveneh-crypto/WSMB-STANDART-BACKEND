-- Wechselt eine Firma mitten im Jahr die Steuer, behalten die Monate davor ihre alte Angabe. Leer heißt: Es gilt die des Geschäftsjahrs.
ALTER TABLE monate ADD COLUMN umsatzsteuer TEXT NOT NULL DEFAULT '';
ALTER TABLE monate ADD COLUMN versteuerung TEXT NOT NULL DEFAULT '';
