ALTER TABLE students
    ADD COLUMN IF NOT EXISTS status ENUM('active', 'alumni') NOT NULL DEFAULT 'active';
ALTER TABLE students
    ADD COLUMN IF NOT EXISTS graduation_year VARCHAR(9) NULL;
ALTER TABLE report_cards
    ADD COLUMN IF NOT EXISTS class_id INT UNSIGNED NULL;
ALTER TABLE report_cards
    ADD INDEX IF NOT EXISTS idx_report_cards_class_period (class_id, academic_period);
UPDATE report_cards AS report
JOIN students AS student ON student.id = report.student_id
SET report.class_id = student.class_id
WHERE report.class_id IS NULL;

CREATE TABLE IF NOT EXISTS student_movements (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL,
    movement_type ENUM('promotion', 'transfer', 'graduation') NOT NULL,
    from_class_id INT UNSIGNED NULL,
    to_class_id INT UNSIGNED NULL,
    academic_period VARCHAR(40) NOT NULL,
    note VARCHAR(255) NOT NULL DEFAULT '',
    changed_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_student_movements_student_period (student_id, academic_period),
    CONSTRAINT fk_student_movements_student
        FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    CONSTRAINT fk_student_movements_from_class
        FOREIGN KEY (from_class_id) REFERENCES classes(id) ON DELETE SET NULL,
    CONSTRAINT fk_student_movements_to_class
        FOREIGN KEY (to_class_id) REFERENCES classes(id) ON DELETE SET NULL,
    CONSTRAINT fk_student_movements_operator
        FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS activity_assignments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    activity_id INT UNSIGNED NOT NULL,
    teacher_id INT UNSIGNED NOT NULL,
    class_id INT UNSIGNED NOT NULL,
    academic_period VARCHAR(40) NOT NULL,
    UNIQUE KEY uq_activity_assignment (activity_id, teacher_id, class_id, academic_period),
    CONSTRAINT fk_activity_assignments_activity
        FOREIGN KEY (activity_id) REFERENCES extracurriculars(id) ON DELETE CASCADE,
    CONSTRAINT fk_activity_assignments_teacher
        FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_activity_assignments_class
        FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS class_subject_kkm (
    class_id INT UNSIGNED NOT NULL,
    subject_id INT UNSIGNED NOT NULL,
    academic_period VARCHAR(40) NOT NULL,
    kkm DECIMAL(5,2) NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (class_id, subject_id, academic_period),
    CONSTRAINT fk_class_subject_kkm_class
        FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
    CONSTRAINT fk_class_subject_kkm_subject
        FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE
) ENGINE=InnoDB;
