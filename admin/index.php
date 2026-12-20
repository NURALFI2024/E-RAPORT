<?php
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/rapor.php';
require __DIR__ . '/../includes/backup.php';
require_once __DIR__ . '/../includes/curriculum.php';
require_once __DIR__ . '/../includes/subjects.php';
require_once __DIR__ . '/../includes/teacher_profiles.php';
require_once __DIR__ . '/../includes/student_profiles.php';
$user = require_role('operator');
$pdo = db();

/** "2026/2027 - Genap" => "2026/2027"; null jika format tahun ajaran tidak valid. */
function school_year_from_period(string $period): ?string
{
    if (!preg_match('/^(\d{4})\/(\d{4})(?!\d)/', $period, $match) || (int) $match[2] !== (int) $match[1] + 1) {
        return null;
    }

    return $match[1] . '/' . $match[2];
}

function publish_eligible_reports(PDO $pdo, string $period, int $operatorId, ?int $classId = null): array
{
    $classFilter = $classId === null ? '' : ' AND s.class_id = :class_id';
    $statement = $pdo->prepare(
        'SELECT s.id, s.class_id,
                (SELECT COUNT(*) FROM class_subjects cs WHERE cs.class_id = s.class_id) AS expected,
                (SELECT COUNT(DISTINCT cs.subject_id) FROM teaching_assignments a
                 JOIN class_subjects cs ON cs.class_id = a.class_id AND cs.subject_id = a.subject_id
                 JOIN grades g ON g.assignment_id = a.id AND g.student_id = s.id
                 WHERE a.class_id = s.class_id AND g.academic_period = :period AND g.status = \'validated\'
                   AND g.task_score IS NOT NULL AND g.midterm_score IS NOT NULL
                   AND g.final_exam_score IS NOT NULL AND TRIM(g.achievement_note) <> \'\') AS completed,
                (SELECT is_validated FROM report_details d
                 WHERE d.student_id = s.id AND d.academic_period = :detail_period
                   AND TRIM(d.character_note) <> \'\' AND TRIM(d.homeroom_note) <> \'\') AS details_validated
         FROM students s WHERE s.status = \'active\'' . $classFilter
    );
    $parameters = ['period' => $period, 'detail_period' => $period];
    if ($classId !== null) {
        $parameters['class_id'] = $classId;
    }
    $statement->execute($parameters);
    $eligible = [];
    $blocked = 0;
    $__whileItems_0 = (
$statement->fetchAll()
    );
    $__whileKeys_0 = array_keys($__whileItems_0);
    $__whileIndex_0 = 0;
    while ($__whileIndex_0 < count($__whileKeys_0)) {
        $__whileKey_0 = $__whileKeys_0[$__whileIndex_0];
        $row = $__whileItems_0[$__whileKey_0];
        ++$__whileIndex_0;
        if ((int) $row['expected'] > 0
            && (int) $row['expected'] === (int) $row['completed']
            && (int) $row['details_validated'] === 1) {
            $eligible[] = ['student_id' => (int) $row['id'], 'class_id' => (int) $row['class_id']];
        } else {
            $blocked++;
        }
    }
    if ($eligible === []) {
        return ['eligible' => 0, 'blocked' => $blocked, 'classes' => 0];
    }

    $insert = $pdo->prepare(
        'INSERT INTO report_cards (student_id, class_id, academic_period, generated_by)
         VALUES (:student_id, :class_id, :period, :operator_id)
         ON DUPLICATE KEY UPDATE class_id = VALUES(class_id), status = \'locked\',
            generated_by = VALUES(generated_by), generated_at = CURRENT_TIMESTAMP'
    );
    $pdo->beginTransaction();
    try {
        $__whileItems_1 = (
$eligible
        );
        $__whileKeys_1 = array_keys($__whileItems_1);
        $__whileIndex_1 = 0;
        while ($__whileIndex_1 < count($__whileKeys_1)) {
            $__whileKey_1 = $__whileKeys_1[$__whileIndex_1];
            $eligibleStudent = $__whileItems_1[$__whileKey_1];
            ++$__whileIndex_1;
            $insert->execute([
                'student_id' => $eligibleStudent['student_id'],
                'class_id' => $eligibleStudent['class_id'],
                'period' => $period,
                'operator_id' => $operatorId,
            ]);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    return [
        'eligible' => count($eligible),
        'blocked' => $blocked,
        'classes' => count(array_unique(array_column($eligible, 'class_id'))),
    ];
}

$activeCurriculum = app_setting('active_curriculum', 'Kurikulum Merdeka');
if (!in_array($activeCurriculum, curriculum_options(), true)) {
    $activeCurriculum = 'Kurikulum Merdeka';
}
$tab = (string) ($_GET['tab'] ?? 'dashboard');
$validTabs = [
    'dashboard', 'profile', 'students', 'student-promotion', 'student-transfer', 'student-history', 'student-alumni',
    'staff', 'teaching', 'classes', 'subjects', 'lembaga-settings', 'activities', 'reports',
    'report-extracurricular', 'report-send', 'report-kkm', 'report-settings', 'report-average', 'report-status',
    'report-print', 'accounts', 'backup',
];
if (!in_array($tab, $validTabs, true)) {
    $tab = 'dashboard';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $returnTab = (string) ($_POST['return_tab'] ?? $tab);
    if (!in_array($returnTab, $validTabs, true)) {
        $returnTab = 'dashboard';
    }

    $pendingTeacherPhoto = null;
    $pendingStudentPhoto = null;
    try {
        switch ($action) {
        case 'download_teacher_template':
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="template-data-guru.csv"');
            $output = fopen('php://output', 'wb');
            if ($output === false) {
                throw new RuntimeException('Template CSV tidak dapat dibuat.');
            }
            fputcsv($output, [
                'nama_pengguna', 'kata_sandi_awal', 'nomor_gtk', 'nik_nuptk', 'nama_lengkap',
                'jenis_kelamin', 'tempat_lahir', 'tanggal_lahir', 'pendidikan',
            ], ',', '"', '');
            fclose($output);
            exit;

        case 'upload_teachers':
            $csvFile = $_FILES['teacher_csv'] ?? [];
            $csvError = null;
            $csvSize = null;
            if (is_array($csvFile)) {
                $csvError = $csvFile['error'] ?? null;
                $csvSize = $csvFile['size'] ?? null;
            }
            $csvErrorIsValid = is_int($csvError) || is_string($csvError);
            $csvSizeIsValid = is_int($csvSize) || is_string($csvSize);
            if (!is_array($csvFile) || !$csvErrorIsValid || !$csvSizeIsValid
                || (int) $csvError !== UPLOAD_ERR_OK
                || !is_string($csvFile['tmp_name'] ?? null) || !is_uploaded_file($csvFile['tmp_name'])
                || (int) $csvSize < 1 || (int) $csvSize > 2 * 1024 * 1024) {
                flash('Pilih file CSV yang valid dengan ukuran maksimal 2 MB.', 'error');
                break;
            }
            $csv = fopen($csvFile['tmp_name'], 'rb');
            if ($csv === false) {
                flash('File CSV tidak dapat dibaca.', 'error');
                break;
            }
            $expectedHeader = [
                'nama_pengguna', 'kata_sandi_awal', 'nomor_gtk', 'nik_nuptk', 'nama_lengkap',
                'jenis_kelamin', 'tempat_lahir', 'tanggal_lahir', 'pendidikan',
            ];
            $header = fgetcsv($csv, null, ',', '"', '');
            if (!is_array($header)) {
                fclose($csv);
                flash('File CSV kosong atau tidak memiliki judul kolom.', 'error');
                break;
            }
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
            $header = array_map(static function ($value): string {
                return strtolower(trim((string) $value));
            }, $header);
            if ($header !== $expectedHeader) {
                fclose($csv);
                flash('Kolom CSV tidak sesuai. Unduh template Data Guru untuk format yang benar.', 'error');
                break;
            }

            $pdo->beginTransaction();
            $rowNumber = 1;
            $importedCount = 0;
            $importError = '';
            while (($values = fgetcsv($csv, null, ',', '"', '')) !== false) {
                $rowNumber++;
                if (count(array_filter($values, static function ($value): bool {
                    return trim((string) $value) !== '';
                })) === 0) {
                    continue;
                }
                if (count($values) !== count($expectedHeader)) {
                    $importError = 'Baris ' . $rowNumber . ' memiliki jumlah kolom yang tidak sesuai.';
                    break;
                }
                $row = array_combine($expectedHeader, array_map(static function ($value): string {
                    return (string) $value;
                }, $values));
                if (!is_array($row)) {
                    $importError = 'Baris ' . $rowNumber . ' tidak dapat dibaca.';
                    break;
                }
                $__whileItems_2 = (
$row
                );
                $__whileKeys_2 = array_keys($__whileItems_2);
                $__whileIndex_2 = 0;
                while ($__whileIndex_2 < count($__whileKeys_2)) {
                    $__whileKey_2 = $__whileKeys_2[$__whileIndex_2];
                    $key = $__whileKey_2;
                    $value = $__whileItems_2[$key];
                    ++$__whileIndex_2;
                    if ($key !== 'kata_sandi_awal') {
                        $row[$key] = trim($value);
                    }
                }
                $gender = strtoupper($row['jenis_kelamin']);
                $birthDate = $row['tanggal_lahir'];
                if ($row['nama_pengguna'] === '' || strlen($row['nama_pengguna']) > 40
                    || strlen($row['kata_sandi_awal']) < 8 || strlen($row['kata_sandi_awal']) > 72
                    || $row['nama_lengkap'] === '' || mb_strlen($row['nama_lengkap']) > 120
                    || strlen($row['nomor_gtk']) > 30 || strlen($row['nik_nuptk']) > 30
                    || !in_array($gender, ['L', 'P'], true)
                    || mb_strlen($row['tempat_lahir']) > 100 || mb_strlen($row['pendidikan']) > 60
                    || !teacher_birth_date_is_valid($birthDate)) {
                    $importError = 'Data pada baris ' . $rowNumber . ' tidak valid. Periksa nama, username, kata sandi, jenis kelamin, dan tanggal lahir.';
                    break;
                }
                if ($importedCount >= 500) {
                    $importError = 'Impor dibatasi maksimal 500 guru dalam satu file.';
                    break;
                }
                $statement = $pdo->prepare(
                    'INSERT INTO users (username, password_hash, role, full_name, employee_number)
                     VALUES (:username, :password_hash, \'guru\', :full_name, :employee_number)'
                );
                $statement->execute([
                    'username' => $row['nama_pengguna'],
                    'password_hash' => password_hash($row['kata_sandi_awal'], PASSWORD_DEFAULT),
                    'full_name' => $row['nama_lengkap'],
                    'employee_number' => $row['nomor_gtk'] !== '' ? $row['nomor_gtk'] : null,
                ]);
                $profileStatement = $pdo->prepare(
                    'INSERT INTO teacher_profiles
                        (teacher_id, identity_number, gender, birth_place, birth_date, education)
                     VALUES (:teacher_id, :identity_number, :gender, :birth_place, :birth_date, :education)'
                );
                $profileStatement->execute([
                    'teacher_id' => (int) $pdo->lastInsertId(),
                    'identity_number' => $row['nik_nuptk'],
                    'gender' => $gender,
                    'birth_place' => $row['tempat_lahir'],
                    'birth_date' => $birthDate !== '' ? $birthDate : null,
                    'education' => $row['pendidikan'],
                ]);
                $importedCount++;
            }
            fclose($csv);
            if ($importError !== '' || $importedCount === 0) {
                $pdo->rollBack();
                flash(
                    $importError !== '' ? $importError : 'File CSV tidak berisi data guru.',
                    'error'
                );
                break;
            }
            $pdo->commit();
            flash($importedCount . ' data guru berhasil diimpor.');
            break;

        case 'update_school_profile':
            $profile = [
                'school_name' => trim((string) ($_POST['school_name'] ?? '')),
                'nsm' => trim((string) ($_POST['nsm'] ?? '')),
                'npsn' => trim((string) ($_POST['npsn'] ?? '')),
                'address' => trim((string) ($_POST['address'] ?? '')),
                'district' => trim((string) ($_POST['district'] ?? '')),
                'regency' => trim((string) ($_POST['regency'] ?? '')),
                'province' => trim((string) ($_POST['province'] ?? '')),
                'headmaster_name' => trim((string) ($_POST['headmaster_name'] ?? '')),
                'headmaster_employee_number' => trim((string) ($_POST['headmaster_employee_number'] ?? '')),
            ];
            $limits = [
                'school_name' => 150,
                'nsm' => 30,
                'npsn' => 30,
                'address' => 255,
                'district' => 100,
                'regency' => 100,
                'province' => 100,
                'headmaster_name' => 120,
                'headmaster_employee_number' => 30,
            ];
            $invalidLength = false;
            $__whileItems_3 = (
$limits
            );
            $__whileKeys_3 = array_keys($__whileItems_3);
            $__whileIndex_3 = 0;
            while ($__whileIndex_3 < count($__whileKeys_3)) {
                $__whileKey_3 = $__whileKeys_3[$__whileIndex_3];
                $field = $__whileKey_3;
                $limit = $__whileItems_3[$field];
                ++$__whileIndex_3;
                if (mb_strlen($profile[$field]) > $limit) {
                    $invalidLength = true;
                    break;
                }
            }
            if ($profile['school_name'] === '' || $invalidLength) {
                flash('Nama madrasah wajib diisi. Periksa kembali panjang setiap data profil.', 'error');
                break;
            }
            $statement = $pdo->prepare(
                'INSERT INTO school_profile
                    (id, school_name, nsm, npsn, address, district, regency, province,
                     headmaster_name, headmaster_employee_number)
                 VALUES
                    (1, :school_name, :nsm, :npsn, :address, :district, :regency, :province,
                     :headmaster_name, :headmaster_employee_number)
                 ON DUPLICATE KEY UPDATE
                    school_name=VALUES(school_name), nsm=VALUES(nsm), npsn=VALUES(npsn),
                    address=VALUES(address), district=VALUES(district), regency=VALUES(regency),
                    province=VALUES(province), headmaster_name=VALUES(headmaster_name),
                    headmaster_employee_number=VALUES(headmaster_employee_number)'
            );
            $statement->execute($profile);
            flash('Profil madrasah berhasil diperbarui.');
            break;

        case 'change_operator_password':
            $currentPassword = (string) ($_POST['current_password'] ?? '');
            $newPassword = (string) ($_POST['new_password'] ?? '');
            $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
            if (strlen($newPassword) < 8 || strlen($newPassword) > 72) {
                flash('Kata sandi baru harus terdiri dari 8–72 karakter.', 'error');
                break;
            }
            if (!hash_equals($newPassword, $confirmPassword)) {
                flash('Konfirmasi kata sandi tidak sama.', 'error');
                break;
            }
            $statement = $pdo->prepare(
                'SELECT password_hash FROM users WHERE id = :id AND role = \'operator\' AND is_active = 1'
            );
            $statement->execute(['id' => $user['id']]);
            $currentHash = $statement->fetchColumn();
            if (!is_string($currentHash) || !password_verify($currentPassword, $currentHash)) {
                flash('Kata sandi saat ini tidak sesuai.', 'error');
                break;
            }
            $statement = $pdo->prepare(
                'UPDATE users SET password_hash = :password_hash WHERE id = :id AND role = \'operator\''
            );
            $statement->execute([
                'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
                'id' => $user['id'],
            ]);
            flash('Kata sandi operator berhasil diganti.');
            break;

        case 'create_student':
            $name = trim((string) ($_POST['full_name'] ?? ''));
            $nis = trim((string) ($_POST['nis'] ?? ''));
            $nisn = trim((string) ($_POST['nisn'] ?? ''));
            $username = trim((string) ($_POST['username'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $classId = (int) ($_POST['class_id'] ?? 0);
            $gender = (string) ($_POST['gender'] ?? 'L');
            $birthPlace = trim((string) ($_POST['birth_place'] ?? ''));
            $birthDate = trim((string) ($_POST['birth_date'] ?? ''));
            if ($name === '' || mb_strlen($name) > 120 || $nis === '' || strlen($nis) > 30
                || strlen($nisn) > 30 || $username === '' || strlen($username) > 40
                || strlen($password) < 8 || strlen($password) > 72
                || !in_array($gender, ['L', 'P'], true) || mb_strlen($birthPlace) > 100
                || !teacher_birth_date_is_valid($birthDate)) {
                flash('Periksa nama, NIS/NISN, akun, jenis kelamin, tanggal lahir, dan kata sandi (8–72 karakter).', 'error');
                break;
            }
            $statement = $pdo->prepare('SELECT id FROM classes WHERE id = :id');
            $statement->execute(['id' => $classId]);
            if (!$statement->fetchColumn()) {
                flash('Pilih rombongan belajar yang tersedia.', 'error');
                break;
            }
            try {
                $pendingStudentPhoto = save_student_photo($_FILES['student_photo'] ?? []);
            } catch (RuntimeException $exception) {
                flash($exception->getMessage(), 'error');
                break;
            }
            $pdo->beginTransaction();
            $statement = $pdo->prepare(
                'INSERT INTO users (username, password_hash, role, full_name)
                 VALUES (:username, :password_hash, \'siswa\', :full_name)'
            );
            $statement->execute([
                'username' => $username,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'full_name' => $name,
            ]);
            $userId = (int) $pdo->lastInsertId();
            $statement = $pdo->prepare(
                'INSERT INTO students
                    (nis, nisn, full_name, gender, birth_place, birth_date, photo_path, class_id, user_id)
                 VALUES (:nis, :nisn, :full_name, :gender, :birth_place, :birth_date, :photo_path, :class_id, :user_id)'
            );
            $statement->execute([
                'nis' => $nis,
                'nisn' => $nisn !== '' ? $nisn : null,
                'full_name' => $name,
                'gender' => $gender,
                'birth_place' => $birthPlace,
                'birth_date' => $birthDate !== '' ? $birthDate : null,
                'photo_path' => $pendingStudentPhoto,
                'class_id' => $classId,
                'user_id' => $userId,
            ]);
            $pdo->commit();
            $pendingStudentPhoto = null;
            flash('Data siswa dan akun login berhasil ditambahkan.');
            break;

        case 'update_student':
            $studentId = (int) ($_POST['student_id'] ?? 0);
            $name = trim((string) ($_POST['full_name'] ?? ''));
            $nis = trim((string) ($_POST['nis'] ?? ''));
            $nisn = trim((string) ($_POST['nisn'] ?? ''));
            $username = trim((string) ($_POST['username'] ?? ''));
            $gender = (string) ($_POST['gender'] ?? '');
            $birthPlace = trim((string) ($_POST['birth_place'] ?? ''));
            $birthDate = trim((string) ($_POST['birth_date'] ?? ''));
            $newPassword = (string) ($_POST['new_password'] ?? '');
            if ($name === '' || mb_strlen($name) > 120 || $nis === '' || strlen($nis) > 30
                || strlen($nisn) > 30 || strlen($username) > 40 || !in_array($gender, ['L', 'P'], true)
                || mb_strlen($birthPlace) > 100 || !teacher_birth_date_is_valid($birthDate)
                || ($newPassword !== '' && (strlen($newPassword) < 8 || strlen($newPassword) > 72))) {
                flash('Periksa nama, NIS/NISN, nama pengguna, jenis kelamin, tanggal lahir, dan kata sandi baru (8–72 karakter).', 'error');
                break;
            }
            $statement = $pdo->prepare(
                'SELECT id, user_id, photo_path FROM students WHERE id = :id AND status = \'active\''
            );
            $statement->execute(['id' => $studentId]);
            $student = $statement->fetch();
            if (!$student) {
                flash('Data siswa tidak ditemukan.', 'error');
                break;
            }
            if ($student['user_id'] && $username === '') {
                flash('Nama pengguna wajib diisi untuk akun siswa.', 'error');
                break;
            }
            try {
                $pendingStudentPhoto = save_student_photo($_FILES['student_photo'] ?? []);
            } catch (RuntimeException $exception) {
                flash($exception->getMessage(), 'error');
                break;
            }
            $pdo->beginTransaction();
            $statement = $pdo->prepare(
                'UPDATE students SET nis = :nis, nisn = :nisn, full_name = :name, gender = :gender,
                    birth_place = :birth_place, birth_date = :birth_date,
                    photo_path = COALESCE(:photo_path, photo_path) WHERE id = :id'
            );
            $statement->execute([
                'nis' => $nis,
                'nisn' => $nisn !== '' ? $nisn : null,
                'name' => $name,
                'gender' => $gender,
                'birth_place' => $birthPlace,
                'birth_date' => $birthDate !== '' ? $birthDate : null,
                'photo_path' => $pendingStudentPhoto,
                'id' => $studentId,
            ]);
            if ($student['user_id']) {
                $statement = $pdo->prepare(
                    'UPDATE users SET username = :username, full_name = :name
                     WHERE id = :id AND role = \'siswa\''
                );
                $statement->execute([
                    'username' => $username,
                    'name' => $name,
                    'id' => $student['user_id'],
                ]);
                if ($newPassword !== '') {
                    $statement = $pdo->prepare(
                        'UPDATE users SET password_hash = :password_hash WHERE id = :id AND role = \'siswa\''
                    );
                    $statement->execute([
                        'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
                        'id' => $student['user_id'],
                    ]);
                }
            } elseif ($newPassword !== '') {
                flash('Siswa ini tidak memiliki akun untuk diatur ulang kata sandinya.', 'error');
                $pdo->rollBack();
                if ($pendingStudentPhoto !== null) {
                    delete_student_photo($pendingStudentPhoto);
                    $pendingStudentPhoto = null;
                }
                break;
            }
            $pdo->commit();
            $previousStudentPhoto = is_string($student['photo_path']) ? $student['photo_path'] : null;
            if ($pendingStudentPhoto !== null && $previousStudentPhoto !== $pendingStudentPhoto) {
                delete_student_photo($previousStudentPhoto);
            }
            $pendingStudentPhoto = null;
            flash('Data siswa berhasil diperbarui.');
            break;

        case 'delete_student':
            $studentId = (int) ($_POST['student_id'] ?? 0);
            $statement = $pdo->prepare('SELECT id, user_id, status, photo_path FROM students WHERE id = :id');
            $statement->execute(['id' => $studentId]);
            $studentRow = $statement->fetch();
            if (!$studentRow) {
                flash('Data siswa tidak ditemukan.', 'error');
                break;
            }
            if ($studentRow['status'] !== 'active') {
                flash('Data alumni tidak dapat dihapus dari menu Data Siswa.', 'error');
                break;
            }
            $statement = $pdo->prepare(
                'SELECT
                    (SELECT COUNT(*) FROM grades WHERE student_id = :grade_student) +
                    (SELECT COUNT(*) FROM report_details WHERE student_id = :detail_student) +
                    (SELECT COUNT(*) FROM report_cards WHERE student_id = :report_student) +
                    (SELECT COUNT(*) FROM student_movements WHERE student_id = :movement_student) +
                    (SELECT COUNT(*) FROM p5_assessments WHERE student_id = :p5_student)'
            );
            $statement->execute([
                'grade_student' => $studentId,
                'detail_student' => $studentId,
                'report_student' => $studentId,
                'movement_student' => $studentId,
                'p5_student' => $studentId,
            ]);
            if ((int) $statement->fetchColumn() > 0) {
                flash('Siswa memiliki riwayat akademik atau perpindahan dan tidak dapat dihapus. Gunakan menu Data Alumni untuk mengarsipkan.', 'error');
                break;
            }
            $pdo->beginTransaction();
            $statement = $pdo->prepare('DELETE FROM students WHERE id = :id');
            $statement->execute(['id' => $studentId]);
            if ($studentRow['user_id']) {
                $statement = $pdo->prepare('DELETE FROM users WHERE id = :id AND role = \'siswa\'');
                $statement->execute(['id' => $studentRow['user_id']]);
            }
            $pdo->commit();
            delete_student_photo(is_string($studentRow['photo_path']) ? $studentRow['photo_path'] : null);
            flash('Data siswa berhasil dihapus.');
            break;

        case 'move_students':
            $studentIds = $_POST['student_ids'] ?? [];
            $destinationId = (int) ($_POST['destination_class_id'] ?? 0);
            $sourceClassId = (int) ($_POST['source_class_id'] ?? 0);
            $movementType = (string) ($_POST['movement_type'] ?? '');
            $period = trim((string) ($_POST['academic_period'] ?? ''));
            $note = trim((string) ($_POST['note'] ?? ''));
            if ($sourceClassId < 1 || !is_array($studentIds) || $studentIds === []
                || !in_array($movementType, ['promotion', 'transfer'], true)
                || !in_array($period, $periods ?? academic_periods(), true)
                || mb_strlen($note) > 255) {
                flash('Pilih siswa, kelas tujuan, periode, dan catatan yang valid.', 'error');
                break;
            }
            $statement = $pdo->prepare('SELECT id, grade_level FROM classes WHERE id = :id');
            $statement->execute(['id' => $destinationId]);
            $destination = $statement->fetch();
            if (!$destination) {
                flash('Kelas tujuan tidak ditemukan.', 'error');
                break;
            }
            $ids = [];
            $validStudentIds = true;
            $__whileItems_4 = (
$studentIds
            );
            $__whileKeys_4 = array_keys($__whileItems_4);
            $__whileIndex_4 = 0;
            while ($__whileIndex_4 < count($__whileKeys_4)) {
                $__whileKey_4 = $__whileKeys_4[$__whileIndex_4];
                $rawId = $__whileItems_4[$__whileKey_4];
                ++$__whileIndex_4;
                $studentId = is_scalar($rawId) ? filter_var((string) $rawId, FILTER_VALIDATE_INT) : false;
                if ($studentId === false || $studentId < 1) {
                    $validStudentIds = false;
                    break;
                }
                $ids[] = $studentId;
            }
            $ids = array_values(array_unique($ids));
            if (!$validStudentIds || $ids === []) {
                flash('Pilih minimal satu siswa yang masih aktif.', 'error');
                break;
            }
            $studentQuery = $pdo->prepare(
                'SELECT s.id, s.class_id, c.grade_level
                 FROM students s JOIN classes c ON c.id = s.class_id
                 WHERE s.id = :student_id AND s.class_id = :source_class_id
                   AND s.status = \'active\''
            );
            $rows = [];
            $__whileItems_5 = (
$ids
            );
            $__whileKeys_5 = array_keys($__whileItems_5);
            $__whileIndex_5 = 0;
            while ($__whileIndex_5 < count($__whileKeys_5)) {
                $__whileKey_5 = $__whileKeys_5[$__whileIndex_5];
                $id = $__whileItems_5[$__whileKey_5];
                ++$__whileIndex_5;
                $studentQuery->execute(['student_id' => $id, 'source_class_id' => $sourceClassId]);
                $studentRow = $studentQuery->fetch();
                if (!$studentRow || (int) $studentRow['class_id'] === $destinationId) {
                    flash('Pindah kelas dibatalkan: ada siswa tidak aktif, tidak ditemukan, atau kelas tujuannya sama.', 'error');
                    break 2;
                }
                if ($movementType === 'promotion'
                    && (int) $destination['grade_level'] !== (int) $studentRow['grade_level'] + 1) {
                    flash('Naik kelas hanya dapat dilakukan ke tingkat berikutnya.', 'error');
                    break 2;
                }
                $rows[] = $studentRow;
            }
            if (count($rows) !== count($ids)) {
                break;
            }
            $pdo->beginTransaction();
            $moveStatement = $pdo->prepare('UPDATE students SET class_id = :class_id WHERE id = :student_id');
            $historyStatement = $pdo->prepare(
                'INSERT INTO student_movements
                    (student_id, movement_type, from_class_id, to_class_id, academic_period, note, changed_by)
                 VALUES (:student_id, :movement_type, :from_class_id, :to_class_id, :period, :note, :operator_id)'
            );
            $__whileItems_6 = (
$rows
            );
            $__whileKeys_6 = array_keys($__whileItems_6);
            $__whileIndex_6 = 0;
            while ($__whileIndex_6 < count($__whileKeys_6)) {
                $__whileKey_6 = $__whileKeys_6[$__whileIndex_6];
                $studentRow = $__whileItems_6[$__whileKey_6];
                ++$__whileIndex_6;
                $moveStatement->execute(['class_id' => $destinationId, 'student_id' => $studentRow['id']]);
                $historyStatement->execute([
                    'student_id' => $studentRow['id'],
                    'movement_type' => $movementType,
                    'from_class_id' => $studentRow['class_id'],
                    'to_class_id' => $destinationId,
                    'period' => $period,
                    'note' => $note,
                    'operator_id' => $user['id'],
                ]);
            }
            $pdo->commit();
            flash(count($rows) . ' siswa berhasil dipindahkan dan riwayatnya tersimpan.');
            break;

        case 'graduate_students':
            $studentIds = $_POST['student_ids'] ?? [];
            $period = trim((string) ($_POST['academic_period'] ?? ''));
            $note = trim((string) ($_POST['note'] ?? ''));
            $sourceClassId = (int) ($_POST['source_class_id'] ?? 0);
            if (!is_array($studentIds) || $studentIds === []
                || !in_array($period, $periods ?? academic_periods(), true)
                || mb_strlen($note) > 200) {
                flash('Pilih siswa kelas IX, periode, dan catatan (maksimal 200 karakter).', 'error');
                break;
            }
            // Tahun kelulusan selalu mengikuti tahun ajaran periode yang dipilih.
            $graduationYear = school_year_from_period($period);
            if ($graduationYear === null) {
                flash('Format tahun ajaran pada periode tidak valid (contoh: 2026/2027 - Genap).', 'error');
                break;
            }
            $ids = [];
            $validStudentIds = true;
            $__whileItems_7 = (
$studentIds
            );
            $__whileKeys_7 = array_keys($__whileItems_7);
            $__whileIndex_7 = 0;
            while ($__whileIndex_7 < count($__whileKeys_7)) {
                $__whileKey_7 = $__whileKeys_7[$__whileIndex_7];
                $rawId = $__whileItems_7[$__whileKey_7];
                ++$__whileIndex_7;
                $studentId = is_scalar($rawId) ? filter_var((string) $rawId, FILTER_VALIDATE_INT) : false;
                if ($studentId === false || $studentId < 1) {
                    $validStudentIds = false;
                    break;
                }
                $ids[] = $studentId;
            }
            $ids = array_values(array_unique($ids));
            if (!$validStudentIds || $ids === []) {
                flash('Pilih minimal satu siswa kelas IX yang masih aktif.', 'error');
                break;
            }
            $graduateQuery = $pdo->prepare(
                'SELECT s.id, s.class_id FROM students s JOIN classes c ON c.id = s.class_id
                 WHERE s.id = :student_id AND s.status = \'active\' AND c.grade_level = 9
                 FOR UPDATE'
            );
            $pdo->beginTransaction();
            $graduateRows = [];
            $__whileItems_8 = (
$ids
            );
            $__whileKeys_8 = array_keys($__whileItems_8);
            $__whileIndex_8 = 0;
            while ($__whileIndex_8 < count($__whileKeys_8)) {
                $__whileKey_8 = $__whileKeys_8[$__whileIndex_8];
                $id = $__whileItems_8[$__whileKey_8];
                ++$__whileIndex_8;
                $graduateQuery->execute(['student_id' => $id]);
                $studentRow = $graduateQuery->fetch();
                if (!$studentRow || ($sourceClassId > 0 && (int) $studentRow['class_id'] !== $sourceClassId)) {
                    $pdo->rollBack();
                    flash('Kelulusan dibatalkan: semua siswa yang dipilih harus aktif dan berada di kelas IX.', 'error');
                    break 2;
                }
                $graduateRows[] = $studentRow;
            }
            $graduateStatement = $pdo->prepare(
                'UPDATE students SET status = \'alumni\', graduation_year = :graduation_year WHERE id = :student_id'
            );
            $disableAccount = $pdo->prepare(
                'UPDATE users u JOIN students s ON s.user_id = u.id SET u.is_active = 0 WHERE s.id = :student_id'
            );
            $historyStatement = $pdo->prepare(
                'INSERT INTO student_movements
                    (student_id, movement_type, from_class_id, to_class_id, academic_period, note, changed_by)
                 VALUES (:student_id, \'graduation\', :from_class_id, NULL, :period, :note, :operator_id)'
            );
            $__whileItems_9 = (
$graduateRows
            );
            $__whileKeys_9 = array_keys($__whileItems_9);
            $__whileIndex_9 = 0;
            while ($__whileIndex_9 < count($__whileKeys_9)) {
                $__whileKey_9 = $__whileKeys_9[$__whileIndex_9];
                $studentRow = $__whileItems_9[$__whileKey_9];
                ++$__whileIndex_9;
                $graduateStatement->execute([
                    'graduation_year' => $graduationYear,
                    'student_id' => $studentRow['id'],
                ]);
                $disableAccount->execute(['student_id' => $studentRow['id']]);
                $historyStatement->execute([
                    'student_id' => $studentRow['id'],
                    'from_class_id' => $studentRow['class_id'],
                    'period' => $period,
                    'note' => 'Lulus tahun ' . $graduationYear . ($note !== '' ? ' - ' . $note : ''),
                    'operator_id' => $user['id'],
                ]);
            }
            $pdo->commit();
            flash(count($graduateRows) . ' siswa dinyatakan LULUS dan masuk ke data alumni tahun ajaran ' . $graduationYear . '.');
            break;

        case 'create_teacher':
            $name = trim((string) ($_POST['full_name'] ?? ''));
            $username = trim((string) ($_POST['username'] ?? ''));
            $employeeNumber = trim((string) ($_POST['employee_number'] ?? ''));
            $identityNumber = trim((string) ($_POST['identity_number'] ?? ''));
            $gender = (string) ($_POST['gender'] ?? '');
            $birthPlace = trim((string) ($_POST['birth_place'] ?? ''));
            $birthDate = trim((string) ($_POST['birth_date'] ?? ''));
            $education = trim((string) ($_POST['education'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            if ($name === '' || mb_strlen($name) > 120 || $username === '' || strlen($username) > 40
                || strlen($password) < 8 || strlen($password) > 72 || strlen($employeeNumber) > 30
                || strlen($identityNumber) > 30 || !in_array($gender, ['L', 'P'], true)
                || mb_strlen($birthPlace) > 100 || mb_strlen($education) > 60
                || !teacher_birth_date_is_valid($birthDate)) {
                flash('Periksa data guru. Kata sandi harus 8–72 karakter dan tanggal lahir harus valid.', 'error');
                break;
            }
            try {
                $pendingTeacherPhoto = save_teacher_photo($_FILES['teacher_photo'] ?? []);
            } catch (RuntimeException $exception) {
                flash($exception->getMessage(), 'error');
                break;
            }
            $pdo->beginTransaction();
            $statement = $pdo->prepare(
                'INSERT INTO users (username, password_hash, role, full_name, employee_number)
                 VALUES (:username, :password_hash, \'guru\', :full_name, :employee_number)'
            );
            $statement->execute([
                'username' => $username,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'full_name' => $name,
                'employee_number' => $employeeNumber !== '' ? $employeeNumber : null,
            ]);
            $profileStatement = $pdo->prepare(
                'INSERT INTO teacher_profiles
                    (teacher_id, identity_number, gender, birth_place, birth_date, education, photo_path)
                 VALUES (:teacher_id, :identity_number, :gender, :birth_place, :birth_date, :education, :photo_path)'
            );
            $profileStatement->execute([
                'teacher_id' => (int) $pdo->lastInsertId(),
                'identity_number' => $identityNumber,
                'gender' => $gender,
                'birth_place' => $birthPlace,
                'birth_date' => $birthDate !== '' ? $birthDate : null,
                'education' => $education,
                'photo_path' => $pendingTeacherPhoto,
            ]);
            $pdo->commit();
            $pendingTeacherPhoto = null;
            flash('Akun guru berhasil dibuat.');
            break;

        case 'update_teacher':
            $teacherId = (int) ($_POST['teacher_id'] ?? 0);
            $name = trim((string) ($_POST['full_name'] ?? ''));
            $employeeNumber = trim((string) ($_POST['employee_number'] ?? ''));
            $identityNumber = trim((string) ($_POST['identity_number'] ?? ''));
            $gender = (string) ($_POST['gender'] ?? '');
            $birthPlace = trim((string) ($_POST['birth_place'] ?? ''));
            $birthDate = trim((string) ($_POST['birth_date'] ?? ''));
            $education = trim((string) ($_POST['education'] ?? ''));
            if ($name === '' || mb_strlen($name) > 120 || strlen($employeeNumber) > 30
                || strlen($identityNumber) > 30 || !in_array($gender, ['L', 'P'], true)
                || mb_strlen($birthPlace) > 100 || mb_strlen($education) > 60
                || !teacher_birth_date_is_valid($birthDate)) {
                flash('Periksa data guru dan pastikan tanggal lahir valid.', 'error');
                break;
            }
            $statement = $pdo->prepare(
                'SELECT u.id, p.photo_path FROM users u
                 LEFT JOIN teacher_profiles p ON p.teacher_id = u.id
                 WHERE u.id = :id AND u.role IN (\'guru\', \'wali\')'
            );
            $statement->execute(['id' => $teacherId]);
            $teacher = $statement->fetch();
            if (!$teacher) {
                flash('Data guru tidak ditemukan.', 'error');
                break;
            }
            try {
                $pendingTeacherPhoto = save_teacher_photo($_FILES['teacher_photo'] ?? []);
            } catch (RuntimeException $exception) {
                flash($exception->getMessage(), 'error');
                break;
            }
            $pdo->beginTransaction();
            $statement = $pdo->prepare(
                'UPDATE users SET full_name = :full_name, employee_number = :employee_number
                 WHERE id = :id AND role IN (\'guru\', \'wali\')'
            );
            $statement->execute([
                'full_name' => $name,
                'employee_number' => $employeeNumber !== '' ? $employeeNumber : null,
                'id' => $teacherId,
            ]);
            $profileStatement = $pdo->prepare(
                'INSERT INTO teacher_profiles
                    (teacher_id, identity_number, gender, birth_place, birth_date, education, photo_path)
                 VALUES (:teacher_id, :identity_number, :gender, :birth_place, :birth_date, :education, :photo_path)
                 ON DUPLICATE KEY UPDATE
                    identity_number = VALUES(identity_number), gender = VALUES(gender),
                    birth_place = VALUES(birth_place), birth_date = VALUES(birth_date),
                    education = VALUES(education), photo_path = COALESCE(VALUES(photo_path), photo_path)'
            );
            $profileStatement->execute([
                'teacher_id' => $teacherId,
                'identity_number' => $identityNumber,
                'gender' => $gender,
                'birth_place' => $birthPlace,
                'birth_date' => $birthDate !== '' ? $birthDate : null,
                'education' => $education,
                'photo_path' => $pendingTeacherPhoto,
            ]);
            $pdo->commit();
            $previousTeacherPhoto = is_string($teacher['photo_path']) ? $teacher['photo_path'] : null;
            if ($pendingTeacherPhoto !== null && $previousTeacherPhoto !== $pendingTeacherPhoto) {
                delete_teacher_photo($previousTeacherPhoto);
            }
            $pendingTeacherPhoto = null;
            flash('Data guru berhasil diperbarui.');
            break;

        case 'toggle_teacher_status':
            $teacherId = (int) ($_POST['teacher_id'] ?? 0);
            $statement = $pdo->prepare(
                'SELECT id, is_active FROM users WHERE id = :id AND role IN (\'guru\', \'wali\')'
            );
            $statement->execute(['id' => $teacherId]);
            $teacher = $statement->fetch();
            if (!$teacher) {
                flash('Data guru tidak ditemukan.', 'error');
                break;
            }
            $newStatus = (int) $teacher['is_active'] === 1 ? 0 : 1;
            if ($newStatus === 0) {
                $statement = $pdo->prepare('SELECT COUNT(*) FROM classes WHERE homeroom_id = :teacher_id');
                $statement->execute(['teacher_id' => $teacherId]);
                if ((int) $statement->fetchColumn() > 0) {
                    flash('Guru masih menjadi wali kelas. Ubah wali kelas sebelum menonaktifkan akun.', 'error');
                    break;
                }
                $statement = $pdo->prepare(
                    'SELECT COUNT(*) FROM class_coordinators cc
                     JOIN academic_periods p ON p.period_name = cc.academic_period AND p.is_active = 1
                     WHERE cc.teacher_id = :teacher_id'
                );
                $statement->execute(['teacher_id' => $teacherId]);
                if ((int) $statement->fetchColumn() > 0) {
                    flash('Guru masih menjadi koordinator kokurikuler. Ganti koordinator sebelum menonaktifkan akun.', 'error');
                    break;
                }
            }
            $statement = $pdo->prepare(
                'UPDATE users SET is_active = :is_active WHERE id = :id AND role IN (\'guru\', \'wali\')'
            );
            $statement->execute(['is_active' => $newStatus, 'id' => $teacherId]);
            flash($newStatus === 1 ? 'Akun guru berhasil diaktifkan.' : 'Akun guru berhasil dinonaktifkan.');
            break;

        case 'reset_teacher_password':
            $teacherId = (int) ($_POST['teacher_id'] ?? 0);
            $password = (string) ($_POST['new_password'] ?? '');
            $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
            if (strlen($password) < 8 || strlen($password) > 72 || !hash_equals($password, $confirmPassword)) {
                flash('Kata sandi harus 8–72 karakter dan konfirmasi harus sama.', 'error');
                break;
            }
            $statement = $pdo->prepare(
                'UPDATE users SET password_hash = :password_hash
                 WHERE id = :id AND role IN (\'guru\', \'wali\')'
            );
            $statement->execute([
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'id' => $teacherId,
            ]);
            flash($statement->rowCount() > 0 ? 'Kata sandi guru berhasil diatur ulang.' : 'Data guru tidak ditemukan.', $statement->rowCount() > 0 ? 'success' : 'error');
            break;
        case 'create_class':
            $className = strtoupper(trim((string) ($_POST['class_name'] ?? '')));
            $grade = (int) ($_POST['grade_level'] ?? 0);
            $major = trim((string) ($_POST['major'] ?? 'UMUM'));
            $classType = trim((string) ($_POST['class_type'] ?? 'Paket'));
            $curriculum = trim((string) ($_POST['curriculum'] ?? $activeCurriculum));
            $gradePrefixes = [7 => 'VII', 8 => 'VIII', 9 => 'IX'];
            if (!isset($gradePrefixes[$grade])
                || !preg_match('/^' . $gradePrefixes[$grade] . '-[A-Z0-9]{1,10}$/D', $className)
                || $major === '' || mb_strlen($major) > 100 || $classType === '' || mb_strlen($classType) > 30
                || !in_array($curriculum, curriculum_options(), true)) {
                flash('Gunakan format kelas sesuai jenjang, misalnya VII-D, VIII-D, atau IX-D.', 'error');
                break;
            }
            $pdo->beginTransaction();
            $statement = $pdo->prepare(
                'INSERT INTO classes (class_name, grade_level, major, class_type, curriculum)
                 VALUES (:name, :grade, :major, :class_type, :curriculum)'
            );
            $statement->execute([
                'name' => $className,
                'grade' => $grade,
                'major' => $major,
                'class_type' => $classType,
                'curriculum' => $curriculum,
            ]);
            sync_class_subjects($pdo, (int) $pdo->lastInsertId());
            $pdo->commit();
            flash('Rombongan belajar berhasil ditambahkan.');
            break;

        case 'create_classes_bulk':
            $grade = (int) ($_POST['grade_level'] ?? 0);
            $firstSection = strtoupper(trim((string) ($_POST['first_section'] ?? '')));
            $lastSection = strtoupper(trim((string) ($_POST['last_section'] ?? '')));
            $major = trim((string) ($_POST['major'] ?? 'UMUM'));
            $classType = trim((string) ($_POST['class_type'] ?? 'Paket'));
            $curriculum = trim((string) ($_POST['curriculum'] ?? $activeCurriculum));
            $gradePrefixes = [7 => 'VII', 8 => 'VIII', 9 => 'IX'];
            if (!isset($gradePrefixes[$grade]) || !preg_match('/^[A-Z]$/D', $firstSection)
                || !preg_match('/^[A-Z]$/D', $lastSection) || $firstSection > $lastSection
                || $major === '' || mb_strlen($major) > 100 || $classType === '' || mb_strlen($classType) > 30
                || !in_array($curriculum, curriculum_options(), true)) {
                flash('Periksa jenjang, rentang rombel A–Z, jurusan, jenis, dan kurikulum.', 'error');
                break;
            }
            $pdo->beginTransaction();
            $statement = $pdo->prepare(
                'INSERT INTO classes (class_name, grade_level, major, class_type, curriculum)
                 VALUES (:name, :grade, :major, :class_type, :curriculum)'
            );
            for ($section = ord($firstSection); $section <= ord($lastSection); $section++) {
                $statement->execute([
                    'name' => $gradePrefixes[$grade] . '-' . chr($section),
                    'grade' => $grade,
                    'major' => $major,
                    'class_type' => $classType,
                    'curriculum' => $curriculum,
                ]);
                sync_class_subjects($pdo, (int) $pdo->lastInsertId());
            }
            $pdo->commit();
            flash('Rombongan belajar berhasil ditambahkan sekaligus.');
            break;

        case 'update_class':
            $classId = (int) ($_POST['class_id'] ?? 0);
            $className = strtoupper(trim((string) ($_POST['class_name'] ?? '')));
            $grade = (int) ($_POST['grade_level'] ?? 0);
            $major = trim((string) ($_POST['major'] ?? 'UMUM'));
            $classType = trim((string) ($_POST['class_type'] ?? 'Paket'));
            $curriculum = trim((string) ($_POST['curriculum'] ?? $activeCurriculum));
            $teacherInput = $_POST['teacher_id'] ?? null;
            $teacherId = $teacherInput === null ? null : filter_var($teacherInput, FILTER_VALIDATE_INT);
            $gradePrefixes = [7 => 'VII', 8 => 'VIII', 9 => 'IX'];
            if (!isset($gradePrefixes[$grade])
                || !preg_match('/^' . $gradePrefixes[$grade] . '-[A-Z0-9]{1,10}$/D', $className)
                || $major === '' || mb_strlen($major) > 100 || $classType === '' || mb_strlen($classType) > 30
                || !in_array($curriculum, curriculum_options(), true)
                || $teacherId === false || $teacherId !== null && $teacherId < 0) {
                flash('Periksa nama kelas, jenjang, jurusan, jenis, dan kurikulum.', 'error');
                break;
            }
            if ($teacherId !== null && $teacherId > 0) {
                $statement = $pdo->prepare(
                    'SELECT id FROM users WHERE id = :id AND role IN (\'guru\', \'wali\') AND is_active = 1'
                );
                $statement->execute(['id' => $teacherId]);
                if (!$statement->fetchColumn()) {
                    flash('Wali kelas harus merupakan akun guru yang aktif.', 'error');
                    break;
                }
            }
            $statement = $pdo->prepare('SELECT id FROM classes WHERE id = :id');
            $statement->execute(['id' => $classId]);
            if (!$statement->fetchColumn()) {
                flash('Data kelas tidak ditemukan.', 'error');
                break;
            }
            $pdo->beginTransaction();
            $updateSql = 'UPDATE classes SET class_name = :name, grade_level = :grade, major = :major,
                class_type = :class_type, curriculum = :curriculum';
            $updateValues = [
                'name' => $className,
                'grade' => $grade,
                'major' => $major,
                'class_type' => $classType,
                'curriculum' => $curriculum,
            ];
            if ($teacherId !== null) {
                $updateSql .= ', homeroom_id = :teacher_id';
                $updateValues['teacher_id'] = $teacherId > 0 ? $teacherId : null;
            }
            $updateSql .= ' WHERE id = :id';
            $updateValues['id'] = $classId;
            $statement = $pdo->prepare($updateSql);
            $statement->execute($updateValues);
            sync_class_subjects($pdo, $classId);
            $pdo->commit();
            flash($statement->rowCount() > 0 ? 'Data kelas berhasil diperbarui.' : 'Data kelas tidak berubah.');
            break;

        case 'create_period':
            $schoolYear = trim((string) ($_POST['school_year'] ?? ''));
            $semester = (string) ($_POST['semester'] ?? '');
            if (!preg_match('/^\d{4}\/\d{4}$/D', $schoolYear)
                || !in_array($semester, ['Ganjil', 'Genap'], true)) {
                flash('Tahun pelajaran harus berformat YYYY/YYYY dan semester harus valid.', 'error');
                break;
            }
            [$startYear, $endYear] = array_map('intval', explode('/', $schoolYear));
            if ($endYear !== $startYear + 1) {
                flash('Tahun pelajaran harus berurutan, misalnya 2027/2028.', 'error');
                break;
            }
            $periodName = $schoolYear . ' - ' . $semester;
            $statement = $pdo->prepare('SELECT id FROM academic_periods WHERE period_name = :period');
            $statement->execute(['period' => $periodName]);
            if ($statement->fetchColumn()) {
                flash('Periode akademik tersebut sudah tersedia.', 'error');
                break;
            }
            $pdo->beginTransaction();
            $pdo->exec('UPDATE academic_periods SET is_active = 0');
            $statement = $pdo->prepare(
                'INSERT INTO academic_periods (period_name, school_year, semester, is_active)
                 VALUES (:period, :school_year, :semester, 1)'
            );
            $statement->execute([
                'period' => $periodName,
                'school_year' => $schoolYear,
                'semester' => $semester,
            ]);
            $pdo->commit();
            flash('Periode akademik baru ditambahkan dan dijadikan periode aktif.');
            break;

        case 'update_app_settings':
            $activeCurriculum = trim((string) ($_POST['active_curriculum'] ?? ''));
            $recaptchaPreference = (string) ($_POST['recaptcha_enabled'] ?? '0');
            if (!in_array($activeCurriculum, curriculum_options(), true)
                || !in_array($recaptchaPreference, ['0', '1'], true)) {
                flash('Pengaturan aplikasi tidak valid.', 'error');
                break;
            }
            if ($recaptchaPreference === '1'
                && ((getenv('RDM_RECAPTCHA_SITE_KEY') ?: '') === ''
                    || (getenv('RDM_RECAPTCHA_SECRET_KEY') ?: '') === ''
                    || !function_exists('curl_init'))) {
                flash('reCAPTCHA belum dapat diaktifkan. Atur kedua kunci pada environment server dan pastikan ekstensi PHP cURL tersedia.', 'error');
                break;
            }
            $pdo->beginTransaction();
            $statement = $pdo->prepare('UPDATE classes SET curriculum = :curriculum');
            $statement->execute(['curriculum' => $activeCurriculum]);
            sync_all_class_subjects($pdo);
            save_app_setting('active_curriculum', $activeCurriculum);
            save_app_setting('assessment_system', $activeCurriculum);
            save_app_setting('recaptcha_enabled', $recaptchaPreference);
            $pdo->commit();
            flash('Pengaturan lembaga berhasil disimpan.');
            break;

        case 'set_active_period':
        case 'update_academic_period_settings':
            if ($action === 'update_academic_period_settings') {
                $schoolYear = trim((string) ($_POST['school_year'] ?? ''));
                $semester = trim((string) ($_POST['semester'] ?? ''));
                if (!preg_match('/^\d{4}\/\d{4}$/D', $schoolYear)
                    || !in_array($semester, ['Ganjil', 'Genap'], true)) {
                    flash('Pilih tahun pelajaran dan semester yang valid.', 'error');
                    break;
                }
                $period = $schoolYear . ' - ' . $semester;
            } else {
                $period = $_POST['period'] ?? null;
            }
            if (!is_string($period) || trim($period) === '') {
                flash('Pilih periode akademik yang valid.', 'error');
                break;
            }
            $period = trim($period);
            $statement = $pdo->prepare('SELECT id FROM academic_periods WHERE period_name = :period');
            $statement->execute(['period' => $period]);
            $periodId = $statement->fetchColumn();
            if ($periodId === false) {
                flash('Periode akademik tidak ditemukan.', 'error');
                break;
            }
            $pdo->beginTransaction();
            $pdo->exec('UPDATE academic_periods SET is_active = 0');
            $statement = $pdo->prepare('UPDATE academic_periods SET is_active = 1 WHERE id = :id');
            $statement->execute(['id' => $periodId]);
            $pdo->commit();
            flash('Periode aktif berhasil diubah.');
            break;

        case 'set_homeroom':
            $classId = (int) ($_POST['class_id'] ?? 0);
            $teacherId = (int) ($_POST['teacher_id'] ?? 0);
            if ($teacherId > 0) {
                $statement = $pdo->prepare(
                    'SELECT id FROM users WHERE id = :id AND role IN (\'guru\', \'wali\') AND is_active = 1'
                );
                $statement->execute(['id' => $teacherId]);
                if (!$statement->fetchColumn()) {
                    flash('Wali kelas harus merupakan akun guru yang aktif.', 'error');
                    break;
                }
            }
            $statement = $pdo->prepare('SELECT id FROM classes WHERE id = :id');
            $statement->execute(['id' => $classId]);
            if (!$statement->fetchColumn()) {
                flash('Rombongan belajar tidak ditemukan.', 'error');
                break;
            }
            $statement = $pdo->prepare('UPDATE classes SET homeroom_id = :teacher_id WHERE id = :class_id');
            $statement->execute(['teacher_id' => $teacherId > 0 ? $teacherId : null, 'class_id' => $classId]);
            flash('Penugasan wali kelas berhasil diperbarui.');
            break;

        case 'create_subject':
            $subjectCode = strtoupper(trim((string) ($_POST['subject_code'] ?? '')));
            $subjectName = trim((string) ($_POST['subject_name'] ?? ''));
            $curriculumGroup = trim((string) ($_POST['curriculum_group'] ?? 'Intrakurikuler'));
            $parentGroup = subject_parent_group($subjectName);
            $major = trim((string) ($_POST['major'] ?? 'UMUM'));
            $weeklyHours = filter_var($_POST['weekly_hours'] ?? 0, FILTER_VALIDATE_INT);
            $subjectCurriculums = normalize_curriculum_selection($_POST['curriculums'] ?? null);
            if ($subjectCode === '' || strlen($subjectCode) > 15 || $subjectName === ''
                || mb_strlen($subjectName) > 100 || $curriculumGroup === ''
                || mb_strlen($curriculumGroup) > 60
                || mb_strlen($major) > 100 || $major === '' || $weeklyHours === false
                || $weeklyHours < 0 || $weeklyHours > 60 || $subjectCurriculums === null) {
                flash('Lengkapi data mapel dan pilih minimal satu kurikulum.', 'error');
                break;
            }
            $statement = $pdo->prepare(
                'SELECT COALESCE(MAX(sort_order), 0) + 1 FROM subjects WHERE curriculum_group = :group_name'
            );
            $statement->execute(['group_name' => $curriculumGroup]);
            $sortOrder = (int) $statement->fetchColumn();
            $pdo->beginTransaction();
            $statement = $pdo->prepare(
                'INSERT INTO subjects
                    (subject_code, subject_name, curriculum_group, parent_group, major, weekly_hours, sort_order)
                 VALUES (:code, :name, :group_name, :parent_group, :major, :weekly_hours, :sort_order)'
            );
            $statement->execute([
                'code' => $subjectCode,
                'name' => $subjectName,
                'group_name' => $curriculumGroup,
                'parent_group' => $parentGroup,
                'major' => $major,
                'weekly_hours' => $weeklyHours,
                'sort_order' => $sortOrder,
            ]);
            $subjectId = (int) $pdo->lastInsertId();
            replace_subject_curricula($pdo, $subjectId, $subjectCurriculums);
            sync_all_class_subjects($pdo);
            $pdo->commit();
            flash('Mata pelajaran berhasil ditambahkan.');
            break;

        case 'update_subject':
            $subjectId = (int) ($_POST['subject_id'] ?? 0);
            $subjectCode = strtoupper(trim((string) ($_POST['subject_code'] ?? '')));
            $subjectName = trim((string) ($_POST['subject_name'] ?? ''));
            $curriculumGroup = trim((string) ($_POST['curriculum_group'] ?? ''));
            $parentGroup = subject_parent_group($subjectName);
            $major = trim((string) ($_POST['major'] ?? 'UMUM'));
            $weeklyHours = filter_var($_POST['weekly_hours'] ?? 0, FILTER_VALIDATE_INT);
            $subjectCurriculums = normalize_curriculum_selection($_POST['curriculums'] ?? null);
            if ($subjectCode === '' || strlen($subjectCode) > 15 || $subjectName === ''
                || mb_strlen($subjectName) > 100 || $curriculumGroup === '' || mb_strlen($curriculumGroup) > 60
                || $major === '' || mb_strlen($major) > 100
                || $weeklyHours === false || $weeklyHours < 0 || $weeklyHours > 60
                || $subjectCurriculums === null) {
                flash('Periksa data mapel dan pilih minimal satu kurikulum.', 'error');
                break;
            }
            $statement = $pdo->prepare('SELECT id FROM subjects WHERE id = :id');
            $statement->execute(['id' => $subjectId]);
            if (!$statement->fetchColumn()) {
                flash('Mata pelajaran tidak ditemukan.', 'error');
                break;
            }
            $pdo->beginTransaction();
            $statement = $pdo->prepare(
                'UPDATE subjects SET subject_code = :code, subject_name = :name, curriculum_group = :group_name,
                    parent_group = :parent_group, major = :major, weekly_hours = :weekly_hours
                 WHERE id = :id'
            );
            $statement->execute([
                'code' => $subjectCode,
                'name' => $subjectName,
                'group_name' => $curriculumGroup,
                'parent_group' => $parentGroup,
                'major' => $major,
                'weekly_hours' => $weeklyHours,
                'id' => $subjectId,
            ]);
            replace_subject_curricula($pdo, $subjectId, $subjectCurriculums);
            sync_all_class_subjects($pdo);
            $pdo->commit();
            flash(
                $statement->rowCount() > 0
                    ? 'Data mata pelajaran berhasil diperbarui.'
                    : 'Data mata pelajaran sudah sesuai; tidak ada perubahan.'
            );
            break;

        case 'move_subject':
            $subjectId = (int) ($_POST['subject_id'] ?? 0);
            $direction = (string) ($_POST['direction'] ?? '');
            if (!in_array($direction, ['up', 'down'], true)) {
                flash('Arah pengurutan tidak valid.', 'error');
                break;
            }
            $statement = $pdo->prepare('SELECT curriculum_group FROM subjects WHERE id = :id');
            $statement->execute(['id' => $subjectId]);
            $groupName = $statement->fetchColumn();
            if ($groupName === false) {
                flash('Mata pelajaran tidak ditemukan.', 'error');
                break;
            }
            $statement = $pdo->prepare(
                'SELECT id FROM subjects WHERE curriculum_group = :group_name ORDER BY sort_order, id'
            );
            $statement->execute(['group_name' => $groupName]);
            $subjectIds = array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
            $position = array_search($subjectId, $subjectIds, true);
            if ($position === false) {
                flash('Mata pelajaran tidak ditemukan pada kelompok pengurutannya.', 'error');
                break;
            }
            $nextPosition = $position + ($direction === 'up' ? -1 : 1);
            if (!isset($subjectIds[$nextPosition])) {
                flash('Mata pelajaran sudah berada di batas urutan.', 'error');
                break;
            }
            [$subjectIds[$position], $subjectIds[$nextPosition]] = [$subjectIds[$nextPosition], $subjectIds[$position]];
            $pdo->beginTransaction();
            $updateOrder = $pdo->prepare('UPDATE subjects SET sort_order = :sort_order WHERE id = :id');
            $__whileItems_10 = (
$subjectIds
            );
            $__whileKeys_10 = array_keys($__whileItems_10);
            $__whileIndex_10 = 0;
            while ($__whileIndex_10 < count($__whileKeys_10)) {
                $__whileKey_10 = $__whileKeys_10[$__whileIndex_10];
                $index = $__whileKey_10;
                $orderedSubjectId = $__whileItems_10[$index];
                ++$__whileIndex_10;
                $updateOrder->execute(['sort_order' => $index + 1, 'id' => $orderedSubjectId]);
            }
            $pdo->commit();
            flash('Urutan mata pelajaran berhasil diperbarui.');
            break;

        case 'delete_subject':
            $subjectId = (int) ($_POST['subject_id'] ?? 0);
            $statement = $pdo->prepare('SELECT subject_code FROM subjects WHERE id = :id');
            $statement->execute(['id' => $subjectId]);
            $subjectCode = $statement->fetchColumn();
            if ($subjectCode === false) {
                flash('Mata pelajaran tidak ditemukan.', 'error');
                break;
            }
            $statement = $pdo->prepare('SELECT COUNT(*) FROM teaching_assignments WHERE subject_id = :id');
            $statement->execute(['id' => $subjectId]);
            if ((int) $statement->fetchColumn() > 0) {
                flash('Mapel tidak dapat dihapus karena sudah dipakai pada penugasan atau nilai.', 'error');
                break;
            }
            $pdo->beginTransaction();
            $statement = $pdo->prepare('UPDATE subjects SET parent_subject_code = \'\' WHERE parent_subject_code = :code');
            $statement->execute(['code' => $subjectCode]);
            $statement = $pdo->prepare('DELETE FROM subjects WHERE id = :id');
            $statement->execute(['id' => $subjectId]);
            $pdo->commit();
            flash('Mata pelajaran berhasil dihapus.');
            break;

        case 'create_assignment':
            $teacherId = (int) ($_POST['teacher_id'] ?? 0);
            $subjectId = (int) ($_POST['subject_id'] ?? 0);
            $classId = (int) ($_POST['class_id'] ?? 0);
            $statement = $pdo->prepare(
                'SELECT id FROM users WHERE id = :id AND role IN (\'guru\', \'wali\') AND is_active = 1'
            );
            $statement->execute(['id' => $teacherId]);
            if (!$statement->fetchColumn()) {
                flash('Pilih akun guru yang aktif.', 'error');
                break;
            }
            $statement = $pdo->prepare(
                'SELECT subject_id FROM class_subjects WHERE class_id = :class_id AND subject_id = :subject_id'
            );
            $statement->execute(['class_id' => $classId, 'subject_id' => $subjectId]);
            if (!$statement->fetchColumn()) {
                flash('Pilih mapel yang sudah terhubung dengan kelas tersebut.', 'error');
                break;
            }
            $statement = $pdo->prepare(
                'SELECT id, teacher_id FROM teaching_assignments
                 WHERE class_id = :class_id AND subject_id = :subject_id
                 ORDER BY id LIMIT 1'
            );
            $statement->execute(['class_id' => $classId, 'subject_id' => $subjectId]);
            $existingAssignment = $statement->fetch();
            if ($existingAssignment) {
                if ((int) $existingAssignment['teacher_id'] === $teacherId) {
                    flash('Guru tersebut sudah ditugaskan pada mata pelajaran ini.', 'error');
                    break;
                }
                $statement = $pdo->prepare('SELECT COUNT(*) FROM grades WHERE assignment_id = :assignment_id');
                $statement->execute(['assignment_id' => $existingAssignment['id']]);
                if ((int) $statement->fetchColumn() > 0) {
                    flash('Guru tidak dapat diganti karena penugasan sudah memiliki nilai.', 'error');
                    break;
                }
                $statement = $pdo->prepare(
                    'UPDATE teaching_assignments SET teacher_id = :teacher_id WHERE id = :id'
                );
                $statement->execute([
                    'teacher_id' => $teacherId,
                    'id' => $existingAssignment['id'],
                ]);
                flash('Guru pengampu berhasil diperbarui.');
                break;
            }
            $statement = $pdo->prepare(
                'INSERT INTO teaching_assignments (teacher_id, subject_id, class_id)
                 VALUES (:teacher, :subject, :class)'
            );
            $statement->execute([
                'teacher' => $teacherId,
                'subject' => $subjectId,
                'class' => $classId,
            ]);
            flash('Penugasan guru dan mata pelajaran berhasil disimpan.');
            break;

        case 'copy_assignments':
            $sourceClassId = (int) ($_POST['source_class_id'] ?? 0);
            $targetClassId = (int) ($_POST['target_class_id'] ?? 0);
            if ($sourceClassId < 1 || $targetClassId < 1 || $sourceClassId === $targetClassId) {
                flash('Pilih kelas tujuan yang berbeda dari kelas sumber.', 'error');
                break;
            }
            $statement = $pdo->prepare(
                'SELECT id, grade_level FROM classes WHERE id IN (:source_id, :target_id)'
            );
            $statement->execute(['source_id' => $sourceClassId, 'target_id' => $targetClassId]);
            $copyClasses = $statement->fetchAll();
            if (count($copyClasses) !== 2 || (int) $copyClasses[0]['grade_level'] !== (int) $copyClasses[1]['grade_level']) {
                flash('Salin mengajar hanya dapat dilakukan antar kelas pada tingkat yang sama.', 'error');
                break;
            }
            $statement = $pdo->prepare(
                'SELECT a.subject_id, a.teacher_id, u.role, u.is_active
                 FROM teaching_assignments a
                 JOIN users u ON u.id = a.teacher_id
                 JOIN class_subjects source_subject
                   ON source_subject.class_id = a.class_id AND source_subject.subject_id = a.subject_id
                 WHERE a.class_id = :source_class_id'
            );
            $statement->execute(['source_class_id' => $sourceClassId]);
            $sourceAssignments = $statement->fetchAll();
            if ($sourceAssignments === []) {
                flash('Kelas sumber belum memiliki penugasan mengajar.', 'error');
                break;
            }
            $targetSubjectQuery = $pdo->prepare(
                'SELECT subject_id FROM class_subjects WHERE class_id = :class_id AND subject_id = :subject_id'
            );
            $existingAssignmentQuery = $pdo->prepare(
                'SELECT id FROM teaching_assignments WHERE class_id = :class_id AND subject_id = :subject_id LIMIT 1'
            );
            $insert = $pdo->prepare(
                'INSERT INTO teaching_assignments (teacher_id, subject_id, class_id)
                 VALUES (:teacher_id, :subject_id, :class_id)'
            );
            $copiedCount = 0;
            $skippedCount = 0;
            $pdo->beginTransaction();
            $__whileItems_11 = (
$sourceAssignments
            );
            $__whileKeys_11 = array_keys($__whileItems_11);
            $__whileIndex_11 = 0;
            while ($__whileIndex_11 < count($__whileKeys_11)) {
                $__whileKey_11 = $__whileKeys_11[$__whileIndex_11];
                $sourceAssignment = $__whileItems_11[$__whileKey_11];
                ++$__whileIndex_11;
                if (!in_array($sourceAssignment['role'], ['guru', 'wali'], true)
                    || (int) $sourceAssignment['is_active'] !== 1) {
                    $skippedCount++;
                    continue;
                }
                $targetSubjectQuery->execute([
                    'class_id' => $targetClassId,
                    'subject_id' => $sourceAssignment['subject_id'],
                ]);
                if (!$targetSubjectQuery->fetchColumn()) {
                    $skippedCount++;
                    continue;
                }
                $existingAssignmentQuery->execute([
                    'class_id' => $targetClassId,
                    'subject_id' => $sourceAssignment['subject_id'],
                ]);
                if ($existingAssignmentQuery->fetchColumn()) {
                    $skippedCount++;
                    continue;
                }
                $insert->execute([
                    'teacher_id' => $sourceAssignment['teacher_id'],
                    'subject_id' => $sourceAssignment['subject_id'],
                    'class_id' => $targetClassId,
                ]);
                $copiedCount++;
            }
            $pdo->commit();
            flash(
                $copiedCount > 0
                    ? $copiedCount . ' penugasan berhasil disalin. ' . $skippedCount . ' penugasan dilewati karena sudah ada atau mapel tidak tersedia.'
                    : 'Tidak ada penugasan yang dapat disalin. Periksa kelas tujuan dan mapelnya.',
                $copiedCount > 0 ? 'success' : 'error'
            );
            break;

        case 'delete_assignment':
            $assignmentId = (int) ($_POST['assignment_id'] ?? 0);
            $statement = $pdo->prepare('SELECT id FROM teaching_assignments WHERE id = :id');
            $statement->execute(['id' => $assignmentId]);
            if (!$statement->fetchColumn()) {
                flash('Penugasan mengajar tidak ditemukan.', 'error');
                break;
            }
            $statement = $pdo->prepare('SELECT COUNT(*) FROM grades WHERE assignment_id = :assignment_id');
            $statement->execute(['assignment_id' => $assignmentId]);
            if ((int) $statement->fetchColumn() > 0) {
                flash('Penugasan tidak dapat dihapus karena sudah memiliki nilai.', 'error');
                break;
            }
            $statement = $pdo->prepare('DELETE FROM teaching_assignments WHERE id = :id');
            $statement->execute(['id' => $assignmentId]);
            flash('Penugasan mengajar berhasil dihapus.');
            break;

        case 'save_class_coordinator':
            $classId = (int) ($_POST['class_id'] ?? 0);
            $teacherId = (int) ($_POST['teacher_id'] ?? 0);
            $activePeriodName = $pdo->query(
                'SELECT period_name FROM academic_periods WHERE is_active = 1
                 ORDER BY school_year DESC, FIELD(semester, \'Ganjil\', \'Genap\'), id DESC LIMIT 1'
            )->fetchColumn();
            if (!is_string($activePeriodName) || $activePeriodName === '') {
                flash('Atur periode akademik aktif sebelum menetapkan koordinator.', 'error');
                break;
            }
            $statement = $pdo->prepare('SELECT id FROM classes WHERE id = :id');
            $statement->execute(['id' => $classId]);
            if (!$statement->fetchColumn()) {
                flash('Kelas yang dipilih tidak ditemukan.', 'error');
                break;
            }
            $statement = $pdo->prepare(
                'SELECT id FROM users
                 WHERE id = :id AND role IN (\'guru\', \'wali\') AND is_active = 1'
            );
            $statement->execute(['id' => $teacherId]);
            if (!$statement->fetchColumn()) {
                flash('Pilih guru atau wali kelas yang aktif.', 'error');
                break;
            }
            $statement = $pdo->prepare(
                'INSERT INTO class_coordinators (class_id, teacher_id, academic_period)
                 VALUES (:class_id, :teacher_id, :period)
                 ON DUPLICATE KEY UPDATE teacher_id = VALUES(teacher_id)'
            );
            $statement->execute([
                'class_id' => $classId,
                'teacher_id' => $teacherId,
                'period' => $activePeriodName,
            ]);
            flash('Koordinator kokurikuler berhasil disimpan.');
            break;

        case 'delete_class_coordinator':
            $coordinatorId = (int) ($_POST['coordinator_id'] ?? 0);
            $activePeriodName = $pdo->query(
                'SELECT period_name FROM academic_periods WHERE is_active = 1
                 ORDER BY school_year DESC, FIELD(semester, \'Ganjil\', \'Genap\'), id DESC LIMIT 1'
            )->fetchColumn();
            if (!is_string($activePeriodName) || $activePeriodName === '') {
                flash('Tidak ada periode akademik aktif untuk menghapus penugasan.', 'error');
                break;
            }
            $statement = $pdo->prepare(
                'DELETE FROM class_coordinators WHERE id = :id AND academic_period = :period'
            );
            $statement->execute(['id' => $coordinatorId, 'period' => $activePeriodName]);
            $deleted = $statement->rowCount() > 0;
            flash(
                $deleted
                    ? 'Koordinator kokurikuler berhasil dihapus.'
                    : 'Penugasan koordinator tidak ditemukan.',
                $deleted ? 'success' : 'error'
            );
            break;

        case 'create_activity':
            $activityCode = strtoupper(trim((string) ($_POST['activity_code'] ?? '')));
            $activityName = trim((string) ($_POST['activity_name'] ?? ''));
            if ($activityCode === '' || strlen($activityCode) > 15 || $activityName === ''
                || mb_strlen($activityName) > 100) {
                flash('Lengkapi kode dan nama ekstrakurikuler dengan panjang yang sesuai.', 'error');
                break;
            }
            $statement = $pdo->prepare(
                'INSERT INTO extracurriculars (activity_code, activity_name)
                 VALUES (:code, :name)'
            );
            $statement->execute([
                'code' => $activityCode,
                'name' => $activityName,
            ]);
            flash('Ekstrakurikuler berhasil ditambahkan.');
            break;

        case 'save_extracurricular_activity':
            $activityId = (int) ($_POST['activity_id'] ?? 0);
            $isNewActivity = $activityId === 0;
            $activityCode = strtoupper(trim((string) ($_POST['activity_code'] ?? '')));
            $activityName = trim((string) ($_POST['activity_name'] ?? ''));
            $teacherId = (int) ($_POST['teacher_id'] ?? 0);
            $period = trim((string) ($_POST['academic_period'] ?? ''));
            if ($activityCode === '' || strlen($activityCode) > 15 || $activityName === ''
                || mb_strlen($activityName) > 100 || !in_array($period, academic_periods(), true)) {
                flash('Periksa kode, nama kegiatan, dan periode ekstrakurikuler.', 'error');
                break;
            }
            if ($teacherId > 0) {
                $teacherStatement = $pdo->prepare(
                    'SELECT id FROM users WHERE id = :teacher_id AND role IN (\'guru\', \'wali\') AND is_active = 1'
                );
                $teacherStatement->execute(['teacher_id' => $teacherId]);
                if (!$teacherStatement->fetchColumn()) {
                    flash('Pilih pembina yang aktif.', 'error');
                    break;
                }
            }
            $pdo->beginTransaction();
            if ($activityId > 0) {
                $statement = $pdo->prepare(
                    'UPDATE extracurriculars SET activity_code = :code, activity_name = :name WHERE id = :id'
                );
                $statement->execute(['code' => $activityCode, 'name' => $activityName, 'id' => $activityId]);
                if ($statement->rowCount() === 0) {
                    $exists = $pdo->prepare('SELECT id FROM extracurriculars WHERE id = :id');
                    $exists->execute(['id' => $activityId]);
                    if (!$exists->fetchColumn()) {
                        $pdo->rollBack();
                        flash('Data ekstrakurikuler tidak ditemukan.', 'error');
                        break;
                    }
                }
            } else {
                $statement = $pdo->prepare(
                    'INSERT INTO extracurriculars (activity_code, activity_name) VALUES (:code, :name)'
                );
                $statement->execute(['code' => $activityCode, 'name' => $activityName]);
                $activityId = (int) $pdo->lastInsertId();
            }
            if ($teacherId > 0) {
                $statement = $pdo->prepare(
                    'INSERT INTO extracurricular_coordinators (activity_id, teacher_id, academic_period)
                     VALUES (:activity_id, :teacher_id, :period)
                     ON DUPLICATE KEY UPDATE teacher_id = VALUES(teacher_id)'
                );
                $statement->execute([
                    'activity_id' => $activityId,
                    'teacher_id' => $teacherId,
                    'period' => $period,
                ]);
            } else {
                $statement = $pdo->prepare(
                    'DELETE FROM extracurricular_coordinators
                     WHERE activity_id = :activity_id AND academic_period = :period'
                );
                $statement->execute(['activity_id' => $activityId, 'period' => $period]);
            }
            $pdo->commit();
            flash($isNewActivity ? 'Ekstrakurikuler berhasil ditambahkan.' : 'Data ekstrakurikuler dan pembina berhasil disimpan.');
            break;

        case 'create_activity_assignment':
            $activityId = (int) ($_POST['activity_id'] ?? 0);
            $teacherId = (int) ($_POST['teacher_id'] ?? 0);
            $classId = (int) ($_POST['class_id'] ?? 0);
            $period = trim((string) ($_POST['academic_period'] ?? ''));
            if (!in_array($period, $periods ?? academic_periods(), true)) {
                flash('Pilih periode akademik yang tersedia.', 'error');
                break;
            }
            $statement = $pdo->prepare(
                'SELECT id FROM extracurriculars WHERE id = :activity_id'
            );
            $statement->execute(['activity_id' => $activityId]);
            if (!$statement->fetchColumn()) {
                flash('Pilih kegiatan kokurikuler yang tersedia.', 'error');
                break;
            }
            $statement = $pdo->prepare(
                'SELECT id FROM users WHERE id = :teacher_id AND role IN (\'guru\', \'wali\') AND is_active = 1'
            );
            $statement->execute(['teacher_id' => $teacherId]);
            if (!$statement->fetchColumn()) {
                flash('Pilih guru atau wali kelas yang aktif.', 'error');
                break;
            }
            $statement = $pdo->prepare('SELECT id FROM classes WHERE id = :class_id');
            $statement->execute(['class_id' => $classId]);
            if (!$statement->fetchColumn()) {
                flash('Pilih rombongan belajar yang tersedia.', 'error');
                break;
            }
            $statement = $pdo->prepare(
                'INSERT INTO activity_assignments (activity_id, teacher_id, class_id, academic_period)
                 VALUES (:activity_id, :teacher_id, :class_id, :period)'
            );
            $statement->execute([
                'activity_id' => $activityId,
                'teacher_id' => $teacherId,
                'class_id' => $classId,
                'period' => $period,
            ]);
            flash('Pembimbing kokurikuler berhasil ditetapkan.');
            break;

        case 'delete_activity_assignment':
            $assignmentId = (int) ($_POST['assignment_id'] ?? 0);
            $statement = $pdo->prepare('DELETE FROM activity_assignments WHERE id = :id');
            $statement->execute(['id' => $assignmentId]);
            $deleted = $statement->rowCount() > 0;
            flash(
                $deleted ? 'Penugasan kokurikuler berhasil dihapus.' : 'Penugasan kokurikuler tidak ditemukan.',
                $deleted ? 'success' : 'error'
            );
            break;

        case 'delete_activity':
            $activityId = (int) ($_POST['activity_id'] ?? 0);
            $statement = $pdo->prepare('DELETE FROM extracurriculars WHERE id = :id');
            $statement->execute(['id' => $activityId]);
            $deleted = $statement->rowCount() > 0;
            flash(
                $deleted ? 'Ekstrakurikuler berhasil dihapus.' : 'Ekstrakurikuler tidak ditemukan.',
                $deleted ? 'success' : 'error'
            );
            break;

        case 'update_report_extracurricular':
            $studentId = (int) ($_POST['student_id'] ?? 0);
            $period = trim((string) ($_POST['academic_period'] ?? ''));
            $extracurricular = trim((string) ($_POST['extracurricular'] ?? ''));
            if (!in_array($period, $periods ?? academic_periods(), true)
                || mb_strlen($extracurricular) > 180) {
                flash('Periksa periode dan isi ekstrakurikuler (maksimal 180 karakter).', 'error');
                break;
            }
            $statement = $pdo->prepare(
                'SELECT d.id FROM report_details d
                 JOIN students s ON s.id = d.student_id
                 WHERE d.student_id = :student_id AND d.academic_period = :period
                   AND s.status = \'active\''
            );
            $statement->execute(['student_id' => $studentId, 'period' => $period]);
            if (!$statement->fetchColumn()) {
                flash('Data rapor siswa belum dibuat wali kelas untuk periode ini.', 'error');
                break;
            }
            $statement = $pdo->prepare(
                'SELECT id FROM report_cards WHERE student_id = :student_id AND academic_period = :period'
            );
            $statement->execute(['student_id' => $studentId, 'period' => $period]);
            if ($statement->fetchColumn()) {
                flash('Rapor sudah terbit dan terkunci; ekstrakurikuler tidak dapat diubah.', 'error');
                break;
            }
            $statement = $pdo->prepare(
                'UPDATE report_details
                 SET extracurricular = :extracurricular, is_validated = 0, validated_by = NULL
                 WHERE student_id = :student_id AND academic_period = :period'
            );
            $statement->execute([
                'extracurricular' => $extracurricular,
                'student_id' => $studentId,
                'period' => $period,
            ]);
            flash('Ekstrakurikuler rapor tersimpan. Wali kelas perlu memvalidasi ulang data rapor.');
            break;

        case 'save_kkm':
            $classId = (int) ($_POST['class_id'] ?? 0);
            $period = trim((string) ($_POST['academic_period'] ?? ''));
            $kkmValues = $_POST['kkm'] ?? [];
            if (!in_array($period, $periods ?? academic_periods(), true) || !is_array($kkmValues)) {
                flash('Kelas, periode, atau daftar KKM tidak valid.', 'error');
                break;
            }
            $statement = $pdo->prepare('SELECT id FROM classes WHERE id = :class_id');
            $statement->execute(['class_id' => $classId]);
            if (!$statement->fetchColumn()) {
                flash('Pilih rombongan belajar yang tersedia.', 'error');
                break;
            }
            $mappedSubject = $pdo->prepare(
                'SELECT subject_id FROM class_subjects WHERE class_id = :class_id AND subject_id = :subject_id'
            );
            $saveKkm = $pdo->prepare(
                'INSERT INTO class_subject_kkm (class_id, subject_id, academic_period, kkm)
                 VALUES (:class_id, :subject_id, :period, :kkm)
                 ON DUPLICATE KEY UPDATE kkm = VALUES(kkm)'
            );
            $validValues = [];
            $__whileItems_12 = (
$kkmValues
            );
            $__whileKeys_12 = array_keys($__whileItems_12);
            $__whileIndex_12 = 0;
            while ($__whileIndex_12 < count($__whileKeys_12)) {
                $__whileKey_12 = $__whileKeys_12[$__whileIndex_12];
                $subjectId = $__whileKey_12;
                $rawKkm = $__whileItems_12[$subjectId];
                ++$__whileIndex_12;
                $subjectId = (int) $subjectId;
                if (!is_scalar($rawKkm)) {
                    flash('Semua KKM wajib berupa angka dari 0 sampai 100.', 'error');
                    break 2;
                }
                $rawKkm = trim((string) $rawKkm);
                if ($subjectId < 1 || $rawKkm === '' || !is_numeric($rawKkm)
                    || (float) $rawKkm < 0 || (float) $rawKkm > 100) {
                    flash('Semua KKM wajib berupa angka dari 0 sampai 100.', 'error');
                    break 2;
                }
                $mappedSubject->execute(['class_id' => $classId, 'subject_id' => $subjectId]);
                if (!$mappedSubject->fetchColumn()) {
                    flash('Salah satu mata pelajaran tidak terhubung dengan kelas yang dipilih.', 'error');
                    break 2;
                }
                $validValues[$subjectId] = (float) $rawKkm;
            }
            if ($validValues === []) {
                flash('Tidak ada nilai KKM yang disimpan.', 'error');
                break;
            }
            $pdo->beginTransaction();
            $__whileItems_13 = (
$validValues
            );
            $__whileKeys_13 = array_keys($__whileItems_13);
            $__whileIndex_13 = 0;
            while ($__whileIndex_13 < count($__whileKeys_13)) {
                $__whileKey_13 = $__whileKeys_13[$__whileIndex_13];
                $subjectId = $__whileKey_13;
                $kkm = $__whileItems_13[$subjectId];
                ++$__whileIndex_13;
                $saveKkm->execute([
                    'class_id' => $classId,
                    'subject_id' => $subjectId,
                    'period' => $period,
                    'kkm' => $kkm,
                ]);
            }
            $pdo->commit();
            flash('Nilai KKM berhasil disimpan untuk kelas dan periode yang dipilih.');
            break;

        case 'save_level_kkm':
            $gradeLevel = (int) ($_POST['grade_level'] ?? 0);
            $period = trim((string) ($_POST['academic_period'] ?? ''));
            $kkmValues = $_POST['kkm'] ?? [];
            $predicateValues = $_POST['predicate'] ?? [];
            $rawKkmValue = is_array($kkmValues) ? ($kkmValues[$gradeLevel] ?? null) : null;
            $predicateValue = is_array($predicateValues) ? ($predicateValues[$gradeLevel] ?? null) : null;
            $rawKkm = is_scalar($rawKkmValue) ? trim((string) $rawKkmValue) : '';
            $predicate = is_scalar($predicateValue) ? trim((string) $predicateValue) : '';
            if (!in_array($gradeLevel, [7, 8, 9], true)
                || !in_array($period, academic_periods(), true)
                || $rawKkm === '' || !is_numeric($rawKkm) || (float) $rawKkm < 0 || (float) $rawKkm > 100
                || mb_strlen($predicate) > 30) {
                flash('Tingkat, periode, KKM, atau predikat tidak valid.', 'error');
                break;
            }
            $statement = $pdo->prepare(
                'SELECT id FROM classes WHERE grade_level = :grade_level AND curriculum = :curriculum LIMIT 1'
            );
            $statement->execute([
                'grade_level' => $gradeLevel,
                'curriculum' => 'Kurikulum 2013',
            ]);
            if (!$statement->fetchColumn()) {
                flash('KKM tingkat hanya tersedia untuk kelas dengan Kurikulum 2013.', 'error');
                break;
            }
            $statement = $pdo->prepare(
                'INSERT INTO report_level_kkm (grade_level, academic_period, kkm, predicate)
                 VALUES (:grade_level, :period, :kkm, :predicate)
                 ON DUPLICATE KEY UPDATE kkm = VALUES(kkm), predicate = VALUES(predicate)'
            );
            $statement->execute([
                'grade_level' => $gradeLevel,
                'period' => $period,
                'kkm' => (float) $rawKkm,
                'predicate' => $predicate,
            ]);
            flash('KKM tingkat berhasil disimpan.');
            break;

        case 'save_report_print_settings':
            $settings = [
                'report_print_heading' => trim((string) ($_POST['report_print_heading'] ?? '')),
                'report_print_location' => trim((string) ($_POST['report_print_location'] ?? '')),
                'report_print_footer' => trim((string) ($_POST['report_print_footer'] ?? '')),
                'report_print_watermark' => trim((string) ($_POST['report_print_watermark'] ?? '')),
            ];
            $printDate = trim((string) ($_POST['report_print_date'] ?? ''));
            $dateParts = $printDate === '' ? [] : explode('-', $printDate);
            $validPrintDate = $printDate === ''
                || (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $printDate) === 1
                    && count($dateParts) === 3 && ctype_digit($dateParts[0]) && ctype_digit($dateParts[1])
                    && ctype_digit($dateParts[2]) && checkdate((int) $dateParts[1], (int) $dateParts[2], (int) $dateParts[0]));
            if (mb_strlen($settings['report_print_heading']) > 150
                || mb_strlen($settings['report_print_location']) > 120
                || mb_strlen($settings['report_print_footer']) > 255
                || mb_strlen($settings['report_print_watermark']) > 80
                || !$validPrintDate) {
                flash('Periksa panjang isian dan format tanggal cetak (YYYY-MM-DD).', 'error');
                break;
            }
            $__whileItems_14 = (
$settings
            );
            $__whileKeys_14 = array_keys($__whileItems_14);
            $__whileIndex_14 = 0;
            while ($__whileIndex_14 < count($__whileKeys_14)) {
                $__whileKey_14 = $__whileKeys_14[$__whileIndex_14];
                $key = $__whileKey_14;
                $value = $__whileItems_14[$key];
                ++$__whileIndex_14;
                save_app_setting($key, $value);
            }
            save_app_setting('report_print_date', $printDate);
            flash('Pengaturan cetak rapor berhasil disimpan.');
            break;

        case 'issue_reports':
            $classId = (int) ($_POST['class_id'] ?? 0);
            $period = trim((string) ($_POST['academic_period'] ?? ''));
            if (!in_array($period, academic_periods(), true)) {
                flash('Periode akademik tidak valid.', 'error');
                break;
            }
            $publication = publish_eligible_reports($pdo, $period, (int) $user['id'], $classId);
            if ($publication['eligible'] === 0) {
                flash('Rapor belum dapat diterbitkan. Pastikan semua nilai sudah divalidasi wali kelas dan data rapor lengkap.', 'error');
                break;
            }
            $message = $publication['eligible'] . ' rapor berhasil diterbitkan dan dikunci.';
            if ($publication['blocked'] > 0) {
                $message .= ' ' . $publication['blocked'] . ' siswa belum memenuhi syarat validasi.';
            }
            flash($message);
            break;

        case 'issue_reports_all':
            $period = trim((string) ($_POST['academic_period'] ?? ''));
            if (!in_array($period, academic_periods(), true)) {
                flash('Periode akademik tidak valid.', 'error');
                break;
            }
            $publication = publish_eligible_reports($pdo, $period, (int) $user['id']);
            if ($publication['eligible'] === 0) {
                flash('Belum ada rapor yang memenuhi syarat untuk diterbitkan pada periode ini.', 'error');
                break;
            }
            $message = $publication['eligible'] . ' rapor dari ' . $publication['classes']
                . ' kelas berhasil diterbitkan dan dikunci.';
            if ($publication['blocked'] > 0) {
                $message .= ' ' . $publication['blocked'] . ' siswa belum memenuhi syarat validasi.';
            }
            flash($message);
            break;
        case 'download_backup':
            $backup = create_rdm_backup($pdo);
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="rdm-backup-' . date('Ymd-His') . '.json"');
            echo json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            exit;
        case 'restore_backup':
            if (($_POST['confirm_restore'] ?? '') !== 'RESTORE') {
                flash('Ketik RESTORE untuk mengonfirmasi penggantian seluruh data aplikasi.', 'error');
                break;
            }
            $file = $_FILES['backup_file'] ?? null;
            if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
                || !is_string($file['tmp_name'] ?? null) || (int) ($file['size'] ?? 0) > 20 * 1024 * 1024) {
                flash('Pilih file backup JSON yang valid dengan ukuran maksimal 20 MB.', 'error');
                break;
            }
            $contents = file_get_contents($file['tmp_name']);
            if ($contents === false) {
                flash('File backup tidak dapat dibaca.', 'error');
                break;
            }
            try {
                $backup = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
                if (!is_array($backup) || !is_array($backup['tables']['users'] ?? null)) {
                    throw new InvalidArgumentException('Data akun pada file backup tidak ditemukan.');
                }
                $backupOperator = null;
                $__whileItems_15 = (
$backup['tables']['users']
                );
                $__whileKeys_15 = array_keys($__whileItems_15);
                $__whileIndex_15 = 0;
                while ($__whileIndex_15 < count($__whileKeys_15)) {
                    $__whileKey_15 = $__whileKeys_15[$__whileIndex_15];
                    $backupUser = $__whileItems_15[$__whileKey_15];
                    ++$__whileIndex_15;
                    if (is_array($backupUser) && (int) ($backupUser['id'] ?? 0) === (int) $user['id']
                        && ($backupUser['username'] ?? '') === $user['username']
                        && ($backupUser['role'] ?? '') === 'operator' && (int) ($backupUser['is_active'] ?? 0) === 1) {
                        $backupOperator = $backupUser;
                        break;
                    }
                }
                if ($backupOperator === null) {
                    throw new InvalidArgumentException('Backup harus memuat akun operator aktif yang sedang digunakan.');
                }
                restore_rdm_backup($pdo, $backup);
            } catch (JsonException | InvalidArgumentException $exception) {
                flash('Restore tidak dilakukan: ' . $exception->getMessage(), 'error');
                break;
            } catch (PDOException $exception) {
                error_log('RDM backup restore failed: ' . $exception->getMessage());
                flash('Restore gagal dan perubahan sudah dibatalkan. Periksa file backup dan skema database.', 'error');
                break;
            }
            $_SESSION['user'] = [
                'id' => (int) $backupOperator['id'],
                'username' => (string) $backupOperator['username'],
                'role' => 'operator',
                'full_name' => (string) $backupOperator['full_name'],
            ];
            flash('Backup berhasil dipulihkan.');
            break;
        default:
            flash('Perintah tidak dikenali. Muat ulang halaman dan coba kembali.', 'error');
            break;
        }
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($pendingTeacherPhoto !== null) {
            delete_teacher_photo($pendingTeacherPhoto);
        }
        if ($pendingStudentPhoto !== null) {
            delete_student_photo($pendingStudentPhoto);
        }
        if ((string) $exception->getCode() !== '23000') {
            throw $exception;
        }
        flash('Data tidak dapat disimpan karena kode, nama pengguna, NIS/NISN sudah dipakai, atau data masih terhubung.', 'error');
    }

    $redirectUrl = 'index.php?tab=' . rawurlencode($returnTab);
    if ($returnTab === 'teaching') {
        $returnTeachingGrade = (string) ($_POST['return_teaching_grade'] ?? '');
        $returnTeachingClassId = (int) ($_POST['return_teaching_class_id'] ?? 0);
        if (in_array($returnTeachingGrade, ['7', '8', '9'], true)) {
            $redirectUrl .= '&teaching_grade=' . rawurlencode($returnTeachingGrade);
            if ($returnTeachingClassId > 0) {
                $redirectUrl .= '&class_id=' . $returnTeachingClassId;
            }
        }
    }
    if ($returnTab === 'students') {
            $returnGrade = (string) ($_POST['return_grade_level'] ?? 'all');
            $returnClassId = (int) ($_POST['return_class_id'] ?? 0);
            if (in_array($returnGrade, ['all', '7', '8', '9'], true)) {
                $redirectUrl .= '&grade_level=' . rawurlencode($returnGrade);
                if ($returnClassId > 0) {
                    $redirectUrl .= '&class_id=' . $returnClassId;
                }
            }
        }
        if (in_array($returnTab, ['student-promotion', 'student-transfer'], true)) {
            $returnClassId = (int) ($_POST['return_class_id'] ?? 0);
            $returnTargetGrade = (string) ($_POST['return_target_grade_level'] ?? '');
            $returnTargetClassId = (int) ($_POST['return_target_class_id'] ?? 0);
            $returnStudentId = (int) ($_POST['return_student_id'] ?? 0);
            if ($returnClassId > 0) {
                $redirectUrl .= '&class_id=' . $returnClassId;
            }
            if (in_array($returnTargetGrade, ['7', '8', '9'], true)) {
                $redirectUrl .= '&target_grade_level=' . rawurlencode($returnTargetGrade);
            }
            $returnSourceGrade = (string) ($_POST['return_source_grade_level'] ?? 'all');
            if (in_array($returnSourceGrade, ['all', '7', '8', '9'], true)) {
                $redirectUrl .= '&source_grade_level=' . rawurlencode($returnSourceGrade);
            }
            if ($returnTargetClassId > 0) {
                $redirectUrl .= '&target_class_id=' . $returnTargetClassId;
            }
            if ($returnStudentId > 0) {
                $redirectUrl .= '&student_id=' . $returnStudentId;
            }
            if (($_POST['return_mode'] ?? '') === 'move') {
                $redirectUrl .= '&mode=move';
            }
        }
    if ($returnTab === 'activities') {
        $returnGrade = (string) ($_POST['return_grade_level'] ?? 'all');
        if (in_array($returnGrade, ['all', '7', '8', '9'], true)) {
            $redirectUrl .= '&grade_level=' . rawurlencode($returnGrade);
        }
    }
    redirect($redirectUrl);
}

$periods = academic_periods();
$activePeriod = $periods[0] ?? '';
$periodRows = $pdo->query(
    'SELECT period_name, school_year, semester, is_active FROM academic_periods
     ORDER BY school_year DESC, FIELD(semester, \'Ganjil\', \'Genap\'), id DESC'
)->fetchAll();
$activePeriodRow = null;
$__whileItems_16 = (
$periodRows
);
$__whileKeys_16 = array_keys($__whileItems_16);
$__whileIndex_16 = 0;
while ($__whileIndex_16 < count($__whileKeys_16)) {
    $__whileKey_16 = $__whileKeys_16[$__whileIndex_16];
    $periodRow = $__whileItems_16[$__whileKey_16];
    ++$__whileIndex_16;
    if ((int) $periodRow['is_active'] === 1) {
        $activePeriodRow = $periodRow;
        break;
    }
}
$availableSchoolYears = array_values(array_unique(array_column($periodRows, 'school_year')));
$classes = $pdo->query(
    'SELECT id, class_name, grade_level, major, class_type, curriculum FROM classes ORDER BY grade_level, class_name'
)->fetchAll();
$classRows = [];
if ($tab === 'classes') {
    $classRows = $pdo->query(
        'SELECT c.id, c.class_name, c.grade_level, c.major, c.class_type, c.curriculum,
                u.full_name AS homeroom_name, COUNT(DISTINCT s.id) AS students
         FROM classes AS c
         LEFT JOIN users AS u ON u.id = c.homeroom_id
         LEFT JOIN students AS s ON s.class_id = c.id AND s.status = \'active\'
         GROUP BY c.id
         ORDER BY c.grade_level, c.class_name'
    )->fetchAll();
}
$gradeLabels = [7 => 'VII', 8 => 'VIII', 9 => 'IX'];
$requestedClassGrade = $_GET['grade_level'] ?? '7';
$selectedClassGrade = is_string($requestedClassGrade)
    && in_array($requestedClassGrade, ['all', '7', '8', '9'], true)
    ? $requestedClassGrade
    : '7';
$teachers = $pdo->query('SELECT id, full_name, employee_number FROM users WHERE role IN (\'guru\', \'wali\') AND is_active = 1 ORDER BY full_name')->fetchAll();
$subjects = $pdo->query(
    'SELECT subject.id, subject.subject_code, subject.subject_name, subject.curriculum_group,
            subject.parent_group, subject.major, subject.weekly_hours, subject.sort_order,
            GROUP_CONCAT(mapping.curriculum ORDER BY mapping.curriculum SEPARATOR \', \') AS curricula
     FROM subjects AS subject
     LEFT JOIN subject_curricula AS mapping ON mapping.subject_id = subject.id
     GROUP BY subject.id
     ORDER BY subject.curriculum_group, subject.sort_order, subject.id'
)->fetchAll();
$subjectToEdit = null;
$subjectCurriculums = curriculum_options();
$editSubjectId = (int) ($_GET['edit_subject_id'] ?? 0);
if ($editSubjectId > 0) {
    $statement = $pdo->prepare('SELECT * FROM subjects WHERE id = :id');
    $statement->execute(['id' => $editSubjectId]);
    $subjectToEdit = $statement->fetch() ?: null;
    if ($subjectToEdit) {
        $statement = $pdo->prepare('SELECT curriculum FROM subject_curricula WHERE subject_id = :subject_id');
        $statement->execute(['subject_id' => $editSubjectId]);
        $subjectCurriculums = $statement->fetchAll(PDO::FETCH_COLUMN);
    }
}
$classToEdit = null;
$editClassId = (int) ($_GET['edit_class_id'] ?? 0);
if ($editClassId > 0) {
    $statement = $pdo->prepare('SELECT * FROM classes WHERE id = :id');
    $statement->execute(['id' => $editClassId]);
    $classToEdit = $statement->fetch() ?: null;
}
$recaptchaKeysConfigured = (getenv('RDM_RECAPTCHA_SITE_KEY') ?: '') !== ''
    && (getenv('RDM_RECAPTCHA_SECRET_KEY') ?: '') !== ''
    && function_exists('curl_init');
$recaptchaEnabled = app_setting('recaptcha_enabled', '0') === '1' && $recaptchaKeysConfigured;
$activities = $pdo->query('SELECT id, activity_code, activity_name FROM extracurriculars ORDER BY activity_name')->fetchAll();
$schoolProfileStatement = $pdo->query('SELECT * FROM school_profile WHERE id = 1');
$schoolProfile = $schoolProfileStatement->fetch() ?: [
    'school_name' => 'MTsN Mojosari',
    'nsm' => '',
    'npsn' => '',
    'address' => '',
    'district' => '',
    'regency' => '',
    'province' => '',
    'headmaster_name' => '',
    'headmaster_employee_number' => '',
];
$titleMap = [
    'dashboard' => 'Dashboard',
    'profile' => 'Profil Madrasah',
    'students' => 'Siswa',
    'student-promotion' => 'Naik Kelas',
    'student-transfer' => 'Pindah Kelas',
    'student-history' => 'Riwayat Siswa',
    'student-alumni' => 'Data Alumni',
    'staff' => 'Data Guru',
    'teaching' => 'Mengajar',
    'classes' => 'Kelas',
    'subjects' => 'Mata Pelajaran',
    'lembaga-settings' => 'Pengaturan Lembaga',
    'activities' => 'Kokurikuler',
    'reports' => 'Kirim Nilai',
    'report-extracurricular' => 'Ekstrakurikuler',
    'report-send' => 'Kirim Nilai',
    'report-kkm' => 'Nilai KKM',
    'report-settings' => 'Pengaturan Cetak',
    'report-average' => 'Rata-rata Rapor',
    'report-status' => 'Status Nilai',
    'report-print' => 'Cetak Rapor',
    'accounts' => 'Admin Aplikasi',
    'backup' => 'Backup Restore',
];
$title = $titleMap[$tab];
render_header($title, $tab, $user);
?>
<?php if ($tab === 'dashboard'): ?>
    <?php
    $stats = [
        'siswa' => (int) $pdo->query('SELECT COUNT(*) FROM students WHERE status = \'active\'')->fetchColumn(),
        'guru' => (int) $pdo->query('SELECT COUNT(*) FROM users WHERE role IN (\'guru\', \'wali\') AND is_active = 1')->fetchColumn(),
        'kelas' => (int) $pdo->query('SELECT COUNT(*) FROM classes')->fetchColumn(),
        'kokurikuler' => count($activities),
    ];
    $recentActivities = $pdo->query(
        'SELECT actor, actor_role, action_text, occurred_at
         FROM (
             SELECT COALESCE(u.full_name, \'Operator\') AS actor, \'Operator\' AS actor_role,
                    CONCAT(\'Menerbitkan rapor · \', r.academic_period) AS action_text, r.generated_at AS occurred_at
             FROM report_cards r
             LEFT JOIN users u ON u.id = r.generated_by
             UNION ALL
             SELECT u.full_name AS actor,
                    CASE WHEN u.role = \'wali\' THEN \'Wali kelas\' ELSE \'Guru\' END AS actor_role,
                    CONCAT(\'Memperbarui nilai · \', s.subject_name, \' · \', c.class_name) AS action_text,
                    g.updated_at AS occurred_at
             FROM grades g
             JOIN teaching_assignments a ON a.id = g.assignment_id
             JOIN users u ON u.id = a.teacher_id
             JOIN subjects s ON s.id = a.subject_id
             JOIN classes c ON c.id = a.class_id
             WHERE g.status IN (\'submitted\', \'validated\', \'locked\')
         ) AS activity_feed
         ORDER BY occurred_at DESC LIMIT 10'
    );
    $recentActivities = $recentActivities->fetchAll();
    ?>
    <div class="page-heading"><div><h2>Assalamu'alaikum, <?= e($user['full_name']) ?></h2><p>Ringkasan pengelolaan madrasah · <?= e($activePeriod) ?></p></div><a class="button primary" href="index.php?tab=reports">Kelola rapor <span>→</span></a></div>
    <div class="stats-grid operator-metrics">
        <div class="stat-card"><div><span class="stat-label">GURU AKTIF</span><strong class="stat-value"><?= $stats['guru'] ?></strong></div><span class="stat-icon" aria-hidden="true">♟</span></div>
        <div class="stat-card"><div><span class="stat-label">SISWA</span><strong class="stat-value"><?= $stats['siswa'] ?></strong></div><span class="stat-icon" aria-hidden="true">♙</span></div>
        <div class="stat-card"><div><span class="stat-label">KELAS</span><strong class="stat-value"><?= $stats['kelas'] ?></strong></div><span class="stat-icon" aria-hidden="true">▦</span></div>
        <div class="stat-card"><div><span class="stat-label">KOKURIKULER</span><strong class="stat-value"><?= $stats['kokurikuler'] ?></strong></div><span class="stat-icon" aria-hidden="true">✿</span></div>
    </div>
    <section class="rdm-info"><h3>Info RDM</h3><p>Selamat datang di Rapor Digital Madrasah <?= e($schoolProfile['school_name']) ?>. Gunakan menu di samping untuk mengelola data guru, siswa, kegiatan kokurikuler, dan penerbitan rapor.</p><p>Periode akademik aktif: <b><?= e($activePeriod ?: 'Belum diatur') ?></b>.</p><b>Madrasah Maju, Bermutu, Mendunia</b></section>
    <section class="panel dashboard-section"><div class="panel-head"><div><h3>Aktivitas rapor &amp; nilai</h3><p>Catatan data terbaru yang tersimpan di sistem</p></div></div>
        <div class="table-wrap"><table class="activity-table"><thead><tr><th>USER</th><th>LEVEL</th><th>AKTIVITAS</th><th>WAKTU</th></tr></thead><tbody>
        <?php $__whileItems_17 = (
$recentActivities
);
$__whileKeys_17 = array_keys($__whileItems_17);
$__whileIndex_17 = 0;
while ($__whileIndex_17 < count($__whileKeys_17)) :
    $__whileKey_17 = $__whileKeys_17[$__whileIndex_17];
    $activity = $__whileItems_17[$__whileKey_17];
    ++$__whileIndex_17; ?><tr>
            <td><div class="activity-person"><span class="activity-avatar"><?= e(mb_strtoupper(mb_substr($activity['actor'], 0, 1))) ?></span><?= e($activity['actor']) ?></div></td>
            <td><?= e($activity['actor_role']) ?></td><td><?= e($activity['action_text']) ?></td>
            <td><?= e(date('d M Y H:i', strtotime($activity['occurred_at']))) ?></td>
        </tr><?php endwhile; ?>
        <?php if ($recentActivities === []): ?><tr><td colspan="4" class="empty-state">Belum ada aktivitas rapor atau nilai.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
<?php elseif ($tab === 'profile'): ?>
    <div class="page-heading"><div><h2>Profil Madrasah</h2><p>Kelola identitas, alamat, dan pimpinan madrasah.</p></div></div>
    <div class="institution-profile-grid">
        <div class="institution-profile-side">
            <section class="institution-card">
                <div class="institution-logo"><img src="../assets/logo-kemenag.png" alt="Logo Kementerian Agama"></div>
                <h2><?= e($schoolProfile['school_name']) ?></h2>
                <p>Profil operator madrasah</p>
            </section>
            <section class="panel password-panel">
                <div class="panel-head"><div><h3>Ubah Password</h3><p>Perbarui kata sandi akun operator</p></div></div>
                <form method="post" class="form-stack">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="change_operator_password">
                    <input type="hidden" name="return_tab" value="profile">
                    <label>Password saat ini<input type="password" name="current_password" autocomplete="current-password" required></label>
                    <label>Password baru<input type="password" name="new_password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
                    <label>Konfirmasi password baru<input type="password" name="confirm_password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
                    <button class="button primary">Simpan password</button>
                </form>
            </section>
        </div>
        <div class="institution-profile-main">
            <section class="profile-warning"><b>Info perubahan data</b><p>Perbarui data madrasah di bawah ini jika terdapat perubahan nama, alamat, atau kepala madrasah. Pastikan data yang disimpan sudah benar.</p></section>
            <form method="post" class="panel institution-form">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="update_school_profile">
                <input type="hidden" name="return_tab" value="profile">
                <div class="panel-head"><div><h3>Identitas dan alamat madrasah</h3><p>Informasi yang digunakan pada aplikasi</p></div></div>
                <div class="form-grid">
                    <label class="span-2">Nama madrasah<input name="school_name" maxlength="150" value="<?= e($schoolProfile['school_name']) ?>" required></label>
                    <label>NSM<input name="nsm" maxlength="30" value="<?= e($schoolProfile['nsm']) ?>"></label>
                    <label>NPSN<input name="npsn" maxlength="30" value="<?= e($schoolProfile['npsn']) ?>"></label>
                    <label class="span-2">Alamat<textarea name="address" maxlength="255" rows="2"><?= e($schoolProfile['address']) ?></textarea></label>
                    <label>Kecamatan<input name="district" maxlength="100" value="<?= e($schoolProfile['district']) ?>"></label>
                    <label>Kabupaten / Kota<input name="regency" maxlength="100" value="<?= e($schoolProfile['regency']) ?>"></label>
                    <label class="span-2">Provinsi<input name="province" maxlength="100" value="<?= e($schoolProfile['province']) ?>"></label>
                </div>
                <div class="profile-section-divider"><h3>Pimpinan</h3><p>Data kepala madrasah</p></div>
                <div class="form-grid">
                    <label class="span-2">Nama kepala madrasah<input name="headmaster_name" maxlength="120" value="<?= e($schoolProfile['headmaster_name']) ?>"></label>
                    <label class="span-2">NIP kepala madrasah<input name="headmaster_employee_number" maxlength="30" value="<?= e($schoolProfile['headmaster_employee_number']) ?>"></label>
                </div>
                <div class="form-actions"><button class="button primary">Simpan profil madrasah</button></div>
            </form>
        </div>
    </div>
<?php elseif ($tab === 'accounts'): ?>
    <?php $accountRows = $pdo->query('SELECT username,full_name,role,employee_number,is_active,created_at FROM users ORDER BY FIELD(role,\'operator\',\'guru\',\'wali\',\'siswa\'),full_name')->fetchAll(); ?>
    <div class="page-heading"><div><h2>Admin Aplikasi</h2><p>Daftar akun yang terdaftar dan status aksesnya.</p></div></div>
    <section class="panel"><div class="panel-head"><div><h3>Daftar akun</h3><p><?= count($accountRows) ?> akun terdaftar</p></div></div>
        <div class="table-wrap"><table><thead><tr><th>NAMA</th><th>USERNAME</th><th>PERAN</th><th>NIP / NIS</th><th>STATUS</th></tr></thead><tbody>
        <?php $__whileItems_18 = (
$accountRows
);
$__whileKeys_18 = array_keys($__whileItems_18);
$__whileIndex_18 = 0;
while ($__whileIndex_18 < count($__whileKeys_18)) :
    $__whileKey_18 = $__whileKeys_18[$__whileIndex_18];
    $account = $__whileItems_18[$__whileKey_18];
    ++$__whileIndex_18; ?><tr>
            <td class="name-cell"><?= e($account['full_name']) ?></td><td><?= e($account['username']) ?></td>
            <td><?= e($account['role'] === 'wali' ? 'Wali kelas' : ucfirst($account['role'])) ?></td>
            <td><?= e($account['employee_number'] ?? '-') ?></td>
            <td><span class="badge <?= (int) $account['is_active'] === 1 ? 'green' : 'red' ?>"><?= (int) $account['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?></span></td>
        </tr><?php endwhile; ?>
        </tbody></table></div>
    </section>
<?php elseif ($tab === 'backup'): ?>
    <div class="page-heading"><div><h2>Backup Restore</h2><p>Cadangkan atau pulihkan data aplikasi.</p></div></div>
    <div class="grid-2">
        <section class="panel"><div class="panel-head"><div><h3>Buat backup</h3><p>Unduh data aplikasi dalam format JSON.</p></div></div>
            <p class="muted">File mencakup data akun, siswa, kelas, nilai, dan rapor. Simpan file dengan aman karena memuat data pribadi dan hash kata sandi.</p>
            <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="download_backup"><input type="hidden" name="return_tab" value="backup"><button class="button primary">Unduh backup</button></form>
        </section>
        <section class="panel"><div class="panel-head"><div><h3>Pulihkan backup</h3><p>Restore akan mengganti seluruh data aplikasi saat ini.</p></div></div>
            <div class="alert error">Pastikan membuat backup terlebih dahulu. File harus berasal dari aplikasi RDM dengan struktur database yang sama. Proses ini hanya dapat dilakukan oleh operator yang juga tersimpan aktif di dalam backup.</div>
            <form method="post" enctype="multipart/form-data" class="form-stack">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="restore_backup"><input type="hidden" name="return_tab" value="backup">
                <label>File backup JSON<input type="file" name="backup_file" accept="application/json,.json" required></label>
                <label>Ketik RESTORE untuk konfirmasi<input name="confirm_restore" autocomplete="off" required></label>
                <button class="button danger">Pulihkan dan ganti data</button>
            </form>
        </section>
    </div>
<?php elseif ($tab === 'students'): ?>
    <?php
    $studentGradeFilter = (string) ($_GET['grade_level'] ?? 'all');
    if (!in_array($studentGradeFilter, ['all', '7', '8', '9'], true)) {
        $studentGradeFilter = 'all';
    }
    $studentClassFilter = (int) ($_GET['class_id'] ?? 0);
    $studentSql = 'SELECT s.id, s.user_id, s.nis, s.nisn, s.full_name, s.gender, s.birth_place, s.birth_date,
                          s.photo_path, s.class_id, s.status, c.class_name, c.grade_level, u.username, u.is_active
         FROM students s JOIN classes c ON c.id = s.class_id
         LEFT JOIN users u ON u.id = s.user_id
         WHERE s.status = \'active\'';
    $studentParams = [];
    if ($studentGradeFilter !== 'all') {
        $studentSql .= ' AND c.grade_level = :grade_level';
        $studentParams['grade_level'] = (int) $studentGradeFilter;
    }
    if ($studentClassFilter > 0) {
        $studentSql .= ' AND c.id = :class_id';
        $studentParams['class_id'] = $studentClassFilter;
    }
    $studentSql .= ' ORDER BY c.grade_level, c.class_name, s.full_name';
    $studentStatement = $pdo->prepare($studentSql);
    $studentStatement->execute($studentParams);
    $students = $studentStatement->fetchAll();
    ?>
    <div class="page-heading student-page-heading">
        <div><h2>Data Siswa</h2><p>Master Data · <?= count($students) ?> siswa aktif</p></div>
        <div class="class-management-actions">
            <button type="button" class="button primary" data-open-dialog="student-create-dialog">Tambah Siswa</button>
        </div>
    </div>
    <section class="panel student-table-panel">
        <div class="student-filters class-no-print">
            <label>Tingkat<select id="student-grade-filter" data-filter-class="student-class-filter">
                <option value="all" <?= $studentGradeFilter === 'all' ? 'selected' : '' ?>>Semua Tingkat</option>
                <?php $__whileItems_19 = (
$gradeLabels
);
$__whileKeys_19 = array_keys($__whileItems_19);
$__whileIndex_19 = 0;
while ($__whileIndex_19 < count($__whileKeys_19)) :
    $__whileKey_19 = $__whileKeys_19[$__whileIndex_19];
    $gradeValue = $__whileKey_19;
    $gradeLabel = $__whileItems_19[$gradeValue];
    ++$__whileIndex_19; ?>
                    <option value="<?= $gradeValue ?>" <?= $studentGradeFilter === (string) $gradeValue ? 'selected' : '' ?>><?= e($gradeLabel) ?></option>
                <?php endwhile; ?>
            </select></label>
            <label>Kelas<select id="student-class-filter" data-filter-grade="student-grade-filter">
                <option value="all">Semua Kelas</option>
                <?php $__whileItems_20 = (
$classes
);
$__whileKeys_20 = array_keys($__whileItems_20);
$__whileIndex_20 = 0;
while ($__whileIndex_20 < count($__whileKeys_20)) :
    $__whileKey_20 = $__whileKeys_20[$__whileIndex_20];
    $class = $__whileItems_20[$__whileKey_20];
    ++$__whileIndex_20; ?>
                    <option value="<?= (int) $class['id'] ?>" data-grade="<?= (int) $class['grade_level'] ?>" <?= (int) $class['id'] === $studentClassFilter ? 'selected' : '' ?>><?= e($class['class_name']) ?></option>
                <?php endwhile; ?>
            </select></label>
            <button class="button outline" type="button" id="apply-student-filter">Tampilkan</button>
        </div>
        <div class="class-table-tools student-table-tools class-no-print" data-table-tools="student-data">
            <div class="class-table-actions">
                <button class="class-tool-button" type="button" data-table-copy="student-data">Copy</button>
                <button class="class-tool-button" type="button" data-table-print="student-data">Print</button>
                <button class="class-tool-button" type="button" data-table-export="student-data">Excel</button>
                <label>Show <select data-table-size="student-data"><?php $__whileItems_21 = (
[10, 25, 50, 100]
);
$__whileKeys_21 = array_keys($__whileItems_21);
$__whileIndex_21 = 0;
while ($__whileIndex_21 < count($__whileKeys_21)) :
    $__whileKey_21 = $__whileKeys_21[$__whileIndex_21];
    $size = $__whileItems_21[$__whileKey_21];
    ++$__whileIndex_21; ?><option value="<?= $size ?>"><?= $size ?></option><?php endwhile; ?></select> entries</label>
            </div>
            <label class="class-search">Search: <input type="search" data-table-search="student-data" autocomplete="off"></label>
        </div>
        <div class="table-wrap"><table class="subject-data-table student-data-table" id="student-data">
            <thead><tr>
                <th scope="col" data-sort-column="0" aria-sort="none" tabindex="0">No</th>
                <th scope="col" data-sort-column="1" aria-sort="none" tabindex="0">Foto</th>
                <th scope="col" data-sort-column="2" aria-sort="none" tabindex="0">NIS</th>
                <th scope="col" data-sort-column="3" aria-sort="none" tabindex="0">NISN</th>
                <th scope="col" data-sort-column="4" aria-sort="none" tabindex="0">Nama</th>
                <th scope="col" data-sort-column="5" aria-sort="none" tabindex="0">L/P</th>
                <th scope="col" data-sort-column="6" aria-sort="none" tabindex="0">TTL</th>
                <th scope="col" data-sort-column="7" aria-sort="none" tabindex="0">Password</th>
                <th scope="col" data-sort-column="8" aria-sort="none" tabindex="0">Status</th>
                <th scope="col">Aksi</th>
            </tr></thead><tbody>
            <?php $__whileItems_22 = (
$students
);
$__whileKeys_22 = array_keys($__whileItems_22);
$__whileIndex_22 = 0;
while ($__whileIndex_22 < count($__whileKeys_22)) :
    $__whileKey_22 = $__whileKeys_22[$__whileIndex_22];
    $index = $__whileKey_22;
    $student = $__whileItems_22[$index];
    ++$__whileIndex_22; ?>
                <?php $studentPhoto = student_photo_url(
                    is_string($student['photo_path']) ? $student['photo_path'] : null,
                    (string) $student['gender']
                ); ?>
                <tr data-table-row>
                    <td data-row-number><?= $index + 1 ?></td>
                    <td><?php if ($studentPhoto !== null): ?><img class="student-table-photo" src="<?= e($studentPhoto) ?>" alt="Foto <?= e($student['full_name']) ?>"><?php else: ?><span class="student-photo-placeholder" aria-label="Foto belum tersedia"></span><?php endif; ?></td>
                    <td><?= e($student['nis']) ?></td><td><?= e($student['nisn'] ?? '-') ?></td>
                    <td class="name-cell"><?= e($student['full_name']) ?></td><td><?= e($student['gender']) ?></td>
                    <td><?= e(teacher_birth_label((string) $student['birth_place'], $student['birth_date'] !== null ? (string) $student['birth_date'] : null)) ?></td>
                    <td data-export-value="••••••••"><span class="student-password-mask" aria-label="Kata sandi tersimpan sebagai hash">••••••••</span></td>
                    <td><span class="badge <?= (int) ($student['is_active'] ?? 0) === 1 ? 'green' : 'amber' ?>"><?= (int) ($student['is_active'] ?? 0) === 1 ? 'Aktif' : 'Akun nonaktif' ?></span></td>
                    <td><div class="student-row-actions">
                        <button type="button" class="student-edit-button" data-open-dialog="student-edit-<?= (int) $student['id'] ?>">Edit</button>
                        <a class="student-move-button" href="index.php?tab=student-transfer&amp;class_id=<?= (int) $student['class_id'] ?>&amp;student_id=<?= (int) $student['id'] ?>">Mutasi</a>
                        <form method="post" onsubmit="return confirm('Hapus data siswa ini? Siswa yang sudah memiliki riwayat akademik tidak dapat dihapus.')">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="delete_student">
                            <input type="hidden" name="return_tab" value="students">
                            <input type="hidden" name="student_id" value="<?= (int) $student['id'] ?>">
                            <button type="submit" class="student-delete-button">Hapus</button>
                        </form>
                    </div></td>
                </tr>
            <?php endwhile; ?>
            <tr class="subject-empty-row" data-table-empty hidden><td colspan="10">Tidak ada data siswa yang sesuai.</td></tr>
            </tbody>
        </table></div>
        <div class="class-table-footer class-no-print">
            <span data-table-status="student-data" aria-live="polite"></span>
            <nav class="class-pagination" data-table-pages="student-data" aria-label="Navigasi daftar siswa"></nav>
        </div>
    </section>
    <dialog class="class-dialog student-dialog" id="student-create-dialog">
        <div class="class-dialog-head"><div><h3>Tambah Siswa</h3><p>Buat data siswa dan akun rapor lokal.</p></div><button type="button" class="student-dialog-close" data-close-student-dialog>×</button></div>
        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="create_student"><input type="hidden" name="return_tab" value="students">
            <input type="hidden" name="return_grade_level" value="<?= e($studentGradeFilter) ?>"><input type="hidden" name="return_class_id" value="<?= $studentClassFilter ?>">
            <div class="form-grid">
                <label>Nama lengkap<input name="full_name" maxlength="120" required></label>
                <label>NIS<input name="nis" maxlength="30" required></label>
                <label>NISN<input name="nisn" maxlength="30"></label>
                <label>Jenis kelamin<select name="gender"><option value="L">Laki-laki</option><option value="P">Perempuan</option></select></label>
                <label>Tempat lahir<input name="birth_place" maxlength="100"></label>
                <label>Tanggal lahir<input type="date" name="birth_date"></label>
                <label>Rombongan belajar<select name="class_id" required><option value="">Pilih kelas</option><?php $__whileItems_23 = (
$classes
);
$__whileKeys_23 = array_keys($__whileItems_23);
$__whileIndex_23 = 0;
while ($__whileIndex_23 < count($__whileKeys_23)) :
    $__whileKey_23 = $__whileKeys_23[$__whileIndex_23];
    $class = $__whileItems_23[$__whileKey_23];
    ++$__whileIndex_23; ?><option value="<?= (int) $class['id'] ?>"><?= e($class['class_name']) ?> · Tingkat <?= e($gradeLabels[(int) $class['grade_level']] ?? $class['grade_level']) ?></option><?php endwhile; ?></select></label>
                <label>Foto (JPG/PNG/WebP, maks. 2 MB)<input type="file" name="student_photo" accept="image/jpeg,image/png,image/webp"></label>
                <label>Nama pengguna<input name="username" maxlength="40" autocomplete="username" required></label>
                <label>Kata sandi awal<input type="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
            </div>
            <div class="form-actions"><button class="button primary">Simpan siswa</button><button type="button" class="button outline" data-close-student-dialog>Batal</button></div>
        </form>
    </dialog>
    <?php $__whileItems_24 = (
$students
);
$__whileKeys_24 = array_keys($__whileItems_24);
$__whileIndex_24 = 0;
while ($__whileIndex_24 < count($__whileKeys_24)) :
    $__whileKey_24 = $__whileKeys_24[$__whileIndex_24];
    $student = $__whileItems_24[$__whileKey_24];
    ++$__whileIndex_24; ?>
        <?php $studentPhoto = student_photo_url(
            is_string($student['photo_path']) ? $student['photo_path'] : null,
            (string) $student['gender']
        ); ?>
        <dialog class="class-dialog student-dialog" id="student-edit-<?= (int) $student['id'] ?>">
            <div class="class-dialog-head"><div><h3>Edit Data Siswa</h3><p>Perbarui profil dan akun siswa.</p></div><button type="button" class="student-dialog-close" data-close-student-dialog>×</button></div>
            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="update_student"><input type="hidden" name="return_tab" value="students"><input type="hidden" name="student_id" value="<?= (int) $student['id'] ?>">
                <input type="hidden" name="return_grade_level" value="<?= e($studentGradeFilter) ?>"><input type="hidden" name="return_class_id" value="<?= $studentClassFilter ?>">
                <div class="student-edit-layout"><div class="student-edit-photo">
                    <?php if ($studentPhoto !== null): ?><img class="student-table-photo" src="<?= e($studentPhoto) ?>" alt="Foto <?= e($student['full_name']) ?>"><?php else: ?><span class="student-photo-placeholder"></span><?php endif; ?>
                    <label>Ganti foto<input type="file" name="student_photo" accept="image/jpeg,image/png,image/webp"></label>
                </div><div class="form-grid">
                    <label>Nama lengkap<input name="full_name" maxlength="120" value="<?= e($student['full_name']) ?>" required></label>
                    <label>NIS<input name="nis" maxlength="30" value="<?= e($student['nis']) ?>" required></label>
                    <label>NISN<input name="nisn" maxlength="30" value="<?= e($student['nisn'] ?? '') ?>"></label>
                    <?php if ($student['user_id'] !== null): ?><label>Nama pengguna<input name="username" maxlength="40" value="<?= e($student['username']) ?>" required></label><?php endif; ?>
                    <label>Jenis kelamin<select name="gender"><option value="L" <?= $student['gender'] === 'L' ? 'selected' : '' ?>>Laki-laki</option><option value="P" <?= $student['gender'] === 'P' ? 'selected' : '' ?>>Perempuan</option></select></label>
                    <label>Tempat lahir<input name="birth_place" maxlength="100" value="<?= e($student['birth_place']) ?>"></label>
                    <label>Tanggal lahir<input type="date" name="birth_date" value="<?= e($student['birth_date'] ?? '') ?>"></label>
                    <label class="span-2">Kata sandi baru (opsional)<input type="password" name="new_password" minlength="8" maxlength="72" autocomplete="new-password"></label>
                </div></div>
                <div class="form-actions"><button class="button primary">Simpan perubahan</button><button type="button" class="button outline" data-close-student-dialog>Batal</button></div>
            </form>
        </dialog>
    <?php endwhile; ?>
<?php elseif ($tab === 'student-promotion' || $tab === 'student-transfer'): ?>
    <?php
    $movementType = $tab === 'student-promotion' ? 'promotion' : 'transfer';
    $sourceClassId = (int) ($_GET['class_id'] ?? 0);
    $sourceGrade = 0;
    $__whileItems_25 = (
$classes
    );
    $__whileKeys_25 = array_keys($__whileItems_25);
    $__whileIndex_25 = 0;
    while ($__whileIndex_25 < count($__whileKeys_25)) {
        $__whileKey_25 = $__whileKeys_25[$__whileIndex_25];
        $class = $__whileItems_25[$__whileKey_25];
        ++$__whileIndex_25;
        if ((int) $class['id'] === $sourceClassId) {
            $sourceGrade = (int) $class['grade_level'];
            break;
        }
    }
    $sourceGradeFilter = (string) ($_GET['source_grade_level'] ?? ($sourceGrade > 0 ? (string) $sourceGrade : 'all'));
    if (!in_array($sourceGradeFilter, ['all', '7', '8', '9'], true)) {
        $sourceGradeFilter = 'all';
    }
    if ($sourceClassId > 0 && $sourceGradeFilter !== 'all'
        && (int) $sourceGradeFilter !== $sourceGrade) {
        $sourceClassId = 0;
        $sourceGrade = 0;
    }
    $effectiveSourceGrade = $sourceGrade > 0 ? $sourceGrade : (int) $sourceGradeFilter;
    $defaultTargetGrade = $movementType === 'promotion'
        ? min(9, max(7, $effectiveSourceGrade > 0 ? $effectiveSourceGrade + 1 : 8))
        : ($effectiveSourceGrade > 0 ? $effectiveSourceGrade : 7);
    $targetGradeRaw = (string) ($_GET['target_grade_level'] ?? (string) $defaultTargetGrade);
    $targetGrade = in_array($targetGradeRaw, ['7', '8', '9'], true) ? (int) $targetGradeRaw : $defaultTargetGrade;
    $targetClassId = (int) ($_GET['target_class_id'] ?? 0);
    $selectedStudentId = (int) ($_GET['student_id'] ?? 0);
    $studentQuery = 'SELECT s.id, s.nis, s.nisn, s.full_name, s.gender, c.class_name, c.grade_level
                     FROM students s JOIN classes c ON c.id = s.class_id
                     WHERE s.status = \'active\'';
    if ($sourceClassId > 0) {
        $studentQuery .= ' AND c.id = ' . $sourceClassId;
    } else {
        $studentQuery .= ' AND 1 = 0';
    }
    $studentQuery .= ' ORDER BY c.grade_level, c.class_name, s.full_name';
    $movementStudents = $pdo->query($studentQuery)->fetchAll();
    // Kelas akhir (IX): tampilkan proses kelulusan. Di Pindah Kelas, pindah rombel tetap tersedia lewat mode=move.
    $isFinalClass = $sourceGrade === 9;
    $moveMode = $movementType === 'transfer' && ($_GET['mode'] ?? '') === 'move';
    $isGraduation = $isFinalClass && !$moveMode;
    $reportedStudentIds = [];
    $classAlumni = [];
    if ($isGraduation) {
        $reportStatement = $pdo->prepare('SELECT student_id FROM report_cards WHERE academic_period = :period');
        $reportStatement->execute(['period' => $activePeriod]);
        $reportedStudentIds = array_flip($reportStatement->fetchAll(PDO::FETCH_COLUMN));
        $alumniStatement = $pdo->prepare(
            'SELECT nis, nisn, full_name, graduation_year FROM students
             WHERE class_id = :class_id AND status = \'alumni\'
             ORDER BY graduation_year DESC, full_name'
        );
        $alumniStatement->execute(['class_id' => $sourceClassId]);
        $classAlumni = $alumniStatement->fetchAll();
    }
    $targetClasses = array_values(array_filter($classes, static function (array $class) use ($targetGrade): bool {
        return (int) $class['grade_level'] === $targetGrade;
    }));
    $targetClassExists = false;
    $__whileItems_26 = (
$targetClasses
    );
    $__whileKeys_26 = array_keys($__whileItems_26);
    $__whileIndex_26 = 0;
    while ($__whileIndex_26 < count($__whileKeys_26)) {
        $__whileKey_26 = $__whileKeys_26[$__whileIndex_26];
        $class = $__whileItems_26[$__whileKey_26];
        ++$__whileIndex_26;
        if ((int) $class['id'] === $targetClassId) {
            $targetClassExists = true;
            break;
        }
    }
    if (!$targetClassExists) {
        $targetClassId = 0;
    }
    $targetStudents = [];
    if ($targetClassId > 0) {
        $targetStudentStatement = $pdo->prepare(
            'SELECT s.id, s.nis, s.nisn, s.full_name, s.gender
             FROM students s WHERE s.class_id = :class_id AND s.status = \'active\'
             ORDER BY s.full_name'
        );
        $targetStudentStatement->execute(['class_id' => $targetClassId]);
        $targetStudents = $targetStudentStatement->fetchAll();
    }
    ?>
    <div class="page-heading student-page-heading"><div><h2><?= $movementType === 'promotion' ? 'Kenaikan Kelas' : 'Pindah Kelas' ?></h2></div></div>
    <form method="get" class="student-movement-filters class-no-print">
        <input type="hidden" name="tab" value="<?= e($tab) ?>">
        <label>Tingkat asal<select name="source_grade_level"><option value="all" <?= $sourceGradeFilter === 'all' ? 'selected' : '' ?>>Pilih tingkat</option><?php $__whileItems_27 = (
$gradeLabels
);
$__whileKeys_27 = array_keys($__whileItems_27);
$__whileIndex_27 = 0;
while ($__whileIndex_27 < count($__whileKeys_27)) :
    $__whileKey_27 = $__whileKeys_27[$__whileIndex_27];
    $gradeValue = $__whileKey_27;
    $gradeLabel = $__whileItems_27[$gradeValue];
    ++$__whileIndex_27; ?><option value="<?= $gradeValue ?>" <?= $sourceGradeFilter === (string) $gradeValue ? 'selected' : '' ?>><?= e($gradeLabel) ?></option><?php endwhile; ?></select></label>
        <label>Kelas asal<select name="class_id" data-source-grade-filter="source_grade_level"><option value="">Pilih kelas asal</option><?php $__whileItems_28 = (
$classes
);
$__whileKeys_28 = array_keys($__whileItems_28);
$__whileIndex_28 = 0;
while ($__whileIndex_28 < count($__whileKeys_28)) :
    $__whileKey_28 = $__whileKeys_28[$__whileIndex_28];
    $class = $__whileItems_28[$__whileKey_28];
    ++$__whileIndex_28; ?><option value="<?= (int) $class['id'] ?>" data-grade="<?= (int) $class['grade_level'] ?>" <?= (int) $class['id'] === $sourceClassId ? 'selected' : '' ?>><?= e($class['class_name']) ?></option><?php endwhile; ?></select></label>
        <?php if (!$isGraduation): ?><label>Tingkat tujuan<select name="target_grade_level"><?php $__whileItems_29 = (
$gradeLabels
);
$__whileKeys_29 = array_keys($__whileItems_29);
$__whileIndex_29 = 0;
while ($__whileIndex_29 < count($__whileKeys_29)) :
    $__whileKey_29 = $__whileKeys_29[$__whileIndex_29];
    $gradeValue = $__whileKey_29;
    $gradeLabel = $__whileItems_29[$gradeValue];
    ++$__whileIndex_29; ?><option value="<?= $gradeValue ?>" <?= $targetGrade === $gradeValue ? 'selected' : '' ?>><?= e($gradeLabel) ?></option><?php endwhile; ?></select></label>
        <label>Kelas tujuan<select name="target_class_id"><option value="">Pilih kelas tujuan</option><?php $__whileItems_30 = (
$classes
);
$__whileKeys_30 = array_keys($__whileItems_30);
$__whileIndex_30 = 0;
while ($__whileIndex_30 < count($__whileKeys_30)) :
    $__whileKey_30 = $__whileKeys_30[$__whileIndex_30];
    $class = $__whileItems_30[$__whileKey_30];
    ++$__whileIndex_30; ?><option value="<?= (int) $class['id'] ?>" data-grade="<?= (int) $class['grade_level'] ?>" <?= (int) $class['id'] === $targetClassId ? 'selected' : '' ?>><?= e($class['class_name']) ?></option><?php endwhile; ?></select></label><?php endif; ?>
        <?php if ($moveMode): ?><input type="hidden" name="mode" value="move"><?php endif; ?>
        <input type="hidden" name="student_id" value="<?= $selectedStudentId ?>"><button class="button outline">Tampilkan</button>
    </form>
    <?php if ($isFinalClass && $movementType === 'transfer'): ?>
        <div class="student-mode-switch class-no-print">
            <a class="button <?= $isGraduation ? 'primary' : 'outline' ?>" href="index.php?tab=student-transfer&amp;class_id=<?= $sourceClassId ?>">Kelulusan (ke Alumni)</a>
            <a class="button <?= $moveMode ? 'primary' : 'outline' ?>" href="index.php?tab=student-transfer&amp;class_id=<?= $sourceClassId ?>&amp;mode=move">Pindah rombel IX</a>
        </div>
    <?php endif; ?>
    <?php if ($isGraduation): ?>
    <form method="post" class="student-movement-form" data-graduation-form>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="graduate_students"><input type="hidden" name="return_tab" value="<?= e($tab) ?>">
        <input type="hidden" name="source_class_id" value="<?= $sourceClassId ?>"><input type="hidden" name="return_class_id" value="<?= $sourceClassId ?>"><input type="hidden" name="return_source_grade_level" value="9">
        <div class="student-movement-grid">
            <section class="panel student-movement-panel">
                <div class="panel-head"><div><h3>Siswa Kelas Akhir (IX)</h3></div></div>
                <div class="class-table-tools student-table-tools class-no-print" data-table-tools="movement-source">
                    <div class="class-table-actions"><label>Show <select data-table-size="movement-source"><?php $__whileItems_31 = (
[10, 25, 50, 100]
);
$__whileKeys_31 = array_keys($__whileItems_31);
$__whileIndex_31 = 0;
while ($__whileIndex_31 < count($__whileKeys_31)) :
    $__whileKey_31 = $__whileKeys_31[$__whileIndex_31];
    $size = $__whileItems_31[$__whileKey_31];
    ++$__whileIndex_31; ?><option value="<?= $size ?>"><?= $size ?></option><?php endwhile; ?></select> entries</label></div>
                    <label class="class-search">Search: <input type="search" data-table-search="movement-source" autocomplete="off"></label>
                </div>
                <label class="student-check-all"><input type="checkbox" data-graduate-all> Pilih semua siswa di kelas ini (<?= count($movementStudents) ?>)</label>
                <div class="table-wrap"><table class="subject-data-table student-compact-table" id="movement-source">
                    <thead><tr><th>Pilih</th><th>NISN</th><th>Nama</th><th>L/P</th><th>Rapor</th><th>Keterangan</th></tr></thead><tbody>
                    <?php $__whileItems_32 = (
$movementStudents
);
$__whileKeys_32 = array_keys($__whileItems_32);
$__whileIndex_32 = 0;
while ($__whileIndex_32 < count($__whileKeys_32)) :
    $__whileKey_32 = $__whileKeys_32[$__whileIndex_32];
    $student = $__whileItems_32[$__whileKey_32];
    ++$__whileIndex_32; ?><tr data-table-row><td><input type="checkbox" name="student_ids[]" value="<?= (int) $student['id'] ?>" aria-label="Pilih <?= e($student['full_name']) ?>" <?= (int) $student['id'] === $selectedStudentId ? 'checked' : '' ?>></td><td><?= e($student['nisn'] ?? $student['nis']) ?></td><td class="name-cell"><?= e($student['full_name']) ?></td><td><?= e($student['gender']) ?></td><td><?php if (isset($reportedStudentIds[$student['id']])): ?><span class="badge green">Terbit</span><?php else: ?><span class="badge amber">Belum</span><?php endif; ?></td><td><span class="badge gray" data-graduation-label>Belum diproses</span></td></tr><?php endwhile; ?>
                    <tr class="subject-empty-row" data-table-empty hidden><td colspan="6">Tidak ada siswa yang cocok.</td></tr>
                    <?php if ($movementStudents === []): ?><tr class="subject-empty-row"><td colspan="6">Tidak ada siswa aktif di kelas ini.</td></tr><?php endif; ?>
                    </tbody></table></div>
                <div class="class-table-footer class-no-print"><span data-table-status="movement-source" aria-live="polite"></span><nav class="class-pagination" data-table-pages="movement-source"></nav></div>
                <div class="student-attention"><b>Perhatikan:</b><p>Centang siswa yang dinyatakan <b>lulus</b>; yang tidak dicentang tetap di kelas IX. Terbitkan rapor lebih dulu (menu Kirim Nilai), karena rapor alumni tidak bisa diterbitkan lagi dan akun siswanya dinonaktifkan. Kolom Rapor mengacu pada periode <?= e($activePeriod ?: '-') ?>.</p></div>
            </section>
            <section class="panel student-movement-panel">
                <div class="panel-head"><div><h3>Keterangan Kelulusan</h3></div></div>
                <label class="student-target-period">Periode kelulusan<select name="academic_period" required data-graduation-period><?php $__whileItems_33 = (
$periods
);
$__whileKeys_33 = array_keys($__whileItems_33);
$__whileIndex_33 = 0;
while ($__whileIndex_33 < count($__whileKeys_33)) :
    $__whileKey_33 = $__whileKeys_33[$__whileIndex_33];
    $periodOption = $__whileItems_33[$__whileKey_33];
    ++$__whileIndex_33; ?><option value="<?= e($periodOption) ?>" data-year="<?= e(school_year_from_period($periodOption) ?? '') ?>" <?= $periodOption === $activePeriod ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endwhile; ?></select></label>
                <p class="student-movement-period">Masuk alumni tahun ajaran: <span data-graduation-year><?= e(school_year_from_period($activePeriod) ?? '-') ?></span></p>
                <label class="student-target-period">Catatan<input name="note" maxlength="200" placeholder="Opsional, mis. nomor SK kelulusan"></label>
                <div class="table-wrap"><table class="subject-data-table student-compact-table">
                    <thead><tr><th>NISN</th><th>Alumni dari kelas ini</th><th>Keterangan</th></tr></thead><tbody>
                    <?php $__whileItems_34 = (
$classAlumni
);
$__whileKeys_34 = array_keys($__whileItems_34);
$__whileIndex_34 = 0;
while ($__whileIndex_34 < count($__whileKeys_34)) :
    $__whileKey_34 = $__whileKeys_34[$__whileIndex_34];
    $alumnus = $__whileItems_34[$__whileKey_34];
    ++$__whileIndex_34; ?><tr><td><?= e($alumnus['nisn'] ?? $alumnus['nis']) ?></td><td class="name-cell"><?= e($alumnus['full_name']) ?></td><td><span class="badge green">Lulus · <?= e($alumnus['graduation_year']) ?></span></td></tr><?php endwhile; ?>
                    <?php if ($classAlumni === []): ?><tr class="subject-empty-row"><td colspan="3">Belum ada alumni dari kelas ini.</td></tr><?php endif; ?>
                    </tbody></table></div>
            </section>
        </div>
        <div class="form-actions"><button class="button primary" <?= $movementStudents === [] ? 'disabled' : '' ?>>Luluskan siswa terpilih</button></div>
    </form>
    <?php else: ?>
    <form method="post" class="student-movement-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="move_students"><input type="hidden" name="return_tab" value="<?= e($tab) ?>"><input type="hidden" name="movement_type" value="<?= e($movementType) ?>">
            <input type="hidden" name="source_class_id" value="<?= $sourceClassId ?>"><?php if ($moveMode): ?><input type="hidden" name="return_mode" value="move"><?php endif; ?>
            <input type="hidden" name="return_class_id" value="<?= $sourceClassId ?>"><input type="hidden" name="return_source_grade_level" value="<?= e($sourceGradeFilter) ?>"><input type="hidden" name="return_target_grade_level" value="<?= $targetGrade ?>"><input type="hidden" name="return_target_class_id" value="<?= $targetClassId ?>"><input type="hidden" name="return_student_id" value="<?= $selectedStudentId ?>">
            <div class="student-movement-grid">
                <section class="panel student-movement-panel">
                    <div class="panel-head"><div><h3><?= $movementType === 'promotion' ? 'Tahun Ajaran Asal' : 'Kelas Asal' ?></h3></div></div>
                    <p class="student-movement-period"><?= e($activePeriod ?: 'Periode belum diatur') ?></p>
                    <div class="class-table-tools student-table-tools class-no-print" data-table-tools="movement-source">
                        <div class="class-table-actions"><label>Show <select data-table-size="movement-source"><?php $__whileItems_35 = (
[10, 25, 50, 100]
);
$__whileKeys_35 = array_keys($__whileItems_35);
$__whileIndex_35 = 0;
while ($__whileIndex_35 < count($__whileKeys_35)) :
    $__whileKey_35 = $__whileKeys_35[$__whileIndex_35];
    $size = $__whileItems_35[$__whileKey_35];
    ++$__whileIndex_35; ?><option value="<?= $size ?>"><?= $size ?></option><?php endwhile; ?></select> entries</label></div>
                        <label class="class-search">Search: <input type="search" data-table-search="movement-source" autocomplete="off"></label>
                    </div>
                    <div class="table-wrap"><table class="subject-data-table student-compact-table" id="movement-source">
                        <thead><tr><th>Pilih</th><th>NISN</th><th>Nama</th><th>L/P</th></tr></thead><tbody>
                        <?php $__whileItems_36 = (
$movementStudents
);
$__whileKeys_36 = array_keys($__whileItems_36);
$__whileIndex_36 = 0;
while ($__whileIndex_36 < count($__whileKeys_36)) :
    $__whileKey_36 = $__whileKeys_36[$__whileIndex_36];
    $student = $__whileItems_36[$__whileKey_36];
    ++$__whileIndex_36; ?><tr data-table-row><td><input type="checkbox" name="student_ids[]" value="<?= (int) $student['id'] ?>" aria-label="Pilih <?= e($student['full_name']) ?>" <?= (int) $student['id'] === $selectedStudentId ? 'checked' : '' ?>></td><td><?= e($student['nisn'] ?? $student['nis']) ?></td><td class="name-cell"><?= e($student['full_name']) ?></td><td><?= e($student['gender']) ?></td></tr><?php endwhile; ?>
                        <tr class="subject-empty-row" data-table-empty hidden><td colspan="4">Tidak ada siswa yang cocok.</td></tr>
                        <?php if ($movementStudents === []): ?><tr class="subject-empty-row"><td colspan="4">Pilih kelas asal untuk menampilkan siswa.</td></tr><?php endif; ?>
                        </tbody></table></div>
                    <div class="class-table-footer class-no-print"><span data-table-status="movement-source" aria-live="polite"></span><nav class="class-pagination" data-table-pages="movement-source"></nav></div>
                    <?php if ($movementType === 'promotion'): ?><div class="student-attention"><b>Perhatikan:</b><p>Pilih kelas asal dan siswa yang akan dinaikkan. Tujuan harus tingkat berikutnya.</p></div><?php endif; ?>
                </section>
                <section class="panel student-movement-panel">
                    <div class="panel-head"><div><h3><?= $movementType === 'promotion' ? 'Tahun Ajaran Tujuan' : 'Kelas Tujuan' ?></h3></div></div>
                    <label class="student-target-period">Periode<select name="academic_period" required><?php $__whileItems_37 = (
$periods
);
$__whileKeys_37 = array_keys($__whileItems_37);
$__whileIndex_37 = 0;
while ($__whileIndex_37 < count($__whileKeys_37)) :
    $__whileKey_37 = $__whileKeys_37[$__whileIndex_37];
    $periodOption = $__whileItems_37[$__whileKey_37];
    ++$__whileIndex_37; ?><option value="<?= e($periodOption) ?>" <?= $periodOption === $activePeriod ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endwhile; ?></select></label>
                    <label class="student-target-period">Catatan<input name="note" maxlength="255" placeholder="Opsional"></label>
                    <div class="class-table-tools student-table-tools class-no-print" data-table-tools="movement-target">
                        <div class="class-table-actions"><label>Show <select data-table-size="movement-target"><?php $__whileItems_38 = (
[10, 25, 50, 100]
);
$__whileKeys_38 = array_keys($__whileItems_38);
$__whileIndex_38 = 0;
while ($__whileIndex_38 < count($__whileKeys_38)) :
    $__whileKey_38 = $__whileKeys_38[$__whileIndex_38];
    $size = $__whileItems_38[$__whileKey_38];
    ++$__whileIndex_38; ?><option value="<?= $size ?>"><?= $size ?></option><?php endwhile; ?></select> entries</label></div>
                        <label class="class-search">Search: <input type="search" data-table-search="movement-target" autocomplete="off"></label>
                    </div>
                    <div class="table-wrap"><table class="subject-data-table student-compact-table" id="movement-target">
                        <thead><tr><th>NISN</th><th>Nama</th><th>L/P</th></tr></thead><tbody>
                        <?php $__whileItems_39 = (
$targetStudents
);
$__whileKeys_39 = array_keys($__whileItems_39);
$__whileIndex_39 = 0;
while ($__whileIndex_39 < count($__whileKeys_39)) :
    $__whileKey_39 = $__whileKeys_39[$__whileIndex_39];
    $student = $__whileItems_39[$__whileKey_39];
    ++$__whileIndex_39; ?><tr data-table-row><td><?= e($student['nisn'] ?? $student['nis']) ?></td><td class="name-cell"><?= e($student['full_name']) ?></td><td><?= e($student['gender']) ?></td></tr><?php endwhile; ?>
                        <tr class="subject-empty-row" data-table-empty hidden><td colspan="3">Tidak ada siswa di kelas tujuan.</td></tr>
                        <?php if ($targetClassId === 0): ?><tr class="subject-empty-row"><td colspan="3">Pilih kelas tujuan untuk melihat daftar siswa.</td></tr><?php endif; ?>
                        </tbody></table></div>
                    <div class="class-table-footer class-no-print"><span data-table-status="movement-target" aria-live="polite"></span><nav class="class-pagination" data-table-pages="movement-target"></nav></div>
                    <?php if ($movementType === 'transfer'): ?><div class="student-attention"><b>Perhatikan:</b><p>Pilih kelas asal, siswa, dan kelas tujuan. Setiap mutasi disimpan dalam riwayat.</p></div><?php endif; ?>
                </section>
            </div>
            <label class="student-destination-select">Kelas tujuan<select name="destination_class_id" required><option value="">Pilih kelas tujuan</option><?php $__whileItems_40 = (
$targetClasses
);
$__whileKeys_40 = array_keys($__whileItems_40);
$__whileIndex_40 = 0;
while ($__whileIndex_40 < count($__whileKeys_40)) :
    $__whileKey_40 = $__whileKeys_40[$__whileIndex_40];
    $class = $__whileItems_40[$__whileKey_40];
    ++$__whileIndex_40; ?><option value="<?= (int) $class['id'] ?>" <?= (int) $class['id'] === $targetClassId ? 'selected' : '' ?>><?= e($class['class_name']) ?> · <?= e($gradeLabels[(int) $class['grade_level']] ?? $class['grade_level']) ?></option><?php endwhile; ?></select></label>
            <div class="form-actions"><button class="button primary"><?= $movementType === 'promotion' ? 'Naikkan siswa terpilih' : 'Pindahkan siswa terpilih' ?></button></div>
    </form>
    <?php endif; ?>
<?php elseif ($tab === 'student-history'): ?>
    <?php
    $historySearch = trim((string) ($_GET['q'] ?? ''));
    $historyStudentId = (int) ($_GET['student_id'] ?? 0);
    $historyStudentSql = 'SELECT id, nis, nisn, full_name, gender, status FROM students';
    $historyStudentParams = [];
    if ($historySearch !== '') {
        $historyStudentSql .= ' WHERE nis LIKE :nis OR nisn LIKE :nisn OR full_name LIKE :name';
        $historyStudentParams = [
            'nis' => '%' . $historySearch . '%',
            'nisn' => '%' . $historySearch . '%',
            'name' => '%' . $historySearch . '%',
        ];
    }
    $historyStudentSql .= ' ORDER BY full_name LIMIT 200';
    $historyStudentStatement = $pdo->prepare($historyStudentSql);
    $historyStudentStatement->execute($historyStudentParams);
    $historyStudents = $historyStudentStatement->fetchAll();
    $selectedHistoryStudent = null;
    $__whileItems_41 = (
$historyStudents
    );
    $__whileKeys_41 = array_keys($__whileItems_41);
    $__whileIndex_41 = 0;
    while ($__whileIndex_41 < count($__whileKeys_41)) {
        $__whileKey_41 = $__whileKeys_41[$__whileIndex_41];
        $historyStudent = $__whileItems_41[$__whileKey_41];
        ++$__whileIndex_41;
        if ((int) $historyStudent['id'] === $historyStudentId) {
            $selectedHistoryStudent = $historyStudent;
            break;
        }
    }
    if ($selectedHistoryStudent === null && $historySearch !== '' && count($historyStudents) === 1) {
        $selectedHistoryStudent = $historyStudents[0];
        $historyStudentId = (int) $selectedHistoryStudent['id'];
    }
    $movementRows = [];
    if ($selectedHistoryStudent !== null) {
        $movementStatement = $pdo->prepare(
            'SELECT m.movement_type, m.academic_period, m.note, m.created_at,
                    source_class.class_name AS from_class, destination_class.class_name AS to_class,
                    u.full_name AS operator_name
         FROM student_movements m
         LEFT JOIN classes source_class ON source_class.id = m.from_class_id
         LEFT JOIN classes destination_class ON destination_class.id = m.to_class_id
         LEFT JOIN users u ON u.id = m.changed_by
         WHERE m.student_id = :student_id
         ORDER BY m.created_at DESC, m.id DESC'
        );
        $movementStatement->execute(['student_id' => $historyStudentId]);
        $movementRows = $movementStatement->fetchAll();
    }
    ?>
    <div class="page-heading student-page-heading"><div><h2>Riwayat Siswa</h2></div></div>
    <form method="get" class="student-history-search"><input type="hidden" name="tab" value="student-history"><input name="q" value="<?= e($historySearch) ?>" placeholder="Masukkan NIS, NISN atau nama siswa ..." autocomplete="off"><button class="button primary">Cari</button></form>
    <div class="student-history-grid">
        <section class="panel student-history-panel"><div class="panel-head"><div><h3>Data Siswa</h3></div></div>
            <div class="class-table-tools student-table-tools class-no-print" data-table-tools="history-students"><div class="class-table-actions"><label>Show <select data-table-size="history-students"><?php $__whileItems_42 = (
[10, 25, 50, 100]
);
$__whileKeys_42 = array_keys($__whileItems_42);
$__whileIndex_42 = 0;
while ($__whileIndex_42 < count($__whileKeys_42)) :
    $__whileKey_42 = $__whileKeys_42[$__whileIndex_42];
    $size = $__whileItems_42[$__whileKey_42];
    ++$__whileIndex_42; ?><option value="<?= $size ?>"><?= $size ?></option><?php endwhile; ?></select> entries</label></div><label class="class-search">Search: <input type="search" data-table-search="history-students" autocomplete="off"></label></div>
            <div class="table-wrap"><table class="subject-data-table student-compact-table" id="history-students"><thead><tr><th>NIS</th><th>NISN</th><th>Nama</th><th>L/P</th></tr></thead><tbody>
            <?php $__whileItems_43 = (
$historyStudents
);
$__whileKeys_43 = array_keys($__whileItems_43);
$__whileIndex_43 = 0;
while ($__whileIndex_43 < count($__whileKeys_43)) :
    $__whileKey_43 = $__whileKeys_43[$__whileIndex_43];
    $student = $__whileItems_43[$__whileKey_43];
    ++$__whileIndex_43; ?><tr data-table-row class="<?= (int) $student['id'] === $historyStudentId ? 'student-selected-row' : '' ?>"><td><a href="index.php?tab=student-history&amp;q=<?= rawurlencode($historySearch) ?>&amp;student_id=<?= (int) $student['id'] ?>"><?= e($student['nis']) ?></a></td><td><?= e($student['nisn'] ?? '-') ?></td><td class="name-cell"><?= e($student['full_name']) ?></td><td><?= e($student['gender']) ?></td></tr><?php endwhile; ?>
            <tr class="subject-empty-row" data-table-empty hidden><td colspan="4">Tidak ada siswa yang cocok.</td></tr>
            <?php if ($historyStudents === []): ?><tr class="subject-empty-row"><td colspan="4">Siswa tidak ditemukan.</td></tr><?php endif; ?>
            </tbody></table></div>
            <div class="class-table-footer class-no-print"><span data-table-status="history-students" aria-live="polite"></span><nav class="class-pagination" data-table-pages="history-students"></nav></div>
        </section>
        <section class="panel student-history-panel"><div class="panel-head"><div><h3>Data Riwayat<?= $selectedHistoryStudent ? ' · ' . e($selectedHistoryStudent['full_name']) : '' ?></h3></div></div>
            <div class="class-table-tools student-table-tools class-no-print" data-table-tools="history-movements"><div class="class-table-actions"><label>Show <select data-table-size="history-movements"><?php $__whileItems_44 = (
[10, 25, 50, 100]
);
$__whileKeys_44 = array_keys($__whileItems_44);
$__whileIndex_44 = 0;
while ($__whileIndex_44 < count($__whileKeys_44)) :
    $__whileKey_44 = $__whileKeys_44[$__whileIndex_44];
    $size = $__whileItems_44[$__whileKey_44];
    ++$__whileIndex_44; ?><option value="<?= $size ?>"><?= $size ?></option><?php endwhile; ?></select> entries</label></div><label class="class-search">Search: <input type="search" data-table-search="history-movements" autocomplete="off"></label></div>
            <div class="table-wrap"><table class="subject-data-table student-compact-table" id="history-movements"><thead><tr><th>Tahun Ajaran</th><th>Semester</th><th>Kelas</th><th>Jenis</th></tr></thead><tbody>
            <?php $__whileItems_45 = (
$movementRows
);
$__whileKeys_45 = array_keys($__whileItems_45);
$__whileIndex_45 = 0;
while ($__whileIndex_45 < count($__whileKeys_45)) :
    $__whileKey_45 = $__whileKeys_45[$__whileIndex_45];
    $row = $__whileItems_45[$__whileKey_45];
    ++$__whileIndex_45; ?><?php $periodParts = explode(' - ', (string) $row['academic_period'], 2); ?>
                <tr data-table-row><td><?= e($periodParts[0] ?? $row['academic_period']) ?></td><td><?= e($periodParts[1] ?? '-') ?></td><td><?= e($row['to_class'] ?? $row['from_class'] ?? '-') ?></td><td><?= e(match ($row['movement_type']) { 'promotion' => 'Naik kelas', 'transfer' => 'Pindah kelas', default => 'Lulus' }) ?></td></tr>
            <?php endwhile; ?>
            <tr class="subject-empty-row" data-table-empty hidden><td colspan="4">Tidak ada riwayat siswa yang cocok.</td></tr>
            <?php if ($selectedHistoryStudent !== null && $movementRows === []): ?><tr class="subject-empty-row"><td colspan="4">Belum ada riwayat kelas untuk siswa ini.</td></tr><?php elseif ($selectedHistoryStudent === null): ?><tr class="subject-empty-row"><td colspan="4">Cari dan pilih siswa untuk melihat riwayatnya.</td></tr><?php endif; ?>
            </tbody></table></div>
            <div class="class-table-footer class-no-print"><span data-table-status="history-movements" aria-live="polite"></span><nav class="class-pagination" data-table-pages="history-movements"></nav></div>
        </section>
    </div>
<?php elseif ($tab === 'student-alumni'): ?>
    <?php
    $gradeNineStudents = $pdo->query(
        'SELECT s.id, s.nis, s.nisn, s.full_name, s.gender, s.birth_place, s.birth_date, c.class_name
         FROM students s JOIN classes c ON c.id = s.class_id
         WHERE s.status = \'active\' AND c.grade_level = 9
         ORDER BY c.class_name, s.full_name'
    )->fetchAll();
    $alumniRows = $pdo->query(
        'SELECT s.id, s.nis, s.nisn, s.full_name, s.gender, s.birth_place, s.birth_date,
                s.photo_path, s.graduation_year, c.class_name
         FROM students s JOIN classes c ON c.id = s.class_id
         WHERE s.status = \'alumni\' ORDER BY s.graduation_year DESC, s.full_name'
    )->fetchAll();
    $alumniYears = array_values(array_unique(array_filter(array_column($alumniRows, 'graduation_year'))));
    $alumniYear = (string) ($_GET['year'] ?? '');
    if (in_array($alumniYear, $alumniYears, true)) {
        $alumniRows = array_values(array_filter($alumniRows, static function (array $row) use ($alumniYear): bool {
            return $row['graduation_year'] === $alumniYear;
        }));
    } else {
        $alumniYear = '';
    }
    ?>
    <div class="page-heading student-page-heading"><div><h2>Data Alumni Madrasah</h2></div><button type="button" class="button primary" data-open-dialog="graduate-students-dialog">Proses Kelulusan</button></div>
    <form method="get" class="student-alumni-filter class-no-print"><input type="hidden" name="tab" value="student-alumni"><label>Tahun ajaran kelulusan<select name="year" onchange="this.form.submit()"><option value="">Semua tahun</option><?php $__whileItems_46 = (
$alumniYears
);
$__whileKeys_46 = array_keys($__whileItems_46);
$__whileIndex_46 = 0;
while ($__whileIndex_46 < count($__whileKeys_46)) :
    $__whileKey_46 = $__whileKeys_46[$__whileIndex_46];
    $year = $__whileItems_46[$__whileKey_46];
    ++$__whileIndex_46; ?><option value="<?= e($year) ?>" <?= $year === $alumniYear ? 'selected' : '' ?>><?= e($year) ?></option><?php endwhile; ?></select></label></form>
    <section class="panel student-table-panel">
        <div class="class-table-tools student-table-tools class-no-print" data-table-tools="alumni-data">
            <div class="class-table-actions"><button class="class-tool-button" type="button" data-table-copy="alumni-data">Copy</button><button class="class-tool-button" type="button" data-table-print="alumni-data">Print</button><button class="class-tool-button" type="button" data-table-export="alumni-data">Excel</button><label>Show <select data-table-size="alumni-data"><?php $__whileItems_47 = (
[10, 25, 50, 100]
);
$__whileKeys_47 = array_keys($__whileItems_47);
$__whileIndex_47 = 0;
while ($__whileIndex_47 < count($__whileKeys_47)) :
    $__whileKey_47 = $__whileKeys_47[$__whileIndex_47];
    $size = $__whileItems_47[$__whileKey_47];
    ++$__whileIndex_47; ?><option value="<?= $size ?>"><?= $size ?></option><?php endwhile; ?></select> entries</label></div>
            <label class="class-search">Search: <input type="search" data-table-search="alumni-data" autocomplete="off"></label>
        </div>
        <div class="table-wrap"><table class="subject-data-table student-data-table" id="alumni-data">
            <thead><tr><th>No</th><th>Foto</th><th>NIS</th><th>NISN</th><th>Nama</th><th>L/P</th><th>TTL</th><th>Kelas Akhir</th><th>Keterangan</th><th>Aksi</th></tr></thead><tbody>
            <?php $__whileItems_48 = (
$alumniRows
);
$__whileKeys_48 = array_keys($__whileItems_48);
$__whileIndex_48 = 0;
while ($__whileIndex_48 < count($__whileKeys_48)) :
    $__whileKey_48 = $__whileKeys_48[$__whileIndex_48];
    $index = $__whileKey_48;
    $alumni = $__whileItems_48[$index];
    ++$__whileIndex_48; ?><?php $alumniPhoto = student_photo_url(
                is_string($alumni['photo_path']) ? $alumni['photo_path'] : null,
                (string) $alumni['gender']
            ); ?>
                <tr data-table-row><td data-row-number><?= $index + 1 ?></td><td><?php if ($alumniPhoto !== null): ?><img class="student-table-photo" src="<?= e($alumniPhoto) ?>" alt="Foto <?= e($alumni['full_name']) ?>"><?php else: ?><span class="student-photo-placeholder"></span><?php endif; ?></td><td><?= e($alumni['nis']) ?></td><td><?= e($alumni['nisn'] ?? '-') ?></td><td class="name-cell"><?= e($alumni['full_name']) ?></td><td><?= e($alumni['gender']) ?></td><td><?= e(teacher_birth_label((string) $alumni['birth_place'], $alumni['birth_date'] !== null ? (string) $alumni['birth_date'] : null)) ?></td><td><?= e($alumni['class_name']) ?></td><td><span class="badge green">Lulus · <?= e($alumni['graduation_year']) ?></span></td><td><a class="student-edit-button" href="index.php?tab=student-history&amp;q=<?= rawurlencode((string) $alumni['nis']) ?>">Riwayat</a></td></tr>
            <?php endwhile; ?>
            <tr class="subject-empty-row" data-table-empty hidden><td colspan="10">Tidak ada alumni yang sesuai.</td></tr>
            </tbody></table></div>
        <div class="class-table-footer class-no-print"><span data-table-status="alumni-data" aria-live="polite"></span><nav class="class-pagination" data-table-pages="alumni-data"></nav></div>
    </section>
    <dialog class="class-dialog student-dialog" id="graduate-students-dialog">
        <div class="class-dialog-head"><div><h3>Proses Kelulusan</h3><p>Pilih siswa aktif kelas IX untuk dipindahkan ke Data Alumni.</p></div><button type="button" class="student-dialog-close" data-close-student-dialog>×</button></div>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="graduate_students"><input type="hidden" name="return_tab" value="student-alumni">
            <div class="form-grid"><label>Periode kelulusan (tahun alumni mengikuti periode ini)<select name="academic_period" required><?php $__whileItems_49 = (
$periods
);
$__whileKeys_49 = array_keys($__whileItems_49);
$__whileIndex_49 = 0;
while ($__whileIndex_49 < count($__whileKeys_49)) :
    $__whileKey_49 = $__whileKeys_49[$__whileIndex_49];
    $periodOption = $__whileItems_49[$__whileKey_49];
    ++$__whileIndex_49; ?><option value="<?= e($periodOption) ?>" <?= $periodOption === $activePeriod ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endwhile; ?></select></label></div>
            <div class="table-wrap student-graduation-table"><table class="subject-data-table"><thead><tr><th>Pilih</th><th>NIS</th><th>Nama</th><th>Kelas</th></tr></thead><tbody>
            <?php $__whileItems_50 = (
$gradeNineStudents
);
$__whileKeys_50 = array_keys($__whileItems_50);
$__whileIndex_50 = 0;
while ($__whileIndex_50 < count($__whileKeys_50)) :
    $__whileKey_50 = $__whileKeys_50[$__whileIndex_50];
    $student = $__whileItems_50[$__whileKey_50];
    ++$__whileIndex_50; ?><tr><td><input type="checkbox" name="student_ids[]" value="<?= (int) $student['id'] ?>" aria-label="Pilih <?= e($student['full_name']) ?>"></td><td><?= e($student['nis']) ?></td><td><?= e($student['full_name']) ?></td><td><?= e($student['class_name']) ?></td></tr><?php endwhile; ?>
            <?php if ($gradeNineStudents === []): ?><tr><td colspan="4" class="empty-state">Tidak ada siswa aktif kelas IX.</td></tr><?php endif; ?>
            </tbody></table></div>
            <div class="form-actions"><button class="button primary" onclick="return confirm('Arsipkan siswa terpilih sebagai alumni?')">Arsipkan sebagai alumni</button></div>
        </form>
    </dialog>
<?php elseif ($tab === 'staff'): ?>
    <?php
    $teacherRows = $pdo->query(
        'SELECT u.id, u.full_name, u.employee_number, u.is_active,
                COALESCE(p.identity_number, \'\') AS identity_number,
                COALESCE(p.gender, \'L\') AS gender,
                COALESCE(p.birth_place, \'\') AS birth_place,
                p.birth_date, COALESCE(p.education, \'\') AS education, p.photo_path,
                GROUP_CONCAT(DISTINCT c.class_name ORDER BY c.class_name SEPARATOR \', \') AS homeroom_classes,
                (SELECT COALESCE(SUM(subject.weekly_hours), 0)
                 FROM teaching_assignments assignment
                 JOIN subjects subject ON subject.id = assignment.subject_id
                 WHERE assignment.teacher_id = u.id) AS weekly_hours
         FROM users u
         LEFT JOIN teacher_profiles p ON p.teacher_id = u.id
         LEFT JOIN classes c ON c.homeroom_id = u.id
         WHERE u.role IN (\'guru\', \'wali\')
         GROUP BY u.id, u.full_name, u.employee_number, u.is_active,
                  p.identity_number, p.gender, p.birth_place, p.birth_date, p.education, p.photo_path
         ORDER BY u.full_name'
    )->fetchAll();
    ?>
    <div class="page-heading teacher-page-heading">
        <div><h2>Data Guru</h2><p>Master Data</p></div>
        <div class="class-management-actions teacher-page-actions">
            <button type="button" class="button primary" data-open-dialog="teacher-create-dialog">Tambah</button>
            <button type="button" class="button outline" data-open-dialog="teacher-upload-dialog">Upload Guru</button>
        </div>
    </div>
    <section class="panel teacher-table-panel">
        <div class="panel-head"><div><h3>Daftar Guru</h3></div></div>
        <div class="class-table-tools teacher-table-tools class-no-print">
            <div class="class-table-actions">
                <button class="class-tool-button" id="copy-teachers" type="button">Copy</button>
                <button class="class-tool-button" id="print-teachers" type="button">Print</button>
                <button class="class-tool-button" id="export-teachers" type="button">Excel</button>
                <label>Show
                    <select id="teacher-page-size">
                        <?php $__whileItems_51 = (
[10, 25, 50, 100]
);
$__whileKeys_51 = array_keys($__whileItems_51);
$__whileIndex_51 = 0;
while ($__whileIndex_51 < count($__whileKeys_51)) :
    $__whileKey_51 = $__whileKeys_51[$__whileIndex_51];
    $pageSize = $__whileItems_51[$__whileKey_51];
    ++$__whileIndex_51; ?>
                            <option value="<?= $pageSize ?>" <?= $pageSize === 10 ? 'selected' : '' ?>><?= $pageSize ?></option>
                        <?php endwhile; ?>
                    </select>
                    entries
                </label>
            </div>
            <label class="class-search">Search:
                <input id="teacher-search" type="search" autocomplete="off" placeholder="Cari guru">
            </label>
        </div>
        <div class="table-wrap">
            <table class="subject-data-table teacher-data-table" id="teacher-data-table">
                <thead><tr>
                    <th scope="col" data-sort-column="0" aria-sort="none" tabindex="0">No</th>
                    <th scope="col" data-sort-column="1" aria-sort="none" tabindex="0">Foto</th>
                    <th scope="col" data-sort-column="2" aria-sort="none" tabindex="0">NIK/NUPTK</th>
                    <th scope="col" data-sort-column="3" aria-sort="none" tabindex="0">Nama</th>
                    <th scope="col" data-sort-column="4" aria-sort="none" tabindex="0">L/P</th>
                    <th scope="col" data-sort-column="5" aria-sort="none" tabindex="0">TTL</th>
                    <th scope="col" data-sort-column="6" aria-sort="none" tabindex="0">Pendidikan</th>
                    <th scope="col" data-sort-column="7" aria-sort="none" tabindex="0">Password</th>
                    <th scope="col" data-sort-column="8" aria-sort="none" tabindex="0">Wali Kelas</th>
                    <th scope="col" data-sort-column="9" aria-sort="none" tabindex="0">JTM</th>
                    <th scope="col">Aksi</th>
                </tr></thead>
                <tbody>
                <?php $__whileItems_52 = (
$teacherRows
);
$__whileKeys_52 = array_keys($__whileItems_52);
$__whileIndex_52 = 0;
while ($__whileIndex_52 < count($__whileKeys_52)) :
    $__whileKey_52 = $__whileKeys_52[$__whileIndex_52];
    $index = $__whileKey_52;
    $teacher = $__whileItems_52[$index];
    ++$__whileIndex_52; ?>
                    <?php $photoUrl = teacher_photo_url(
                        is_string($teacher['photo_path']) ? $teacher['photo_path'] : null,
                        (string) $teacher['gender']
                    ); ?>
                    <tr data-teacher-row>
                        <td data-row-number><?= $index + 1 ?></td>
                        <td data-export-value="Foto">
                            <?php if ($photoUrl !== null): ?>
                                <img class="teacher-table-photo" src="<?= e($photoUrl) ?>" alt="Foto <?= e($teacher['full_name']) ?>">
                            <?php else: ?>
                                <span class="teacher-photo-placeholder" aria-label="Tidak ada foto"></span>
                            <?php endif; ?>
                        </td>
                        <td><?= e($teacher['identity_number'] ?: '-') ?></td>
                        <td class="name-cell"><?= e($teacher['full_name']) ?></td>
                        <td><?= e($teacher['gender']) ?></td>
                        <td><?= e(teacher_birth_label((string) $teacher['birth_place'], $teacher['birth_date'] !== null ? (string) $teacher['birth_date'] : null)) ?></td>
                        <td><?= e($teacher['education'] ?: '-') ?></td>
                        <td data-export-value="••••••••">
                            <button type="button" class="teacher-password-button" data-open-password="<?= (int) $teacher['id'] ?>" data-teacher-name="<?= e($teacher['full_name']) ?>" aria-label="Atur ulang kata sandi <?= e($teacher['full_name']) ?>">••••••••</button>
                        </td>
                        <td><?= e($teacher['homeroom_classes'] ?: '-') ?></td>
                        <td><?= (int) $teacher['weekly_hours'] ?> jam</td>
                        <td>
                            <div class="inline-form teacher-row-actions">
                                <button type="button" class="teacher-edit-button" data-open-dialog="teacher-edit-<?= (int) $teacher['id'] ?>">Edit</button>
                                <form method="post" onsubmit="return confirm('Ubah status akun guru ini?')">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="toggle_teacher_status">
                                    <input type="hidden" name="return_tab" value="staff">
                                    <input type="hidden" name="teacher_id" value="<?= (int) $teacher['id'] ?>">
                                    <button class="teacher-status-button <?= (int) $teacher['is_active'] === 1 ? 'is-active' : 'is-inactive' ?>">
                                        <?= (int) $teacher['is_active'] === 1 ? 'Non Aktif' : 'Aktifkan' ?>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endwhile; ?>
                <tr id="teacher-empty-row" class="subject-empty-row" hidden><td colspan="11">Tidak ada data guru yang sesuai.</td></tr>
                </tbody>
            </table>
        </div>
        <div class="class-table-footer class-no-print">
            <span id="teacher-table-status" role="status"></span>
            <nav class="class-pagination teacher-pagination" aria-label="Paginasi guru">
                <button type="button" data-page="first">First</button>
                <button type="button" data-page="previous">Previous</button>
                <span id="teacher-current-page">1</span>
                <button type="button" data-page="next">Next</button>
                <button type="button" data-page="last">Last</button>
            </nav>
        </div>

        <?php $__whileItems_53 = (
$teacherRows
);
$__whileKeys_53 = array_keys($__whileItems_53);
$__whileIndex_53 = 0;
while ($__whileIndex_53 < count($__whileKeys_53)) :
    $__whileKey_53 = $__whileKeys_53[$__whileIndex_53];
    $teacher = $__whileItems_53[$__whileKey_53];
    ++$__whileIndex_53; ?>
            <?php $photoUrl = teacher_photo_url(
                is_string($teacher['photo_path']) ? $teacher['photo_path'] : null,
                (string) $teacher['gender']
            ); ?>
            <dialog class="class-dialog teacher-dialog" id="teacher-edit-<?= (int) $teacher['id'] ?>">
                <div class="class-dialog-head">
                    <div><h3>Edit Data Guru</h3></div>
                    <button type="button" class="teacher-dialog-close" data-close-dialog aria-label="Tutup">×</button>
                </div>
                <form method="post" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="update_teacher">
                    <input type="hidden" name="return_tab" value="staff">
                    <input type="hidden" name="teacher_id" value="<?= (int) $teacher['id'] ?>">
                    <div class="teacher-edit-layout">
                        <div class="teacher-edit-photo">
                            <?php if ($photoUrl !== null): ?>
                                <img class="teacher-table-photo" src="<?= e($photoUrl) ?>" alt="Foto <?= e($teacher['full_name']) ?>">
                            <?php else: ?>
                                <span class="teacher-photo-placeholder" aria-label="Tidak ada foto"></span>
                            <?php endif; ?>
                            <label>Foto<input type="file" name="teacher_photo" accept="image/jpeg,image/png,image/webp"></label>
                        </div>
                        <div class="form-grid">
                            <label>Nama<input name="full_name" maxlength="120" value="<?= e($teacher['full_name']) ?>" required></label>
                            <label>NIP / Nomor GTK<input name="employee_number" maxlength="30" value="<?= e($teacher['employee_number'] ?? '') ?>"></label>
                            <label>NIK/NUPTK<input name="identity_number" maxlength="30" value="<?= e($teacher['identity_number']) ?>"></label>
                            <label>L/P<select name="gender" required><option value="L" <?= $teacher['gender'] === 'L' ? 'selected' : '' ?>>L</option><option value="P" <?= $teacher['gender'] === 'P' ? 'selected' : '' ?>>P</option></select></label>
                            <label>Tempat lahir<input name="birth_place" maxlength="100" value="<?= e($teacher['birth_place']) ?>"></label>
                            <label>Tanggal lahir<input type="date" name="birth_date" value="<?= e($teacher['birth_date'] ?? '') ?>"></label>
                            <label>Pendidikan<input name="education" maxlength="60" value="<?= e($teacher['education']) ?>"></label>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button class="button primary">Simpan</button>
                        <button type="button" class="button outline" data-close-dialog>Batal</button>
                    </div>
                </form>
            </dialog>
        <?php endwhile; ?>
    </section>

    <dialog class="class-dialog teacher-dialog" id="teacher-create-dialog">
        <div class="class-dialog-head"><div><h3>Tambah Guru</h3></div><button type="button" class="teacher-dialog-close" data-close-dialog aria-label="Tutup">×</button></div>
        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="create_teacher">
            <input type="hidden" name="return_tab" value="staff">
            <div class="teacher-edit-layout">
                <div class="teacher-edit-photo"><span class="teacher-photo-placeholder" aria-label="Foto belum dipilih"></span><label>Foto<input type="file" name="teacher_photo" accept="image/jpeg,image/png,image/webp"></label></div>
                <div class="form-grid">
                    <label>Nama<input name="full_name" maxlength="120" required></label>
                    <label>NIP / Nomor GTK<input name="employee_number" maxlength="30"></label>
                    <label>NIK/NUPTK<input name="identity_number" maxlength="30"></label>
                    <label>L/P<select name="gender" required><option value="L">L</option><option value="P">P</option></select></label>
                    <label>Tempat lahir<input name="birth_place" maxlength="100"></label>
                    <label>Tanggal lahir<input type="date" name="birth_date"></label>
                    <label>Pendidikan<input name="education" maxlength="60"></label>
                    <label>Nama pengguna<input name="username" maxlength="40" required></label>
                    <label>Kata sandi awal<input type="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
                </div>
            </div>
            <div class="form-actions"><button class="button primary">Simpan</button><button type="button" class="button outline" data-close-dialog>Batal</button></div>
        </form>
    </dialog>

    <dialog class="class-dialog teacher-dialog" id="teacher-upload-dialog">
        <div class="class-dialog-head"><div><h3>Upload Guru</h3></div><button type="button" class="teacher-dialog-close" data-close-dialog aria-label="Tutup">×</button></div>
        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="upload_teachers">
            <input type="hidden" name="return_tab" value="staff">
            <label>File CSV<input type="file" name="teacher_csv" accept=".csv,text/csv" required><small class="muted">Maksimal 2 MB.</small></label>
            <div class="teacher-upload-template">
                <span>Format: nama pengguna, kata sandi awal, nomor GTK, NIK/NUPTK, nama, jenis kelamin (L/P), tempat/tanggal lahir, pendidikan.</span>
                <button type="submit" class="button outline" form="teacher-template-form">Download Template</button>
            </div>
            <div class="form-actions"><button class="button primary">Upload Guru</button><button type="button" class="button outline" data-close-dialog>Batal</button></div>
        </form>
        <form method="post" id="teacher-template-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="download_teacher_template">
            <input type="hidden" name="return_tab" value="staff">
        </form>
    </dialog>

    <dialog class="class-dialog teacher-dialog" id="teacher-password-dialog">
        <div class="class-dialog-head"><div><h3>Atur Ulang Kata Sandi</h3><p id="teacher-password-name"></p></div><button type="button" class="teacher-dialog-close" data-close-dialog aria-label="Tutup">×</button></div>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="reset_teacher_password">
            <input type="hidden" name="return_tab" value="staff">
            <input type="hidden" name="teacher_id" id="teacher-password-id" value="">
            <div class="form-grid">
                <label>Kata sandi baru<input type="password" name="new_password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
                <label>Konfirmasi kata sandi<input type="password" name="confirm_password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
            </div>
            <div class="form-actions"><button class="button primary">Simpan</button><button type="button" class="button outline" data-close-dialog>Batal</button></div>
        </form>
    </dialog>

    <script>
        (function () {
            var table = document.getElementById('teacher-data-table');
            var search = document.getElementById('teacher-search');
            var pageSize = document.getElementById('teacher-page-size');
            var status = document.getElementById('teacher-table-status');
            var pageLabel = document.getElementById('teacher-current-page');
            var emptyRow = document.getElementById('teacher-empty-row');
            if (!table || !search || !pageSize || !status || !pageLabel || !emptyRow) return;
            var rows = Array.prototype.slice.call(table.querySelectorAll('[data-teacher-row]'));
            var sortHeaders = Array.prototype.slice.call(table.querySelectorAll('thead th[data-sort-column]'));
            var currentPage = 1;
            var sortColumn = -1;
            var sortDirection = 1;

            function matchingRows() {
                var term = search.value.trim().toLocaleLowerCase();
                var matches = rows.filter(function (row) {
                    return Array.prototype.slice.call(row.cells, 0, -1).map(function (cell) {
                        return cell.textContent;
                    }).join(' ').toLocaleLowerCase().includes(term);
                });
                if (sortColumn >= 0) {
                    matches.sort(function (left, right) {
                        if (sortColumn === 0) return (rows.indexOf(left) - rows.indexOf(right)) * sortDirection;
                        var leftValue = left.cells[sortColumn].textContent.trim();
                        var rightValue = right.cells[sortColumn].textContent.trim();
                        if (sortColumn === 9) {
                            return ((parseInt(leftValue, 10) || 0) - (parseInt(rightValue, 10) || 0)) * sortDirection;
                        }
                        return leftValue.localeCompare(rightValue, 'id', {numeric: true, sensitivity: 'base'}) * sortDirection;
                    });
                }
                return matches;
            }

            function renderTable() {
                var matches = matchingRows();
                var size = parseInt(pageSize.value, 10) || 10;
                var pageCount = Math.max(1, Math.ceil(matches.length / size));
                currentPage = Math.min(currentPage, pageCount);
                var firstIndex = (currentPage - 1) * size;
                var visibleRows = matches.slice(firstIndex, firstIndex + size);
                var otherRows = rows.filter(function (row) { return visibleRows.indexOf(row) === -1; });
                visibleRows.concat(otherRows).forEach(function (row) {
                    table.tBodies[0].insertBefore(row, emptyRow);
                    row.hidden = visibleRows.indexOf(row) === -1;
                });
                visibleRows.forEach(function (row, index) {
                    row.querySelector('[data-row-number]').textContent = String(firstIndex + index + 1);
                });
                emptyRow.hidden = matches.length > 0;
                status.textContent = matches.length
                    ? 'Showing ' + (firstIndex + 1) + ' to ' + Math.min(firstIndex + size, matches.length) + ' of ' + matches.length + ' entries'
                    : 'Showing 0 to 0 of 0 entries';
                pageLabel.textContent = String(currentPage);
                document.querySelectorAll('.teacher-pagination [data-page]').forEach(function (button) {
                    button.disabled = button.getAttribute('data-page') === 'first' || button.getAttribute('data-page') === 'previous'
                        ? currentPage === 1
                        : currentPage === pageCount;
                });
            }

            search.addEventListener('input', function () { currentPage = 1; renderTable(); });
            pageSize.addEventListener('change', function () { currentPage = 1; renderTable(); });
            function sortByHeader(header) {
                var column = parseInt(header.getAttribute('data-sort-column'), 10);
                sortDirection = sortColumn === column ? sortDirection * -1 : 1;
                sortColumn = column;
                sortHeaders.forEach(function (item) { item.setAttribute('aria-sort', 'none'); });
                header.setAttribute('aria-sort', sortDirection === 1 ? 'ascending' : 'descending');
                currentPage = 1;
                renderTable();
            }
            sortHeaders.forEach(function (header) {
                header.addEventListener('click', function () { sortByHeader(header); });
                header.addEventListener('keydown', function (event) {
                    if (event.key === 'Enter' || event.key === ' ') {
                        event.preventDefault();
                        sortByHeader(header);
                    }
                });
            });
            document.querySelectorAll('.teacher-pagination [data-page]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var pageCount = Math.max(1, Math.ceil(matchingRows().length / (parseInt(pageSize.value, 10) || 10)));
                    var direction = button.getAttribute('data-page');
                    if (direction === 'first') currentPage = 1;
                    if (direction === 'previous') currentPage -= 1;
                    if (direction === 'next') currentPage += 1;
                    if (direction === 'last') currentPage = pageCount;
                    renderTable();
                });
            });
            function tableData() {
                var headers = Array.prototype.slice.call(table.querySelectorAll('thead th'), 0, -1)
                    .map(function (cell) { return cell.textContent.trim(); });
                var data = matchingRows().map(function (row, index) {
                    var values = Array.prototype.slice.call(row.cells, 0, -1).map(function (cell) {
                        return cell.getAttribute('data-export-value') || cell.textContent.trim();
                    });
                    values[0] = String(index + 1);
                    return values;
                });
                return [headers].concat(data);
            }
            document.getElementById('copy-teachers').addEventListener('click', function () {
                var text = tableData().map(function (row) { return row.join('\t'); }).join('\n');
                var field = document.createElement('textarea');
                field.value = text;
                field.setAttribute('readonly', '');
                field.style.position = 'fixed';
                field.style.opacity = '0';
                document.body.appendChild(field);
                field.select();
                var copied = document.execCommand('copy');
                field.remove();
                if (!copied) alert('Penyalinan tidak tersedia di browser ini.');
            });
            document.getElementById('print-teachers').addEventListener('click', function () { window.print(); });
            document.getElementById('export-teachers').addEventListener('click', function () {
                var csv = tableData().map(function (row) {
                    return row.map(function (cell) {
                        var safeCell = /^[=+\-@\t\r]/.test(cell) ? "'" + cell : cell;
                        return '"' + safeCell.replace(/"/g, '""') + '"';
                    }).join(',');
                }).join('\r\n');
                var file = new Blob(['\uFEFF' + csv], {type: 'text/csv;charset=utf-8'});
                var link = document.createElement('a');
                var downloadUrl = URL.createObjectURL(file);
                link.href = downloadUrl;
                link.download = 'data-guru.csv';
                document.body.appendChild(link);
                link.click();
                link.remove();
                window.setTimeout(function () { URL.revokeObjectURL(downloadUrl); }, 1000);
            });
            window.addEventListener('beforeprint', function () {
                var printableRows = matchingRows();
                rows.forEach(function (row) { row.hidden = printableRows.indexOf(row) === -1; });
            });
            window.addEventListener('afterprint', renderTable);

            document.querySelectorAll('[data-open-dialog]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var dialog = document.getElementById(button.getAttribute('data-open-dialog'));
                    if (dialog && typeof dialog.showModal === 'function') dialog.showModal();
                });
            });
            document.querySelectorAll('[data-close-dialog]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var dialog = button.closest('dialog');
                    if (dialog) dialog.close();
                });
            });
            document.querySelectorAll('[data-open-password]').forEach(function (button) {
                button.addEventListener('click', function () {
                    document.getElementById('teacher-password-id').value = button.getAttribute('data-open-password');
                    document.getElementById('teacher-password-name').textContent = button.getAttribute('data-teacher-name');
                    document.getElementById('teacher-password-dialog').showModal();
                });
            });
            renderTable();
        }());
    </script>
<?php elseif ($tab === 'teaching'): ?>
    <?php
    $requestedTeachingGrade = $_GET['teaching_grade'] ?? '7';
    $selectedTeachingGrade = is_string($requestedTeachingGrade)
        && in_array($requestedTeachingGrade, ['7', '8', '9'], true)
        ? (int) $requestedTeachingGrade
        : 7;
    $teachingClasses = array_values(array_filter($classes, static function (array $class) use ($selectedTeachingGrade): bool {
        return (int) $class['grade_level'] === $selectedTeachingGrade;
    }));
    $requestedTeachingClassId = $_GET['class_id'] ?? 0;
    $requestedTeachingClassId = is_scalar($requestedTeachingClassId) ? (int) $requestedTeachingClassId : 0;
    $selectedTeachingClassId = 0;
    $__whileItems_54 = (
$teachingClasses
    );
    $__whileKeys_54 = array_keys($__whileItems_54);
    $__whileIndex_54 = 0;
    while ($__whileIndex_54 < count($__whileKeys_54)) {
        $__whileKey_54 = $__whileKeys_54[$__whileIndex_54];
        $teachingClass = $__whileItems_54[$__whileKey_54];
        ++$__whileIndex_54;
        if ((int) $teachingClass['id'] === $requestedTeachingClassId) {
            $selectedTeachingClassId = $requestedTeachingClassId;
            break;
        }
    }
    if ($selectedTeachingClassId === 0 && $teachingClasses !== []) {
        $selectedTeachingClassId = (int) $teachingClasses[0]['id'];
    }
    $availableTeachingSubjects = $pdo->query(
        'SELECT cs.class_id, s.id AS subject_id, s.subject_name
         FROM class_subjects cs
         JOIN subjects s ON s.id = cs.subject_id
         JOIN classes c ON c.id = cs.class_id
         ORDER BY c.grade_level, c.class_name, s.sort_order, s.subject_name'
    )->fetchAll();
    $assignments = [];
    if ($selectedTeachingClassId > 0) {
        $statement = $pdo->prepare(
            'SELECT s.id AS subject_id, s.subject_name, s.parent_group, s.curriculum_group,
                    s.major, s.weekly_hours, a.id AS assignment_id, a.teacher_id,
                    assigned_teacher.full_name AS teacher_name, assigned_teacher.is_active AS teacher_active
             FROM class_subjects cs
             JOIN subjects s ON s.id = cs.subject_id
             LEFT JOIN teaching_assignments a
               ON a.class_id = cs.class_id AND a.subject_id = cs.subject_id
             LEFT JOIN users assigned_teacher ON assigned_teacher.id = a.teacher_id
             WHERE cs.class_id = :class_id
             ORDER BY s.sort_order, s.subject_name'
        );
        $statement->execute(['class_id' => $selectedTeachingClassId]);
        $assignments = $statement->fetchAll();
    }
    ?>
    <div class="page-heading class-management-heading teaching-page-heading">
        <div><h2>Data Mengajar Guru</h2><p>Master Data</p></div>
        <div class="class-management-actions teaching-page-actions">
            <button type="button" class="button teaching-add-button" data-open-teaching-dialog="teaching-add-dialog">+ Tambah</button>
            <button type="button" class="button teaching-copy-button" data-open-teaching-dialog="teaching-copy-dialog">Salin Mengajar</button>
            <a class="button teaching-teachers-button" href="index.php?tab=staff">Daftar Guru</a>
        </div>
    </div>
    <section class="panel teaching-panel">
        <form method="get" class="teaching-filters class-no-print" id="teaching-filter-form">
            <input type="hidden" name="tab" value="teaching">
            <label>Tingkat
                <select name="teaching_grade" id="teaching-grade-filter">
                    <?php $__whileItems_55 = (
[7 => 'VII', 8 => 'VIII', 9 => 'IX']
);
$__whileKeys_55 = array_keys($__whileItems_55);
$__whileIndex_55 = 0;
while ($__whileIndex_55 < count($__whileKeys_55)) :
    $__whileKey_55 = $__whileKeys_55[$__whileIndex_55];
    $grade = $__whileKey_55;
    $label = $__whileItems_55[$grade];
    ++$__whileIndex_55; ?>
                        <option value="<?= $grade ?>" <?= $selectedTeachingGrade === $grade ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endwhile; ?>
                </select>
            </label>
            <label>Kelas
                <select name="class_id" id="teaching-class-filter">
                    <option value="">Pilih Kelas</option>
                    <?php $__whileItems_56 = (
$classes
);
$__whileKeys_56 = array_keys($__whileItems_56);
$__whileIndex_56 = 0;
while ($__whileIndex_56 < count($__whileKeys_56)) :
    $__whileKey_56 = $__whileKeys_56[$__whileIndex_56];
    $class = $__whileItems_56[$__whileKey_56];
    ++$__whileIndex_56; ?>
                        <option value="<?= (int) $class['id'] ?>" data-grade="<?= (int) $class['grade_level'] ?>"
                            <?= (int) $class['id'] === $selectedTeachingClassId ? 'selected' : '' ?>
                            <?= (int) $class['grade_level'] !== $selectedTeachingGrade ? 'hidden' : '' ?>>
                            <?= e($class['class_name']) ?>
                        </option>
                    <?php endwhile; ?>
                </select>
            </label>
        </form>
        <div class="class-table-tools teaching-table-tools class-no-print">
            <div class="class-table-actions">
                <button class="class-tool-button" id="copy-teaching" type="button">Copy</button>
                <button class="class-tool-button" id="print-teaching" type="button">Print</button>
                <button class="class-tool-button" id="export-teaching" type="button">Excel</button>
                <label>Show
                    <select id="teaching-page-size">
                        <?php $__whileItems_57 = (
[10, 25, 50, 100]
);
$__whileKeys_57 = array_keys($__whileItems_57);
$__whileIndex_57 = 0;
while ($__whileIndex_57 < count($__whileKeys_57)) :
    $__whileKey_57 = $__whileKeys_57[$__whileIndex_57];
    $pageSize = $__whileItems_57[$__whileKey_57];
    ++$__whileIndex_57; ?>
                            <option value="<?= $pageSize ?>" <?= $pageSize === 10 ? 'selected' : '' ?>><?= $pageSize ?></option>
                        <?php endwhile; ?>
                    </select>
                    entries
                </label>
            </div>
            <label class="class-search">Search:
                <input id="teaching-search" type="search" autocomplete="off" placeholder="Cari">
            </label>
        </div>
        <div class="table-wrap">
            <table class="subject-data-table teaching-data-table" id="teaching-data-table">
                <thead><tr>
                    <th scope="col" data-sort-column="0" aria-sort="none" tabindex="0">No</th>
                    <th scope="col" data-sort-column="1" aria-sort="none" tabindex="0">Mata Pelajaran</th>
                    <th scope="col" data-sort-column="2" aria-sort="none" tabindex="0">Induk</th>
                    <th scope="col" data-sort-column="3" aria-sort="none" tabindex="0">Kelompok</th>
                    <th scope="col" data-sort-column="4" aria-sort="none" tabindex="0">Jurusan</th>
                    <th scope="col" data-sort-column="5" aria-sort="none" tabindex="0">JJM</th>
                    <th scope="col" data-sort-column="6" aria-sort="none" tabindex="0">Guru</th>
                    <th scope="col">Aksi</th>
                </tr></thead>
                <tbody>
                <?php $__whileItems_58 = (
$assignments
);
$__whileKeys_58 = array_keys($__whileItems_58);
$__whileIndex_58 = 0;
while ($__whileIndex_58 < count($__whileKeys_58)) :
    $__whileKey_58 = $__whileKeys_58[$__whileIndex_58];
    $index = $__whileKey_58;
    $assignment = $__whileItems_58[$index];
    ++$__whileIndex_58; ?>
                    <?php
                    $assignmentId = $assignment['assignment_id'] !== null ? (int) $assignment['assignment_id'] : 0;
                    $assignedTeacherId = $assignment['teacher_id'] !== null ? (int) $assignment['teacher_id'] : 0;
                    $assignedTeacherName = (string) ($assignment['teacher_name'] ?? '');
                    $activeTeacherExists = false;
                    $__whileItems_59 = (
$teachers
                    );
                    $__whileKeys_59 = array_keys($__whileItems_59);
                    $__whileIndex_59 = 0;
                    while ($__whileIndex_59 < count($__whileKeys_59)) {
                        $__whileKey_59 = $__whileKeys_59[$__whileIndex_59];
                        $teacher = $__whileItems_59[$__whileKey_59];
                        ++$__whileIndex_59;
                        if ((int) $teacher['id'] === $assignedTeacherId) {
                            $activeTeacherExists = true;
                            break;
                        }
                    }
                    $teacherExportValue = $assignedTeacherName !== ''
                        ? $assignedTeacherName . ((int) $assignment['teacher_active'] === 1 ? '' : ' (Nonaktif)')
                        : '-';
                    ?>
                    <tr data-teaching-row>
                        <td data-row-number><?= $index + 1 ?></td>
                        <td class="name-cell"><?= e($assignment['subject_name']) ?></td>
                        <td><?= e($assignment['parent_group'] ?: '-') ?></td>
                        <td><?= e($assignment['curriculum_group'] ?: '-') ?></td>
                        <td><?= e($assignment['major'] ?: '-') ?></td>
                        <td><?= (int) $assignment['weekly_hours'] ?: '-' ?></td>
                        <td data-export-value="<?= e($teacherExportValue) ?>" data-search-value="<?= e($teacherExportValue) ?>">
                            <form method="post" class="teaching-inline-form">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="create_assignment">
                                <input type="hidden" name="return_tab" value="teaching">
                                <input type="hidden" name="return_teaching_grade" value="<?= $selectedTeachingGrade ?>">
                                <input type="hidden" name="return_teaching_class_id" value="<?= $selectedTeachingClassId ?>">
                                <input type="hidden" name="class_id" value="<?= $selectedTeachingClassId ?>">
                                <input type="hidden" name="subject_id" value="<?= (int) $assignment['subject_id'] ?>">
                                <select name="teacher_id" class="teaching-teacher-select" aria-label="Guru untuk <?= e($assignment['subject_name']) ?>" required>
                                    <?php if ($assignmentId === 0): ?><option value="" selected>Pilih Guru</option><?php endif; ?>
                                    <?php if ($assignmentId > 0 && !$activeTeacherExists): ?>
                                        <option value="<?= $assignedTeacherId ?>" selected><?= e($teacherExportValue) ?></option>
                                    <?php endif; ?>
                                    <?php $__whileItems_60 = (
$teachers
);
$__whileKeys_60 = array_keys($__whileItems_60);
$__whileIndex_60 = 0;
while ($__whileIndex_60 < count($__whileKeys_60)) :
    $__whileKey_60 = $__whileKeys_60[$__whileIndex_60];
    $teacher = $__whileItems_60[$__whileKey_60];
    ++$__whileIndex_60; ?>
                                        <option value="<?= (int) $teacher['id'] ?>" <?= (int) $teacher['id'] === $assignedTeacherId ? 'selected' : '' ?>>
                                            <?= e($teacher['full_name']) ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                                <noscript><button class="button secondary teaching-save-button">Simpan</button></noscript>
                            </form>
                        </td>
                        <td>
                            <?php if ($assignmentId > 0): ?>
                                <form method="post" onsubmit="return confirm('Hapus penugasan guru ini?')">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="delete_assignment">
                                    <input type="hidden" name="return_tab" value="teaching">
                                    <input type="hidden" name="return_teaching_grade" value="<?= $selectedTeachingGrade ?>">
                                    <input type="hidden" name="return_teaching_class_id" value="<?= $selectedTeachingClassId ?>">
                                    <input type="hidden" name="assignment_id" value="<?= $assignmentId ?>">
                                    <button class="button danger teaching-delete-button">Hapus Ajar</button>
                                </form>
                            <?php else: ?>- <?php endif; ?>
                        </td>
                    </tr>
                <?php endwhile; ?>
                <tr id="teaching-empty-row" class="subject-empty-row" hidden><td colspan="8">Tidak ada mata pelajaran pada kelas ini.</td></tr>
                </tbody>
            </table>
        </div>
        <div class="class-table-footer class-no-print">
            <span id="teaching-table-status" role="status"></span>
            <nav class="class-pagination teaching-pagination" aria-label="Paginasi mata pelajaran">
                <button type="button" data-page="first">First</button>
                <button type="button" data-page="previous">Previous</button>
                <span id="teaching-current-page">1</span>
                <button type="button" data-page="next">Next</button>
                <button type="button" data-page="last">Last</button>
            </nav>
        </div>

        <dialog class="class-dialog teaching-dialog" id="teaching-add-dialog">
            <div class="class-dialog-head"><div><h3>Tambah Mengajar</h3></div><button type="button" class="teaching-dialog-close" data-close-teaching-dialog aria-label="Tutup">×</button></div>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="create_assignment">
                <input type="hidden" name="return_tab" value="teaching">
                <input type="hidden" name="return_teaching_grade" value="<?= $selectedTeachingGrade ?>">
                <input type="hidden" name="return_teaching_class_id" value="<?= $selectedTeachingClassId ?>">
                <div class="form-grid">
                    <label>Kelas
                        <select name="class_id" id="teaching-add-class" required>
                            <?php $__whileItems_61 = (
$classes
);
$__whileKeys_61 = array_keys($__whileItems_61);
$__whileIndex_61 = 0;
while ($__whileIndex_61 < count($__whileKeys_61)) :
    $__whileKey_61 = $__whileKeys_61[$__whileIndex_61];
    $class = $__whileItems_61[$__whileKey_61];
    ++$__whileIndex_61; ?>
                                <option value="<?= (int) $class['id'] ?>" <?= (int) $class['id'] === $selectedTeachingClassId ? 'selected' : '' ?>><?= e($class['class_name']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </label>
                    <label>Mata Pelajaran
                        <select name="subject_id" id="teaching-add-subject" required>
                            <option value="">Pilih Mata Pelajaran</option>
                            <?php $__whileItems_62 = (
$availableTeachingSubjects
);
$__whileKeys_62 = array_keys($__whileItems_62);
$__whileIndex_62 = 0;
while ($__whileIndex_62 < count($__whileKeys_62)) :
    $__whileKey_62 = $__whileKeys_62[$__whileIndex_62];
    $subjectOption = $__whileItems_62[$__whileKey_62];
    ++$__whileIndex_62; ?>
                                <option value="<?= (int) $subjectOption['subject_id'] ?>" data-class-id="<?= (int) $subjectOption['class_id'] ?>"
                                    <?= (int) $subjectOption['class_id'] !== $selectedTeachingClassId ? 'hidden' : '' ?>>
                                    <?= e($subjectOption['subject_name']) ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </label>
                    <label>Guru
                        <select name="teacher_id" required>
                            <option value="">Pilih Guru</option>
                            <?php $__whileItems_63 = (
$teachers
);
$__whileKeys_63 = array_keys($__whileItems_63);
$__whileIndex_63 = 0;
while ($__whileIndex_63 < count($__whileKeys_63)) :
    $__whileKey_63 = $__whileKeys_63[$__whileIndex_63];
    $teacher = $__whileItems_63[$__whileKey_63];
    ++$__whileIndex_63; ?>
                                <option value="<?= (int) $teacher['id'] ?>"><?= e($teacher['full_name']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </label>
                </div>
                <div class="form-actions"><button class="button primary">Tambah</button><button type="button" class="button outline" data-close-teaching-dialog>Batal</button></div>
            </form>
        </dialog>

        <dialog class="class-dialog teaching-dialog" id="teaching-copy-dialog">
            <div class="class-dialog-head"><div><h3>Salin Mengajar</h3></div><button type="button" class="teaching-dialog-close" data-close-teaching-dialog aria-label="Tutup">×</button></div>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="copy_assignments">
                <input type="hidden" name="return_tab" value="teaching">
                <input type="hidden" name="return_teaching_grade" value="<?= $selectedTeachingGrade ?>">
                <input type="hidden" name="return_teaching_class_id" value="<?= $selectedTeachingClassId ?>">
                <input type="hidden" name="source_class_id" value="<?= $selectedTeachingClassId ?>">
                <label>Kelas Tujuan
                    <select name="target_class_id" required>
                        <option value="">Pilih Kelas</option>
                        <?php $__whileItems_64 = (
$teachingClasses
);
$__whileKeys_64 = array_keys($__whileItems_64);
$__whileIndex_64 = 0;
while ($__whileIndex_64 < count($__whileKeys_64)) :
    $__whileKey_64 = $__whileKeys_64[$__whileIndex_64];
    $class = $__whileItems_64[$__whileKey_64];
    ++$__whileIndex_64; ?>
                            <?php if ((int) $class['id'] !== $selectedTeachingClassId): ?>
                                <option value="<?= (int) $class['id'] ?>"><?= e($class['class_name']) ?></option>
                            <?php endif; ?>
                        <?php endwhile; ?>
                    </select>
                </label>
                <div class="form-actions"><button class="button primary">Salin Mengajar</button><button type="button" class="button outline" data-close-teaching-dialog>Batal</button></div>
            </form>
        </dialog>
    </section>
    <script>
        (function () {
            var table = document.getElementById('teaching-data-table');
            var search = document.getElementById('teaching-search');
            var pageSize = document.getElementById('teaching-page-size');
            var status = document.getElementById('teaching-table-status');
            var pageLabel = document.getElementById('teaching-current-page');
            var emptyRow = document.getElementById('teaching-empty-row');
            if (!table || !search || !pageSize || !status || !pageLabel || !emptyRow) return;
            var rows = Array.prototype.slice.call(table.querySelectorAll('[data-teaching-row]'));
            var sortHeaders = Array.prototype.slice.call(table.querySelectorAll('thead th[data-sort-column]'));
            var currentPage = 1;
            var sortColumn = -1;
            var sortDirection = 1;

            function matchingRows() {
                var term = search.value.trim().toLocaleLowerCase();
                var matches = rows.filter(function (row) {
                    return Array.prototype.slice.call(row.cells, 0, -1).map(function (cell) {
                        return cell.getAttribute('data-search-value') || cell.textContent;
                    }).join(' ').toLocaleLowerCase().includes(term);
                });
                if (sortColumn >= 0) {
                    matches.sort(function (left, right) {
                        if (sortColumn === 0) return (rows.indexOf(left) - rows.indexOf(right)) * sortDirection;
                        var leftCell = left.cells[sortColumn];
                        var rightCell = right.cells[sortColumn];
                        var leftValue = leftCell.getAttribute('data-search-value') || leftCell.textContent.trim();
                        var rightValue = rightCell.getAttribute('data-search-value') || rightCell.textContent.trim();
                        if (sortColumn === 5) {
                            return ((parseInt(leftValue, 10) || 0) - (parseInt(rightValue, 10) || 0)) * sortDirection;
                        }
                        return leftValue.localeCompare(rightValue, 'id', {numeric: true, sensitivity: 'base'}) * sortDirection;
                    });
                }
                return matches;
            }

            function renderTable() {
                var matches = matchingRows();
                var size = parseInt(pageSize.value, 10) || 10;
                var pageCount = Math.max(1, Math.ceil(matches.length / size));
                currentPage = Math.min(currentPage, pageCount);
                var firstIndex = (currentPage - 1) * size;
                var visibleRows = matches.slice(firstIndex, firstIndex + size);
                var otherRows = rows.filter(function (row) { return visibleRows.indexOf(row) === -1; });
                visibleRows.concat(otherRows).forEach(function (row) {
                    table.tBodies[0].insertBefore(row, emptyRow);
                    row.hidden = visibleRows.indexOf(row) === -1;
                });
                visibleRows.forEach(function (row, index) {
                    row.querySelector('[data-row-number]').textContent = String(firstIndex + index + 1);
                });
                emptyRow.hidden = matches.length > 0;
                status.textContent = matches.length
                    ? 'Showing ' + (firstIndex + 1) + ' to ' + Math.min(firstIndex + size, matches.length) + ' of ' + matches.length + ' entries'
                    : 'Showing 0 to 0 of 0 entries';
                pageLabel.textContent = String(currentPage);
                document.querySelectorAll('.teaching-pagination [data-page]').forEach(function (button) {
                    button.disabled = button.getAttribute('data-page') === 'first' || button.getAttribute('data-page') === 'previous'
                        ? currentPage === 1
                        : currentPage === pageCount;
                });
            }

            search.addEventListener('input', function () { currentPage = 1; renderTable(); });
            pageSize.addEventListener('change', function () { currentPage = 1; renderTable(); });
            function sortByHeader(header) {
                var column = parseInt(header.getAttribute('data-sort-column'), 10);
                sortDirection = sortColumn === column ? sortDirection * -1 : 1;
                sortColumn = column;
                sortHeaders.forEach(function (item) { item.setAttribute('aria-sort', 'none'); });
                header.setAttribute('aria-sort', sortDirection === 1 ? 'ascending' : 'descending');
                currentPage = 1;
                renderTable();
            }
            sortHeaders.forEach(function (header) {
                header.addEventListener('click', function () { sortByHeader(header); });
                header.addEventListener('keydown', function (event) {
                    if (event.key === 'Enter' || event.key === ' ') {
                        event.preventDefault();
                        sortByHeader(header);
                    }
                });
            });
            document.querySelectorAll('.teaching-pagination [data-page]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var pageCount = Math.max(1, Math.ceil(matchingRows().length / (parseInt(pageSize.value, 10) || 10)));
                    var direction = button.getAttribute('data-page');
                    if (direction === 'first') currentPage = 1;
                    if (direction === 'previous') currentPage -= 1;
                    if (direction === 'next') currentPage += 1;
                    if (direction === 'last') currentPage = pageCount;
                    renderTable();
                });
            });
            function tableData() {
                var headers = Array.prototype.slice.call(table.querySelectorAll('thead th'), 0, -1)
                    .map(function (cell) { return cell.textContent.trim(); });
                var data = matchingRows().map(function (row, index) {
                    var values = Array.prototype.slice.call(row.cells, 0, -1).map(function (cell) {
                        return cell.getAttribute('data-export-value') || cell.textContent.trim();
                    });
                    values[0] = String(index + 1);
                    return values;
                });
                return [headers].concat(data);
            }
            document.getElementById('copy-teaching').addEventListener('click', function () {
                var text = tableData().map(function (row) { return row.join('\t'); }).join('\n');
                var field = document.createElement('textarea');
                field.value = text;
                field.setAttribute('readonly', '');
                field.style.position = 'fixed';
                field.style.opacity = '0';
                document.body.appendChild(field);
                field.select();
                var copied = document.execCommand('copy');
                field.remove();
                if (!copied) alert('Penyalinan tidak tersedia di browser ini.');
            });
            document.getElementById('print-teaching').addEventListener('click', function () { window.print(); });
            document.getElementById('export-teaching').addEventListener('click', function () {
                var csv = tableData().map(function (row) {
                    return row.map(function (cell) {
                        var safeCell = /^[=+\-@\t\r]/.test(cell) ? "'" + cell : cell;
                        return '"' + safeCell.replace(/"/g, '""') + '"';
                    }).join(',');
                }).join('\r\n');
                var file = new Blob(['\uFEFF' + csv], {type: 'text/csv;charset=utf-8'});
                var link = document.createElement('a');
                var downloadUrl = URL.createObjectURL(file);
                link.href = downloadUrl;
                link.download = 'data-mengajar-guru.csv';
                document.body.appendChild(link);
                link.click();
                link.remove();
                window.setTimeout(function () { URL.revokeObjectURL(downloadUrl); }, 1000);
            });
            window.addEventListener('beforeprint', function () {
                var printableRows = matchingRows();
                rows.forEach(function (row) { row.hidden = printableRows.indexOf(row) === -1; });
            });
            window.addEventListener('afterprint', renderTable);

            var filterForm = document.getElementById('teaching-filter-form');
            var gradeFilter = document.getElementById('teaching-grade-filter');
            var classFilter = document.getElementById('teaching-class-filter');
            function updateClassOptions(resetSelection) {
                var firstOption = '';
                Array.prototype.slice.call(classFilter.options).forEach(function (option) {
                    var available = option.value === '' || option.getAttribute('data-grade') === gradeFilter.value;
                    option.hidden = !available;
                    option.disabled = !available;
                    if (!firstOption && available && option.value !== '') firstOption = option.value;
                });
                var selectedOption = classFilter.options[classFilter.selectedIndex];
                if (resetSelection || !selectedOption || selectedOption.hidden) {
                    classFilter.value = firstOption;
                }
            }
            gradeFilter.addEventListener('change', function () {
                updateClassOptions(true);
                filterForm.submit();
            });
            classFilter.addEventListener('change', function () { filterForm.submit(); });
            updateClassOptions(false);

            var addClass = document.getElementById('teaching-add-class');
            var addSubject = document.getElementById('teaching-add-subject');
            function updateAddSubjectOptions() {
                Array.prototype.slice.call(addSubject.options).forEach(function (option) {
                    var available = option.value === '' || option.getAttribute('data-class-id') === addClass.value;
                    option.hidden = !available;
                    option.disabled = !available;
                });
                addSubject.value = '';
            }
            addClass.addEventListener('change', updateAddSubjectOptions);
            updateAddSubjectOptions();

            document.querySelectorAll('.teaching-teacher-select').forEach(function (select) {
                select.addEventListener('change', function () {
                    if (select.value !== '') select.form.submit();
                });
            });
            document.querySelectorAll('[data-open-teaching-dialog]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var dialog = document.getElementById(button.getAttribute('data-open-teaching-dialog'));
                    if (dialog && typeof dialog.showModal === 'function') dialog.showModal();
                });
            });
            document.querySelectorAll('[data-close-teaching-dialog]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var dialog = button.closest('dialog');
                    if (dialog) dialog.close();
                });
            });
            renderTable();
        }());
    </script>
<?php elseif ($tab === 'lembaga-settings'): ?>
    <div class="page-heading"><div><h2>Pengaturan Lembaga</h2><p>Periode akademik aktif dan preferensi aplikasi madrasah.</p></div></div>
    <section class="panel"><div class="panel-head"><div><h3>Periode akademik aktif</h3><p>Perubahan periode tersinkron ke badge operator serta proses nilai dan rapor.</p></div></div>
        <?php if ($activePeriodRow): ?>
            <form method="post" class="toolbar">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="update_academic_period_settings"><input type="hidden" name="return_tab" value="lembaga-settings">
                <label>Tahun ajaran<select name="school_year" required><?php $__whileItems_65 = (
$availableSchoolYears
);
$__whileKeys_65 = array_keys($__whileItems_65);
$__whileIndex_65 = 0;
while ($__whileIndex_65 < count($__whileKeys_65)) :
    $__whileKey_65 = $__whileKeys_65[$__whileIndex_65];
    $schoolYearOption = $__whileItems_65[$__whileKey_65];
    ++$__whileIndex_65; ?><option value="<?= e($schoolYearOption) ?>" <?= $schoolYearOption === $activePeriodRow['school_year'] ? 'selected' : '' ?>><?= e($schoolYearOption) ?></option><?php endwhile; ?></select></label>
                <label>Semester<select name="semester" id="active-semester" required><?php $__whileItems_66 = (
$periodRows
);
$__whileKeys_66 = array_keys($__whileItems_66);
$__whileIndex_66 = 0;
while ($__whileIndex_66 < count($__whileKeys_66)) :
    $__whileKey_66 = $__whileKeys_66[$__whileIndex_66];
    $periodOption = $__whileItems_66[$__whileKey_66];
    ++$__whileIndex_66; ?><option value="<?= e($periodOption['semester']) ?>" data-school-year="<?= e($periodOption['school_year']) ?>" <?= $periodOption['period_name'] === $activePeriodRow['period_name'] ? 'selected' : '' ?>><?= e($periodOption['semester']) ?></option><?php endwhile; ?></select></label>
                <button class="button primary">Simpan periode aktif</button>
            </form>
            <script>
                (function () {
                    var year = document.querySelector('[name="school_year"]');
                    var semester = document.getElementById('active-semester');
                    if (!year || !semester) return;
                    function filterSemesters() {
                        Array.prototype.forEach.call(semester.options, function (option) {
                            option.disabled = option.getAttribute('data-school-year') !== year.value;
                            option.hidden = option.disabled;
                        });
                        if (semester.selectedOptions.length && semester.selectedOptions[0].disabled) {
                            var available = Array.prototype.find.call(semester.options, function (option) {
                                return !option.disabled;
                            });
                            if (available) semester.value = available.value;
                        }
                    }
                    year.addEventListener('change', filterSemesters);
                    filterSemesters();
                }());
            </script>
        <?php else: ?>
            <p>Belum ada periode akademik. Buat periode terlebih dahulu pada halaman <a href="index.php?tab=reports">Rapor</a>.</p>
        <?php endif; ?>
    </section>
    <section class="panel"><div class="panel-head"><div><h3>Kurikulum dan integrasi</h3><p>Pengaturan tersimpan di database; rahasia integrasi tidak disimpan di aplikasi.</p></div></div>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="update_app_settings"><input type="hidden" name="return_tab" value="lembaga-settings">
            <?php if (!$recaptchaKeysConfigured): ?><input type="hidden" name="recaptcha_enabled" value="0"><?php endif; ?>
            <div class="form-grid">
                <label>Kurikulum aktif
                    <select name="active_curriculum" required>
                        <?php $__whileItems_67 = (
curriculum_options()
);
$__whileKeys_67 = array_keys($__whileItems_67);
$__whileIndex_67 = 0;
while ($__whileIndex_67 < count($__whileKeys_67)) :
    $__whileKey_67 = $__whileKeys_67[$__whileIndex_67];
    $curriculumOption = $__whileItems_67[$__whileKey_67];
    ++$__whileIndex_67; ?>
                            <option value="<?= e($curriculumOption) ?>" <?= $activeCurriculum === $curriculumOption ? 'selected' : '' ?>><?= e($curriculumOption) ?></option>
                        <?php endwhile; ?>
                    </select>
                    <small class="muted">Perubahan akan diterapkan ke semua kelas dan menyinkronkan mapelnya.</small>
                </label>
                <?php if ($recaptchaKeysConfigured): ?>
                    <label>Google reCAPTCHA<select name="recaptcha_enabled"><option value="0" <?= $recaptchaEnabled ? '' : 'selected' ?>>Nonaktif</option><option value="1" <?= $recaptchaEnabled ? 'selected' : '' ?>>Aktif</option></select></label>
                <?php else: ?>
                    <label>Google reCAPTCHA<input value="Belum dikonfigurasi" disabled></label>
                <?php endif; ?>
            </div>
            <p class="muted">Untuk mengaktifkan reCAPTCHA, atur <code>RDM_RECAPTCHA_SITE_KEY</code> dan <code>RDM_RECAPTCHA_SECRET_KEY</code> sebagai environment server serta aktifkan ekstensi PHP cURL. Secret key tidak dimasukkan melalui halaman ini.</p>
            <div class="form-actions"><button class="button primary">Simpan pengaturan</button></div>
        </form>
        <hr>
        <div class="panel-head"><div><h3>Aplikasi Mobile</h3><p><label><input type="checkbox" disabled> Aktifkan akses mobile</label></p><small class="muted">Belum aktif: repositori ini belum memiliki aplikasi Android/iOS atau spesifikasi API mobile, jadi toggle saja tidak akan mengaktifkan integrasi.</small></div></div>
    </section>
<?php elseif ($tab === 'subjects'): ?>
    <div class="page-heading"><div><h2>Mata Pelajaran</h2><p>Data mapel, induk, kelompok, jurusan, JJM, dan urutan tersimpan pada database.</p></div><button class="button primary" id="open-subject-dialog" type="button">Tambah mapel</button></div>
    <dialog class="subject-dialog" id="subject-dialog" aria-labelledby="subject-dialog-title">
        <div class="subject-dialog-head"><div><h3 id="subject-dialog-title"><?= $subjectToEdit ? 'Ubah mata pelajaran' : 'Tambah mata pelajaran' ?></h3><p>Kode mapel harus unik. JJM diisi dalam jumlah jam per minggu.</p></div><button class="button outline" id="close-subject-dialog" type="button">Tutup</button></div>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="<?= $subjectToEdit ? 'update_subject' : 'create_subject' ?>"><input type="hidden" name="return_tab" value="subjects">
            <?php if ($subjectToEdit): ?><input type="hidden" name="subject_id" value="<?= (int) $subjectToEdit['id'] ?>"><?php endif; ?>
            <div class="form-grid">
                <label>Kode<input name="subject_code" maxlength="15" required value="<?= e($subjectToEdit['subject_code'] ?? '') ?>"></label>
                <label>Nama mata pelajaran<input id="subject-name" name="subject_name" maxlength="100" required value="<?= e($subjectToEdit['subject_name'] ?? '') ?>"></label>
                <label>Induk<select id="subject-parent-group" name="parent_group"><option value="" <?= ($subjectToEdit['parent_group'] ?? '') === '' ? 'selected' : '' ?>>Kosong</option><option value="Agama" <?= ($subjectToEdit['parent_group'] ?? '') === 'Agama' ? 'selected' : '' ?>>Agama</option></select><small class="muted">Otomatis untuk SKI, Akidah, Akidah Akhlak, Al-Qur'an Hadist, dan Fiqih.</small></label>
                <label>Kelompok<select name="curriculum_group"><option <?= ($subjectToEdit['curriculum_group'] ?? 'Intrakurikuler') === 'Intrakurikuler' ? 'selected' : '' ?>>Intrakurikuler</option><option <?= ($subjectToEdit['curriculum_group'] ?? '') === 'Madrasah' ? 'selected' : '' ?>>Madrasah</option><option <?= ($subjectToEdit['curriculum_group'] ?? '') === 'Muatan Lokal' ? 'selected' : '' ?>>Muatan Lokal</option></select></label>
                <fieldset class="curriculum-checkboxes"><legend>Kurikulum berlaku</legend>
                    <?php $__whileItems_68 = (
curriculum_options()
);
$__whileKeys_68 = array_keys($__whileItems_68);
$__whileIndex_68 = 0;
while ($__whileIndex_68 < count($__whileKeys_68)) :
    $__whileKey_68 = $__whileKeys_68[$__whileIndex_68];
    $curriculumOption = $__whileItems_68[$__whileKey_68];
    ++$__whileIndex_68; ?>
                        <label><input type="checkbox" name="curriculums[]" value="<?= e($curriculumOption) ?>" <?= in_array($curriculumOption, $subjectCurriculums, true) ? 'checked' : '' ?>> <?= e($curriculumOption) ?></label>
                    <?php endwhile; ?>
                    <small class="muted">Mapel Madrasah dan Muatan Lokal tetap dapat dipakai sebagai tambahan.</small>
                </fieldset>
                <label>Jurusan<input name="major" maxlength="100" required value="<?= e($subjectToEdit['major'] ?? 'UMUM') ?>"></label>
                <label>JJM / minggu<input name="weekly_hours" type="number" min="0" max="60" required value="<?= (int) ($subjectToEdit['weekly_hours'] ?? 0) ?>"></label>
            </div>
            <div class="form-actions"><button class="button primary"><?= $subjectToEdit ? 'Simpan perubahan' : 'Tambah mapel' ?></button><?php if ($subjectToEdit): ?><a class="button outline" href="index.php?tab=subjects">Batal</a><?php endif; ?></div>
        </form>
    </dialog>
    <script>
        (function () {
            var dialog = document.getElementById('subject-dialog');
            var openButton = document.getElementById('open-subject-dialog');
            var closeButton = document.getElementById('close-subject-dialog');
            var nameField = document.getElementById('subject-name');
            var parentField = document.getElementById('subject-parent-group');
            var religiousSubjects = [
                'ski', 'skisejarahkebudayaanislam', 'sejarahkebudayaanislam',
                'akidah', 'aqidah', 'akidahakhlak', 'aqidahakhlak',
                'alquranhadist', 'alquranhadis', 'alquranhadits', 'alquranhadith',
                'quranhadist', 'quranhadis', 'quranhadits', 'quranhadith',
                'fiqih', 'fikih'
            ];
            function updateParentGroup() {
                var name = nameField.value.toLocaleLowerCase().replace(/[^a-z0-9]/g, '');
                parentField.value = religiousSubjects.some(function (subject) {
                    return name === subject;
                }) ? 'Agama' : '';
            }
            if (!dialog || !openButton || !closeButton || !nameField || !parentField) return;
            openButton.addEventListener('click', function () { dialog.showModal(); });
            closeButton.addEventListener('click', function () { dialog.close(); });
            dialog.addEventListener('click', function (event) {
                if (event.target === dialog) dialog.close();
            });
            nameField.addEventListener('input', updateParentGroup);
            updateParentGroup();
            <?php if ($subjectToEdit): ?>dialog.showModal();<?php endif; ?>
        }());
    </script>
    <section class="panel subject-table-panel"><div class="panel-head"><div><h3>Daftar mata pelajaran</h3><p><?= count($subjects) ?> mata pelajaran · ubah posisi dengan tombol panah.</p></div></div>
        <div class="subject-curriculum-filter subject-no-print">
            <label for="subject-curriculum-filter">Kurikulum</label>
            <select id="subject-curriculum-filter">
                <option value="all">Semua kurikulum</option>
                <?php $__whileItems_69 = (
curriculum_options()
);
$__whileKeys_69 = array_keys($__whileItems_69);
$__whileIndex_69 = 0;
while ($__whileIndex_69 < count($__whileKeys_69)) :
    $__whileKey_69 = $__whileKeys_69[$__whileIndex_69];
    $curriculumOption = $__whileItems_69[$__whileKey_69];
    ++$__whileIndex_69; ?>
                    <option value="<?= e($curriculumOption) ?>" <?= $activeCurriculum === $curriculumOption ? 'selected' : '' ?>><?= e($curriculumOption) ?></option>
                <?php endwhile; ?>
            </select>
        </div>
        <div class="class-table-tools subject-no-print">
            <div class="class-table-actions">
                <button class="class-tool-button" id="copy-subjects" type="button">Copy</button>
                <button class="class-tool-button" id="print-subjects" type="button">Print</button>
                <button class="class-tool-button" id="export-subjects" type="button">Excel</button>
                <label>Show
                    <select id="subject-page-size">
                        <?php $__whileItems_70 = (
[10, 25, 50, 100]
);
$__whileKeys_70 = array_keys($__whileItems_70);
$__whileIndex_70 = 0;
while ($__whileIndex_70 < count($__whileKeys_70)) :
    $__whileKey_70 = $__whileKeys_70[$__whileIndex_70];
    $pageSize = $__whileItems_70[$__whileKey_70];
    ++$__whileIndex_70; ?>
                            <option value="<?= $pageSize ?>"><?= $pageSize ?></option>
                        <?php endwhile; ?>
                    </select>
                    entries
                </label>
            </div>
            <label class="class-search">Search:
                <input id="subject-search" type="search" autocomplete="off" placeholder="Kode atau nama mapel">
            </label>
        </div>
        <div class="table-wrap"><table class="subject-data-table" id="subject-data-table"><thead><tr><th scope="col" data-sort-column="0" aria-sort="none" tabindex="0" aria-label="Urutkan berdasarkan nomor">Nomor</th><th scope="col" data-sort-column="1" aria-sort="none" tabindex="0" aria-label="Urutkan berdasarkan kode">Kode</th><th scope="col" data-sort-column="2" aria-sort="none" tabindex="0" aria-label="Urutkan berdasarkan mata pelajaran">Mata Pelajaran</th><th scope="col" data-sort-column="3" aria-sort="none" tabindex="0" aria-label="Urutkan berdasarkan induk">Induk</th><th scope="col" data-sort-column="4" aria-sort="none" tabindex="0" aria-label="Urutkan berdasarkan kelompok">Kelompok</th><th scope="col" data-sort-column="5" aria-sort="none" tabindex="0" aria-label="Urutkan berdasarkan jurusan">Jurusan</th><th scope="col" data-sort-column="6" aria-sort="none" tabindex="0" aria-label="Urutkan berdasarkan JJM">JJM</th><th scope="col" data-sort-column="7" aria-sort="none" tabindex="0" aria-label="Urutkan berdasarkan urutan">Urutan</th><th scope="col">Aksi</th></tr></thead><tbody>
        <?php $__whileItems_71 = (
$subjects
);
$__whileKeys_71 = array_keys($__whileItems_71);
$__whileIndex_71 = 0;
while ($__whileIndex_71 < count($__whileKeys_71)) :
    $__whileKey_71 = $__whileKeys_71[$__whileIndex_71];
    $subject = $__whileItems_71[$__whileKey_71];
    ++$__whileIndex_71; ?><tr data-subject-row data-curriculums="<?= e((string) $subject['curricula']) ?>"><td data-row-number></td><td><?= e($subject['subject_code']) ?></td><td class="name-cell"><?= e($subject['subject_name']) ?></td><td><?= e($subject['parent_group'] ?: '-') ?></td><td><?= e($subject['curriculum_group']) ?></td><td><?= e($subject['major']) ?></td><td><?= (int) $subject['weekly_hours'] ?: '-' ?></td><td><?= (int) $subject['sort_order'] ?></td><td><div class="inline-form">
            <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="move_subject"><input type="hidden" name="return_tab" value="subjects"><input type="hidden" name="subject_id" value="<?= (int) $subject['id'] ?>"><input type="hidden" name="direction" value="up"><button class="button secondary" aria-label="Naikkan urutan">↑</button></form>
            <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="move_subject"><input type="hidden" name="return_tab" value="subjects"><input type="hidden" name="subject_id" value="<?= (int) $subject['id'] ?>"><input type="hidden" name="direction" value="down"><button class="button secondary" aria-label="Turunkan urutan">↓</button></form>
            <a class="button outline" href="index.php?tab=subjects&amp;edit_subject_id=<?= (int) $subject['id'] ?>">Ubah</a>
            <form method="post" onsubmit="return confirm('Hapus mata pelajaran ini? Mapel yang sudah memiliki penugasan tidak dapat dihapus.')"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete_subject"><input type="hidden" name="return_tab" value="subjects"><input type="hidden" name="subject_id" value="<?= (int) $subject['id'] ?>"><button class="button danger">Hapus</button></form>
        </div></td></tr><?php endwhile; ?>
        <tr id="subject-empty-row" class="subject-empty-row" hidden><td colspan="9">Tidak ada mata pelajaran yang cocok.</td></tr>
        </tbody></table></div>
        <div class="class-table-footer subject-no-print">
            <span id="subject-table-status" aria-live="polite"></span>
            <nav class="class-pagination subject-pagination" aria-label="Navigasi halaman tabel mata pelajaran">
                <button type="button" data-page="first">First</button>
                <button type="button" data-page="previous">Previous</button>
                <span id="subject-current-page">1</span>
                <button type="button" data-page="next">Next</button>
                <button type="button" data-page="last">Last</button>
            </nav>
        </div>
        <script>
            (function () {
                var search = document.getElementById('subject-search');
                var table = document.getElementById('subject-data-table');
                var pageSize = document.getElementById('subject-page-size');
                var curriculumFilter = document.getElementById('subject-curriculum-filter');
                var status = document.getElementById('subject-table-status');
                var pageLabel = document.getElementById('subject-current-page');
                var emptyRow = document.getElementById('subject-empty-row');
                if (!search || !table || !pageSize || !curriculumFilter || !status || !pageLabel || !emptyRow) return;
                var rows = Array.prototype.slice.call(table.querySelectorAll('[data-subject-row]'));
                var sortHeaders = Array.prototype.slice.call(table.querySelectorAll('thead th[data-sort-column]'));
                var currentPage = 1;
                var sortColumn = -1;
                var sortDirection = 1;
                function matchingRows() {
                    var term = search.value.trim().toLocaleLowerCase();
                    var selectedCurriculum = curriculumFilter.value;
                    var matches = rows.filter(function (row) {
                        var searchableText = Array.prototype.slice.call(row.cells, 0, -1)
                            .map(function (cell) { return cell.textContent; })
                            .join(' ')
                            .toLocaleLowerCase();
                        var curriculums = (row.getAttribute('data-curriculums') || '').split(',').map(function (value) {
                            return value.trim();
                        });
                        return searchableText.includes(term)
                            && (selectedCurriculum === 'all' || curriculums.includes(selectedCurriculum));
                    });
                    if (sortColumn >= 0) {
                        matches.sort(function (left, right) {
                            var comparison;
                            if (sortColumn === 0) {
                                comparison = rows.indexOf(left) - rows.indexOf(right);
                            } else if (sortColumn === 6 || sortColumn === 7) {
                                var leftValue = parseFloat(left.cells[sortColumn].textContent.trim());
                                var rightValue = parseFloat(right.cells[sortColumn].textContent.trim());
                                comparison = isNaN(leftValue) ? (isNaN(rightValue) ? 0 : 1)
                                    : (isNaN(rightValue) ? -1 : leftValue - rightValue);
                            } else {
                                comparison = left.cells[sortColumn].textContent.trim().localeCompare(
                                    right.cells[sortColumn].textContent.trim(),
                                    'id',
                                    {numeric: true, sensitivity: 'base'}
                                );
                            }
                            return comparison * sortDirection;
                        });
                    }
                    return matches;
                }
                function renderTable() {
                    var matches = matchingRows();
                    var size = parseInt(pageSize.value, 10) || 10;
                    var pageCount = Math.max(1, Math.ceil(matches.length / size));
                    currentPage = Math.min(currentPage, pageCount);
                    var firstIndex = (currentPage - 1) * size;
                    rows.forEach(function (row) { row.hidden = true; });
                    var visibleRows = matches.slice(firstIndex, firstIndex + size);
                    var otherRows = rows.filter(function (row) { return visibleRows.indexOf(row) === -1; });
                    visibleRows.concat(otherRows).forEach(function (row) {
                        table.tBodies[0].insertBefore(row, emptyRow);
                    });
                    visibleRows.forEach(function (row, index) {
                        row.hidden = false;
                        row.querySelector('[data-row-number]').textContent = String(firstIndex + index + 1);
                    });
                    emptyRow.hidden = matches.length > 0;
                    status.textContent = matches.length
                        ? 'Showing ' + (firstIndex + 1) + ' to ' + Math.min(firstIndex + size, matches.length) + ' of ' + matches.length + ' entries'
                        : 'Showing 0 to 0 of 0 entries';
                    pageLabel.textContent = String(currentPage);
                    document.querySelectorAll('.subject-pagination [data-page]').forEach(function (button) {
                        button.disabled = button.getAttribute('data-page') === 'first' || button.getAttribute('data-page') === 'previous'
                            ? currentPage === 1
                            : currentPage === pageCount;
                    });
                }
                search.addEventListener('input', function () { currentPage = 1; renderTable(); });
                curriculumFilter.addEventListener('change', function () { currentPage = 1; renderTable(); });
                pageSize.addEventListener('change', function () { currentPage = 1; renderTable(); });
                function sortByHeader(header) {
                    var column = parseInt(header.getAttribute('data-sort-column'), 10);
                    if (sortColumn === column) {
                        sortDirection *= -1;
                    } else {
                        sortColumn = column;
                        sortDirection = 1;
                    }
                    sortHeaders.forEach(function (sortHeader) { sortHeader.setAttribute('aria-sort', 'none'); });
                    header.setAttribute('aria-sort', sortDirection === 1 ? 'ascending' : 'descending');
                    currentPage = 1;
                    renderTable();
                }
                sortHeaders.forEach(function (header) {
                    header.addEventListener('click', function () { sortByHeader(header); });
                    header.addEventListener('keydown', function (event) {
                        if (event.key === 'Enter' || event.key === ' ') {
                            event.preventDefault();
                            sortByHeader(header);
                        }
                    });
                });
                document.querySelectorAll('.subject-pagination [data-page]').forEach(function (button) {
                    button.addEventListener('click', function () {
                        var pageCount = Math.max(1, Math.ceil(matchingRows().length / (parseInt(pageSize.value, 10) || 10)));
                        var direction = button.getAttribute('data-page');
                        if (direction === 'first') currentPage = 1;
                        if (direction === 'previous') currentPage -= 1;
                        if (direction === 'next') currentPage += 1;
                        if (direction === 'last') currentPage = pageCount;
                        renderTable();
                    });
                });
                function tableData() {
                    var headers = Array.prototype.slice.call(table.querySelectorAll('thead th'), 0, -1)
                        .map(function (cell) { return cell.textContent.trim(); });
                    var data = matchingRows().map(function (row, index) {
                        var values = Array.prototype.slice.call(row.cells, 0, -1)
                            .map(function (cell) { return cell.textContent.trim(); });
                        values[0] = String(index + 1);
                        return values;
                    });
                    return [headers].concat(data);
                }
                document.getElementById('copy-subjects').addEventListener('click', function () {
                    var text = tableData().map(function (row) { return row.join('\t'); }).join('\n');
                    var field = document.createElement('textarea');
                    field.value = text;
                    field.setAttribute('readonly', '');
                    field.style.position = 'fixed';
                    field.style.opacity = '0';
                    document.body.appendChild(field);
                    field.select();
                    var copied = document.execCommand('copy');
                    field.remove();
                    if (!copied) alert('Penyalinan tidak tersedia di browser ini.');
                });
                document.getElementById('print-subjects').addEventListener('click', function () { window.print(); });
                document.getElementById('export-subjects').addEventListener('click', function () {
                    var csv = tableData().map(function (row) {
                        return row.map(function (cell) { return '"' + cell.replace(/"/g, '""') + '"'; }).join(',');
                    }).join('\r\n');
                    var file = new Blob(['\uFEFF' + csv], {type: 'text/csv;charset=utf-8'});
                    var link = document.createElement('a');
                    var downloadUrl = URL.createObjectURL(file);
                    link.href = downloadUrl;
                    link.download = 'data-mata-pelajaran.csv';
                    document.body.appendChild(link);
                    link.click();
                    link.remove();
                    window.setTimeout(function () { URL.revokeObjectURL(downloadUrl); }, 1000);
                });
                renderTable();
            }());
        </script>
    </section>
<?php elseif ($tab === 'classes'): ?>
    <section class="panel class-management-panel">
        <div class="class-management-heading">
            <div><h2>Data Kelas</h2><p>Master Data</p></div>
            <div class="class-management-actions class-no-print">
                <button class="button class-add-button" id="open-create-class" type="button">+ Tambah</button>
                <button class="button class-bulk-button" id="open-bulk-class" type="button">+ Tambah Sekaligus</button>
            </div>
        </div>
        <div class="class-grade-filter class-no-print">
            <label for="class-grade-filter">Tingkat</label>
            <select id="class-grade-filter">
                <option value="all" <?= $selectedClassGrade === 'all' ? 'selected' : '' ?>>Semua</option>
                <?php $__whileItems_72 = (
$gradeLabels
);
$__whileKeys_72 = array_keys($__whileItems_72);
$__whileIndex_72 = 0;
while ($__whileIndex_72 < count($__whileKeys_72)) :
    $__whileKey_72 = $__whileKeys_72[$__whileIndex_72];
    $gradeValue = $__whileKey_72;
    $gradeLabel = $__whileItems_72[$gradeValue];
    ++$__whileIndex_72; ?>
                    <option value="<?= $gradeValue ?>" <?= $selectedClassGrade === (string) $gradeValue ? 'selected' : '' ?>><?= e($gradeLabel) ?></option>
                <?php endwhile; ?>
            </select>
        </div>
        <div class="class-table-tools class-no-print">
            <div class="class-table-actions">
                <button class="class-tool-button" id="copy-classes" type="button">Copy</button>
                <button class="class-tool-button" id="print-classes" type="button">Print</button>
                <button class="class-tool-button" id="export-classes" type="button">Excel</button>
                <label>Show
                    <select id="class-page-size">
                        <?php $__whileItems_73 = (
[10, 25, 50, 100]
);
$__whileKeys_73 = array_keys($__whileItems_73);
$__whileIndex_73 = 0;
while ($__whileIndex_73 < count($__whileKeys_73)) :
    $__whileKey_73 = $__whileKeys_73[$__whileIndex_73];
    $pageSize = $__whileItems_73[$__whileKey_73];
    ++$__whileIndex_73; ?>
                            <option value="<?= $pageSize ?>"><?= $pageSize ?></option>
                        <?php endwhile; ?>
                    </select>
                    entries
                </label>
            </div>
            <label class="class-search">Search:
                <input id="class-search" type="search" autocomplete="off">
            </label>
        </div>
        <div class="table-wrap">
            <table class="class-data-table" id="class-data-table">
                <thead><tr><th>No</th><th>Nama Kelas</th><th>Jumlah Siswa</th><th>Wali Kelas</th><th>Tingkat</th><th>Jurusan</th><th>Jenis</th><th>Kurikulum</th><th>Aksi</th></tr></thead>
                <tbody>
                    <?php $__whileItems_74 = (
$classRows
);
$__whileKeys_74 = array_keys($__whileItems_74);
$__whileIndex_74 = 0;
while ($__whileIndex_74 < count($__whileKeys_74)) :
    $__whileKey_74 = $__whileKeys_74[$__whileIndex_74];
    $class = $__whileItems_74[$__whileKey_74];
    ++$__whileIndex_74; ?>
                        <?php $curriculumLabel = $class['curriculum'] === 'Kurikulum Merdeka' ? 'Kurmer' : ($class['curriculum'] === 'Kurikulum 2013' ? 'K13' : $class['curriculum']); ?>
                        <tr data-class-row data-grade-level="<?= (int) $class['grade_level'] ?>">
                            <td data-row-number></td>
                            <td class="name-cell"><?= e($class['class_name']) ?></td>
                            <td><?= (int) $class['students'] ?></td>
                            <td><?= e($class['homeroom_name'] ?? 'Belum ditentukan') ?></td>
                            <td><?= e($gradeLabels[(int) $class['grade_level']] ?? (string) $class['grade_level']) ?></td>
                            <td><?= e($class['major']) ?></td>
                            <td><?= e($class['class_type']) ?></td>
                            <td><?= e($curriculumLabel) ?></td>
                            <td><a class="button class-edit-button" href="index.php?tab=classes&amp;edit_class_id=<?= (int) $class['id'] ?>">✎ Edit</a></td>
                        </tr>
                    <?php endwhile; ?>
                    <tr class="class-empty-row" id="class-empty-row" hidden><td colspan="9">Tidak ada data kelas.</td></tr>
                </tbody>
            </table>
        </div>
        <div class="class-table-footer class-no-print">
            <span id="class-table-status" aria-live="polite"></span>
            <nav class="class-pagination" aria-label="Navigasi halaman tabel kelas">
                <button type="button" data-page="first">First</button>
                <button type="button" data-page="previous">Previous</button>
                <span id="class-current-page">1</span>
                <button type="button" data-page="next">Next</button>
                <button type="button" data-page="last">Last</button>
            </nav>
        </div>
    </section>

    <dialog class="class-dialog" id="create-class-dialog" aria-labelledby="create-class-title">
        <div class="class-dialog-head"><div><h3 id="create-class-title">Tambah Kelas</h3><p>Isi data rombongan belajar.</p></div><button class="button outline" type="button" data-close-class-dialog>Tutup</button></div>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="create_class"><input type="hidden" name="return_tab" value="classes">
            <div class="form-grid">
                <label>Nama kelas<input name="class_name" maxlength="30" placeholder="VII-D" required></label>
                <label>Tingkat<select name="grade_level"><?php $__whileItems_75 = (
$gradeLabels
);
$__whileKeys_75 = array_keys($__whileItems_75);
$__whileIndex_75 = 0;
while ($__whileIndex_75 < count($__whileKeys_75)) :
    $__whileKey_75 = $__whileKeys_75[$__whileIndex_75];
    $gradeValue = $__whileKey_75;
    $gradeLabel = $__whileItems_75[$gradeValue];
    ++$__whileIndex_75; ?><option value="<?= $gradeValue ?>"><?= e($gradeLabel) ?></option><?php endwhile; ?></select></label>
                <label>Jurusan<input name="major" maxlength="100" value="UMUM" required></label>
                <label>Jenis<select name="class_type"><option>Paket</option><option>Reguler</option><option>Unggulan</option></select></label>
                <label>Kurikulum<select name="curriculum"><?php $__whileItems_76 = (
curriculum_options()
);
$__whileKeys_76 = array_keys($__whileItems_76);
$__whileIndex_76 = 0;
while ($__whileIndex_76 < count($__whileKeys_76)) :
    $__whileKey_76 = $__whileKeys_76[$__whileIndex_76];
    $curriculumOption = $__whileItems_76[$__whileKey_76];
    ++$__whileIndex_76; ?><option value="<?= e($curriculumOption) ?>" <?= $activeCurriculum === $curriculumOption ? 'selected' : '' ?>><?= e($curriculumOption) ?></option><?php endwhile; ?></select></label>
            </div>
            <div class="form-actions"><button class="button primary">Tambah kelas</button><button class="button outline" type="button" data-close-class-dialog>Batal</button></div>
        </form>
    </dialog>

    <dialog class="class-dialog" id="bulk-class-dialog" aria-labelledby="bulk-class-title">
        <div class="class-dialog-head"><div><h3 id="bulk-class-title">Tambah Kelas Sekaligus</h3><p>Rentang rombel dibuat dalam satu proses.</p></div><button class="button outline" type="button" data-close-class-dialog>Tutup</button></div>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="create_classes_bulk"><input type="hidden" name="return_tab" value="classes">
            <div class="form-grid">
                <label>Tingkat<select name="grade_level"><?php $__whileItems_77 = (
$gradeLabels
);
$__whileKeys_77 = array_keys($__whileItems_77);
$__whileIndex_77 = 0;
while ($__whileIndex_77 < count($__whileKeys_77)) :
    $__whileKey_77 = $__whileKeys_77[$__whileIndex_77];
    $gradeValue = $__whileKey_77;
    $gradeLabel = $__whileItems_77[$gradeValue];
    ++$__whileIndex_77; ?><option value="<?= $gradeValue ?>"><?= e($gradeLabel) ?></option><?php endwhile; ?></select></label>
                <label>Rombel pertama<input name="first_section" maxlength="1" pattern="[A-Za-z]" placeholder="A" required></label>
                <label>Rombel terakhir<input name="last_section" maxlength="1" pattern="[A-Za-z]" placeholder="D" required></label>
                <label>Jurusan<input name="major" maxlength="100" value="UMUM" required></label>
                <label>Jenis<select name="class_type"><option>Paket</option><option>Reguler</option><option>Unggulan</option></select></label>
                <label>Kurikulum<select name="curriculum"><?php $__whileItems_78 = (
curriculum_options()
);
$__whileKeys_78 = array_keys($__whileItems_78);
$__whileIndex_78 = 0;
while ($__whileIndex_78 < count($__whileKeys_78)) :
    $__whileKey_78 = $__whileKeys_78[$__whileIndex_78];
    $curriculumOption = $__whileItems_78[$__whileKey_78];
    ++$__whileIndex_78; ?><option value="<?= e($curriculumOption) ?>" <?= $activeCurriculum === $curriculumOption ? 'selected' : '' ?>><?= e($curriculumOption) ?></option><?php endwhile; ?></select></label>
            </div>
            <div class="form-actions"><button class="button primary">Buat rentang kelas</button><button class="button outline" type="button" data-close-class-dialog>Batal</button></div>
        </form>
    </dialog>

    <?php if ($classToEdit): ?>
        <dialog class="class-dialog" id="edit-class-dialog" aria-labelledby="edit-class-title">
            <div class="class-dialog-head"><div><h3 id="edit-class-title">Edit Data Kelas</h3><p>Perbarui data rombongan belajar.</p></div><a class="button outline" href="index.php?tab=classes">Tutup</a></div>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="update_class"><input type="hidden" name="return_tab" value="classes"><input type="hidden" name="class_id" value="<?= (int) $classToEdit['id'] ?>">
                <div class="form-grid">
                    <label>Nama kelas<input name="class_name" maxlength="30" required value="<?= e($classToEdit['class_name']) ?>"></label>
                    <label>Tingkat<select name="grade_level"><?php $__whileItems_79 = (
$gradeLabels
);
$__whileKeys_79 = array_keys($__whileItems_79);
$__whileIndex_79 = 0;
while ($__whileIndex_79 < count($__whileKeys_79)) :
    $__whileKey_79 = $__whileKeys_79[$__whileIndex_79];
    $gradeValue = $__whileKey_79;
    $gradeLabel = $__whileItems_79[$gradeValue];
    ++$__whileIndex_79; ?><option value="<?= $gradeValue ?>" <?= (int) $classToEdit['grade_level'] === $gradeValue ? 'selected' : '' ?>><?= e($gradeLabel) ?></option><?php endwhile; ?></select></label>
                    <label>Wali kelas<select name="teacher_id"><option value="0">Belum ditentukan</option><?php $__whileItems_80 = (
$teachers
);
$__whileKeys_80 = array_keys($__whileItems_80);
$__whileIndex_80 = 0;
while ($__whileIndex_80 < count($__whileKeys_80)) :
    $__whileKey_80 = $__whileKeys_80[$__whileIndex_80];
    $teacher = $__whileItems_80[$__whileKey_80];
    ++$__whileIndex_80; ?><option value="<?= (int) $teacher['id'] ?>" <?= (int) $classToEdit['homeroom_id'] === (int) $teacher['id'] ? 'selected' : '' ?>><?= e($teacher['full_name']) ?></option><?php endwhile; ?></select></label>
                    <label>Jurusan<input name="major" maxlength="100" required value="<?= e($classToEdit['major']) ?>"></label>
                    <label>Jenis<select name="class_type"><option <?= $classToEdit['class_type'] === 'Paket' ? 'selected' : '' ?>>Paket</option><option <?= $classToEdit['class_type'] === 'Reguler' ? 'selected' : '' ?>>Reguler</option><option <?= $classToEdit['class_type'] === 'Unggulan' ? 'selected' : '' ?>>Unggulan</option></select></label>
                    <label>Kurikulum<select name="curriculum"><?php $__whileItems_81 = (
curriculum_options()
);
$__whileKeys_81 = array_keys($__whileItems_81);
$__whileIndex_81 = 0;
while ($__whileIndex_81 < count($__whileKeys_81)) :
    $__whileKey_81 = $__whileKeys_81[$__whileIndex_81];
    $curriculumOption = $__whileItems_81[$__whileKey_81];
    ++$__whileIndex_81; ?><option value="<?= e($curriculumOption) ?>" <?= $classToEdit['curriculum'] === $curriculumOption ? 'selected' : '' ?>><?= e($curriculumOption) ?></option><?php endwhile; ?></select></label>
                </div>
                <div class="form-actions"><button class="button primary">Simpan perubahan</button><a class="button outline" href="index.php?tab=classes">Batal</a></div>
            </form>
        </dialog>
    <?php endif; ?>
    <script>
        (function () {
            var createDialog = document.getElementById('create-class-dialog');
            var bulkDialog = document.getElementById('bulk-class-dialog');
            var editDialog = document.getElementById('edit-class-dialog');
            var createButton = document.getElementById('open-create-class');
            var bulkButton = document.getElementById('open-bulk-class');
            var closeButtons = document.querySelectorAll('[data-close-class-dialog]');
            if (createButton && createDialog) createButton.addEventListener('click', function () { createDialog.showModal(); });
            if (bulkButton && bulkDialog) bulkButton.addEventListener('click', function () { bulkDialog.showModal(); });
            closeButtons.forEach(function (button) {
                button.addEventListener('click', function () {
                    var dialog = button.closest('dialog');
                    if (dialog) dialog.close();
                });
            });
            [createDialog, bulkDialog, editDialog].forEach(function (dialog) {
                if (!dialog) return;
                dialog.addEventListener('click', function (event) {
                    if (event.target === dialog) dialog.close();
                });
            });
            if (editDialog) editDialog.showModal();

            var table = document.getElementById('class-data-table');
            var gradeFilter = document.getElementById('class-grade-filter');
            var search = document.getElementById('class-search');
            var pageSize = document.getElementById('class-page-size');
            var status = document.getElementById('class-table-status');
            var pageLabel = document.getElementById('class-current-page');
            var emptyRow = document.getElementById('class-empty-row');
            if (!table || !gradeFilter || !search || !pageSize || !status || !pageLabel || !emptyRow) return;
            var rows = Array.prototype.slice.call(table.querySelectorAll('[data-class-row]'));
            var currentPage = 1;
            function matchingRows() {
                var term = search.value.trim().toLocaleLowerCase();
                return rows.filter(function (row) {
                    var matchesGrade = gradeFilter.value === 'all' || row.getAttribute('data-grade-level') === gradeFilter.value;
                    return matchesGrade && row.textContent.toLocaleLowerCase().includes(term);
                });
            }
            function renderTable() {
                var matches = matchingRows();
                var size = parseInt(pageSize.value, 10) || 10;
                var pageCount = Math.max(1, Math.ceil(matches.length / size));
                currentPage = Math.min(currentPage, pageCount);
                var firstIndex = (currentPage - 1) * size;
                rows.forEach(function (row) { row.hidden = true; });
                matches.slice(firstIndex, firstIndex + size).forEach(function (row, index) {
                    row.hidden = false;
                    row.querySelector('[data-row-number]').textContent = String(firstIndex + index + 1);
                });
                emptyRow.hidden = matches.length > 0;
                status.textContent = matches.length
                    ? 'Showing ' + (firstIndex + 1) + ' to ' + Math.min(firstIndex + size, matches.length) + ' of ' + matches.length + ' entries'
                    : 'Showing 0 to 0 of 0 entries';
                pageLabel.textContent = String(currentPage);
                document.querySelectorAll('.class-pagination [data-page]').forEach(function (button) {
                    button.disabled = button.getAttribute('data-page') === 'first' || button.getAttribute('data-page') === 'previous'
                        ? currentPage === 1
                        : currentPage === pageCount;
                });
            }
            gradeFilter.addEventListener('change', function () { currentPage = 1; renderTable(); });
            search.addEventListener('input', function () { currentPage = 1; renderTable(); });
            pageSize.addEventListener('change', function () { currentPage = 1; renderTable(); });
            document.querySelectorAll('.class-pagination [data-page]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var pageCount = Math.max(1, Math.ceil(matchingRows().length / (parseInt(pageSize.value, 10) || 10)));
                    var direction = button.getAttribute('data-page');
                    if (direction === 'first') currentPage = 1;
                    if (direction === 'previous') currentPage -= 1;
                    if (direction === 'next') currentPage += 1;
                    if (direction === 'last') currentPage = pageCount;
                    renderTable();
                });
            });
            function tableText() {
                var headers = Array.prototype.slice.call(table.querySelectorAll('thead th'), 0, -1).map(function (cell) {
                    return cell.textContent.trim();
                });
                var data = matchingRows().map(function (row) {
                    return Array.prototype.slice.call(row.cells, 0, -1).map(function (cell) { return cell.textContent.trim(); });
                });
                return [headers].concat(data);
            }
            document.getElementById('copy-classes').addEventListener('click', function () {
                var text = tableText().map(function (row) { return row.join('\t'); }).join('\n');
                var field = document.createElement('textarea');
                field.value = text;
                field.setAttribute('readonly', '');
                field.style.position = 'fixed';
                field.style.opacity = '0';
                document.body.appendChild(field);
                field.select();
                var copied = document.execCommand('copy');
                field.remove();
                if (!copied) alert('Penyalinan tidak tersedia di browser ini.');
            });
            document.getElementById('print-classes').addEventListener('click', function () { window.print(); });
            document.getElementById('export-classes').addEventListener('click', function () {
                var csv = tableText().map(function (row) {
                    return row.map(function (cell) { return '"' + cell.replace(/"/g, '""') + '"'; }).join(',');
                }).join('\r\n');
                var file = new Blob(['\uFEFF' + csv], {type: 'text/csv;charset=utf-8'});
                var link = document.createElement('a');
                var downloadUrl = URL.createObjectURL(file);
                link.href = downloadUrl;
                link.download = 'data-kelas.csv';
                document.body.appendChild(link);
                link.click();
                link.remove();
                window.setTimeout(function () { URL.revokeObjectURL(downloadUrl); }, 1000);
            });
            renderTable();
        }());
    </script>
<?php elseif ($tab === 'activities'): ?>
    <?php
    $coordinatorGrade = $_GET['grade_level'] ?? 'all';
    if (!is_string($coordinatorGrade) || !in_array($coordinatorGrade, ['all', '7', '8', '9'], true)) {
        $coordinatorGrade = 'all';
    }
    $coordinatorPeriod = (string) ($activePeriodRow['period_name'] ?? $activePeriod);
    $coordinatorSql = 'SELECT c.id AS class_id, c.class_name, c.grade_level, c.major, c.class_type, c.curriculum,
                              (SELECT COUNT(*) FROM students s WHERE s.class_id = c.id AND s.status = \'active\') AS student_count,
                              cc.id AS coordinator_id, u.id AS teacher_id, u.full_name AS coordinator_name
                       FROM classes c
                       LEFT JOIN class_coordinators cc
                         ON cc.class_id = c.id AND cc.academic_period = :period
                       LEFT JOIN users u ON u.id = cc.teacher_id
                       WHERE (:grade_level = \'all\' OR c.grade_level = :grade_level_filter)
                       ORDER BY c.grade_level, c.class_name';
    $coordinatorStatement = $pdo->prepare($coordinatorSql);
    $coordinatorStatement->execute([
        'period' => $coordinatorPeriod,
        'grade_level' => $coordinatorGrade,
        'grade_level_filter' => (int) $coordinatorGrade,
    ]);
    $coordinatorClasses = $coordinatorStatement->fetchAll();
    ?>
    <section class="panel coordinator-panel">
        <div class="coordinator-heading"><h2>Data Koordinator Kokurikuler</h2><p>Master Data</p></div>
        <form method="get" class="coordinator-grade-filter class-no-print" id="coordinator-grade-form">
            <input type="hidden" name="tab" value="activities">
            <label for="coordinator-grade-filter">Tingkat</label>
            <select id="coordinator-grade-filter" name="grade_level">
                <option value="all" <?= $coordinatorGrade === 'all' ? 'selected' : '' ?>>--Pilih--</option>
                <?php $__whileItems_82 = (
$gradeLabels
);
$__whileKeys_82 = array_keys($__whileItems_82);
$__whileIndex_82 = 0;
while ($__whileIndex_82 < count($__whileKeys_82)) :
    $__whileKey_82 = $__whileKeys_82[$__whileIndex_82];
    $gradeValue = $__whileKey_82;
    $gradeLabel = $__whileItems_82[$gradeValue];
    ++$__whileIndex_82; ?>
                    <option value="<?= $gradeValue ?>" <?= $coordinatorGrade === (string) $gradeValue ? 'selected' : '' ?>><?= e($gradeLabel) ?></option>
                <?php endwhile; ?>
            </select>
        </form>
        <div class="class-table-tools coordinator-table-tools class-no-print" data-table-tools="coordinator-data">
            <div class="class-table-actions">
                <button class="class-tool-button" type="button" data-table-copy="coordinator-data">Copy</button>
                <button class="class-tool-button" type="button" data-table-print="coordinator-data">Print</button>
                <button class="class-tool-button" type="button" data-table-export="coordinator-data">Excel</button>
                <label>Show
                    <select data-table-size="coordinator-data">
                        <?php $__whileItems_83 = (
[10, 25, 50, 100]
);
$__whileKeys_83 = array_keys($__whileItems_83);
$__whileIndex_83 = 0;
while ($__whileIndex_83 < count($__whileKeys_83)) :
    $__whileKey_83 = $__whileKeys_83[$__whileIndex_83];
    $pageSize = $__whileItems_83[$__whileKey_83];
    ++$__whileIndex_83; ?>
                            <option value="<?= $pageSize ?>"><?= $pageSize ?></option>
                        <?php endwhile; ?>
                    </select>
                    entries
                </label>
            </div>
            <label class="class-search">Search:
                <input type="search" data-table-search="coordinator-data" autocomplete="off">
            </label>
        </div>
        <div class="table-wrap">
            <table class="class-data-table coordinator-data-table" id="coordinator-data">
                <thead><tr>
                    <th>No</th><th data-sort-column="1">Nama Kelas</th><th data-sort-column="2">Jumlah Siswa</th>
                    <th data-sort-column="3">Tingkat</th><th data-sort-column="4">Jurusan</th>
                    <th data-sort-column="5">Jenis</th><th data-sort-column="6">Kurikulum</th>
                    <th data-sort-column="7">Koordinator</th><th>Aksi</th>
                </tr></thead>
                <tbody>
                    <?php $__whileItems_84 = (
$coordinatorClasses
);
$__whileKeys_84 = array_keys($__whileItems_84);
$__whileIndex_84 = 0;
while ($__whileIndex_84 < count($__whileKeys_84)) :
    $__whileKey_84 = $__whileKeys_84[$__whileIndex_84];
    $class = $__whileItems_84[$__whileKey_84];
    ++$__whileIndex_84; ?>
                        <?php $curriculumLabel = $class['curriculum'] === 'Kurikulum Merdeka' ? 'Kurmer' : ($class['curriculum'] === 'Kurikulum 2013' ? 'K13' : $class['curriculum']); ?>
                        <tr data-table-row>
                            <td data-row-number></td>
                            <td class="name-cell"><?= e($class['class_name']) ?></td>
                            <td><?= (int) $class['student_count'] ?></td>
                            <td><?= e($gradeLabels[(int) $class['grade_level']] ?? (string) $class['grade_level']) ?></td>
                            <td><?= e($class['major']) ?></td>
                            <td><?= e($class['class_type']) ?></td>
                            <td><?= e($curriculumLabel) ?></td>
                            <td><?= e($class['coordinator_name'] ?? 'Belum ditentukan') ?></td>
                            <td>
                                <div class="coordinator-row-actions">
                                    <button class="coordinator-change-button" type="button"
                                        data-open-coordinator-dialog
                                        data-class-id="<?= (int) $class['class_id'] ?>"
                                        data-class-name="<?= e($class['class_name']) ?>"
                                        data-teacher-id="<?= (int) ($class['teacher_id'] ?? 0) ?>">
                                        <?= $class['coordinator_id'] ? 'Ganti' : 'Atur' ?>
                                    </button>
                                    <?php if ($class['coordinator_id']): ?>
                                        <form method="post" onsubmit="return confirm('Hapus koordinator kelas ini?')">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="delete_class_coordinator">
                                            <input type="hidden" name="return_tab" value="activities">
                                            <input type="hidden" name="return_grade_level" value="<?= e($coordinatorGrade) ?>">
                                            <input type="hidden" name="coordinator_id" value="<?= (int) $class['coordinator_id'] ?>">
                                            <button class="coordinator-delete-button" type="submit">Hapus</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                    <tr class="class-empty-row" data-table-empty><td colspan="9">Tidak ada data kelas.</td></tr>
                </tbody>
            </table>
        </div>
        <div class="class-table-footer class-no-print">
            <span data-table-status="coordinator-data" aria-live="polite"></span>
            <nav class="class-pagination" data-table-pages="coordinator-data" aria-label="Navigasi daftar koordinator"></nav>
        </div>
    </section>
    <dialog class="class-dialog coordinator-dialog" id="coordinator-dialog" aria-labelledby="coordinator-dialog-title">
        <div class="class-dialog-head">
            <div><h3 id="coordinator-dialog-title">Atur Koordinator Kokurikuler</h3><p id="coordinator-dialog-class"></p></div>
            <button class="button outline" type="button" data-close-coordinator-dialog>Tutup</button>
        </div>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="save_class_coordinator">
            <input type="hidden" name="return_tab" value="activities">
            <input type="hidden" name="return_grade_level" value="<?= e($coordinatorGrade) ?>">
            <input type="hidden" name="class_id" id="coordinator-dialog-class-id">
            <label>Koordinator
                <select name="teacher_id" id="coordinator-dialog-teacher" required>
                    <option value="">Pilih koordinator</option>
                    <?php $__whileItems_85 = (
$teachers
);
$__whileKeys_85 = array_keys($__whileItems_85);
$__whileIndex_85 = 0;
while ($__whileIndex_85 < count($__whileKeys_85)) :
    $__whileKey_85 = $__whileKeys_85[$__whileIndex_85];
    $teacher = $__whileItems_85[$__whileKey_85];
    ++$__whileIndex_85; ?>
                        <option value="<?= (int) $teacher['id'] ?>"><?= e($teacher['full_name']) ?></option>
                    <?php endwhile; ?>
                </select>
            </label>
            <div class="form-actions"><button class="button primary" type="submit">Simpan</button></div>
        </form>
    </dialog>
    <script>
        (function () {
            var gradeForm = document.getElementById('coordinator-grade-form');
            var gradeFilter = document.getElementById('coordinator-grade-filter');
            if (gradeForm && gradeFilter) {
                gradeFilter.addEventListener('change', function () { gradeForm.submit(); });
            }
            var dialog = document.getElementById('coordinator-dialog');
            var classId = document.getElementById('coordinator-dialog-class-id');
            var teacherSelect = document.getElementById('coordinator-dialog-teacher');
            var classLabel = document.getElementById('coordinator-dialog-class');
            if (dialog && classId && teacherSelect && classLabel) {
                document.querySelectorAll('[data-open-coordinator-dialog]').forEach(function (button) {
                    button.addEventListener('click', function () {
                        classId.value = button.getAttribute('data-class-id') || '';
                        classLabel.textContent = button.getAttribute('data-class-name') || '';
                        teacherSelect.value = button.getAttribute('data-teacher-id') || '';
                        dialog.showModal();
                    });
                });
                document.querySelectorAll('[data-close-coordinator-dialog]').forEach(function (button) {
                    button.addEventListener('click', function () { dialog.close(); });
                });
            }
        }());
    </script>
<?php elseif ($tab === 'reports' || $tab === 'report-send'): ?>
    <?php
    $classId = (int) ($_GET['class_id'] ?? ($classes[0]['id'] ?? 0));
    $period = (string) ($_GET['period'] ?? $activePeriod);
    $summaryStatement = $pdo->prepare(
        'SELECT s.id, s.class_id, c.class_name, c.grade_level, c.major,
                homeroom.full_name AS homeroom_name,
                COUNT(DISTINCT cs.subject_id) AS expected,
                COUNT(DISTINCT CASE WHEN g.status = \'validated\'
                    AND g.task_score IS NOT NULL AND g.midterm_score IS NOT NULL
                    AND g.final_exam_score IS NOT NULL AND TRIM(g.achievement_note) <> \'\'
                    THEN cs.subject_id END) AS completed,
                MAX(CASE WHEN d.is_validated = 1 AND TRIM(d.character_note) <> \'\'
                    AND TRIM(d.homeroom_note) <> \'\' THEN 1 ELSE 0 END) AS details_validated,
                MAX(r.id) AS report_id
         FROM students s
         JOIN classes c ON c.id = s.class_id
         LEFT JOIN users homeroom ON homeroom.id = c.homeroom_id
         LEFT JOIN class_subjects cs ON cs.class_id = c.id
         LEFT JOIN teaching_assignments a ON a.class_id = c.id AND a.subject_id = cs.subject_id
         LEFT JOIN grades g ON g.assignment_id = a.id AND g.student_id = s.id AND g.academic_period = :grade_period
         LEFT JOIN report_details d ON d.student_id = s.id AND d.academic_period = :detail_period
         LEFT JOIN report_cards r ON r.student_id = s.id AND r.academic_period = :report_period
         WHERE s.status = \'active\'
         GROUP BY s.id, s.class_id, c.class_name, c.grade_level, c.major, homeroom.full_name'
    );
    $summaryStatement->execute([
        'grade_period' => $period,
        'detail_period' => $period,
        'report_period' => $period,
    ]);
    $summaryStudents = $summaryStatement->fetchAll();
    $classReportSummary = [];
    $__whileItems_86 = (
$classes
    );
    $__whileKeys_86 = array_keys($__whileItems_86);
    $__whileIndex_86 = 0;
    while ($__whileIndex_86 < count($__whileKeys_86)) {
        $__whileKey_86 = $__whileKeys_86[$__whileIndex_86];
        $class = $__whileItems_86[$__whileKey_86];
        ++$__whileIndex_86;
        $classReportSummary[(int) $class['id']] = [
            'class' => $class,
            'homeroom_name' => '',
            'student_count' => 0,
            'ready_count' => 0,
            'issued_count' => 0,
            'expected_scores' => 0,
            'completed_scores' => 0,
        ];
    }
    $__whileItems_87 = (
$summaryStudents
    );
    $__whileKeys_87 = array_keys($__whileItems_87);
    $__whileIndex_87 = 0;
    while ($__whileIndex_87 < count($__whileKeys_87)) {
        $__whileKey_87 = $__whileKeys_87[$__whileIndex_87];
        $studentRow = $__whileItems_87[$__whileKey_87];
        ++$__whileIndex_87;
        $summaryId = (int) $studentRow['class_id'];
        if (!isset($classReportSummary[$summaryId])) {
            continue;
        }
        $summary = &$classReportSummary[$summaryId];
        $summary['homeroom_name'] = (string) ($studentRow['homeroom_name'] ?? '');
        $summary['student_count']++;
        $summary['expected_scores'] += (int) $studentRow['expected'];
        $summary['completed_scores'] += (int) $studentRow['completed'];
        if ((int) $studentRow['expected'] > 0
            && (int) $studentRow['expected'] === (int) $studentRow['completed']
            && (int) $studentRow['details_validated'] === 1) {
            $summary['ready_count']++;
        }
        if ($studentRow['report_id'] !== null) {
            $summary['issued_count']++;
        }
        unset($summary);
    }
    $reportList = [];
    if ($classId > 0 && $period !== '') {
        $statement = $pdo->prepare(
            '            SELECT s.id,s.nis,s.full_name,c.class_name,
                    COUNT(DISTINCT cs.subject_id) AS expected,
                    COUNT(DISTINCT CASE WHEN g.status = \'validated\' AND g.academic_period = :period
                        AND g.task_score IS NOT NULL AND g.midterm_score IS NOT NULL
                        AND g.final_exam_score IS NOT NULL AND TRIM(g.achievement_note) <> \'\'
                        THEN cs.subject_id END) AS completed,
                    MAX(CASE WHEN d.is_validated = 1 AND TRIM(d.character_note) <> \'\'
                        AND TRIM(d.homeroom_note) <> \'\' THEN 1 ELSE 0 END) AS details_validated,
                    MAX(r.id) AS report_id
             FROM students s JOIN classes c ON c.id=s.class_id
             LEFT JOIN class_subjects cs ON cs.class_id=c.id
             LEFT JOIN teaching_assignments a ON a.class_id=c.id AND a.subject_id=cs.subject_id
             LEFT JOIN grades g ON g.assignment_id=a.id AND g.student_id=s.id AND g.academic_period=:grade_period
             LEFT JOIN report_details d ON d.student_id=s.id AND d.academic_period=:detail_period
             LEFT JOIN report_cards r ON r.student_id=s.id AND r.academic_period=:report_period
             WHERE c.id=:class_id AND s.status = \'active\' GROUP BY s.id ORDER BY s.full_name'
        );
        $statement->execute([
            'period' => $period, 'grade_period' => $period, 'detail_period' => $period,
            'report_period' => $period, 'class_id' => $classId,
        ]);
        $reportList = $statement->fetchAll();
    }
    ?>
    <div class="page-heading"><div><h2>Kirim Nilai Rapor</h2></div></div>
    <section class="panel"><div class="panel-head"><div><h3>Periode akademik</h3><p>Tambahkan semester berikutnya untuk memulai input nilai baru.</p></div></div>
        <form method="post" class="toolbar"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="create_period"><input type="hidden" name="return_tab" value="report-send"><label>Tahun pelajaran<input name="school_year" placeholder="2027/2028" pattern="\d{4}/\d{4}" required></label><label>Semester<select name="semester"><option>Ganjil</option><option>Genap</option></select></label><button class="button secondary">Buat periode aktif</button></form>
    </section>
    <section class="panel">
        <form method="get" class="toolbar"><input type="hidden" name="tab" value="report-send"><label>Periode<select name="period"><?php $__whileItems_88 = (
$periods
);
$__whileKeys_88 = array_keys($__whileItems_88);
$__whileIndex_88 = 0;
while ($__whileIndex_88 < count($__whileKeys_88)) :
    $__whileKey_88 = $__whileKeys_88[$__whileIndex_88];
    $periodOption = $__whileItems_88[$__whileKey_88];
    ++$__whileIndex_88; ?><option value="<?= e($periodOption) ?>" <?= $periodOption === $period ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endwhile; ?></select></label><button class="button outline">Tampilkan</button></form>
        <div class="table-wrap"><table><thead><tr><th>#</th><th>KELAS</th><th>WALI KELAS</th><th>JURUSAN</th><th>SEMESTER</th><th>PERSENTASE NILAI</th><th>JUMLAH SISWA</th><th>AKSI</th></tr></thead><tbody>
        <?php $summaryIndex = 0; $__whileItems_89 = (
$classReportSummary
);
$__whileKeys_89 = array_keys($__whileItems_89);
$__whileIndex_89 = 0;
while ($__whileIndex_89 < count($__whileKeys_89)) :
    $__whileKey_89 = $__whileKeys_89[$__whileIndex_89];
    $summaryId = $__whileKey_89;
    $summary = $__whileItems_89[$summaryId];
    ++$__whileIndex_89; $summaryClass = $summary['class']; $summaryIndex++; $scorePercent = $summary['expected_scores'] > 0 ? 100 * $summary['completed_scores'] / $summary['expected_scores'] : 0; $allIssued = $summary['student_count'] > 0 && $summary['issued_count'] >= $summary['student_count']; ?><tr><td><?= $summaryIndex ?></td><td><?= e($summaryClass['class_name']) ?></td><td><?= e($summary['homeroom_name'] ?: 'Belum ditentukan') ?></td><td><?= e($summaryClass['major']) ?></td><td><?= e(substr($period, 12)) ?></td><td><?= e(number_format($scorePercent, 2, '.', '')) ?>%</td><td><?= (int) $summary['student_count'] ?></td><td><form method="post" style="display:inline"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="issue_reports"><input type="hidden" name="return_tab" value="report-send"><input type="hidden" name="class_id" value="<?= (int) $summaryId ?>"><input type="hidden" name="academic_period" value="<?= e($period) ?>"><button class="button primary" <?= $summary['ready_count'] === 0 || $allIssued ? 'disabled' : '' ?>><?= $allIssued ? 'Terkirim' : 'Kirim' ?></button></form> <a class="button outline" href="index.php?tab=report-send&amp;class_id=<?= (int) $summaryId ?>&amp;period=<?= rawurlencode($period) ?>">Rincian</a></td></tr><?php endwhile; ?>
        <?php if ($classReportSummary === []): ?><tr><td colspan="8" class="empty-state">Belum ada data kelas.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
    <section class="panel">
        <form method="get" class="toolbar"><input type="hidden" name="tab" value="report-send"><label>Rombongan belajar<select name="class_id"><?php $__whileItems_90 = (
$classes
);
$__whileKeys_90 = array_keys($__whileItems_90);
$__whileIndex_90 = 0;
while ($__whileIndex_90 < count($__whileKeys_90)) :
    $__whileKey_90 = $__whileKeys_90[$__whileIndex_90];
    $class = $__whileItems_90[$__whileKey_90];
    ++$__whileIndex_90; ?><option value="<?= (int) $class['id'] ?>" <?= (int) $class['id'] === $classId ? 'selected' : '' ?>><?= e($class['class_name']) ?></option><?php endwhile; ?></select></label><label>Periode<select name="period"><?php $__whileItems_91 = (
$periods
);
$__whileKeys_91 = array_keys($__whileItems_91);
$__whileIndex_91 = 0;
while ($__whileIndex_91 < count($__whileKeys_91)) :
    $__whileKey_91 = $__whileKeys_91[$__whileIndex_91];
    $periodOption = $__whileItems_91[$__whileKey_91];
    ++$__whileIndex_91; ?><option <?= $periodOption === $period ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endwhile; ?></select></label><button class="button outline">Tampilkan</button></form>
        <div class="table-wrap"><table><thead><tr><th>NIS</th><th>NAMA SISWA</th><th>PROGRES NILAI</th><th>VALIDASI WALI</th><th>STATUS RAPOR</th></tr></thead><tbody>
        <?php $__whileItems_92 = (
$reportList
);
$__whileKeys_92 = array_keys($__whileItems_92);
$__whileIndex_92 = 0;
while ($__whileIndex_92 < count($__whileKeys_92)) :
    $__whileKey_92 = $__whileKeys_92[$__whileIndex_92];
    $row = $__whileItems_92[$__whileKey_92];
    ++$__whileIndex_92; ?><tr><td><?= e($row['nis']) ?></td><td class="name-cell"><?= e($row['full_name']) ?></td><td><?= (int) $row['completed'] ?> / <?= (int) $row['expected'] ?> mapel</td><td><span class="badge <?= (int) $row['details_validated'] === 1 && (int) $row['completed'] === (int) $row['expected'] ? 'green' : 'amber' ?>"><?= (int) $row['details_validated'] === 1 && (int) $row['completed'] === (int) $row['expected'] ? 'Lengkap' : 'Menunggu' ?></span></td><td><?= $row['report_id'] ? '<span class="badge green">Terbit</span>' : '<span class="badge gray">Belum terbit</span>' ?></td></tr><?php endwhile; ?>
        </tbody></table></div>
        <form method="post" class="form-actions"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="issue_reports"><input type="hidden" name="return_tab" value="report-send"><input type="hidden" name="class_id" value="<?= $classId ?>"><input type="hidden" name="academic_period" value="<?= e($period) ?>"><button class="button primary">Terbitkan &amp; kunci rapor kelas</button></form>
    </section>
<?php elseif ($tab === 'report-extracurricular'): ?>
    <?php
    $classId = (int) ($_GET['class_id'] ?? ($classes[0]['id'] ?? 0));
    $period = (string) ($_GET['period'] ?? $activePeriod);
    $extracurricularRows = [];
    if ($classId > 0 && $period !== '') {
        $statement = $pdo->prepare(
            'SELECT s.id, s.nis, s.full_name, d.id AS detail_id, d.extracurricular, d.is_validated,
                    r.id AS report_id
             FROM students s
             LEFT JOIN report_details d ON d.student_id = s.id AND d.academic_period = :detail_period
             LEFT JOIN report_cards r ON r.student_id = s.id AND r.academic_period = :report_period
             WHERE s.class_id = :class_id AND s.status = \'active\'
             ORDER BY s.full_name'
        );
        $statement->execute([
            'detail_period' => $period,
            'report_period' => $period,
            'class_id' => $classId,
        ]);
        $extracurricularRows = $statement->fetchAll();
    }
    $coordinatorStatement = $pdo->prepare(
        'SELECT e.id, e.activity_code, e.activity_name, ec.teacher_id
         FROM extracurriculars e
         LEFT JOIN extracurricular_coordinators ec
           ON ec.activity_id = e.id AND ec.academic_period = :period
         ORDER BY e.activity_name'
    );
    $coordinatorStatement->execute(['period' => $period]);
    $coordinatorRows = $coordinatorStatement->fetchAll();
    ?>
    <div class="page-heading"><div><h2>Data Ekstrakurikuler</h2><p>Kelola kegiatan ekstrakurikuler dan pembina untuk periode terpilih.</p></div></div>
    <section class="panel">
        <form method="get" class="toolbar"><input type="hidden" name="tab" value="report-extracurricular"><label>Periode<select name="period"><?php $__whileItems_93 = (
$periods
);
$__whileKeys_93 = array_keys($__whileItems_93);
$__whileIndex_93 = 0;
while ($__whileIndex_93 < count($__whileKeys_93)) :
    $__whileKey_93 = $__whileKeys_93[$__whileIndex_93];
    $periodOption = $__whileItems_93[$__whileKey_93];
    ++$__whileIndex_93; ?><option value="<?= e($periodOption) ?>" <?= $periodOption === $period ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endwhile; ?></select></label><button class="button outline">Tampilkan</button></form>
        <form method="post" class="toolbar"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_extracurricular_activity"><input type="hidden" name="return_tab" value="report-extracurricular"><input type="hidden" name="academic_period" value="<?= e($period) ?>"><label>Kode kegiatan<input name="activity_code" maxlength="15" required></label><label>Nama ekstra<input name="activity_name" maxlength="100" required></label><label>Pembina<select name="teacher_id"><option value="0">Belum ditentukan</option><?php $__whileItems_94 = (
$teachers
);
$__whileKeys_94 = array_keys($__whileItems_94);
$__whileIndex_94 = 0;
while ($__whileIndex_94 < count($__whileKeys_94)) :
    $__whileKey_94 = $__whileKeys_94[$__whileIndex_94];
    $teacher = $__whileItems_94[$__whileKey_94];
    ++$__whileIndex_94; ?><option value="<?= (int) $teacher['id'] ?>"><?= e($teacher['full_name']) ?></option><?php endwhile; ?></select></label><button class="button primary">Tambah</button></form>
        <div class="table-wrap"><table><thead><tr><th>NAMA EKSTRA</th><th>PEMBINA</th><th>AKSI</th></tr></thead><tbody>
        <?php $__whileItems_95 = (
$coordinatorRows
);
$__whileKeys_95 = array_keys($__whileItems_95);
$__whileIndex_95 = 0;
while ($__whileIndex_95 < count($__whileKeys_95)) :
    $__whileKey_95 = $__whileKeys_95[$__whileIndex_95];
    $row = $__whileItems_95[$__whileKey_95];
    ++$__whileIndex_95; $editFormId = 'edit-extra-' . (int) $row['id']; $deleteFormId = 'delete-extra-' . (int) $row['id']; ?><tr>
            <td><form id="<?= e($editFormId) ?>" method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_extracurricular_activity"><input type="hidden" name="return_tab" value="report-extracurricular"><input type="hidden" name="activity_id" value="<?= (int) $row['id'] ?>"><input type="hidden" name="academic_period" value="<?= e($period) ?>"></form><input form="<?= e($editFormId) ?>" name="activity_code" maxlength="15" value="<?= e($row['activity_code']) ?>" aria-label="Kode kegiatan" required style="width:100px"><input form="<?= e($editFormId) ?>" name="activity_name" maxlength="100" value="<?= e($row['activity_name']) ?>" aria-label="Nama kegiatan" required style="width:min(280px,100%)"></td>
            <td><select form="<?= e($editFormId) ?>" name="teacher_id"><option value="0">Belum ditentukan</option><?php $__whileItems_96 = (
$teachers
);
$__whileKeys_96 = array_keys($__whileItems_96);
$__whileIndex_96 = 0;
while ($__whileIndex_96 < count($__whileKeys_96)) :
    $__whileKey_96 = $__whileKeys_96[$__whileIndex_96];
    $teacher = $__whileItems_96[$__whileKey_96];
    ++$__whileIndex_96; ?><option value="<?= (int) $teacher['id'] ?>" <?= (int) ($row['teacher_id'] ?? 0) === (int) $teacher['id'] ? 'selected' : '' ?>><?= e($teacher['full_name']) ?></option><?php endwhile; ?></select></td>
            <td><button class="button secondary" form="<?= e($editFormId) ?>">Simpan</button><form id="<?= e($deleteFormId) ?>" method="post" style="display:inline"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete_activity"><input type="hidden" name="return_tab" value="report-extracurricular"><input type="hidden" name="activity_id" value="<?= (int) $row['id'] ?>"></form><button class="button danger" form="<?= e($deleteFormId) ?>" onclick="return confirm('Hapus kegiatan ini?')">Hapus</button></td>
        </tr><?php endwhile; ?>
        <?php if ($coordinatorRows === []): ?><tr><td colspan="3" class="empty-state">Belum ada data ekstrakurikuler.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
    <details class="report-print-advanced"><summary>Pengaturan ekstrakurikuler pada rapor per siswa</summary>
    <div class="page-heading"><div><h2>Ekstrakurikuler pada rapor siswa</h2><p>Kelola kegiatan yang ditampilkan pada rapor tiap siswa.</p></div></div>
    <section class="panel">
        <form method="get" class="toolbar"><input type="hidden" name="tab" value="report-extracurricular"><label>Kelas<select name="class_id"><?php $__whileItems_97 = (
$classes
);
$__whileKeys_97 = array_keys($__whileItems_97);
$__whileIndex_97 = 0;
while ($__whileIndex_97 < count($__whileKeys_97)) :
    $__whileKey_97 = $__whileKeys_97[$__whileIndex_97];
    $class = $__whileItems_97[$__whileKey_97];
    ++$__whileIndex_97; ?><option value="<?= (int) $class['id'] ?>" <?= (int) $class['id'] === $classId ? 'selected' : '' ?>><?= e($class['class_name']) ?></option><?php endwhile; ?></select></label><label>Periode<select name="period"><?php $__whileItems_98 = (
$periods
);
$__whileKeys_98 = array_keys($__whileItems_98);
$__whileIndex_98 = 0;
while ($__whileIndex_98 < count($__whileKeys_98)) :
    $__whileKey_98 = $__whileKeys_98[$__whileIndex_98];
    $periodOption = $__whileItems_98[$__whileKey_98];
    ++$__whileIndex_98; ?><option value="<?= e($periodOption) ?>" <?= $periodOption === $period ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endwhile; ?></select></label><button class="button outline">Tampilkan</button></form>
        <div class="table-wrap"><table><thead><tr><th>NIS</th><th>NAMA</th><th>EKSTRAKURIKULER</th><th>VALIDASI</th><th>AKSI</th></tr></thead><tbody>
        <?php $__whileItems_99 = (
$extracurricularRows
);
$__whileKeys_99 = array_keys($__whileItems_99);
$__whileIndex_99 = 0;
while ($__whileIndex_99 < count($__whileKeys_99)) :
    $__whileKey_99 = $__whileKeys_99[$__whileIndex_99];
    $row = $__whileItems_99[$__whileKey_99];
    ++$__whileIndex_99; $extraFormId = 'extra-report-' . (int) $row['id']; ?><tr>
            <td><?= e($row['nis']) ?></td><td class="name-cell"><?= e($row['full_name']) ?></td>
            <td><form id="<?= e($extraFormId) ?>" method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="update_report_extracurricular"><input type="hidden" name="return_tab" value="report-extracurricular"><input type="hidden" name="student_id" value="<?= (int) $row['id'] ?>"><input type="hidden" name="academic_period" value="<?= e($period) ?>"><input name="extracurricular" maxlength="180" value="<?= e($row['extracurricular'] ?? '') ?>" aria-label="Ekstrakurikuler <?= e($row['full_name']) ?>" <?= $row['report_id'] ? 'disabled' : '' ?> style="width:220px"></form></td>
            <td><span class="badge <?= (int) ($row['is_validated'] ?? 0) === 1 ? 'green' : 'amber' ?>"><?= $row['detail_id'] ? ((int) $row['is_validated'] === 1 ? 'Valid' : 'Perlu validasi') : 'Belum dibuat' ?></span></td>
            <td><button class="button secondary" form="<?= e($extraFormId) ?>" <?= $row['report_id'] || !$row['detail_id'] ? 'disabled' : '' ?>>Simpan</button><?= $row['report_id'] ? ' <span class="muted">Terkunci</span>' : '' ?></td>
        </tr><?php endwhile; ?>
        <?php if ($extracurricularRows === []): ?><tr><td colspan="5" class="empty-state">Tidak ada siswa aktif untuk kelas dan periode ini.</td></tr><?php endif; ?>
        </tbody></table></div>
        <p class="muted">Perubahan ekstrakurikuler membatalkan validasi rapor siswa; wali kelas perlu memvalidasi ulang sebelum rapor diterbitkan.</p>
    </section>
    </details>
<?php elseif ($tab === 'report-kkm'): ?>
    <?php
    $classId = (int) ($_GET['class_id'] ?? ($classes[0]['id'] ?? 0));
    $period = (string) ($_GET['period'] ?? $activePeriod);
    $levelKkmStatement = $pdo->prepare(
        'SELECT levels.grade_level, k.kkm, k.predicate
         FROM (
             SELECT DISTINCT grade_level FROM classes WHERE curriculum = :curriculum
         ) AS levels
         LEFT JOIN report_level_kkm k
           ON k.grade_level = levels.grade_level AND k.academic_period = :period
         ORDER BY levels.grade_level'
    );
    $levelKkmStatement->execute(['curriculum' => 'Kurikulum 2013', 'period' => $period]);
    $levelKkmRows = $levelKkmStatement->fetchAll();
    $kkmRows = [];
    if ($classId > 0 && $period !== '') {
        $statement = $pdo->prepare(
            'SELECT s.id, s.subject_name, s.curriculum_group, k.kkm
             FROM class_subjects cs
             JOIN subjects s ON s.id = cs.subject_id
             LEFT JOIN class_subject_kkm k
               ON k.class_id = cs.class_id AND k.subject_id = cs.subject_id AND k.academic_period = :period
             WHERE cs.class_id = :class_id
             ORDER BY s.curriculum_group, s.sort_order, s.subject_name'
        );
        $statement->execute(['period' => $period, 'class_id' => $classId]);
        $kkmRows = $statement->fetchAll();
    }
    ?>
    <div class="page-heading"><div><h2>Data KKM Tingkat</h2><p>Atur nilai ketuntasan dan predikat tiap tingkat untuk Kurikulum 2013.</p></div></div>
    <section class="panel">
        <form method="get" class="toolbar"><input type="hidden" name="tab" value="report-kkm"><label>Periode<select name="period"><?php $__whileItems_100 = (
$periods
);
$__whileKeys_100 = array_keys($__whileItems_100);
$__whileIndex_100 = 0;
while ($__whileIndex_100 < count($__whileKeys_100)) :
    $__whileKey_100 = $__whileKeys_100[$__whileIndex_100];
    $periodOption = $__whileItems_100[$__whileKey_100];
    ++$__whileIndex_100; ?><option value="<?= e($periodOption) ?>" <?= $periodOption === $period ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endwhile; ?></select></label><button class="button outline">Tampilkan</button></form>
        <?php if ($levelKkmRows === []): ?><div class="notice">Belum ada tingkat dengan rombongan belajar Kurikulum 2013.</div><?php else: ?>
        <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_level_kkm"><input type="hidden" name="return_tab" value="report-kkm"><input type="hidden" name="academic_period" value="<?= e($period) ?>">
            <div class="table-wrap"><table><thead><tr><th>NOMOR</th><th>TINGKATAN</th><th>KKM</th><th>PREDIKAT</th><th>AKSI</th></tr></thead><tbody>
            <?php $__whileItems_101 = (
$levelKkmRows
);
$__whileKeys_101 = array_keys($__whileItems_101);
$__whileIndex_101 = 0;
while ($__whileIndex_101 < count($__whileKeys_101)) :
    $__whileKey_101 = $__whileKeys_101[$__whileIndex_101];
    $index = $__whileKey_101;
    $row = $__whileItems_101[$index];
    ++$__whileIndex_101; $gradeLevel = (int) $row['grade_level']; ?><tr><td><?= $index + 1 ?></td><td><?= e($gradeLabels[$gradeLevel] ?? (string) $gradeLevel) ?></td><td><input type="number" min="0" max="100" step="0.01" name="kkm[<?= $gradeLevel ?>]" value="<?= e($row['kkm']) ?>" required style="width:120px"></td><td><input name="predicate[<?= $gradeLevel ?>]" maxlength="30" value="<?= e($row['predicate'] ?? '') ?>" aria-label="Predikat tingkat <?= e($gradeLabels[$gradeLevel] ?? (string) $gradeLevel) ?>" style="width:120px"></td><td><button class="button primary" name="grade_level" value="<?= $gradeLevel ?>">Simpan</button></td></tr><?php endwhile; ?>
            </tbody></table></div>
        </form>
        <?php endif; ?>
    </section>
    <details class="report-print-advanced"><summary>Pengaturan lanjutan: KKM mata pelajaran</summary>
    <div class="page-heading"><div><h2>KKM Mata Pelajaran</h2><p>Pengaturan lanjutan untuk batas ketuntasan per kelas dan periode.</p></div></div>
    <section class="panel">
        <form method="get" class="toolbar"><input type="hidden" name="tab" value="report-kkm"><label>Kelas<select name="class_id"><?php $__whileItems_102 = (
$classes
);
$__whileKeys_102 = array_keys($__whileItems_102);
$__whileIndex_102 = 0;
while ($__whileIndex_102 < count($__whileKeys_102)) :
    $__whileKey_102 = $__whileKeys_102[$__whileIndex_102];
    $class = $__whileItems_102[$__whileKey_102];
    ++$__whileIndex_102; ?><option value="<?= (int) $class['id'] ?>" <?= (int) $class['id'] === $classId ? 'selected' : '' ?>><?= e($class['class_name']) ?></option><?php endwhile; ?></select></label><label>Periode<select name="period"><?php $__whileItems_103 = (
$periods
);
$__whileKeys_103 = array_keys($__whileItems_103);
$__whileIndex_103 = 0;
while ($__whileIndex_103 < count($__whileKeys_103)) :
    $__whileKey_103 = $__whileKeys_103[$__whileIndex_103];
    $periodOption = $__whileItems_103[$__whileKey_103];
    ++$__whileIndex_103; ?><option value="<?= e($periodOption) ?>" <?= $periodOption === $period ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endwhile; ?></select></label><button class="button outline">Tampilkan</button></form>
        <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_kkm"><input type="hidden" name="return_tab" value="report-kkm"><input type="hidden" name="class_id" value="<?= $classId ?>"><input type="hidden" name="academic_period" value="<?= e($period) ?>">
            <div class="table-wrap"><table><thead><tr><th>MATA PELAJARAN</th><th>KELOMPOK</th><th>KKM (0–100)</th></tr></thead><tbody>
            <?php $__whileItems_104 = (
$kkmRows
);
$__whileKeys_104 = array_keys($__whileItems_104);
$__whileIndex_104 = 0;
while ($__whileIndex_104 < count($__whileKeys_104)) :
    $__whileKey_104 = $__whileKeys_104[$__whileIndex_104];
    $row = $__whileItems_104[$__whileKey_104];
    ++$__whileIndex_104; ?><tr><td class="name-cell"><?= e($row['subject_name']) ?></td><td><?= e($row['curriculum_group']) ?></td><td><input type="number" min="0" max="100" step="0.01" name="kkm[<?= (int) $row['id'] ?>]" value="<?= e($row['kkm']) ?>" required style="width:120px"></td></tr><?php endwhile; ?>
            <?php if ($kkmRows === []): ?><tr><td colspan="3" class="empty-state">Belum ada mapel yang terhubung ke kelas ini.</td></tr><?php endif; ?>
            </tbody></table></div>
            <?php if ($kkmRows !== []): ?><div class="form-actions"><button class="button primary">Simpan KKM</button></div><?php endif; ?>
        </form>
    </section>
    </details>
<?php elseif ($tab === 'report-settings'): ?>
    <div class="page-heading"><div><h2>Pengaturan Cetak Rapor</h2></div></div>
    <section class="panel">
        <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_report_print_settings"><input type="hidden" name="return_tab" value="report-settings">
            <div class="form-grid"><label>Tempat Cetak<input name="report_print_location" maxlength="120" value="<?= e(app_setting('report_print_location')) ?>" placeholder="Nama kabupaten atau kecamatan"><small>Isi dengan nama kabupaten atau kecamatan.</small></label><label>Tanggal Cetak<input type="date" name="report_print_date" value="<?= e(app_setting('report_print_date', date('Y-m-d'))) ?>" required><small>Tanggal yang ditampilkan pada rapor cetak.</small></label><label class="span-2">Watermark<input name="report_print_watermark" maxlength="80" value="<?= e(app_setting('report_print_watermark', $schoolProfile['school_name'])) ?>" placeholder="Nama madrasah"><small>Kosongkan jika tidak ingin menggunakan watermark.</small></label></div>
            <details class="report-print-advanced"><summary>Pengaturan tambahan</summary><div class="form-grid"><label class="span-2">Judul rapor<input name="report_print_heading" maxlength="150" value="<?= e(app_setting('report_print_heading', 'RAPOR PESERTA DIDIK')) ?>"></label><label class="span-2">Catatan kaki<textarea name="report_print_footer" maxlength="255" rows="3"><?= e(app_setting('report_print_footer')) ?></textarea></label></div></details>
            <div class="form-actions"><button class="button primary">Simpan</button></div>
        </form>
    </section>
<?php elseif ($tab === 'report-average'): ?>
    <?php
    $classId = (int) ($_GET['class_id'] ?? ($classes[0]['id'] ?? 0));
    $period = (string) ($_GET['period'] ?? $activePeriod);
    $averageSummary = $pdo->query(
        'SELECT p.period_name, p.school_year, p.semester,
                COUNT(DISTINCT averages.student_id) AS student_count,
                ROUND(AVG(averages.student_average), 2) AS average_score,
                ROUND(MAX(averages.student_average), 2) AS max_score,
                ROUND(MIN(averages.student_average), 2) AS min_score,
                COALESCE(MAX(report_counts.sent_count), 0) AS sent_count
         FROM academic_periods p
         LEFT JOIN (
             SELECT g.academic_period, g.student_id,
                    AVG((COALESCE(g.task_score, 0) + COALESCE(g.midterm_score, 0) + COALESCE(g.final_exam_score, 0)) /
                        NULLIF((g.task_score IS NOT NULL) + (g.midterm_score IS NOT NULL) + (g.final_exam_score IS NOT NULL), 0)
                    ) AS student_average
             FROM grades g
             JOIN students s ON s.id = g.student_id AND s.status = \'active\'
             WHERE g.status IN (\'validated\', \'locked\')
             GROUP BY g.academic_period, g.student_id
         ) AS averages ON averages.academic_period = p.period_name
         LEFT JOIN (
             SELECT academic_period, COUNT(DISTINCT student_id) AS sent_count
             FROM report_cards GROUP BY academic_period
         ) AS report_counts ON report_counts.academic_period = p.period_name
         GROUP BY p.id, p.period_name, p.school_year, p.semester
         ORDER BY p.school_year DESC, FIELD(p.semester, \'Ganjil\', \'Genap\'), p.id DESC'
    )->fetchAll();
    $averageRows = [];
    if ($classId > 0 && $period !== '') {
        $statement = $pdo->prepare(
            'SELECT s.nis, s.full_name, sub.subject_name,
                    ROUND(AVG(
                        (COALESCE(g.task_score, 0) + COALESCE(g.midterm_score, 0) + COALESCE(g.final_exam_score, 0)) /
                        NULLIF((g.task_score IS NOT NULL) + (g.midterm_score IS NOT NULL) + (g.final_exam_score IS NOT NULL), 0)
                    ), 1) AS average_score,
                    COALESCE(AVG(k.kkm), MAX(level_kkm.kkm)) AS kkm
             FROM students s
             JOIN classes c ON c.id = s.class_id
             JOIN teaching_assignments a ON a.class_id = s.class_id
             JOIN subjects sub ON sub.id = a.subject_id
             JOIN grades g ON g.assignment_id = a.id AND g.student_id = s.id
             LEFT JOIN class_subject_kkm k
               ON k.class_id = s.class_id AND k.subject_id = sub.id AND k.academic_period = :kkm_period
             LEFT JOIN report_level_kkm level_kkm
               ON level_kkm.grade_level = c.grade_level AND level_kkm.academic_period = :level_period
                  AND c.curriculum = \'Kurikulum 2013\'
             WHERE s.class_id = :class_id AND s.status = \'active\'
               AND g.academic_period = :grade_period AND g.status IN (\'validated\', \'locked\')
             GROUP BY s.id, sub.id
             ORDER BY s.full_name, sub.subject_name'
        );
        $statement->execute([
            'kkm_period' => $period,
            'level_period' => $period,
            'class_id' => $classId,
            'grade_period' => $period,
        ]);
        $averageRows = $statement->fetchAll();
    }
    ?>
    <div class="page-heading"><div><h2>Kirim Rata-Rata Nilai Rapor</h2></div></div>
    <section class="panel">
        <div class="panel-head"><div><h3>Ringkasan nilai per semester</h3></div><form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="issue_reports_all"><input type="hidden" name="return_tab" value="report-average"><input type="hidden" name="academic_period" value="<?= e($period) ?>"><button class="button primary" onclick="return confirm('Terbitkan dan kunci semua rapor yang siap pada periode terpilih?')">Kirim Semua</button></form></div>
        <form method="get" class="toolbar"><input type="hidden" name="tab" value="report-average"><label>Periode untuk kirim semua<select name="period"><?php $__whileItems_105 = (
$periods
);
$__whileKeys_105 = array_keys($__whileItems_105);
$__whileIndex_105 = 0;
while ($__whileIndex_105 < count($__whileKeys_105)) :
    $__whileKey_105 = $__whileKeys_105[$__whileIndex_105];
    $periodOption = $__whileItems_105[$__whileKey_105];
    ++$__whileIndex_105; ?><option value="<?= e($periodOption) ?>" <?= $periodOption === $period ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endwhile; ?></select></label><button class="button outline">Pilih Periode</button></form>
        <div class="table-wrap"><table><thead><tr><th>#</th><th>TAHUN AJARAN</th><th>SEMESTER</th><th>JUMLAH SISWA</th><th>RATA-RATA NILAI</th><th>NILAI MAX</th><th>NILAI MIN</th><th>STATUS</th><th>AKSI</th></tr></thead><tbody>
        <?php $__whileItems_106 = (
$averageSummary
);
$__whileKeys_106 = array_keys($__whileItems_106);
$__whileIndex_106 = 0;
while ($__whileIndex_106 < count($__whileKeys_106)) :
    $__whileKey_106 = $__whileKeys_106[$__whileIndex_106];
    $index = $__whileKey_106;
    $summary = $__whileItems_106[$index];
    ++$__whileIndex_106; $summaryReady = (int) $summary['student_count'] > 0 && (int) $summary['sent_count'] >= (int) $summary['student_count']; ?><tr><td><?= $index + 1 ?></td><td><?= e($summary['school_year']) ?></td><td><?= e($summary['semester']) ?></td><td><?= (int) $summary['student_count'] ?></td><td><?= $summary['average_score'] !== null ? e(number_format((float) $summary['average_score'], 2, ',', '.')) : '—' ?></td><td><?= $summary['max_score'] !== null ? e(number_format((float) $summary['max_score'], 2, ',', '.')) : '—' ?></td><td><?= $summary['min_score'] !== null ? e(number_format((float) $summary['min_score'], 2, ',', '.')) : '—' ?></td><td><span class="badge <?= $summaryReady ? 'green' : 'amber' ?>"><?= $summaryReady ? 'Terkirim' : 'Belum dikirim' ?></span></td><td><form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="issue_reports_all"><input type="hidden" name="return_tab" value="report-average"><input type="hidden" name="academic_period" value="<?= e($summary['period_name']) ?>"><button class="button secondary" onclick="return confirm('Terbitkan dan kunci rapor yang siap pada periode ini?')" <?= $summaryReady ? 'disabled' : '' ?>>Kirim</button></form></td></tr><?php endwhile; ?>
        <?php if ($averageSummary === []): ?><tr><td colspan="9" class="empty-state">Belum ada periode akademik.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
    <div class="page-heading"><div><h2>Rincian rata-rata per kelas</h2><p>Perbandingan nilai akhir dan KKM mata pelajaran.</p></div></div>
    <section class="panel"><form method="get" class="toolbar"><input type="hidden" name="tab" value="report-average"><label>Kelas<select name="class_id"><?php $__whileItems_107 = (
$classes
);
$__whileKeys_107 = array_keys($__whileItems_107);
$__whileIndex_107 = 0;
while ($__whileIndex_107 < count($__whileKeys_107)) :
    $__whileKey_107 = $__whileKeys_107[$__whileIndex_107];
    $class = $__whileItems_107[$__whileKey_107];
    ++$__whileIndex_107; ?><option value="<?= (int) $class['id'] ?>" <?= (int) $class['id'] === $classId ? 'selected' : '' ?>><?= e($class['class_name']) ?></option><?php endwhile; ?></select></label><label>Periode<select name="period"><?php $__whileItems_108 = (
$periods
);
$__whileKeys_108 = array_keys($__whileItems_108);
$__whileIndex_108 = 0;
while ($__whileIndex_108 < count($__whileKeys_108)) :
    $__whileKey_108 = $__whileKeys_108[$__whileIndex_108];
    $periodOption = $__whileItems_108[$__whileKey_108];
    ++$__whileIndex_108; ?><option value="<?= e($periodOption) ?>" <?= $periodOption === $period ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endwhile; ?></select></label><button class="button outline">Tampilkan</button></form>
        <div class="table-wrap"><table><thead><tr><th>NIS</th><th>NAMA</th><th>MATA PELAJARAN</th><th>RATA-RATA</th><th>STATUS KKM</th></tr></thead><tbody>
        <?php $__whileItems_109 = (
$averageRows
);
$__whileKeys_109 = array_keys($__whileItems_109);
$__whileIndex_109 = 0;
while ($__whileIndex_109 < count($__whileKeys_109)) :
    $__whileKey_109 = $__whileKeys_109[$__whileIndex_109];
    $row = $__whileItems_109[$__whileKey_109];
    ++$__whileIndex_109; $score = $row['average_score'] !== null ? (float) $row['average_score'] : null; $kkm = $row['kkm'] !== null ? (float) $row['kkm'] : null; ?><tr><td><?= e($row['nis']) ?></td><td><?= e($row['full_name']) ?></td><td class="name-cell"><?= e($row['subject_name']) ?></td><td><?= $score !== null ? e(number_format($score, 1, ',', '.')) : '—' ?></td><td><?php if ($kkm === null): ?><span class="badge gray">KKM belum diatur</span><?php else: ?><span class="badge <?= $score !== null && $score >= $kkm ? 'green' : 'amber' ?>"><?= $score !== null && $score >= $kkm ? 'Tuntas' : 'Belum tuntas' ?></span><?php endif; ?></td></tr><?php endwhile; ?>
        <?php if ($averageRows === []): ?><tr><td colspan="5" class="empty-state">Belum ada nilai tervalidasi pada kelas dan periode ini.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
<?php elseif ($tab === 'report-status'): ?>
    <?php
    $requestedStatusGrade = $_GET['grade_level'] ?? '';
    $statusGrade = is_string($requestedStatusGrade) && in_array($requestedStatusGrade, ['7', '8', '9'], true)
        ? (int) $requestedStatusGrade
        : 0;
    $statusClasses = array_values(array_filter(
        $classes,
        static function (array $class) use ($statusGrade): bool {
            return $statusGrade > 0 && (int) $class['grade_level'] === $statusGrade;
        }
    ));
    $classId = (int) ($_GET['class_id'] ?? 0);
    if ($statusGrade === 0 || !in_array($classId, array_column($statusClasses, 'id'), false)) {
        $classId = 0;
    }
    $period = (string) ($_GET['period'] ?? $activePeriod);
    $statusRows = [];
    if ($classId > 0 && $period !== '') {
        $statement = $pdo->prepare(
            'SELECT sub.subject_name, t.full_name AS teacher_name, a.id AS assignment_id,
                    (SELECT COUNT(*) FROM students active_student
                     WHERE active_student.class_id = cs.class_id AND active_student.status = \'active\') AS student_count,
                    COUNT(DISTINCT CASE WHEN g.status = \'draft\' THEN g.student_id END) AS draft_count,
                    COUNT(DISTINCT CASE WHEN g.status = \'submitted\' THEN g.student_id END) AS submitted_count,
                    COUNT(DISTINCT CASE WHEN g.status = \'validated\' THEN g.student_id END) AS validated_count,
                    COUNT(DISTINCT CASE WHEN g.status = \'locked\' THEN g.student_id END) AS locked_count
             FROM class_subjects cs
             JOIN subjects sub ON sub.id = cs.subject_id
             LEFT JOIN teaching_assignments a ON a.class_id = cs.class_id AND a.subject_id = cs.subject_id
             LEFT JOIN users t ON t.id = a.teacher_id
             LEFT JOIN grades g ON g.assignment_id = a.id AND g.academic_period = :period
             WHERE cs.class_id = :class_id
             GROUP BY cs.class_id, cs.subject_id, sub.subject_name, sub.curriculum_group,
                      sub.sort_order, a.id, t.full_name
             ORDER BY sub.curriculum_group, sub.sort_order, sub.subject_name, t.full_name'
        );
        $statement->execute(['period' => $period, 'class_id' => $classId]);
        $statusRows = $statement->fetchAll();
    }
    ?>
    <div class="page-heading"><div><h2>Status Nilai</h2></div></div>
    <section class="panel"><form method="get" class="toolbar"><input type="hidden" name="tab" value="report-status"><label>Tingkat<select name="grade_level"><option value="">--Pilih--</option><?php $__whileItems_110 = (
$gradeLabels
);
$__whileKeys_110 = array_keys($__whileItems_110);
$__whileIndex_110 = 0;
while ($__whileIndex_110 < count($__whileKeys_110)) :
    $__whileKey_110 = $__whileKeys_110[$__whileIndex_110];
    $grade = $__whileKey_110;
    $label = $__whileItems_110[$grade];
    ++$__whileIndex_110; ?><option value="<?= $grade ?>" <?= $grade === $statusGrade ? 'selected' : '' ?>><?= e($label) ?></option><?php endwhile; ?></select></label><label>Kelas<select name="class_id" <?= $statusGrade === 0 ? 'disabled' : '' ?>><option value="">Semua kelas</option><?php $__whileItems_111 = (
$statusClasses
);
$__whileKeys_111 = array_keys($__whileItems_111);
$__whileIndex_111 = 0;
while ($__whileIndex_111 < count($__whileKeys_111)) :
    $__whileKey_111 = $__whileKeys_111[$__whileIndex_111];
    $class = $__whileItems_111[$__whileKey_111];
    ++$__whileIndex_111; ?><option value="<?= (int) $class['id'] ?>" <?= (int) $class['id'] === $classId ? 'selected' : '' ?>><?= e($class['class_name']) ?></option><?php endwhile; ?></select></label><label>Periode<select name="period"><?php $__whileItems_112 = (
$periods
);
$__whileKeys_112 = array_keys($__whileItems_112);
$__whileIndex_112 = 0;
while ($__whileIndex_112 < count($__whileKeys_112)) :
    $__whileKey_112 = $__whileKeys_112[$__whileIndex_112];
    $periodOption = $__whileItems_112[$__whileKey_112];
    ++$__whileIndex_112; ?><option value="<?= e($periodOption) ?>" <?= $periodOption === $period ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endwhile; ?></select></label><button class="button outline">Tampilkan</button></form>
        <?php if ($statusGrade === 0): ?><div class="notice warning">Silakan pilih tingkat</div><?php elseif ($classId === 0): ?><div class="notice warning">Silakan pilih kelas</div><?php else: ?>
        <div class="table-wrap"><table><thead><tr><th>MATA PELAJARAN</th><th>GURU</th><th>SISWA</th><th>DRAFT</th><th>DIKIRIM</th><th>VALID</th><th>TERKUNCI</th><th>STATUS</th></tr></thead><tbody>
        <?php $__whileItems_113 = (
$statusRows
);
$__whileKeys_113 = array_keys($__whileItems_113);
$__whileIndex_113 = 0;
while ($__whileIndex_113 < count($__whileKeys_113)) :
    $__whileKey_113 = $__whileKeys_113[$__whileIndex_113];
    $row = $__whileItems_113[$__whileKey_113];
    ++$__whileIndex_113; $received = (int) $row['submitted_count'] + (int) $row['validated_count'] + (int) $row['locked_count']; ?><tr><td class="name-cell"><?= e($row['subject_name']) ?></td><td><?= e($row['teacher_name'] ?? 'Belum ditugaskan') ?></td><td><?= $row['assignment_id'] ? $received . ' / ' . (int) $row['student_count'] : '—' ?></td><td><?= (int) $row['draft_count'] ?></td><td><?= (int) $row['submitted_count'] ?></td><td><?= (int) $row['validated_count'] ?></td><td><?= (int) $row['locked_count'] ?></td><td><span class="badge <?= !$row['assignment_id'] ? 'red' : ($received >= (int) $row['student_count'] && (int) $row['student_count'] > 0 ? 'green' : 'amber') ?>"><?= !$row['assignment_id'] ? 'Belum ditugaskan' : ($received >= (int) $row['student_count'] && (int) $row['student_count'] > 0 ? 'Lengkap' : 'Menunggu') ?></span></td></tr><?php endwhile; ?>
        <?php if ($statusRows === []): ?><tr><td colspan="8" class="empty-state">Belum ada mata pelajaran pada kelas ini.</td></tr><?php endif; ?>
        </tbody></table></div>
        <?php endif; ?>
    </section>
<?php elseif ($tab === 'report-print'): ?>
    <?php
    $classId = (int) ($_GET['class_id'] ?? ($classes[0]['id'] ?? 0));
    $period = (string) ($_GET['period'] ?? $activePeriod);
    $printStudents = [];
    if ($classId > 0 && $period !== '') {
        $statement = $pdo->prepare(
            'SELECT r.student_id, r.generated_at, s.nis, s.nisn, s.full_name,
                    c.class_name, c.grade_level, homeroom.full_name AS homeroom_name,
                    d.attendance_sick, d.attendance_permit, d.attendance_absent, d.extracurricular,
                    d.character_note, d.homeroom_note
             FROM report_cards r
             JOIN students s ON s.id = r.student_id
             JOIN classes c ON c.id = COALESCE(r.class_id, s.class_id)
             LEFT JOIN users homeroom ON homeroom.id = c.homeroom_id
             LEFT JOIN report_details d ON d.student_id = s.id AND d.academic_period = :detail_period
             WHERE COALESCE(r.class_id, s.class_id) = :class_id AND r.academic_period = :report_period
             ORDER BY s.full_name'
        );
        $statement->execute([
            'detail_period' => $period,
            'class_id' => $classId,
            'report_period' => $period,
        ]);
        $printStudents = $statement->fetchAll();
        $gradeStatement = $pdo->prepare(
            'SELECT sub.subject_name, sub.curriculum_group, sub.sort_order, g.task_score, g.midterm_score,
                    g.final_exam_score, g.achievement_note,
                    ROUND((COALESCE(g.task_score, 0) + COALESCE(g.midterm_score, 0) + COALESCE(g.final_exam_score, 0)) /
                        NULLIF((g.task_score IS NOT NULL) + (g.midterm_score IS NOT NULL) + (g.final_exam_score IS NOT NULL), 0), 1) AS average_score
             FROM grades g
             JOIN teaching_assignments a ON a.id = g.assignment_id
             JOIN subjects sub ON sub.id = a.subject_id
             WHERE g.student_id = :student_id AND g.academic_period = :grade_period
               AND g.status IN (\'validated\', \'locked\')
             ORDER BY sub.curriculum_group, sub.sort_order, sub.subject_name'
        );
        $__whileKeys_114 = array_keys($printStudents);
        $__whileIndex_114 = 0;
        while ($__whileIndex_114 < count($__whileKeys_114)) {
            $__whileKey_114 = $__whileKeys_114[$__whileIndex_114];
            $printStudent =& $printStudents[$__whileKey_114];
            ++$__whileIndex_114;
            $gradeStatement->execute([
                'student_id' => $printStudent['student_id'],
                'grade_period' => $period,
            ]);
            $printStudent['grades'] = $gradeStatement->fetchAll();
        }
        unset($printStudent);
    }
    $requestedStudentId = (int) ($_GET['student_id'] ?? 0);
    $selectedPrintStudent = null;
    $__whileItems_115 = (
$printStudents
    );
    $__whileKeys_115 = array_keys($__whileItems_115);
    $__whileIndex_115 = 0;
    while ($__whileIndex_115 < count($__whileKeys_115)) {
        $__whileKey_115 = $__whileKeys_115[$__whileIndex_115];
        $candidateStudent = $__whileItems_115[$__whileKey_115];
        ++$__whileIndex_115;
        if ((int) $candidateStudent['student_id'] === $requestedStudentId) {
            $selectedPrintStudent = $candidateStudent;
            break;
        }
    }
    // student_id=all mencetak seluruh rapor satu kelas sekaligus.
    $printAll = ($_GET['student_id'] ?? '') === 'all';
    $pagesToPrint = $printAll ? $printStudents : ($selectedPrintStudent !== null ? [$selectedPrintStudent] : []);
    $movementStatement = $pdo->prepare(
        'SELECT m.movement_type, destination.class_name AS destination_class
         FROM student_movements m
         LEFT JOIN classes destination ON destination.id = m.to_class_id
         WHERE m.student_id = :student_id AND m.academic_period = :period
           AND m.movement_type IN (\'promotion\', \'graduation\')
         ORDER BY m.created_at DESC, m.id DESC LIMIT 1'
    );
    // Kelulusan kelas ini sudah diproses? Jika ya, yang tidak ikut diluluskan dicetak TIDAK LULUS.
    $graduationCheck = $pdo->prepare(
        'SELECT COUNT(*) FROM student_movements
         WHERE from_class_id = :class_id AND academic_period = :period AND movement_type = \'graduation\''
    );
    $graduationCheck->execute(['class_id' => $classId, 'period' => $period]);
    $graduationProcessed = (int) $graduationCheck->fetchColumn() > 0;
    $printLocation = app_setting('report_print_location');
    $printFooter = app_setting('report_print_footer');
    $printDate = app_setting('report_print_date');
    $printWatermark = app_setting('report_print_watermark');
    $periodParts = explode(' - ', $period, 2);
    $reportSchoolYear = $periodParts[0] ?? $period;
    $reportSemester = $periodParts[1] ?? '';
    $schoolAdministrativeAddress = implode(', ', array_filter([
        $schoolProfile['district'] !== '' ? 'Kecamatan ' . $schoolProfile['district'] : '',
        $schoolProfile['regency'] !== '' ? 'Kabupaten ' . $schoolProfile['regency'] : '',
    ]));
    if ($schoolProfile['province'] !== '') {
        $schoolAdministrativeAddress .= ($schoolAdministrativeAddress !== '' ? ' - ' : '') . $schoolProfile['province'];
    }
    $indonesianMonths = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    ?>
    <link rel="stylesheet" href="../assets/rapor-print.css?v=1">
    <div class="page-heading no-print"><div><h2>Cetak rapor</h2><p>Pratinjau cetak hanya tersedia untuk rapor yang sudah diterbitkan.</p></div><button type="button" class="button primary" onclick="window.print()" <?= $pagesToPrint === [] ? 'disabled' : '' ?>>Cetak / Simpan PDF</button></div>
    <section class="panel no-print"><form method="get" class="toolbar"><input type="hidden" name="tab" value="report-print"><label>Kelas<select name="class_id"><?php $__whileItems_116 = (
$classes
);
$__whileKeys_116 = array_keys($__whileItems_116);
$__whileIndex_116 = 0;
while ($__whileIndex_116 < count($__whileKeys_116)) :
    $__whileKey_116 = $__whileKeys_116[$__whileIndex_116];
    $class = $__whileItems_116[$__whileKey_116];
    ++$__whileIndex_116; ?><option value="<?= (int) $class['id'] ?>" <?= (int) $class['id'] === $classId ? 'selected' : '' ?>><?= e($class['class_name']) ?></option><?php endwhile; ?></select></label><label>Periode<select name="period"><?php $__whileItems_117 = (
$periods
);
$__whileKeys_117 = array_keys($__whileItems_117);
$__whileIndex_117 = 0;
while ($__whileIndex_117 < count($__whileKeys_117)) :
    $__whileKey_117 = $__whileKeys_117[$__whileIndex_117];
    $periodOption = $__whileItems_117[$__whileKey_117];
    ++$__whileIndex_117; ?><option value="<?= e($periodOption) ?>" <?= $periodOption === $period ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endwhile; ?></select></label><button class="button outline">Tampilkan</button></form></section>
    <?php if ($printStudents === []): ?>
        <div class="notice no-print">Belum ada rapor terbit untuk kelas dan periode yang dipilih. Gunakan menu Kirim Nilai setelah semua syarat validasi terpenuhi.</div>
    <?php else: ?>
        <section class="panel no-print"><div class="panel-head"><div><h3>Daftar rapor terbit</h3><p>Pilih siswa untuk melihat dan mencetak rapornya.</p></div><a class="button outline" href="index.php?tab=report-print&amp;class_id=<?= $classId ?>&amp;period=<?= e(urlencode($period)) ?>&amp;student_id=all">Tampilkan semua rapor</a></div>
            <div class="table-wrap"><table><thead><tr><th>#</th><th>NIS</th><th>NAMA SISWA</th><th>AKSI</th></tr></thead><tbody>
            <?php $__whileItems_118 = (
$printStudents
);
$__whileKeys_118 = array_keys($__whileItems_118);
$__whileIndex_118 = 0;
while ($__whileIndex_118 < count($__whileKeys_118)) :
    $__whileKey_118 = $__whileKeys_118[$__whileIndex_118];
    $index = $__whileKey_118;
    $printStudent = $__whileItems_118[$index];
    ++$__whileIndex_118; ?><tr><td><?= $index + 1 ?></td><td><?= e($printStudent['nis']) ?></td><td class="name-cell"><?= e($printStudent['full_name']) ?></td><td><a class="button primary" href="index.php?tab=report-print&amp;class_id=<?= $classId ?>&amp;period=<?= rawurlencode($period) ?>&amp;student_id=<?= (int) $printStudent['student_id'] ?>">Cetak rapor</a></td></tr><?php endwhile; ?>
            </tbody></table></div>
        </section>
    <?php endif; ?>
    <?php if (!$printAll && $requestedStudentId > 0 && $selectedPrintStudent === null): ?><div class="notice no-print">Rapor siswa tidak ditemukan untuk kelas dan periode yang dipilih.</div><?php endif; ?>
    <?php rapor_render_pages($pdo, $pagesToPrint, $classId, $period); ?>
<?php endif; ?>
<script>
    (function () {
        document.querySelectorAll('[data-open-dialog]').forEach(function (button) {
            button.addEventListener('click', function () {
                var dialog = document.getElementById(button.getAttribute('data-open-dialog'));
                if (dialog && dialog.classList.contains('student-dialog') && typeof dialog.showModal === 'function') {
                    dialog.showModal();
                }
            });
        });
        document.querySelectorAll('[data-close-student-dialog]').forEach(function (button) {
            button.addEventListener('click', function () {
                var dialog = button.closest('dialog');
                if (dialog) dialog.close();
            });
        });

        var gradeFilter = document.getElementById('student-grade-filter');
        var classFilter = document.getElementById('student-class-filter');
        function filterClasses(select, grade) {
            if (!select) return;
            Array.prototype.forEach.call(select.options, function (option) {
                var matches = !option.value || !grade || grade === 'all' || option.getAttribute('data-grade') === grade;
                option.hidden = !matches;
                option.disabled = !matches;
            });
            if (select.selectedOptions.length && select.selectedOptions[0].disabled) {
                select.value = select.options.length ? select.options[0].value : '';
            }
        }
        if (gradeFilter && classFilter) {
            gradeFilter.addEventListener('change', function () {
                filterClasses(classFilter, gradeFilter.value);
            });
            filterClasses(classFilter, gradeFilter.value);
        }
        var applyStudentFilter = document.getElementById('apply-student-filter');
        if (applyStudentFilter) {
            applyStudentFilter.addEventListener('click', function () {
                var query = new URLSearchParams();
                query.set('tab', 'students');
                query.set('grade_level', gradeFilter ? gradeFilter.value : 'all');
                if (classFilter && classFilter.value !== 'all') query.set('class_id', classFilter.value);
                window.location.href = 'index.php?' + query.toString();
            });
        }

        var movementFilters = document.querySelector('.student-movement-filters');
        if (movementFilters) {
            var sourceGrade = movementFilters.querySelector('[name="source_grade_level"]');
            var sourceClass = movementFilters.querySelector('[name="class_id"]');
            var targetGrade = movementFilters.querySelector('[name="target_grade_level"]');
            var targetClass = movementFilters.querySelector('[name="target_class_id"]');
            if (sourceGrade && sourceClass) {
                sourceGrade.addEventListener('change', function () {
                    filterClasses(sourceClass, sourceGrade.value);
                });
                filterClasses(sourceClass, sourceGrade.value);
            }
            if (targetGrade && targetClass) {
                targetGrade.addEventListener('change', function () {
                    filterClasses(targetClass, targetGrade.value);
                });
                filterClasses(targetClass, targetGrade.value);
            }
        }

        var graduationForm = document.querySelector('[data-graduation-form]');
        if (graduationForm) {
            var graduateBoxes = Array.prototype.slice.call(graduationForm.querySelectorAll('input[name="student_ids[]"]'));
            var graduateAll = graduationForm.querySelector('[data-graduate-all]');
            var graduationPeriod = graduationForm.querySelector('[data-graduation-period]');
            var selectedCount = function () {
                return graduateBoxes.filter(function (box) { return box.checked; }).length;
            };
            var selectedYear = function () {
                var option = graduationPeriod.selectedOptions[0];
                return option ? option.getAttribute('data-year') : '';
            };
            var refreshGraduation = function () {
                var year = selectedYear();
                graduationForm.querySelector('[data-graduation-year]').textContent = year || '-';
                graduateBoxes.forEach(function (box) {
                    var label = box.closest('tr').querySelector('[data-graduation-label]');
                    label.textContent = box.checked ? 'Lulus \u2192 Alumni ' + year : 'Belum diproses';
                    label.className = 'badge ' + (box.checked ? 'green' : 'gray');
                });
                graduateAll.checked = graduateBoxes.length > 0 && selectedCount() === graduateBoxes.length;
            };
            graduateAll.addEventListener('change', function () {
                graduateBoxes.forEach(function (box) { box.checked = graduateAll.checked; });
                refreshGraduation();
            });
            graduateBoxes.forEach(function (box) { box.addEventListener('change', refreshGraduation); });
            graduationPeriod.addEventListener('change', refreshGraduation);
            graduationForm.addEventListener('submit', function (event) {
                if (selectedCount() === 0) {
                    event.preventDefault();
                    window.alert('Pilih minimal satu siswa yang lulus.');
                } else if (!window.confirm('Luluskan ' + selectedCount() + ' siswa dan masukkan ke alumni tahun ajaran ' + selectedYear() + '?')) {
                    event.preventDefault();
                }
            });
            refreshGraduation();
        }

        function csvCell(value) {
            return '"' + String(value).replace(/"/g, '""') + '"';
        }
        function tableValues(table, rows) {
            var headers = Array.prototype.slice.call(table.querySelectorAll('thead th'));
            if (headers.length && headers[headers.length - 1].textContent.trim().toLowerCase() === 'aksi') headers.pop();
            var values = [headers.map(function (header) { return header.textContent.trim(); })];
            rows.forEach(function (row, index) {
                values.push(headers.map(function (header, column) {
                    var cell = row.cells[column];
                    if (!cell) return '';
                    if (cell.hasAttribute('data-export-value')) return cell.getAttribute('data-export-value');
                    var numberCell = cell.querySelector('[data-row-number]');
                    if (numberCell) return String(index + 1);
                    return cell.innerText.trim().replace(/\s+/g, ' ');
                }));
            });
            return values;
        }
        document.querySelectorAll('table[id]').forEach(function (table) {
            var tableId = table.id;
            if (!document.querySelector('[data-table-tools="' + tableId + '"]')) return;
            var body = table.tBodies[0];
            if (!body) return;
            var rows = Array.prototype.slice.call(body.querySelectorAll('tr[data-table-row]'));
            var emptyRow = body.querySelector('tr[data-table-empty]');
            var fixedEmptyRow = Array.prototype.slice.call(body.rows).filter(function (row) {
                return !row.hasAttribute('data-table-row') && !row.hasAttribute('data-table-empty');
            })[0] || null;
            var search = document.querySelector('[data-table-search="' + tableId + '"]');
            var pageSize = document.querySelector('[data-table-size="' + tableId + '"]');
            var status = document.querySelector('[data-table-status="' + tableId + '"]');
            var pagination = document.querySelector('[data-table-pages="' + tableId + '"]');
            var filteredRows = rows.slice();
            var page = 1;
            var sortColumn = -1;
            var sortDirection = 1;

            function render() {
                var term = search ? search.value.trim().toLocaleLowerCase() : '';
                filteredRows = rows.filter(function (row) {
                    return row.innerText.toLocaleLowerCase().indexOf(term) !== -1;
                });
                if (sortColumn >= 0) {
                    filteredRows.sort(function (left, right) {
                        var leftText = left.cells[sortColumn] ? left.cells[sortColumn].innerText.trim() : '';
                        var rightText = right.cells[sortColumn] ? right.cells[sortColumn].innerText.trim() : '';
                        var leftNumber = Number(leftText.replace(/[^\d,.-]/g, '').replace(',', '.'));
                        var rightNumber = Number(rightText.replace(/[^\d,.-]/g, '').replace(',', '.'));
                        var comparison = leftText !== '' && rightText !== '' && !isNaN(leftNumber) && !isNaN(rightNumber)
                            ? leftNumber - rightNumber
                            : leftText.localeCompare(rightText, 'id', {numeric: true, sensitivity: 'base'});
                        return comparison * sortDirection;
                    });
                }
                var size = pageSize ? parseInt(pageSize.value, 10) : 10;
                if (!size || size < 1) size = 10;
                var pages = Math.max(1, Math.ceil(filteredRows.length / size));
                page = Math.min(page, pages);
                var start = (page - 1) * size;
                var end = Math.min(start + size, filteredRows.length);
                rows.forEach(function (row) { row.hidden = true; });
                filteredRows.forEach(function (row, index) {
                    row.hidden = index < start || index >= end;
                    var numberCell = row.querySelector('[data-row-number]');
                    if (numberCell) numberCell.textContent = String(index + 1);
                    body.appendChild(row);
                });
                if (emptyRow) emptyRow.hidden = filteredRows.length > 0 || (rows.length === 0 && fixedEmptyRow !== null);
                if (fixedEmptyRow) fixedEmptyRow.hidden = rows.length > 0;
                if (status) {
                    status.textContent = filteredRows.length
                        ? 'Showing ' + (start + 1) + ' to ' + end + ' of ' + filteredRows.length + ' entries'
                        : 'Showing 0 to 0 of 0 entries';
                }
                if (pagination) {
                    pagination.textContent = '';
                    [
                        ['First', 1],
                        ['Previous', Math.max(1, page - 1)],
                        [String(page), page],
                        ['Next', Math.min(pages, page + 1)],
                        ['Last', pages]
                    ].forEach(function (item, index) {
                        var element = index === 2 ? document.createElement('span') : document.createElement('button');
                        element.textContent = item[0];
                        if (index !== 2) {
                            element.type = 'button';
                            element.disabled = (index < 2 && page === 1) || (index > 2 && page === pages);
                            element.addEventListener('click', function () {
                                page = item[1];
                                render();
                            });
                        }
                        pagination.appendChild(element);
                    });
                }
            }
            if (search) search.addEventListener('input', function () { page = 1; render(); });
            if (pageSize) pageSize.addEventListener('change', function () { page = 1; render(); });
            table.querySelectorAll('th[data-sort-column]').forEach(function (header) {
                function sort() {
                    var nextColumn = parseInt(header.getAttribute('data-sort-column'), 10);
                    if (sortColumn === nextColumn) sortDirection *= -1;
                    else { sortColumn = nextColumn; sortDirection = 1; }
                    table.querySelectorAll('th[data-sort-column]').forEach(function (other) {
                        other.setAttribute('aria-sort', other === header
                            ? (sortDirection === 1 ? 'ascending' : 'descending')
                            : 'none');
                    });
                    page = 1;
                    render();
                }
                header.addEventListener('click', sort);
                header.addEventListener('keydown', function (event) {
                    if (event.key === 'Enter' || event.key === ' ') {
                        event.preventDefault();
                        sort();
                    }
                });
            });
            document.querySelectorAll('[data-table-copy="' + tableId + '"]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var text = tableValues(table, filteredRows).map(function (row) { return row.join('\t'); }).join('\n');
                    if (navigator.clipboard && navigator.clipboard.writeText) {
                        navigator.clipboard.writeText(text).catch(function () { window.alert('Data tidak dapat disalin.'); });
                        return;
                    }
                    var temporary = document.createElement('textarea');
                    temporary.value = text;
                    temporary.style.position = 'fixed';
                    temporary.style.opacity = '0';
                    document.body.appendChild(temporary);
                    temporary.select();
                    var copied = document.execCommand('copy');
                    temporary.remove();
                    if (!copied) window.alert('Data tidak dapat disalin di browser ini.');
                });
            });
            document.querySelectorAll('[data-table-print="' + tableId + '"]').forEach(function (button) {
                button.addEventListener('click', function () { window.print(); });
            });
            document.querySelectorAll('[data-table-export="' + tableId + '"]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var csv = tableValues(table, filteredRows).map(function (row) {
                        return row.map(csvCell).join(',');
                    }).join('\r\n');
                    var file = new Blob(['\uFEFF' + csv], {type: 'text/csv;charset=utf-8'});
                    var url = URL.createObjectURL(file);
                    var link = document.createElement('a');
                    link.href = url;
                    link.download = tableId + '.csv';
                    document.body.appendChild(link);
                    link.click();
                    link.remove();
                    window.setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
                });
            });
            render();
        });
    }());
</script>
<?php render_footer(); ?>