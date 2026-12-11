CREATE TABLE IF NOT EXISTS extracurricular_coordinators (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    activity_id INT UNSIGNED NOT NULL,
    teacher_id INT UNSIGNED NOT NULL,
    academic_period VARCHAR(40) NOT NULL,
    UNIQUE KEY uq_extracurricular_coordinator_period (activity_id, academic_period),
    CONSTRAINT fk_extracurricular_coordinators_activity
        FOREIGN KEY (activity_id) REFERENCES extracurriculars(id) ON DELETE CASCADE,
    CONSTRAINT fk_extracurricular_coordinators_teacher
        FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS report_level_kkm (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    grade_level TINYINT UNSIGNED NOT NULL,
    academic_period VARCHAR(40) NOT NULL,
    kkm DECIMAL(5,2) NOT NULL,
    UNIQUE KEY uq_report_level_kkm_period (grade_level, academic_period)
) ENGINE=InnoDB;
