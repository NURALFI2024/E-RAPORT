<?php
declare(strict_types=1);

function handle_admin_post(PDO $pdo, array $user, string $tab, array $validTabs, string $activeCurriculum): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }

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
                $__whileItems_0 = $row;
                $__whileKeys_0 = array_keys($__whileItems_0);
                $__whileIndex_0 = -1;
                while (++$__whileIndex_0 < count($__whileKeys_0)) {
                    $key = $__whileKeys_0[$__whileIndex_0];
                    $value = $__whileItems_0[$__whileKeys_0[$__whileIndex_0]];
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
            $__whileItems_1 = $limits;
            $__whileKeys_1 = array_keys($__whileItems_1);
            $__whileIndex_1 = -1;
            while (++$__whileIndex_1 < count($__whileKeys_1)) {
                $field = $__whileKeys_1[$__whileIndex_1];
                $limit = $__whileItems_1[$__whileKeys_1[$__whileIndex_1]];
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
            $__whileItems_2 = $studentIds;
            $__whileKeys_2 = array_keys($__whileItems_2);
            $__whileIndex_2 = -1;
            while (++$__whileIndex_2 < count($__whileKeys_2)) {
                $rawId = $__whileItems_2[$__whileKeys_2[$__whileIndex_2]];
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
            $__whileItems_3 = $ids;
            $__whileKeys_3 = array_keys($__whileItems_3);
            $__whileIndex_3 = -1;
            while (++$__whileIndex_3 < count($__whileKeys_3)) {
                $id = $__whileItems_3[$__whileKeys_3[$__whileIndex_3]];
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
            $__whileItems_4 = $rows;
            $__whileKeys_4 = array_keys($__whileItems_4);
            $__whileIndex_4 = -1;
            while (++$__whileIndex_4 < count($__whileKeys_4)) {
                $studentRow = $__whileItems_4[$__whileKeys_4[$__whileIndex_4]];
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
            $__whileItems_5 = $studentIds;
            $__whileKeys_5 = array_keys($__whileItems_5);
            $__whileIndex_5 = -1;
            while (++$__whileIndex_5 < count($__whileKeys_5)) {
                $rawId = $__whileItems_5[$__whileKeys_5[$__whileIndex_5]];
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
            $__whileItems_6 = $ids;
            $__whileKeys_6 = array_keys($__whileItems_6);
            $__whileIndex_6 = -1;
            while (++$__whileIndex_6 < count($__whileKeys_6)) {
                $id = $__whileItems_6[$__whileKeys_6[$__whileIndex_6]];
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
            $__whileItems_7 = $graduateRows;
            $__whileKeys_7 = array_keys($__whileItems_7);
            $__whileIndex_7 = -1;
            while (++$__whileIndex_7 < count($__whileKeys_7)) {
                $studentRow = $__whileItems_7[$__whileKeys_7[$__whileIndex_7]];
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
            $classType = trim((string) ($_POST['class_type'] ?? 'Reguler'));
            $curriculum = trim((string) ($_POST['curriculum'] ?? $activeCurriculum));
            $gradePrefixes = [7 => 'VII', 8 => 'VIII', 9 => 'IX'];
            if (!isset($gradePrefixes[$grade])
                || !preg_match('/^' . $gradePrefixes[$grade] . '-[A-Z0-9]{1,10}$/D', $className)
                || $major === '' || mb_strlen($major) > 100 || $classType !== 'Reguler'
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
            $classType = trim((string) ($_POST['class_type'] ?? 'Reguler'));
            $curriculum = trim((string) ($_POST['curriculum'] ?? $activeCurriculum));
            $gradePrefixes = [7 => 'VII', 8 => 'VIII', 9 => 'IX'];
            if (!isset($gradePrefixes[$grade]) || !preg_match('/^[A-Z]$/D', $firstSection)
                || !preg_match('/^[A-Z]$/D', $lastSection) || $firstSection > $lastSection
                || $major === '' || mb_strlen($major) > 100 || $classType !== 'Reguler'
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
            $classType = trim((string) ($_POST['class_type'] ?? 'Reguler'));
            $curriculum = trim((string) ($_POST['curriculum'] ?? $activeCurriculum));
            $teacherInput = $_POST['teacher_id'] ?? null;
            $teacherId = $teacherInput === null ? null : filter_var($teacherInput, FILTER_VALIDATE_INT);
            $gradePrefixes = [7 => 'VII', 8 => 'VIII', 9 => 'IX'];
            if (!isset($gradePrefixes[$grade])
                || !preg_match('/^' . $gradePrefixes[$grade] . '-[A-Z0-9]{1,10}$/D', $className)
                || $major === '' || mb_strlen($major) > 100 || $classType !== 'Reguler'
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
            $__whileItems_8 = $subjectIds;
            $__whileKeys_8 = array_keys($__whileItems_8);
            $__whileIndex_8 = -1;
            while (++$__whileIndex_8 < count($__whileKeys_8)) {
                $index = $__whileKeys_8[$__whileIndex_8];
                $orderedSubjectId = $__whileItems_8[$__whileKeys_8[$__whileIndex_8]];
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
            $__whileItems_9 = $sourceAssignments;
            $__whileKeys_9 = array_keys($__whileItems_9);
            $__whileIndex_9 = -1;
            while (++$__whileIndex_9 < count($__whileKeys_9)) {
                $sourceAssignment = $__whileItems_9[$__whileKeys_9[$__whileIndex_9]];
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
            $__whileItems_10 = $kkmValues;
            $__whileKeys_10 = array_keys($__whileItems_10);
            $__whileIndex_10 = -1;
            while (++$__whileIndex_10 < count($__whileKeys_10)) {
                $subjectId = $__whileKeys_10[$__whileIndex_10];
                $rawKkm = $__whileItems_10[$__whileKeys_10[$__whileIndex_10]];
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
            $__whileItems_11 = $validValues;
            $__whileKeys_11 = array_keys($__whileItems_11);
            $__whileIndex_11 = -1;
            while (++$__whileIndex_11 < count($__whileKeys_11)) {
                $subjectId = $__whileKeys_11[$__whileIndex_11];
                $kkm = $__whileItems_11[$__whileKeys_11[$__whileIndex_11]];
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
                'curriculum' => $activeCurriculum,
            ]);
            if (!$statement->fetchColumn()) {
                flash('KKM tingkat hanya tersedia untuk tingkat yang menggunakan ' . $activeCurriculum . '.', 'error');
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
            $__whileItems_12 = $settings;
            $__whileKeys_12 = array_keys($__whileItems_12);
            $__whileIndex_12 = -1;
            while (++$__whileIndex_12 < count($__whileKeys_12)) {
                $key = $__whileKeys_12[$__whileIndex_12];
                $value = $__whileItems_12[$__whileKeys_12[$__whileIndex_12]];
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

        case 'cancel_report_publication':
            $classId = (int) ($_POST['class_id'] ?? 0);
            $period = trim((string) ($_POST['academic_period'] ?? ''));
            if ($classId < 1 || !in_array($period, academic_periods(), true)) {
                flash('Kelas atau periode akademik tidak valid.', 'error');
                break;
            }
            $statement = $pdo->prepare(
                'DELETE r FROM report_cards r
                 JOIN students s ON s.id = r.student_id
                 WHERE s.class_id = :class_id AND r.academic_period = :period'
            );
            $statement->execute(['class_id' => $classId, 'period' => $period]);
            if ($statement->rowCount() === 0) {
                flash('Tidak ada rapor terbit yang dapat dibatalkan untuk kelas dan periode ini.', 'error');
                break;
            }
            flash($statement->rowCount() . ' rapor berhasil dibatalkan penerbitannya dan dibuka kembali.');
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
    if ($returnTab === 'report-send') {
        $returnReportClassId = (int) ($_POST['return_class_id'] ?? 0);
        $returnReportPeriod = (string) ($_POST['return_period'] ?? '');
        if ($returnReportClassId > 0) {
            $redirectUrl .= '&class_id=' . $returnReportClassId;
        }
        if (in_array($returnReportPeriod, academic_periods(), true)) {
            $redirectUrl .= '&period=' . rawurlencode($returnReportPeriod);
        }
    }
    redirect($redirectUrl);
}
