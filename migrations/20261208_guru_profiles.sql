CREATE TABLE IF NOT EXISTS teacher_profiles (
    teacher_id INT UNSIGNED PRIMARY KEY,
    identity_number VARCHAR(30) NOT NULL DEFAULT '',
    gender ENUM('L', 'P') NOT NULL DEFAULT 'L',
    birth_place VARCHAR(100) NOT NULL DEFAULT '',
    birth_date DATE NULL,
    education VARCHAR(60) NOT NULL DEFAULT '',
    photo_path VARCHAR(255) NULL,
    CONSTRAINT fk_teacher_profiles_user
        FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
