CREATE TABLE IF NOT EXISTS subject_curricula (
    subject_id INT UNSIGNED NOT NULL,
    curriculum VARCHAR(60) NOT NULL,
    PRIMARY KEY (subject_id, curriculum),
    CONSTRAINT fk_subject_curricula_subject
        FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS class_subjects (
    class_id INT UNSIGNED NOT NULL,
    subject_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (class_id, subject_id),
    CONSTRAINT fk_class_subjects_class
        FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
    CONSTRAINT fk_class_subjects_subject
        FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE
) ENGINE=InnoDB;

UPDATE subjects
SET curriculum_group = 'Muatan Lokal'
WHERE subject_code = 'MULOK';

INSERT IGNORE INTO app_settings (setting_key, setting_value)
VALUES ('active_curriculum', 'Kurikulum Merdeka');

UPDATE app_settings
SET setting_value = 'Kurikulum Merdeka'
WHERE setting_key = 'active_curriculum'
  AND setting_value NOT IN ('Kurikulum Merdeka', 'Kurikulum 2013');

UPDATE classes AS existing_class
JOIN app_settings AS active ON active.setting_key = 'active_curriculum'
SET existing_class.curriculum = active.setting_value
WHERE existing_class.curriculum NOT IN ('Kurikulum Merdeka', 'Kurikulum 2013');

UPDATE app_settings AS legacy
JOIN app_settings AS active ON active.setting_key = 'active_curriculum'
SET legacy.setting_value = active.setting_value
WHERE legacy.setting_key = 'assessment_system';

INSERT IGNORE INTO subject_curricula (subject_id, curriculum)
SELECT id, 'Kurikulum Merdeka' FROM subjects;

INSERT IGNORE INTO subject_curricula (subject_id, curriculum)
SELECT id, 'Kurikulum 2013' FROM subjects;

INSERT IGNORE INTO class_subjects (class_id, subject_id)
SELECT class.id, subject.id
FROM classes AS class
CROSS JOIN subjects AS subject
WHERE EXISTS (
    SELECT 1 FROM subject_curricula AS mapping
    WHERE mapping.subject_id = subject.id AND mapping.curriculum = class.curriculum
) OR subject.curriculum_group IN ('Madrasah', 'Muatan Lokal');
