START TRANSACTION;

INSERT INTO app_settings (setting_key, setting_value)
VALUES
    ('active_curriculum', 'Kurikulum Merdeka'),
    ('assessment_system', 'Kurikulum Merdeka')
ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value);

UPDATE classes
SET curriculum = 'Kurikulum Merdeka'
WHERE curriculum <> 'Kurikulum Merdeka';

INSERT IGNORE INTO subject_curricula (subject_id, curriculum)
SELECT subject_id, 'Kurikulum Merdeka'
FROM subject_curricula
WHERE curriculum = 'Kurikulum 2013';

DELETE FROM subject_curricula
WHERE curriculum = 'Kurikulum 2013';

DELETE FROM class_subjects;

INSERT INTO class_subjects (class_id, subject_id)
SELECT class.id, subject.id
FROM classes AS class
CROSS JOIN subjects AS subject
WHERE EXISTS (
    SELECT 1
    FROM subject_curricula AS mapping
    WHERE mapping.subject_id = subject.id
      AND mapping.curriculum = class.curriculum
) OR subject.curriculum_group IN ('Madrasah', 'Muatan Lokal');

COMMIT;
