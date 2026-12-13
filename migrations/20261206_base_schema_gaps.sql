-- Melengkapi tabel/kolom yang dipakai aplikasi tetapi belum ada di database.sql maupun migrasi lain.
-- Aman dijalankan berulang (MariaDB). Jalankan setelah database.sql dan sebelum migrasi lainnya.
ALTER TABLE users ADD COLUMN IF NOT EXISTS employee_number VARCHAR(30) NULL;
ALTER TABLE students ADD COLUMN IF NOT EXISTS gender ENUM('L', 'P') NOT NULL DEFAULT 'L';
ALTER TABLE subjects ADD COLUMN IF NOT EXISTS curriculum_group VARCHAR(60) NOT NULL DEFAULT 'Intrakurikuler';
ALTER TABLE grades ADD COLUMN IF NOT EXISTS achievement_note TEXT NULL;

CREATE TABLE IF NOT EXISTS academic_periods (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    period_name VARCHAR(40) NOT NULL UNIQUE,
    school_year VARCHAR(9) NOT NULL,
    semester ENUM('Ganjil', 'Genap') NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB;

-- Periode awal hanya dibuat bila tabel masih kosong.
INSERT INTO academic_periods (period_name, school_year, semester, is_active)
SELECT '2026/2027 - Ganjil', '2026/2027', 'Ganjil', 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM academic_periods);
