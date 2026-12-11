CREATE TABLE IF NOT EXISTS class_coordinators (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    class_id INT UNSIGNED NOT NULL,
    teacher_id INT UNSIGNED NOT NULL,
    academic_period VARCHAR(40) NOT NULL,
    UNIQUE KEY uq_class_coordinator_period (class_id, academic_period),
    CONSTRAINT fk_class_coordinators_class
        FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
    CONSTRAINT fk_class_coordinators_teacher
        FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
