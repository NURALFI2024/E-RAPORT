UPDATE classes
SET class_type = 'Reguler'
WHERE class_type <> 'Reguler';

ALTER TABLE classes
ALTER COLUMN class_type SET DEFAULT 'Reguler';
