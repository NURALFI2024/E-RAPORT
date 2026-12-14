ALTER TABLE subjects ADD COLUMN IF NOT EXISTS parent_subject_code VARCHAR(15) NOT NULL DEFAULT '';
ALTER TABLE subjects ADD COLUMN IF NOT EXISTS parent_group VARCHAR(60) NOT NULL DEFAULT '';
ALTER TABLE subjects ADD COLUMN IF NOT EXISTS major VARCHAR(100) NOT NULL DEFAULT 'UMUM';
ALTER TABLE subjects ADD COLUMN IF NOT EXISTS weekly_hours TINYINT UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE subjects ADD COLUMN IF NOT EXISTS sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE classes ADD COLUMN IF NOT EXISTS major VARCHAR(100) NOT NULL DEFAULT 'UMUM';
ALTER TABLE classes ADD COLUMN IF NOT EXISTS class_type VARCHAR(30) NOT NULL DEFAULT 'Reguler';
ALTER TABLE classes ADD COLUMN IF NOT EXISTS curriculum VARCHAR(60) NOT NULL DEFAULT 'Kurikulum Merdeka';

UPDATE subjects SET sort_order = id WHERE sort_order = 0;
UPDATE subjects SET parent_group = 'Agama'
WHERE LOWER(subject_name) LIKE '%sejarah kebudayaan islam%'
   OR LOWER(subject_name) LIKE '%akidah%'
   OR LOWER(subject_name) LIKE '%aqidah%'
   OR LOWER(subject_name) LIKE '%qur%an%hadis%'
   OR LOWER(subject_name) LIKE '%qur%an%hadist%'
   OR LOWER(subject_name) LIKE '%qur%an%hadith%'
   OR LOWER(subject_name) LIKE '%fiqih%'
   OR LOWER(subject_name) LIKE '%fikih%';

CREATE TABLE IF NOT EXISTS app_settings (
    setting_key VARCHAR(60) PRIMARY KEY,
    setting_value VARCHAR(255) NOT NULL DEFAULT '',
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES
('assessment_system', 'Kurikulum Merdeka'),
('mobile_enabled', '0'),
('recaptcha_enabled', '0');
