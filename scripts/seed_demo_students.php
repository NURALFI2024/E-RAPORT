<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/config/database.php';

$rosters = [
    'VII-A' => [
        ['Alya Putri Ramadhani', 'P', 'Mojokerto', '2013-01-18'],
        ['Arkan Pratama', 'L', 'Sidoarjo', '2013-04-07'],
        ['Nabila Safitri', 'P', 'Surabaya', '2013-07-22'],
        ['Farhan Maulana', 'L', 'Mojokerto', '2013-10-11'],
    ],
    'VII-B' => [
        ['Raihan Saputra', 'L', 'Surabaya', '2013-02-14'],
        ['Putri Azzahra', 'P', 'Mojokerto', '2013-05-26'],
        ['Daffa Kurniawan', 'L', 'Sidoarjo', '2013-08-03'],
        ['Nadine Safitri', 'P', 'Surabaya', '2013-12-19'],
    ],
    'VII-C' => [
        ['Fikri Alfarizi', 'L', 'Mojokerto', '2013-03-09'],
        ['Aulia Rahma', 'P', 'Surabaya', '2013-06-17'],
        ['Reza Firmansyah', 'L', 'Sidoarjo', '2013-09-28'],
        ['Salsabila Putri', 'P', 'Mojokerto', '2013-11-05'],
    ],
    'VIII-A' => [
        ['Naufal Akbar', 'L', 'Sidoarjo', '2012-01-23'],
        ['Kirana Dewi', 'P', 'Mojokerto', '2012-04-15'],
        ['Ilham Fadillah', 'L', 'Surabaya', '2012-07-08'],
        ['Nadia Khairunnisa', 'P', 'Sidoarjo', '2012-10-30'],
    ],
    'VIII-B' => [
        ['Rizky Kurniawan', 'L', 'Mojokerto', '2012-02-12'],
        ['Aisyah Lestari', 'P', 'Surabaya', '2012-05-21'],
        ['Bagas Pratama', 'L', 'Sidoarjo', '2012-08-16'],
        ['Dinda Permata', 'P', 'Mojokerto', '2012-12-04'],
    ],
    'VIII-C' => [
        ['Hasan Maulana', 'L', 'Surabaya', '2012-03-11'],
        ['Salma Nursyifa', 'P', 'Sidoarjo', '2012-06-25'],
        ['Rafi Hidayat', 'L', 'Mojokerto', '2012-09-14'],
        ['Amel Safitri', 'P', 'Surabaya', '2012-11-29'],
    ],
    'IX-A' => [
        ['Andika Saputra', 'L', 'Mojokerto', '2011-01-09'],
        ['Alya Ramadhani', 'P', 'Surabaya', '2011-04-20'],
        ['Bima Aditya', 'L', 'Sidoarjo', '2011-07-13'],
        ['Sheila Oktaviani', 'P', 'Mojokerto', '2011-10-24'],
    ],
    'IX-B' => [
        ['Arif Setiawan', 'L', 'Surabaya', '2011-02-17'],
        ['Hana Fitria', 'P', 'Mojokerto', '2011-05-08'],
        ['Fajar Nugroho', 'L', 'Sidoarjo', '2011-08-27'],
        ['Intan Puspitasari', 'P', 'Surabaya', '2011-12-06'],
    ],
    'IX-C' => [
        ['Dimas Prakoso', 'L', 'Sidoarjo', '2011-03-22'],
        ['Naila Zahra', 'P', 'Surabaya', '2011-06-10'],
        ['Rendra Putra', 'L', 'Mojokerto', '2011-09-19'],
        ['Syifa Aulia', 'P', 'Sidoarjo', '2011-11-02'],
    ],
];
$gradeLevels = ['VII' => 7, 'VIII' => 8, 'IX' => 9];

$pdo = db();
$pdo->beginTransaction();

try {
    $findClass = $pdo->prepare('SELECT id FROM classes WHERE class_name = :class_name');
    $createClass = $pdo->prepare(
        'INSERT INTO classes (class_name, grade_level) VALUES (:class_name, :grade_level)'
    );
    $classIds = [];
    $__whileItems_0 = (
$rosters
    );
    $__whileKeys_0 = array_keys($__whileItems_0);
    $__whileIndex_0 = 0;
    while ($__whileIndex_0 < count($__whileKeys_0)) {
        $__whileKey_0 = $__whileKeys_0[$__whileIndex_0];
        $className = $__whileKey_0;
        $roster = $__whileItems_0[$className];
        ++$__whileIndex_0;
        $findClass->execute(['class_name' => $className]);
        $classId = $findClass->fetchColumn();
        if ($classId === false) {
            $gradePrefix = explode('-', $className, 2)[0];
            $gradeLevel = $gradeLevels[$gradePrefix];
            $createClass->execute(['class_name' => $className, 'grade_level' => $gradeLevel]);
            $classId = $pdo->lastInsertId();
        }
        $classIds[$className] = (int) $classId;
    }

    $findLegacyStudents = $pdo->query(
        "SELECT s.id, s.user_id FROM students s
         JOIN users u ON u.id = s.user_id
         WHERE LEFT(u.username, 11) = 'demo_siswa_'
           AND LEFT(s.nis, 9) = 'DEMO-NIS-'"
    );
    $legacyStudents = $findLegacyStudents->fetchAll();
    $checkHistory = $pdo->prepare(
        'SELECT
            (SELECT COUNT(*) FROM grades WHERE student_id = :grade_student) +
            (SELECT COUNT(*) FROM report_details WHERE student_id = :detail_student) +
            (SELECT COUNT(*) FROM report_cards WHERE student_id = :report_student) +
            (SELECT COUNT(*) FROM student_movements WHERE student_id = :movement_student) +
            (SELECT COUNT(*) FROM p5_assessments WHERE student_id = :assessment_student)'
    );
    $deleteStudent = $pdo->prepare('DELETE FROM students WHERE id = :id');
    $deleteUser = $pdo->prepare('DELETE FROM users WHERE id = :id AND role = \'siswa\'');
    $__whileItems_1 = (
$legacyStudents
    );
    $__whileKeys_1 = array_keys($__whileItems_1);
    $__whileIndex_1 = 0;
    while ($__whileIndex_1 < count($__whileKeys_1)) {
        $__whileKey_1 = $__whileKeys_1[$__whileIndex_1];
        $student = $__whileItems_1[$__whileKey_1];
        ++$__whileIndex_1;
        $studentId = (int) $student['id'];
        $checkHistory->execute([
            'grade_student' => $studentId,
            'detail_student' => $studentId,
            'report_student' => $studentId,
            'movement_student' => $studentId,
            'assessment_student' => $studentId,
        ]);
        if ((int) $checkHistory->fetchColumn() > 0) {
            throw new RuntimeException('Data dummy lama memiliki riwayat akademik; perubahan dibatalkan.');
        }
        $deleteStudent->execute(['id' => $studentId]);
        $deleteUser->execute(['id' => (int) $student['user_id']]);
    }

    $getCount = $pdo->prepare(
        'SELECT COUNT(*) FROM students WHERE class_id = :class_id AND status = \'active\''
    );
    $findUsername = $pdo->prepare('SELECT id FROM users WHERE username = :username');
    $findStudentNumber = $pdo->prepare(
        'SELECT id FROM students WHERE nis = :nis OR nisn = :nisn LIMIT 1'
    );
    $createUser = $pdo->prepare(
        'INSERT INTO users (username, password_hash, role, full_name)
         VALUES (:username, :password_hash, \'siswa\', :full_name)'
    );
    $createStudent = $pdo->prepare(
        'INSERT INTO students
            (nis, nisn, full_name, gender, birth_place, birth_date, class_id, user_id)
         VALUES (:nis, :nisn, :full_name, :gender, :birth_place, :birth_date, :class_id, :user_id)'
    );
    $passwordHash = password_hash('ContohRdm123!', PASSWORD_DEFAULT);
    $addedCount = 0;
    $classCounts = [];

    $__whileItems_2 = (
$rosters
    );
    $__whileKeys_2 = array_keys($__whileItems_2);
    $__whileIndex_2 = 0;
    while ($__whileIndex_2 < count($__whileKeys_2)) {
        $__whileKey_2 = $__whileKeys_2[$__whileIndex_2];
        $className = $__whileKey_2;
        $roster = $__whileItems_2[$className];
        ++$__whileIndex_2;
        $classPosition = array_search($className, array_keys($rosters), true);
        $classId = $classIds[$className];
        $getCount->execute(['class_id' => $classId]);
        $studentCount = (int) $getCount->fetchColumn();

        $__whileItems_3 = (
$roster
        );
        $__whileKeys_3 = array_keys($__whileItems_3);
        $__whileIndex_3 = 0;
        while ($__whileIndex_3 < count($__whileKeys_3)) {
            $__whileKey_3 = $__whileKeys_3[$__whileIndex_3];
            $slot = $__whileKey_3;
            [$name, $gender, $birthPlace, $birthDate] = $__whileItems_3[$slot];
            ++$__whileIndex_3;
            if ($studentCount >= 4) {
                break;
            }

            $studentNumber = ($classPosition * 4) + $slot + 1;
            $username = sprintf('contoh_siswa_%03d', $studentNumber);
            $nis = sprintf('CONTOH-NIS-%03d', $studentNumber);
            $nisn = sprintf('CONTOH-NISN-%03d', $studentNumber);

            $findUsername->execute(['username' => $username]);
            $findStudentNumber->execute(['nis' => $nis, 'nisn' => $nisn]);
            if ($findUsername->fetchColumn() !== false || $findStudentNumber->fetchColumn() !== false) {
                continue;
            }

            $createUser->execute([
                'username' => $username,
                'password_hash' => $passwordHash,
                'full_name' => $name,
            ]);
            $createStudent->execute([
                'nis' => $nis,
                'nisn' => $nisn,
                'full_name' => $name,
                'gender' => $gender,
                'birth_place' => $birthPlace,
                'birth_date' => $birthDate,
                'class_id' => $classId,
                'user_id' => (int) $pdo->lastInsertId(),
            ]);

            $studentCount++;
            $addedCount++;
        }

        if ($studentCount < 4) {
            throw new RuntimeException('Tidak dapat melengkapi data siswa untuk kelas ' . $className . '.');
        }
        $classCounts[$className] = $studentCount;
    }

    $pdo->commit();
    echo 'Data dummy lama diganti: ' . count($legacyStudents) . PHP_EOL;
    echo 'Siswa contoh baru ditambahkan: ' . $addedCount . PHP_EOL;
    echo 'Setiap rombel VII-A sampai IX-C memiliki minimal 4 siswa.' . PHP_EOL;
    echo 'Akun contoh menggunakan kata sandi: ContohRdm123!' . PHP_EOL;
    $__whileItems_4 = (
$classCounts
    );
    $__whileKeys_4 = array_keys($__whileItems_4);
    $__whileIndex_4 = 0;
    while ($__whileIndex_4 < count($__whileKeys_4)) {
        $__whileKey_4 = $__whileKeys_4[$__whileIndex_4];
        $className = $__whileKey_4;
        $studentCount = $__whileItems_4[$className];
        ++$__whileIndex_4;
        echo $className . ': ' . $studentCount . PHP_EOL;
    }
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Data dummy tidak diperbarui: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
