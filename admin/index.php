<?php
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/backup.php';
$user = require_role('operator');
$pdo = db();
$tab = (string) ($_GET['tab'] ?? 'dashboard');
$validTabs = ['dashboard', 'profile', 'students', 'staff', 'classes', 'activities', 'reports', 'accounts', 'backup'];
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

    try {
        switch ($action) {
        case 'create_student':
            $name = trim((string) ($_POST['full_name'] ?? ''));
            $nis = trim((string) ($_POST['nis'] ?? ''));
            $username = trim((string) ($_POST['username'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $classId = (int) ($_POST['class_id'] ?? 0);
            $gender = (string) ($_POST['gender'] ?? 'L');
            if ($name === '' || mb_strlen($name) > 120 || $nis === '' || strlen($nis) > 30
                || $username === '' || strlen($username) > 40 || strlen($password) < 8 || strlen($password) > 72
                || !in_array($gender, ['L', 'P'], true)) {
                flash('Periksa nama, NIS, nama pengguna, jenis kelamin, dan panjang kata sandi (8–72 karakter).', 'error');
                break;
            }
            $statement = $pdo->prepare('SELECT id FROM classes WHERE id = :id');
            $statement->execute(['id' => $classId]);
            if (!$statement->fetchColumn()) {
                flash('Pilih rombongan belajar yang tersedia.', 'error');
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
                'INSERT INTO students (nis, full_name, gender, class_id, user_id)
                 VALUES (:nis, :full_name, :gender, :class_id, :user_id)'
            );
            $statement->execute([
                'nis' => $nis,
                'full_name' => $name,
                'gender' => $gender,
                'class_id' => $classId,
                'user_id' => $userId,
            ]);
            $pdo->commit();
            flash('Data siswa dan akun login berhasil ditambahkan.');
            break;

        case 'update_student':
            $studentId = (int) ($_POST['student_id'] ?? 0);
            $name = trim((string) ($_POST['full_name'] ?? ''));
            $classId = (int) ($_POST['class_id'] ?? 0);
            if ($name === '' || mb_strlen($name) > 120) {
                flash('Nama siswa wajib diisi dan maksimal 120 karakter.', 'error');
                break;
            }
            $statement = $pdo->prepare('SELECT id FROM students WHERE id = :id');
            $statement->execute(['id' => $studentId]);
            if (!$statement->fetchColumn()) {
                flash('Data siswa tidak ditemukan.', 'error');
                break;
            }
            $statement = $pdo->prepare('SELECT id FROM classes WHERE id = :id');
            $statement->execute(['id' => $classId]);
            if (!$statement->fetchColumn()) {
                flash('Pilih rombongan belajar yang tersedia.', 'error');
                break;
            }
            $statement = $pdo->prepare('UPDATE students SET full_name = :name, class_id = :class_id WHERE id = :id');
            $statement->execute([
                'name' => $name,
                'class_id' => $classId,
                'id' => $studentId,
            ]);
            $statement = $pdo->prepare(
                'UPDATE users u JOIN students s ON s.user_id = u.id
                 SET u.full_name = s.full_name WHERE s.id = :id'
            );
            $statement->execute(['id' => $studentId]);
            flash('Data siswa berhasil diperbarui.');
            break;

        case 'delete_student':
            $studentId = (int) ($_POST['student_id'] ?? 0);
            $statement = $pdo->prepare('SELECT id, user_id FROM students WHERE id = :id');
            $statement->execute(['id' => $studentId]);
            $studentRow = $statement->fetch();
            if (!$studentRow) {
                flash('Data siswa tidak ditemukan.', 'error');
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
            flash('Data siswa berhasil dihapus.');
            break;

        case 'create_teacher':
            $name = trim((string) ($_POST['full_name'] ?? ''));
            $username = trim((string) ($_POST['username'] ?? ''));
            $employeeNumber = trim((string) ($_POST['employee_number'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            if ($name === '' || mb_strlen($name) > 120 || $username === '' || strlen($username) > 40
                || strlen($password) < 8 || strlen($password) > 72 || strlen($employeeNumber) > 30) {
                flash('Periksa nama, nama pengguna, nomor GTK (maksimal 30 karakter), dan kata sandi (8–72 karakter).', 'error');
                break;
            }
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
            flash('Akun guru berhasil dibuat.');
            break;

        case 'create_class':
            $className = strtoupper(trim((string) ($_POST['class_name'] ?? '')));
            $grade = (int) ($_POST['grade_level'] ?? 0);
            $gradePrefixes = [7 => 'VII', 8 => 'VIII', 9 => 'IX'];
            if (!isset($gradePrefixes[$grade])
                || !preg_match('/^' . $gradePrefixes[$grade] . '-[A-Z0-9]{1,10}$/D', $className)) {
                flash('Gunakan format kelas sesuai jenjang, misalnya VII-D, VIII-D, atau IX-D.', 'error');
                break;
            }
            $statement = $pdo->prepare('INSERT INTO classes (class_name, grade_level) VALUES (:name, :grade)');
            $statement->execute(['name' => $className, 'grade' => $grade]);
            flash('Rombongan belajar berhasil ditambahkan.');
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
            if ($subjectCode === '' || strlen($subjectCode) > 15 || $subjectName === ''
                || mb_strlen($subjectName) > 100 || $curriculumGroup === ''
                || mb_strlen($curriculumGroup) > 60) {
                flash('Lengkapi kode, nama, dan kelompok mapel dengan panjang yang sesuai.', 'error');
                break;
            }
            $statement = $pdo->prepare(
                'INSERT INTO subjects (subject_code, subject_name, curriculum_group)
                 VALUES (:code, :name, :group_name)'
            );
            $statement->execute([
                'code' => $subjectCode,
                'name' => $subjectName,
                'group_name' => $curriculumGroup,
            ]);
            flash('Mata pelajaran berhasil ditambahkan.');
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
            $statement = $pdo->prepare('SELECT id FROM subjects WHERE id = :id');
            $statement->execute(['id' => $subjectId]);
            if (!$statement->fetchColumn()) {
                flash('Pilih mata pelajaran yang tersedia.', 'error');
                break;
            }
            $statement = $pdo->prepare('SELECT id FROM classes WHERE id = :id');
            $statement->execute(['id' => $classId]);
            if (!$statement->fetchColumn()) {
                flash('Pilih rombongan belajar yang tersedia.', 'error');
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

        case 'issue_reports':
            $classId = (int) ($_POST['class_id'] ?? 0);
            $period = trim((string) ($_POST['academic_period'] ?? ''));
            if (!in_array($period, academic_periods(), true)) {
                flash('Periode akademik tidak valid.', 'error');
                break;
            }
            $statement = $pdo->prepare(
                'SELECT s.id,
                    (SELECT COUNT(*) FROM teaching_assignments a WHERE a.class_id = s.class_id) AS expected,
                    (SELECT COUNT(*) FROM teaching_assignments a
                     JOIN grades g ON g.assignment_id = a.id AND g.student_id = s.id
                     WHERE a.class_id = s.class_id AND g.academic_period = :period AND g.status = \'validated\'
                       AND g.task_score IS NOT NULL AND g.midterm_score IS NOT NULL
                       AND g.final_exam_score IS NOT NULL AND TRIM(g.achievement_note) <> \'\') AS completed,
                    (SELECT is_validated FROM report_details d
                     WHERE d.student_id = s.id AND d.academic_period = :detail_period
                       AND TRIM(d.character_note) <> \'\' AND TRIM(d.homeroom_note) <> \'\') AS details_validated
                 FROM students s WHERE s.class_id = :class_id'
            );
            $statement->execute(['period' => $period, 'detail_period' => $period, 'class_id' => $classId]);
            $eligible = [];
            $blocked = 0;
            foreach ($statement->fetchAll() as $row) {
                if ((int) $row['expected'] > 0
                    && (int) $row['expected'] === (int) $row['completed']
                    && (int) $row['details_validated'] === 1) {
                    $eligible[] = (int) $row['id'];
                } else {
                    $blocked++;
                }
            }
            if ($eligible === []) {
                flash('Rapor belum dapat diterbitkan. Pastikan semua nilai sudah divalidasi wali kelas dan data rapor lengkap.', 'error');
                break;
            }
            $insert = $pdo->prepare(
                'INSERT INTO report_cards (student_id, academic_period, generated_by)
                 VALUES (:student_id, :period, :operator_id)
                 ON DUPLICATE KEY UPDATE status = \'locked\', generated_by = VALUES(generated_by), generated_at = CURRENT_TIMESTAMP'
            );
            $pdo->beginTransaction();
            foreach ($eligible as $studentId) {
                $insert->execute([
                    'student_id' => $studentId,
                    'period' => $period,
                    'operator_id' => $user['id'],
                ]);
            }
            $pdo->commit();
            $message = count($eligible) . ' rapor berhasil diterbitkan dan dikunci.';
            if ($blocked > 0) {
                $message .= ' ' . $blocked . ' siswa belum memenuhi syarat validasi.';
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
                foreach ($backup['tables']['users'] as $backupUser) {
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
        if ((string) $exception->getCode() !== '23000') {
            throw $exception;
        }
        flash('Data tidak dapat disimpan karena kode, nama pengguna, atau NIS sudah dipakai, atau data masih terhubung.', 'error');
    }

    redirect('index.php?tab=' . rawurlencode($returnTab));
}

$periods = academic_periods();
$activePeriod = $periods[0] ?? '';
$classes = $pdo->query('SELECT id, class_name, grade_level FROM classes ORDER BY grade_level, class_name')->fetchAll();
$teachers = $pdo->query('SELECT id, full_name, employee_number FROM users WHERE role IN (\'guru\', \'wali\') AND is_active = 1 ORDER BY full_name')->fetchAll();
$subjects = $pdo->query('SELECT id, subject_code, subject_name, curriculum_group FROM subjects ORDER BY subject_name')->fetchAll();
$activities = $pdo->query('SELECT id, activity_code, activity_name FROM extracurriculars ORDER BY activity_name')->fetchAll();
$schoolProfile = $pdo->query('SELECT * FROM school_profile WHERE id = 1')->fetch() ?: [];
$titleMap = [
    'dashboard' => 'Dashboard',
    'profile' => 'Profil Madrasah',
    'students' => 'Siswa',
    'staff' => 'Guru',
    'classes' => 'Lembaga',
    'activities' => 'Kokurikuler',
    'reports' => 'Rapor',
    'accounts' => 'Admin Aplikasi',
    'backup' => 'Backup Restore',
];
$title = $titleMap[$tab];
render_header($title, $tab, $user, [], $activePeriod);
?>
<?php if ($tab === 'dashboard'): ?>
    <?php
    $stats = [
        'siswa' => (int) $pdo->query('SELECT COUNT(*) FROM students')->fetchColumn(),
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
    <section class="rdm-info"><h3>Info RDM</h3><p>Selamat datang di Rapor Digital Madrasah MTsN Mojosari. Gunakan menu di samping untuk mengelola data guru, siswa, kegiatan kokurikuler, dan penerbitan rapor.</p><p>Periode akademik aktif: <b><?= e($activePeriod ?: 'Belum diatur') ?></b>.</p><b>Madrasah Maju, Bermutu, Mendunia</b></section>
    <section class="panel dashboard-section"><div class="panel-head"><div><h3>Aktivitas rapor &amp; nilai</h3><p>Catatan data terbaru yang tersimpan di sistem</p></div></div>
        <div class="table-wrap"><table class="activity-table"><thead><tr><th>USER</th><th>LEVEL</th><th>AKTIVITAS</th><th>WAKTU</th></tr></thead><tbody>
        <?php foreach ($recentActivities as $activity): ?><tr>
            <td><div class="activity-person"><span class="activity-avatar"><?= e(mb_strtoupper(mb_substr($activity['actor'], 0, 1))) ?></span><?= e($activity['actor']) ?></div></td>
            <td><?= e($activity['actor_role']) ?></td><td><?= e($activity['action_text']) ?></td>
            <td><?= e(date('d M Y H:i', strtotime($activity['occurred_at']))) ?></td>
        </tr><?php endforeach; ?>
        <?php if ($recentActivities === []): ?><tr><td colspan="4" class="empty-state">Belum ada aktivitas rapor atau nilai.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
<?php elseif ($tab === 'profile'): ?>
    <div class="page-heading"><div><h2>Profil Madrasah</h2><p>Informasi dasar madrasah yang digunakan pada aplikasi RDM.</p></div></div>
    <div class="institution-profile-grid">
        <aside class="institution-profile-side">
            <section class="institution-card">
                <div class="institution-logo"><img src="../assets/assets/logo-kemenag.png" alt="Logo Kementerian Agama"></div>
                <h2><?= e($schoolProfile['school_name'] ?? 'MTsN Mojosari') ?></h2>
                <p>Operator · Profil Madrasah</p>
            </section>
            <section class="password-panel">
                <div class="panel-head"><div><h3>Informasi akademik</h3></div></div>
                <div class="teacher-detail"><span>Periode aktif</span><strong><?= e($activePeriod ?: 'Belum diatur') ?></strong></div>
                <div class="teacher-detail"><span>Jenjang</span><strong>Kelas VII, VIII, dan IX</strong></div>
                <div class="teacher-detail"><span>Jumlah kelas</span><strong><?= count($classes) ?></strong></div>
            </section>
        </aside>
        <div class="institution-profile-main">
            <div class="profile-warning"><b>Informasi perubahan data</b><p>Data profil madrasah ini digunakan pada aplikasi dan rapor. Untuk mengubahnya, hubungi administrator madrasah.</p></div>
            <section class="institution-form">
                <div class="profile-section-divider"><h3>Identitas madrasah</h3><p>Informasi dasar lembaga yang tersimpan di aplikasi.</p></div>
                <?php foreach ([
                    'Nama' => $schoolProfile['school_name'] ?? 'MTsN Mojosari',
                    'NSM' => $schoolProfile['nsm'] ?? '',
                    'NPSN' => $schoolProfile['npsn'] ?? '',
                    'Alamat' => $schoolProfile['address'] ?? '',
                    'Kecamatan' => $schoolProfile['district'] ?? '',
                    'Kabupaten/Kota' => $schoolProfile['regency'] ?? '',
                    'Provinsi' => $schoolProfile['province'] ?? '',
                ] as $label => $value): ?>
                    <div class="teacher-detail"><span><?= e($label) ?></span><strong><?= e($value ?: 'Belum diisi') ?></strong></div>
                <?php endforeach; ?>
                <div class="profile-section-divider"><h3>Pimpinan</h3><p>Data kepala madrasah.</p></div>
                <div class="teacher-detail"><span>Nama kepala madrasah</span><strong><?= e($schoolProfile['headmaster_name'] ?? 'Belum diisi') ?></strong></div>
                <div class="teacher-detail"><span>NIP</span><strong><?= e($schoolProfile['headmaster_employee_number'] ?? 'Belum diisi') ?></strong></div>
            </section>
        </div>
    </div>
<?php elseif ($tab === 'accounts'): ?>
    <?php $accountRows = $pdo->query('SELECT username,full_name,role,employee_number,is_active,created_at FROM users ORDER BY FIELD(role,\'operator\',\'guru\',\'wali\',\'siswa\'),full_name')->fetchAll(); ?>
    <div class="page-heading"><div><h2>Admin Aplikasi</h2><p>Daftar akun yang terdaftar dan status aksesnya.</p></div></div>
    <section class="panel"><div class="panel-head"><div><h3>Daftar akun</h3><p><?= count($accountRows) ?> akun terdaftar</p></div></div>
        <div class="table-wrap"><table><thead><tr><th>NAMA</th><th>USERNAME</th><th>PERAN</th><th>NIP / NIS</th><th>STATUS</th></tr></thead><tbody>
        <?php foreach ($accountRows as $account): ?><tr>
            <td class="name-cell"><?= e($account['full_name']) ?></td><td><?= e($account['username']) ?></td>
            <td><?= e($account['role'] === 'wali' ? 'Wali kelas' : ucfirst($account['role'])) ?></td>
            <td><?= e($account['employee_number'] ?? '-') ?></td>
            <td><span class="badge <?= (int) $account['is_active'] === 1 ? 'green' : 'red' ?>"><?= (int) $account['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?></span></td>
        </tr><?php endforeach; ?>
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
    <div class="page-heading"><div><h2>Data siswa</h2><p>Kelola identitas, rombongan belajar, dan akses akun siswa.</p></div></div>
    <section class="panel">
        <div class="panel-head"><div><h3>Tambah siswa</h3><p>Akun siswa dibuat bersamaan agar dapat melihat rapornya.</p></div></div>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="create_student"><input type="hidden" name="return_tab" value="students">
            <div class="form-grid">
                <label>Nama lengkap<input name="full_name" required></label>
                <label>NIS<input name="nis" required></label>
                <label>Nama pengguna<input name="username" required></label>
                <label>Kata sandi awal<input type="password" name="password" minlength="8" required></label>
                <label>Rombongan belajar<select name="class_id" required><option value="">Pilih kelas</option><?php foreach ($classes as $class): ?><option value="<?= (int) $class['id'] ?>"><?= e($class['class_name']) ?></option><?php endforeach; ?></select></label>
                <label>Jenis kelamin<select name="gender"><option value="L">Laki-laki</option><option value="P">Perempuan</option></select></label>
            </div><div class="form-actions"><button class="button primary">Simpan siswa</button></div>
        </form>
    </section>
    <?php
    $students = $pdo->query(
        'SELECT s.id, s.nis, s.full_name, s.gender, s.class_id, c.class_name, u.username
         FROM students s JOIN classes c ON c.id = s.class_id
         LEFT JOIN users u ON u.id = s.user_id ORDER BY c.grade_level, c.class_name, s.full_name'
    )->fetchAll();
    ?>
    <section class="panel"><div class="panel-head"><div><h3>Daftar siswa</h3><p><?= count($students) ?> siswa terdaftar</p></div></div>
        <div class="table-wrap"><table><thead><tr><th>NIS</th><th>NAMA</th><th>AKUN</th><th>KELAS</th><th>AKSI</th></tr></thead><tbody>
        <?php foreach ($students as $student): ?><tr>
            <td><?= e($student['nis']) ?></td>
            <td><form id="update-student-<?= (int) $student['id'] ?>" method="post" class="inline-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="update_student"><input type="hidden" name="return_tab" value="students"><input type="hidden" name="student_id" value="<?= (int) $student['id'] ?>"><input aria-label="Nama siswa" name="full_name" value="<?= e($student['full_name']) ?>" required style="width:185px"></form></td>
            <td><?= e($student['username'] ?? '-') ?></td>
            <td><select form="update-student-<?= (int) $student['id'] ?>" name="class_id" aria-label="Kelas siswa"><?php foreach ($classes as $class): ?><option value="<?= (int) $class['id'] ?>" <?= (int) $class['id'] === (int) $student['class_id'] ? 'selected' : '' ?>><?= e($class['class_name']) ?></option><?php endforeach; ?></select></td>
            <td><button class="button secondary" form="update-student-<?= (int) $student['id'] ?>">Simpan</button>
                <form method="post" class="inline-form" onsubmit="return confirm('Hapus data siswa ini?')"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete_student"><input type="hidden" name="return_tab" value="students"><input type="hidden" name="student_id" value="<?= (int) $student['id'] ?>"><button class="button danger">Hapus</button></form></td>
        </tr><?php endforeach; ?>
        </tbody></table></div>
    </section>
<?php elseif ($tab === 'staff'): ?>
    <div class="page-heading"><div><h2>Guru &amp; mata pelajaran</h2><p>Wali kelas tetap memiliki akun dan akses melalui menu Guru.</p></div></div>
    <div class="grid-2">
        <section class="panel"><div class="panel-head"><div><h3>Tambah guru</h3><p>Akun baru mendapatkan peran guru.</p></div></div>
            <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="create_teacher"><input type="hidden" name="return_tab" value="staff">
                <div class="form-grid"><label>Nama lengkap<input name="full_name" required></label><label>NIP / nomor GTK<input name="employee_number"></label><label>Nama pengguna<input name="username" required></label><label>Kata sandi awal<input type="password" name="password" minlength="8" required></label></div><div class="form-actions"><button class="button primary">Buat akun</button></div>
            </form>
        </section>
        <section class="panel"><div class="panel-head"><div><h3>Tambah mata pelajaran</h3><p>Kelompokkan mapel sesuai struktur Kurikulum Merdeka.</p></div></div>
            <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="create_subject"><input type="hidden" name="return_tab" value="staff">
                <div class="form-grid"><label>Kode<input name="subject_code" required></label><label>Kelompok<select name="curriculum_group"><option>Intrakurikuler</option><option>Madrasah</option><option>Muatan Lokal</option></select></label><label class="span-2">Nama mata pelajaran<input name="subject_name" required></label></div><div class="form-actions"><button class="button primary">Tambah mapel</button></div>
            </form>
        </section>
    </div>
    <section class="panel"><div class="panel-head"><div><h3>Penugasan mengajar</h3><p>Hubungkan guru mapel, mata pelajaran, dan rombongan belajar.</p></div></div>
        <form method="post" class="toolbar"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="create_assignment"><input type="hidden" name="return_tab" value="staff">
            <label>Guru<select name="teacher_id" required><option value="">Pilih guru</option><?php foreach ($teachers as $teacher): ?><option value="<?= (int) $teacher['id'] ?>"><?= e($teacher['full_name']) ?></option><?php endforeach; ?></select></label>
            <label>Mata pelajaran<select name="subject_id" required><option value="">Pilih mapel</option><?php foreach ($subjects as $subject): ?><option value="<?= (int) $subject['id'] ?>"><?= e($subject['subject_name']) ?></option><?php endforeach; ?></select></label>
            <label>Kelas<select name="class_id" required><option value="">Pilih kelas</option><?php foreach ($classes as $class): ?><option value="<?= (int) $class['id'] ?>"><?= e($class['class_name']) ?></option><?php endforeach; ?></select></label><button class="button primary">Tambah penugasan</button>
        </form>
        <?php $assignments = $pdo->query('SELECT t.full_name, s.subject_name, c.class_name FROM teaching_assignments a JOIN users t ON t.id=a.teacher_id JOIN subjects s ON s.id=a.subject_id JOIN classes c ON c.id=a.class_id ORDER BY c.class_name,s.subject_name')->fetchAll(); ?>
        <div class="table-wrap"><table><thead><tr><th>GURU</th><th>MATA PELAJARAN</th><th>KELAS</th></tr></thead><tbody><?php foreach ($assignments as $assignment): ?><tr><td><?= e($assignment['full_name']) ?></td><td><?= e($assignment['subject_name']) ?></td><td><?= e($assignment['class_name']) ?></td></tr><?php endforeach; ?></tbody></table></div>
    </section>
    <section class="panel"><div class="panel-head"><div><h3>Daftar guru</h3><p><?= count($teachers) ?> guru aktif · guru wali kelas terintegrasi pada menu Guru</p></div></div><div class="table-wrap"><table><thead><tr><th>NAMA</th><th>NOMOR GTK</th><th>WALI KELAS</th></tr></thead><tbody>
        <?php $teacherRows = $pdo->query('SELECT u.id,u.full_name,u.employee_number,GROUP_CONCAT(c.class_name ORDER BY c.class_name SEPARATOR \', \') AS homeroom_classes FROM users u LEFT JOIN classes c ON c.homeroom_id=u.id WHERE u.role IN (\'guru\',\'wali\') GROUP BY u.id ORDER BY u.full_name')->fetchAll(); foreach ($teacherRows as $teacher): ?><tr><td class="name-cell"><?= e($teacher['full_name']) ?></td><td><?= e($teacher['employee_number'] ?? '-') ?></td><td><?= e($teacher['homeroom_classes'] ?? 'Guru mapel') ?></td></tr><?php endforeach; ?>
    </tbody></table></div></section>
<?php elseif ($tab === 'classes'): ?>
    <div class="page-heading"><div><h2>Rombongan belajar</h2><p>Pengelompokan kelas MTs kelas VII, VIII, dan IX.</p></div></div>
    <section class="panel"><div class="panel-head"><div><h3>Tambah kelas</h3><p>Gunakan kode seperti VII-D atau IX-A.</p></div></div>
        <form method="post" class="toolbar"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="create_class"><input type="hidden" name="return_tab" value="classes"><label>Nama kelas<input name="class_name" placeholder="VII-D" required></label><label>Jenjang<select name="grade_level"><option value="7">Kelas VII</option><option value="8">Kelas VIII</option><option value="9">Kelas IX</option></select></label><button class="button primary">Tambah kelas</button></form>
        <div class="table-wrap"><table><thead><tr><th>KELAS</th><th>JENJANG</th><th>JUMLAH SISWA</th><th>WALI KELAS</th><th>AKSI</th></tr></thead><tbody>
        <?php $classRows = $pdo->query('SELECT c.id,c.class_name,c.grade_level,c.homeroom_id,u.full_name,COUNT(s.id) AS students FROM classes c LEFT JOIN users u ON u.id=c.homeroom_id LEFT JOIN students s ON s.class_id=c.id GROUP BY c.id ORDER BY c.grade_level,c.class_name')->fetchAll(); foreach ($classRows as $class): ?><tr><td class="name-cell"><?= e($class['class_name']) ?></td><td>Kelas <?= (int) $class['grade_level'] ?></td><td><?= (int) $class['students'] ?></td><td><?= e($class['full_name'] ?? 'Belum ditentukan') ?></td><td><form method="post" class="inline-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="set_homeroom"><input type="hidden" name="return_tab" value="classes"><input type="hidden" name="class_id" value="<?= (int) $class['id'] ?>"><select name="teacher_id" aria-label="Wali kelas"><option value="0">Belum ditentukan</option><?php foreach ($teachers as $teacher): ?><option value="<?= (int) $teacher['id'] ?>" <?= (int) $teacher['id'] === (int) $class['homeroom_id'] ? 'selected' : '' ?>><?= e($teacher['full_name']) ?></option><?php endforeach; ?></select><button class="button secondary">Simpan</button></form></td></tr><?php endforeach; ?>
        </tbody></table></div>
    </section>
<?php elseif ($tab === 'activities'): ?>
    <div class="page-heading"><div><h2>Ekstrakurikuler</h2><p>Kelola pilihan kegiatan yang dicatat pada rapor peserta didik.</p></div></div>
    <section class="panel"><div class="panel-head"><div><h3>Tambah kegiatan</h3><p>Kegiatan ekstrakurikuler pendukung Profil Pelajar Pancasila.</p></div></div>
        <form method="post" class="toolbar"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="create_activity"><input type="hidden" name="return_tab" value="activities"><label>Kode kegiatan<input name="activity_code" required></label><label>Nama kegiatan<input name="activity_name" required></label><button class="button primary">Tambah kegiatan</button></form>
        <div class="table-wrap"><table><thead><tr><th>KODE</th><th>NAMA KEGIATAN</th><th>AKSI</th></tr></thead><tbody><?php foreach ($activities as $activity): ?><tr><td><?= e($activity['activity_code']) ?></td><td class="name-cell"><?= e($activity['activity_name']) ?></td><td><form method="post" onsubmit="return confirm('Hapus kegiatan ini?')"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete_activity"><input type="hidden" name="return_tab" value="activities"><input type="hidden" name="activity_id" value="<?= (int) $activity['id'] ?>"><button class="button danger">Hapus</button></form></td></tr><?php endforeach; ?></tbody></table></div>
    </section>
<?php elseif ($tab === 'reports'): ?>
    <?php
    $classId = (int) ($_GET['class_id'] ?? ($classes[0]['id'] ?? 0));
    $period = (string) ($_GET['period'] ?? $activePeriod);
    $reportList = [];
    if ($classId > 0 && $period !== '') {
        $statement = $pdo->prepare(
            'SELECT s.id,s.nis,s.full_name,c.class_name,
                    COUNT(DISTINCT a.id) AS expected,
                    COUNT(DISTINCT CASE WHEN g.status = \'validated\' AND g.academic_period = :period
                        AND g.task_score IS NOT NULL AND g.midterm_score IS NOT NULL
                        AND g.final_exam_score IS NOT NULL AND TRIM(g.achievement_note) <> \'\'
                        THEN g.id END) AS completed,
                    MAX(CASE WHEN d.is_validated = 1 AND TRIM(d.character_note) <> \'\'
                        AND TRIM(d.homeroom_note) <> \'\' THEN 1 ELSE 0 END) AS details_validated,
                    MAX(r.id) AS report_id
             FROM students s JOIN classes c ON c.id=s.class_id
             LEFT JOIN teaching_assignments a ON a.class_id=c.id
             LEFT JOIN grades g ON g.assignment_id=a.id AND g.student_id=s.id AND g.academic_period=:grade_period
             LEFT JOIN report_details d ON d.student_id=s.id AND d.academic_period=:detail_period
             LEFT JOIN report_cards r ON r.student_id=s.id AND r.academic_period=:report_period
             WHERE c.id=:class_id GROUP BY s.id ORDER BY s.full_name'
        );
        $statement->execute([
            'period' => $period, 'grade_period' => $period, 'detail_period' => $period,
            'report_period' => $period, 'class_id' => $classId,
        ]);
        $reportList = $statement->fetchAll();
    }
    ?>
    <div class="page-heading"><div><h2>Penerbitan rapor</h2><p>Hanya data lengkap yang sudah divalidasi wali kelas dapat diterbitkan.</p></div></div>
    <section class="panel"><div class="panel-head"><div><h3>Periode akademik</h3><p>Tambahkan semester berikutnya untuk memulai input nilai baru.</p></div></div>
        <form method="post" class="toolbar"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="create_period"><input type="hidden" name="return_tab" value="reports"><label>Tahun pelajaran<input name="school_year" placeholder="2027/2028" pattern="\d{4}/\d{4}" required></label><label>Semester<select name="semester"><option>Ganjil</option><option>Genap</option></select></label><button class="button secondary">Buat periode aktif</button></form>
    </section>
    <section class="panel">
        <form method="get" class="toolbar"><input type="hidden" name="tab" value="reports"><label>Rombongan belajar<select name="class_id"><?php foreach ($classes as $class): ?><option value="<?= (int) $class['id'] ?>" <?= (int) $class['id'] === $classId ? 'selected' : '' ?>><?= e($class['class_name']) ?></option><?php endforeach; ?></select></label><label>Periode<select name="period"><?php foreach ($periods as $periodOption): ?><option <?= $periodOption === $period ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endforeach; ?></select></label><button class="button outline">Tampilkan</button></form>
        <div class="table-wrap"><table><thead><tr><th>NIS</th><th>NAMA SISWA</th><th>PROGRES NILAI</th><th>VALIDASI WALI</th><th>STATUS RAPOR</th></tr></thead><tbody>
        <?php foreach ($reportList as $row): ?><tr><td><?= e($row['nis']) ?></td><td class="name-cell"><?= e($row['full_name']) ?></td><td><?= (int) $row['completed'] ?> / <?= (int) $row['expected'] ?> mapel</td><td><span class="badge <?= (int) $row['details_validated'] === 1 && (int) $row['completed'] === (int) $row['expected'] ? 'green' : 'amber' ?>"><?= (int) $row['details_validated'] === 1 && (int) $row['completed'] === (int) $row['expected'] ? 'Lengkap' : 'Menunggu' ?></span></td><td><?= $row['report_id'] ? '<span class="badge green">Terbit</span>' : '<span class="badge gray">Belum terbit</span>' ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
        <form method="post" class="form-actions"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="issue_reports"><input type="hidden" name="return_tab" value="reports"><input type="hidden" name="class_id" value="<?= $classId ?>"><input type="hidden" name="academic_period" value="<?= e($period) ?>"><button class="button primary">Terbitkan &amp; kunci rapor kelas</button></form>
    </section>
<?php endif; ?>
<?php render_footer(); ?>
