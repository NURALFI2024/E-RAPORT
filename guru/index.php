<?php
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/layout.php';
$user = require_role('guru', 'wali');
$pdo = db();
$assessmentSystem = app_setting('assessment_system', 'Kurikulum Merdeka');
$tab = (string) ($_GET['tab'] ?? 'dashboard');
if (!in_array($tab, ['dashboard', 'grades', 'homeroom', 'extracurricular'], true)) {
    $tab = 'dashboard';
}
$periods = academic_periods();
$activePeriod = $periods[0] ?? '';
$homeroomsStatement = $pdo->prepare(
    'SELECT id, class_name, grade_level FROM classes WHERE homeroom_id = :teacher ORDER BY grade_level, class_name'
);
$homeroomsStatement->execute(['teacher' => $user['id']]);
$homerooms = $homeroomsStatement->fetchAll();
$assignmentStatement = $pdo->prepare(
    'SELECT a.id, s.subject_name, s.curriculum_group, c.id AS class_id, c.class_name
     FROM teaching_assignments a
     JOIN subjects s ON s.id = a.subject_id
     JOIN classes c ON c.id = a.class_id
     WHERE a.teacher_id = :teacher ORDER BY c.grade_level, c.class_name, s.subject_name'
);
$assignmentStatement->execute(['teacher' => $user['id']]);
$assignments = $assignmentStatement->fetchAll();
$teacherStatement = $pdo->prepare('SELECT employee_number FROM users WHERE id = :teacher');
$teacherStatement->execute(['teacher' => $user['id']]);
$employeeNumber = $teacherStatement->fetchColumn();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $returnTab = (string) ($_POST['return_tab'] ?? $tab);
    if (!in_array($returnTab, ['dashboard', 'grades', 'homeroom', 'extracurricular'], true)) {
        $returnTab = 'dashboard';
    }

    if ($action === 'save_grades') {
        $assignmentId = (int) ($_POST['assignment_id'] ?? 0);
        $period = trim((string) ($_POST['academic_period'] ?? ''));
        if (!in_array($period, $periods, true)) {
            flash('Periode akademik tidak valid.', 'error');
            redirect('index.php?tab=grades');
        }
        $statement = $pdo->prepare(
            'SELECT a.id FROM teaching_assignments a
             WHERE a.id = :assignment AND a.teacher_id = :teacher'
        );
        $statement->execute(['assignment' => $assignmentId, 'teacher' => $user['id']]);
        if (!$statement->fetchColumn()) {
            http_response_code(403);
            exit('Penugasan ini bukan milik akun Anda.');
        }
        $statement = $pdo->prepare(
            'SELECT COUNT(*) FROM report_cards r
             JOIN students s ON s.id = r.student_id
             JOIN teaching_assignments a ON a.class_id = s.class_id
             WHERE a.id = :assignment AND r.academic_period = :period'
        );
        $statement->execute(['assignment' => $assignmentId, 'period' => $period]);
        if ((int) $statement->fetchColumn() > 0) {
            flash('Rapor periode ini sudah diterbitkan dan dikunci operator.', 'error');
            redirect('index.php?tab=grades&assignment_id=' . $assignmentId . '&period=' . rawurlencode($period));
        }

        $students = $_POST['students'] ?? [];
        if (!is_array($students) || $students === []) {
            flash('Format data nilai tidak valid.', 'error');
            redirect('index.php?tab=grades');
        }
        $studentStatement = $pdo->prepare(
            'SELECT s.id FROM students s JOIN teaching_assignments a ON a.class_id = s.class_id
             WHERE s.id = :student AND a.id = :assignment AND a.teacher_id = :teacher'
        );
        $saveStatement = $pdo->prepare(
            'INSERT INTO grades
                (student_id, assignment_id, academic_period, task_score, midterm_score, final_exam_score, achievement_note, status)
             VALUES
                (:student, :assignment, :period, :task, :midterm, :final, :note, \'submitted\')
             ON DUPLICATE KEY UPDATE task_score=VALUES(task_score), midterm_score=VALUES(midterm_score),
                final_exam_score=VALUES(final_exam_score), achievement_note=VALUES(achievement_note),
                status=IF(status=\'locked\', status, \'submitted\')'
        );
        $pdo->beginTransaction();
        $savedCount = 0;
        foreach ($students as $studentId => $scores) {
            if (!is_array($scores)) {
                continue;
            }
            $studentStatement->execute([
                'student' => (int) $studentId,
                'assignment' => $assignmentId,
                'teacher' => $user['id'],
            ]);
            if (!$studentStatement->fetchColumn()) {
                continue;
            }
            $values = [];
            foreach (['task', 'midterm', 'final'] as $field) {
                $raw = trim((string) ($scores[$field] ?? ''));
                if ($raw === '') {
                    $pdo->rollBack();
                    flash('Lengkapi semua nilai asesmen sebelum mengirim ke wali kelas.', 'error');
                    redirect('index.php?tab=grades&assignment_id=' . $assignmentId . '&period=' . rawurlencode($period));
                } elseif (!is_numeric($raw) || (float) $raw < 0 || (float) $raw > 100) {
                    $pdo->rollBack();
                    flash('Nilai harus berupa angka antara 0 sampai 100.', 'error');
                    redirect('index.php?tab=grades&assignment_id=' . $assignmentId . '&period=' . rawurlencode($period));
                } else {
                    $values[$field] = (float) $raw;
                }
            }
            $achievementNote = trim((string) ($scores['note'] ?? ''));
            if ($achievementNote === '' || mb_strlen($achievementNote) > 255) {
                $pdo->rollBack();
                flash('Deskripsi capaian pembelajaran wajib diisi dan maksimal 255 karakter.', 'error');
                redirect('index.php?tab=grades&assignment_id=' . $assignmentId . '&period=' . rawurlencode($period));
            }
            $saveStatement->execute([
                'student' => (int) $studentId,
                'assignment' => $assignmentId,
                'period' => $period,
                'task' => $values['task'],
                'midterm' => $values['midterm'],
                'final' => $values['final'],
                'note' => $achievementNote,
            ]);
            $savedCount++;
        }
        if ($savedCount === 0) {
            $pdo->rollBack();
            flash('Tidak ada siswa yang cocok dengan penugasan ini.', 'error');
            redirect('index.php?tab=grades&assignment_id=' . $assignmentId . '&period=' . rawurlencode($period));
        }
        $pdo->commit();
        flash('Nilai tersimpan dan dikirim untuk diperiksa wali kelas.');
        redirect('index.php?tab=grades&assignment_id=' . $assignmentId . '&period=' . rawurlencode($period));
    }

    if ($action === 'save_detail') {
        $classId = (int) ($_POST['class_id'] ?? 0);
        $studentId = (int) ($_POST['student_id'] ?? 0);
        $period = trim((string) ($_POST['academic_period'] ?? ''));
        if (!in_array($period, $periods, true)
            || !in_array($classId, array_map(static fn(array $class): int => (int) $class['id'], $homerooms), true)) {
            http_response_code(403);
            exit('Anda bukan wali kelas untuk rombongan belajar ini.');
        }
        $statement = $pdo->prepare(
            'SELECT s.id FROM students s JOIN classes c ON c.id=s.class_id
             WHERE s.id=:student AND c.id=:class_id AND c.homeroom_id=:teacher'
        );
        $statement->execute(['student' => $studentId, 'class_id' => $classId, 'teacher' => $user['id']]);
        if (!$statement->fetchColumn()) {
            http_response_code(403);
            exit('Siswa tidak berada di rombongan belajar Anda.');
        }
        $characterNote = trim((string) ($_POST['character_note'] ?? ''));
        $homeroomNote = trim((string) ($_POST['homeroom_note'] ?? ''));
        if ($characterNote === '' || mb_strlen($characterNote) > 65535
            || $homeroomNote === '' || mb_strlen($homeroomNote) > 65535) {
            flash('Catatan perkembangan karakter dan catatan wali kelas wajib diisi.', 'error');
            redirect('index.php?tab=homeroom&period=' . rawurlencode($period) . '&class_id=' . $classId);
        }
        $statement = $pdo->prepare(
            'SELECT id FROM report_cards WHERE student_id=:student AND academic_period=:period'
        );
        $statement->execute(['student' => $studentId, 'period' => $period]);
        if ($statement->fetchColumn()) {
            flash('Rapor sudah dikunci operator dan tidak dapat diubah.', 'error');
            redirect('index.php?tab=homeroom&period=' . rawurlencode($period) . '&class_id=' . $classId);
        }
        $statement = $pdo->prepare(
            'INSERT INTO report_details
                (student_id, academic_period, attendance_sick, attendance_permit, attendance_absent,
                 extracurricular, character_note, homeroom_note, is_validated, validated_by)
             VALUES (:student, :period, :sick, :permit, :absent, :extra, :character, :note, 0, NULL)
             ON DUPLICATE KEY UPDATE attendance_sick=VALUES(attendance_sick),
                 attendance_permit=VALUES(attendance_permit), attendance_absent=VALUES(attendance_absent),
                 extracurricular=VALUES(extracurricular), character_note=VALUES(character_note),
                 homeroom_note=VALUES(homeroom_note), is_validated=0, validated_by=NULL'
        );
        $statement->execute([
            'student' => $studentId,
            'period' => $period,
            'sick' => max(0, min(255, (int) ($_POST['attendance_sick'] ?? 0))),
            'permit' => max(0, min(255, (int) ($_POST['attendance_permit'] ?? 0))),
            'absent' => max(0, min(255, (int) ($_POST['attendance_absent'] ?? 0))),
            'extra' => trim((string) ($_POST['extracurricular'] ?? '')),
            'character' => $characterNote,
            'note' => $homeroomNote,
        ]);
        flash('Catatan rapor siswa berhasil disimpan.');
        redirect('index.php?tab=homeroom&period=' . rawurlencode($period) . '&class_id=' . $classId);
    }

    if ($action === 'validate_class') {
        $classId = (int) ($_POST['class_id'] ?? 0);
        $period = trim((string) ($_POST['academic_period'] ?? ''));
        if (!in_array($period, $periods, true)
            || !in_array($classId, array_map(static fn(array $class): int => (int) $class['id'], $homerooms), true)) {
            http_response_code(403);
            exit('Anda bukan wali kelas untuk rombongan belajar ini.');
        }
        $statement = $pdo->prepare(
            'SELECT COUNT(*) FROM report_cards r JOIN students s ON s.id=r.student_id
             WHERE s.class_id=:class_id AND r.academic_period=:period'
        );
        $statement->execute(['class_id' => $classId, 'period' => $period]);
        if ((int) $statement->fetchColumn() > 0) {
            flash('Rapor periode ini sudah diterbitkan dan dikunci operator.', 'error');
            redirect('index.php?tab=homeroom&period=' . rawurlencode($period) . '&class_id=' . $classId);
        }
        $statement = $pdo->prepare(
            'SELECT s.id,
                (SELECT COUNT(*) FROM class_subjects cs WHERE cs.class_id = s.class_id) AS expected,
                (SELECT COUNT(*) FROM teaching_assignments a
                 JOIN class_subjects cs ON cs.class_id = a.class_id AND cs.subject_id = a.subject_id
                 JOIN grades g ON g.assignment_id=a.id AND g.student_id=s.id
                 WHERE a.class_id=s.class_id AND g.academic_period=:period AND g.status IN (\'submitted\', \'validated\')
                   AND g.task_score IS NOT NULL AND g.midterm_score IS NOT NULL
                   AND g.final_exam_score IS NOT NULL AND TRIM(g.achievement_note) <> \'\') AS completed,
                (SELECT is_validated FROM report_details d
                 WHERE d.student_id=s.id AND d.academic_period=:detail_period
                   AND TRIM(d.character_note) <> \'\' AND TRIM(d.homeroom_note) <> \'\') AS details_validated
             FROM students s WHERE s.class_id=:class_id
               AND (s.status=\'active\' OR s.graduation_year=:school_year)'
        );
        $statement->execute(['period' => $period, 'detail_period' => $period, 'class_id' => $classId, 'school_year' => substr($period, 0, 9)]);
        $rows = $statement->fetchAll();
        $incomplete = count($rows) === 0;
        foreach ($rows as $row) {
            if ((int) $row['expected'] === 0
                || (int) $row['expected'] !== (int) $row['completed']
                || $row['details_validated'] === null) {
                $incomplete = true;
                break;
            }
        }
        if ($incomplete) {
            flash('Belum dapat divalidasi. Pastikan seluruh mapel sudah mengirim nilai dan catatan rapor setiap siswa sudah disimpan.', 'error');
            redirect('index.php?tab=homeroom&period=' . rawurlencode($period) . '&class_id=' . $classId);
        }
        $pdo->beginTransaction();
        $statement = $pdo->prepare(
            'UPDATE grades g JOIN teaching_assignments a ON a.id=g.assignment_id
             SET g.status=\'validated\' WHERE a.class_id=:class_id
             AND g.academic_period=:period AND g.status=\'submitted\''
        );
        $statement->execute(['class_id' => $classId, 'period' => $period]);
        $statement = $pdo->prepare(
            'UPDATE report_details d JOIN students s ON s.id=d.student_id
             SET d.is_validated=1, d.validated_by=:teacher
             WHERE s.class_id=:class_id AND d.academic_period=:period'
        );
        $statement->execute(['teacher' => $user['id'], 'class_id' => $classId, 'period' => $period]);
        $pdo->commit();
        flash('Nilai dan kelengkapan rapor kelas berhasil divalidasi. Operator dapat menerbitkan rapor.');
        redirect('index.php?tab=homeroom&period=' . rawurlencode($period) . '&class_id=' . $classId);
    }

    if ($action === 'cancel_class_validation') {
        $classId = (int) ($_POST['class_id'] ?? 0);
        $period = trim((string) ($_POST['academic_period'] ?? ''));
        if (!in_array($period, $periods, true)
            || !in_array($classId, array_map(static fn(array $class): int => (int) $class['id'], $homerooms), true)) {
            http_response_code(403);
            exit('Anda bukan wali kelas untuk rombongan belajar ini.');
        }
        $statement = $pdo->prepare(
            'SELECT COUNT(*) FROM report_cards r JOIN students s ON s.id=r.student_id
             WHERE s.class_id=:class_id AND r.academic_period=:period'
        );
        $statement->execute(['class_id' => $classId, 'period' => $period]);
        if ((int) $statement->fetchColumn() > 0) {
            flash('Penerbitan rapor harus dibatalkan operator sebelum validasi dapat dibatalkan.', 'error');
            redirect('index.php?tab=homeroom&period=' . rawurlencode($period) . '&class_id=' . $classId);
        }
        $pdo->beginTransaction();
        $statement = $pdo->prepare(
            'UPDATE grades g JOIN teaching_assignments a ON a.id=g.assignment_id
             SET g.status=\'submitted\'
             WHERE a.class_id=:class_id AND g.academic_period=:period AND g.status=\'validated\''
        );
        $statement->execute(['class_id' => $classId, 'period' => $period]);
        $changedGrades = $statement->rowCount();
        $statement = $pdo->prepare(
            'UPDATE report_details d JOIN students s ON s.id=d.student_id
             SET d.is_validated=0, d.validated_by=NULL
             WHERE s.class_id=:class_id AND d.academic_period=:period AND d.is_validated=1'
        );
        $statement->execute(['class_id' => $classId, 'period' => $period]);
        $changedDetails = $statement->rowCount();
        $pdo->commit();
        if ($changedGrades + $changedDetails === 0) {
            flash('Belum ada validasi wali kelas yang dapat dibatalkan.', 'error');
        } else {
            flash('Validasi kelas dibatalkan. Nilai dan catatan kembali ke status menunggu validasi.');
        }
        redirect('index.php?tab=homeroom&period=' . rawurlencode($period) . '&class_id=' . $classId);
    }

    if ($action === 'save_extracurricular_grades') {
        $activityId = (int) ($_POST['activity_id'] ?? 0);
        $classId = (int) ($_POST['class_id'] ?? 0);
        $period = trim((string) ($_POST['academic_period'] ?? ''));
        $returnUrl = 'index.php?tab=extracurricular&period=' . rawurlencode($period)
            . '&class_id=' . $classId . '&activity_id=' . $activityId;
        if (!in_array($period, $periods, true) || $activityId < 1 || $classId < 1) {
            flash('Kegiatan, kelas, atau periode akademik tidak valid.', 'error');
            redirect('index.php?tab=extracurricular');
        }

        $statement = $pdo->prepare(
            'SELECT e.activity_name FROM extracurricular_coordinators ec
             JOIN extracurriculars e ON e.id=ec.activity_id
             WHERE ec.activity_id=:activity_id AND ec.teacher_id=:teacher_id
               AND ec.academic_period=:period'
        );
        $statement->execute([
            'activity_id' => $activityId,
            'teacher_id' => $user['id'],
            'period' => $period,
        ]);
        $activityName = $statement->fetchColumn();
        if (!is_string($activityName)) {
            http_response_code(403);
            exit('Anda bukan pembina untuk kegiatan ekstrakurikuler ini.');
        }

        $statement = $pdo->prepare('SELECT id FROM classes WHERE id=:class_id');
        $statement->execute(['class_id' => $classId]);
        if (!$statement->fetchColumn()) {
            flash('Kelas yang dipilih tidak ditemukan.', 'error');
            redirect($returnUrl);
        }
        $statement = $pdo->prepare(
            'SELECT COUNT(*) FROM report_cards r JOIN students s ON s.id=r.student_id
             WHERE s.class_id=:class_id AND r.academic_period=:period'
        );
        $statement->execute(['class_id' => $classId, 'period' => $period]);
        if ((int) $statement->fetchColumn() > 0) {
            flash('Rapor kelas ini sudah diterbitkan dan dikunci operator.', 'error');
            redirect($returnUrl);
        }

        $gradeInputs = $_POST['students'] ?? null;
        if (!is_array($gradeInputs)) {
            flash('Daftar nilai ekstrakurikuler tidak valid.', 'error');
            redirect($returnUrl);
        }
        $studentStatement = $pdo->prepare(
            'SELECT id FROM students WHERE class_id=:class_id AND status=\'active\' ORDER BY full_name'
        );
        $studentStatement->execute(['class_id' => $classId]);
        $studentIds = array_map('intval', $studentStatement->fetchAll(PDO::FETCH_COLUMN));
        if ($studentIds === [] || count($gradeInputs) !== count($studentIds)) {
            flash('Daftar siswa berubah atau tidak lengkap. Muat ulang halaman lalu coba kembali.', 'error');
            redirect($returnUrl);
        }
        $validatedGrades = [];
        foreach ($studentIds as $studentId) {
            if (!array_key_exists((string) $studentId, $gradeInputs)
                && !array_key_exists($studentId, $gradeInputs)) {
                flash('Daftar siswa tidak sesuai dengan kelas yang dipilih. Muat ulang halaman.', 'error');
                redirect($returnUrl);
            }
            $grade = $gradeInputs[$studentId] ?? $gradeInputs[(string) $studentId] ?? '';
            if (!is_string($grade) || !in_array($grade, ['', 'Sangat Baik', 'Baik', 'Cukup', 'Kurang'], true)) {
                flash('Pilih nilai ekstrakurikuler yang tersedia.', 'error');
                redirect($returnUrl);
            }
            $validatedGrades[$studentId] = $grade;
        }

        $detailStatement = $pdo->prepare(
            'SELECT extracurricular FROM report_details
             WHERE student_id=:student_id AND academic_period=:period FOR UPDATE'
        );
        $saveStatement = $pdo->prepare(
            'INSERT INTO report_details
                (student_id, academic_period, extracurricular, character_note, homeroom_note)
             VALUES (:student_id, :period, :extracurricular, \'\', \'\')
             ON DUPLICATE KEY UPDATE extracurricular=VALUES(extracurricular),
                 is_validated=0, validated_by=NULL'
        );
        $activityPattern = '/^' . preg_quote($activityName, '/') . '\s*[:=(]\s*(?:Sangat Baik|Baik|Cukup|Kurang)\s*\)?$/iu';
        $pdo->beginTransaction();
        try {
            foreach ($studentIds as $studentId) {
                $grade = $validatedGrades[$studentId];
                $detailStatement->execute(['student_id' => $studentId, 'period' => $period]);
                $currentValue = $detailStatement->fetchColumn();
                $items = is_string($currentValue) && $currentValue !== ''
                    ? preg_split('/[;,\r\n]+/', $currentValue)
                    : [];
                if (!is_array($items)) {
                    $items = [];
                }
                $activityNameKey = mb_strtolower(trim($activityName));
                $items = array_values(array_filter(array_map('trim', $items), static function (string $item) use ($activityPattern, $activityNameKey): bool {
                    return $item !== ''
                        && preg_match($activityPattern, $item) !== 1
                        && mb_strtolower($item) !== $activityNameKey;
                }));
                if ($grade !== '') {
                    $items[] = $activityName . ':' . $grade;
                }
                $extracurricular = implode(', ', $items);
                if (mb_strlen($extracurricular) > 180) {
                    $pdo->rollBack();
                    flash('Gabungan nilai ekstrakurikuler melebihi batas 180 karakter pada salah satu siswa.', 'error');
                    redirect($returnUrl);
                }
                $saveStatement->execute([
                    'student_id' => $studentId,
                    'period' => $period,
                    'extracurricular' => $extracurricular,
                ]);
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        flash('Nilai ekstrakurikuler tersimpan dan diteruskan ke wali kelas untuk divalidasi.');
        redirect($returnUrl);
    }
}

$teacherMenus = [
    ['dashboard', 'Ringkasan', 'index.php'],
];
if ($homerooms !== []) {
    $teacherMenus[] = ['homeroom', 'Wali kelas', 'index.php?tab=homeroom'];
}
$teacherMenus[] = ['extracurricular', 'Nilai Ekstrakurikuler', 'index.php?tab=extracurricular'];
foreach ($assignments as $assignment) {
    $teacherMenus[] = [
        'assignment_' . $assignment['id'],
        $assignment['subject_name'] . ' · ' . $assignment['class_name'],
        'index.php?tab=grades&assignment_id=' . (int) $assignment['id'],
    ];
}
$activeMenu = $tab;
if ($tab === 'grades') {
    $selectedAssignmentId = (int) ($_GET['assignment_id'] ?? ($assignments[0]['id'] ?? 0));
    foreach ($assignments as $assignment) {
        if ((int) $assignment['id'] === $selectedAssignmentId) {
            $activeMenu = 'assignment_' . $assignment['id'];
            break;
        }
    }
}
$titleMap = [
    'dashboard' => 'Dashboard',
    'grades' => 'Input nilai',
    'homeroom' => 'Wali kelas',
    'extracurricular' => 'Nilai Ekstrakurikuler',
];
render_header($titleMap[$tab], $activeMenu, $user, $teacherMenus, $activePeriod);
?>
<?php if ($tab === 'dashboard'): ?>
    <?php
    $gradeStatusStatement = $pdo->prepare(
        'SELECT a.id AS assignment_id,
                COUNT(DISTINCT s.id) AS student_count,
                COUNT(DISTINCT CASE
                    WHEN g.task_score IS NOT NULL AND g.midterm_score IS NOT NULL
                     AND g.final_exam_score IS NOT NULL AND TRIM(g.achievement_note) <> \'\'
                    THEN s.id END) AS completed_count,
                COUNT(DISTINCT CASE WHEN g.status IN (\'submitted\', \'validated\', \'locked\') THEN s.id END) AS submitted_count,
                COUNT(DISTINCT r.id) AS report_count
         FROM teaching_assignments a
         LEFT JOIN students s ON s.class_id = a.class_id
         LEFT JOIN grades g ON g.student_id = s.id AND g.assignment_id = a.id AND g.academic_period = :grade_period
         LEFT JOIN report_cards r ON r.student_id = s.id AND r.academic_period = :report_period
         WHERE a.teacher_id = :teacher
         GROUP BY a.id'
    );
    $gradeStatusStatement->execute([
        'grade_period' => $activePeriod,
        'report_period' => $activePeriod,
        'teacher' => $user['id'],
    ]);
    $assignmentStatuses = [];
    foreach ($gradeStatusStatement->fetchAll() as $statusRow) {
        $assignmentStatuses[(int) $statusRow['assignment_id']] = $statusRow;
    }
    ?>
    <div class="page-heading"><div><h2>Dashboard Guru</h2><p>Profil guru dan ringkasan penugasan · <?= e($activePeriod ?: 'Periode belum diatur') ?></p></div></div>
    <div class="teacher-profile-grid">
        <section class="teacher-profile-card">
            <span class="teacher-avatar"><?= e(mb_strtoupper(mb_substr($user['full_name'], 0, 1))) ?></span>
            <h2><?= e($user['full_name']) ?></h2>
            <p><?= $user['role'] === 'wali' ? 'Guru · Wali kelas' : 'Guru' ?></p>
        </section>
        <section class="teacher-details">
            <div class="teacher-detail"><span>Nama lengkap</span><strong><?= e($user['full_name']) ?></strong></div>
            <div class="teacher-detail"><span>NIP / ID Guru</span><strong><?= e($employeeNumber ?: 'Belum diisi') ?></strong></div>
            <div class="teacher-detail"><span>Peran</span><strong><?= $user['role'] === 'wali' ? 'Guru dan wali kelas' : 'Guru mata pelajaran' ?></strong></div>
            <div class="teacher-detail"><span>Jumlah penugasan</span><strong><?= count($assignments) ?> kelas / mata pelajaran</strong></div>
            <?php if ($homerooms !== []): ?><div class="teacher-detail"><span>Wali kelas</span><strong><?= e(implode(', ', array_column($homerooms, 'class_name'))) ?></strong></div><?php endif; ?>
        </section>
    </div>
    <div class="notice curriculum-notice"><b>Sistem penilaian: <?= e($assessmentSystem) ?></b> · Nilai dan deskripsi capaian tersimpan sesuai periode akademik aktif.</div>
    <section class="panel"><div class="panel-head"><div><h3>Kelas Anda</h3><p>Status nilai · <?= e($activePeriod ?: 'Periode belum diatur') ?></p></div></div>
        <div class="table-wrap"><table><thead><tr><th>KELAS</th><th>MATA PELAJARAN</th><th>STATUS NILAI</th><th>AKSI</th></tr></thead><tbody>
        <?php foreach ($assignments as $assignment):
            $statusRow = $assignmentStatuses[(int) $assignment['id']] ?? null;
            $studentCount = (int) ($statusRow['student_count'] ?? 0);
            $completedCount = (int) ($statusRow['completed_count'] ?? 0);
            $submittedCount = (int) ($statusRow['submitted_count'] ?? 0);
            $reportCount = (int) ($statusRow['report_count'] ?? 0);
            if ($reportCount > 0) {
                $gradeStatus = 'Terkunci';
                $gradeBadge = 'gray';
            } elseif ($studentCount === 0) {
                $gradeStatus = 'Belum ada siswa';
                $gradeBadge = 'gray';
            } elseif ($submittedCount === $studentCount) {
                $gradeStatus = 'Terkirim';
                $gradeBadge = 'green';
            } elseif ($completedCount > 0 || $submittedCount > 0) {
                $gradeStatus = 'Dalam proses';
                $gradeBadge = 'amber';
            } else {
                $gradeStatus = 'Belum';
                $gradeBadge = 'red';
            }
        ?>
        <tr>
            <td class="name-cell"><?= e($assignment['class_name']) ?></td>
            <td><?= e($assignment['subject_name']) ?><div class="sub-cell"><?= e($assignment['curriculum_group']) ?></div></td>
            <td><span class="badge <?= e($gradeBadge) ?>"><?= e($gradeStatus) ?></span></td>
            <td><a class="button secondary" href="index.php?tab=grades&amp;assignment_id=<?= (int) $assignment['id'] ?>">Input nilai</a></td>
        </tr>
        <?php endforeach; ?>
        <?php if ($assignments === []): ?><tr><td colspan="4" class="empty-state">Belum ada penugasan kelas atau mata pelajaran. Hubungi operator madrasah.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
<?php elseif ($tab === 'grades'): ?>
    <?php
    $assignmentId = (int) ($_GET['assignment_id'] ?? ($assignments[0]['id'] ?? 0));
    $period = (string) ($_GET['period'] ?? $activePeriod);
    if (!in_array($period, $periods, true)) {
        $period = $activePeriod;
    }
    $selectedAssignment = null;
    foreach ($assignments as $assignment) {
        if ((int) $assignment['id'] === $assignmentId) {
            $selectedAssignment = $assignment;
            break;
        }
    }
    $studentRows = [];
    $locked = false;
    if ($selectedAssignment) {
        $statement = $pdo->prepare(
            'SELECT s.id,s.nis,s.full_name,g.task_score,g.midterm_score,g.final_exam_score,g.achievement_note,g.status,
                    ROUND((COALESCE(g.task_score,0)+COALESCE(g.midterm_score,0)+COALESCE(g.final_exam_score,0)) /
                        NULLIF((g.task_score IS NOT NULL)+(g.midterm_score IS NOT NULL)+(g.final_exam_score IS NOT NULL),0),1) AS average_score
             FROM students s
             LEFT JOIN grades g ON g.student_id=s.id AND g.assignment_id=:assignment AND g.academic_period=:period
             WHERE s.class_id=:class_id AND (s.status=\'active\' OR s.graduation_year=:school_year)
             ORDER BY s.full_name'
        );
        $statement->execute(['assignment' => $assignmentId, 'period' => $period, 'class_id' => $selectedAssignment['class_id'], 'school_year' => substr($period, 0, 9)]);
        $studentRows = $statement->fetchAll();
        $statement = $pdo->prepare(
            'SELECT COUNT(*) FROM report_cards r JOIN students s ON s.id=r.student_id
             WHERE s.class_id=:class_id AND r.academic_period=:period'
        );
        $statement->execute(['class_id' => $selectedAssignment['class_id'], 'period' => $period]);
        $locked = (int) $statement->fetchColumn() > 0;
    }
    ?>
    <div class="page-heading"><div><h2>Input nilai</h2><p>Isi asesmen formatif dan sumatif serta deskripsi capaian pembelajaran.</p></div></div>
    <section class="panel">
        <form method="get" class="toolbar"><input type="hidden" name="tab" value="grades"><label>Penugasan<select name="assignment_id"><?php foreach ($assignments as $assignment): ?><option value="<?= (int) $assignment['id'] ?>" <?= (int) $assignment['id'] === $assignmentId ? 'selected' : '' ?>><?= e($assignment['class_name'] . ' · ' . $assignment['subject_name']) ?></option><?php endforeach; ?></select></label><label>Periode<select name="period"><?php foreach ($periods as $periodOption): ?><option <?= $periodOption === $period ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endforeach; ?></select></label><button class="button outline">Tampilkan</button></form>
        <?php if ($locked): ?><div class="alert error">Rapor untuk periode ini sudah diterbitkan operator dan nilainya dikunci.</div><?php endif; ?>
        <?php if ($selectedAssignment): ?>
            <?php if (!$studentRows): ?><div class="empty-state"><b>Belum ada siswa</b>Tambahkan siswa ke kelas ini melalui operator.</div><?php else: ?>
            <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_grades"><input type="hidden" name="return_tab" value="grades"><input type="hidden" name="assignment_id" value="<?= $assignmentId ?>"><input type="hidden" name="academic_period" value="<?= e($period) ?>">
                <div class="table-wrap"><table><thead><tr><th>SISWA</th><th>TUGAS / FORMATIF</th><th>SUMATIF TENGAH</th><th>SUMATIF AKHIR</th><th>RERATA</th><th>DESKRIPSI CAPAIAN PEMBELAJARAN</th><th>STATUS</th></tr></thead><tbody>
                <?php foreach ($studentRows as $student): ?><tr><td><div class="name-cell"><?= e($student['full_name']) ?></div><div class="sub-cell"><?= e($student['nis']) ?></div></td>
                    <td><input type="number" min="0" max="100" step="0.01" name="students[<?= (int) $student['id'] ?>][task]" value="<?= e($student['task_score']) ?>" aria-label="Nilai tugas formatif <?= e($student['full_name']) ?>" required <?= $locked ? 'disabled' : '' ?> style="width:92px"></td>
                    <td><input type="number" min="0" max="100" step="0.01" name="students[<?= (int) $student['id'] ?>][midterm]" value="<?= e($student['midterm_score']) ?>" aria-label="Nilai sumatif tengah semester <?= e($student['full_name']) ?>" required <?= $locked ? 'disabled' : '' ?> style="width:75px"></td>
                    <td><input type="number" min="0" max="100" step="0.01" name="students[<?= (int) $student['id'] ?>][final]" value="<?= e($student['final_exam_score']) ?>" aria-label="Nilai sumatif akhir semester <?= e($student['full_name']) ?>" required <?= $locked ? 'disabled' : '' ?> style="width:75px"></td>
                    <td class="score"><?= $student['average_score'] !== null ? e(number_format((float) $student['average_score'], 1, ',', '.')) : '—' ?></td>
                    <td><input name="students[<?= (int) $student['id'] ?>][note]" value="<?= e($student['achievement_note']) ?>" placeholder="Capaian belajar..." aria-label="Deskripsi capaian <?= e($student['full_name']) ?>" maxlength="255" required <?= $locked ? 'disabled' : '' ?> style="width:210px"></td>
                    <td><span class="badge <?= $student['status'] === 'validated' || $student['status'] === 'locked' ? 'green' : ($student['status'] === 'submitted' ? 'amber' : 'gray') ?>"><?= e($student['status'] ?? 'draft') ?></span></td></tr><?php endforeach; ?>
                </tbody></table></div>
                <?php if (!$locked): ?><div class="form-actions"><button class="button primary">Simpan &amp; kirim ke wali kelas</button><span class="muted">Nilai 0–100; isi komponen yang telah diasesmen.</span></div><?php endif; ?>
            </form>
            <?php endif; ?>
        <?php else: ?><div class="empty-state"><b>Belum ada penugasan</b>Hubungi operator untuk menambahkan penugasan mengajar.</div><?php endif; ?>
    </section>
<?php elseif ($tab === 'homeroom'): ?>
    <?php
    $classId = (int) ($_GET['class_id'] ?? ($homerooms[0]['id'] ?? 0));
    $period = (string) ($_GET['period'] ?? $activePeriod);
    if (!in_array($period, $periods, true)) {
        $period = $activePeriod;
    }
    $selectedClass = null;
    foreach ($homerooms as $class) {
        if ((int) $class['id'] === $classId) {
            $selectedClass = $class;
            break;
        }
    }
    $homeroomRows = [];
    if ($selectedClass) {
        $statement = $pdo->prepare(
            'SELECT s.id,s.nis,s.full_name,d.attendance_sick,d.attendance_permit,d.attendance_absent,
                    d.extracurricular,d.character_note,d.homeroom_note,d.is_validated,
                    COUNT(DISTINCT a.id) AS expected,
                    COUNT(DISTINCT CASE WHEN g.status IN (\'submitted\',\'validated\') AND g.academic_period=:period THEN g.id END) AS submitted,
                    COUNT(DISTINCT CASE WHEN g.status=\'validated\' AND g.academic_period=:validated_period THEN g.id END) AS validated_count,
                    MAX(r.id) AS report_id
             FROM students s JOIN classes c ON c.id=s.class_id
             LEFT JOIN teaching_assignments a ON a.class_id=c.id
             LEFT JOIN grades g ON g.assignment_id=a.id AND g.student_id=s.id AND g.academic_period=:grade_period
             LEFT JOIN report_details d ON d.student_id=s.id AND d.academic_period=:detail_period
             LEFT JOIN report_cards r ON r.student_id=s.id AND r.academic_period=:report_period
             WHERE c.id=:class_id AND (s.status=\'active\' OR s.graduation_year=:school_year)
             GROUP BY s.id ORDER BY s.full_name'
        );
        $statement->execute([
            'period' => $period, 'validated_period' => $period, 'grade_period' => $period, 'detail_period' => $period,
            'report_period' => $period, 'class_id' => $classId,
            'school_year' => substr($period, 0, 9),
        ]);
        $homeroomRows = $statement->fetchAll();
    }
    $classHasValidation = false;
    $classHasPublishedReports = false;
    foreach ($homeroomRows as $row) {
        if ($row['report_id'] !== null) {
            $classHasPublishedReports = true;
        }
        if ((int) $row['validated_count'] > 0 || (int) $row['is_validated'] === 1) {
            $classHasValidation = true;
        }
    }
    ?>
    <div class="page-heading"><div><h2>Validasi wali kelas</h2><p>Tinjau nilai guru mapel, kehadiran, kegiatan, dan catatan perkembangan siswa.</p></div></div>
    <?php if (!$homerooms): ?><div class="notice">Akun Anda belum ditetapkan sebagai wali kelas. Jika ditugaskan, akses validasi tetap berada di menu Guru.</div>
    <?php else: ?>
        <section class="panel"><form method="get" class="toolbar"><input type="hidden" name="tab" value="homeroom"><label>Kelas<select name="class_id"><?php foreach ($homerooms as $class): ?><option value="<?= (int) $class['id'] ?>" <?= (int) $class['id'] === $classId ? 'selected' : '' ?>><?= e($class['class_name']) ?></option><?php endforeach; ?></select></label><label>Periode<select name="period"><?php foreach ($periods as $periodOption): ?><option <?= $periodOption === $period ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endforeach; ?></select></label><button class="button outline">Tampilkan</button></form>
        <div class="notice">Nilai mapel dan ekstrakurikuler dikirim guru/pembina masing-masing. Simpan catatan setiap siswa, lalu validasi kelas untuk meneruskan data lengkap kepada operator.</div>
        <div class="table-wrap" style="margin-top:16px"><table><thead><tr><th>SISWA</th><th>NILAI MAPEL</th><th>SAKIT</th><th>IZIN</th><th>ALPA</th><th>EKSTRAKURIKULER</th><th>CATATAN SIKAP</th><th>CATATAN WALI KELAS</th><th>AKSI</th></tr></thead><tbody>
        <?php foreach ($homeroomRows as $student): $formId = 'save-detail-' . (int) $student['id']; ?><tr>
            <td><form id="<?= e($formId) ?>" method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_detail"><input type="hidden" name="return_tab" value="homeroom"><input type="hidden" name="class_id" value="<?= $classId ?>"><input type="hidden" name="student_id" value="<?= (int) $student['id'] ?>"><input type="hidden" name="academic_period" value="<?= e($period) ?>"></form><div class="name-cell"><?= e($student['full_name']) ?></div><div class="sub-cell"><?= e($student['nis']) ?></div></td>
            <td><?= (int) $student['submitted'] ?> / <?= (int) $student['expected'] ?></td>
            <td><input form="<?= e($formId) ?>" type="number" min="0" max="255" name="attendance_sick" value="<?= e($student['attendance_sick'] ?? 0) ?>" aria-label="Sakit" style="width:58px" <?= $student['report_id'] ? 'disabled' : '' ?>></td>
            <td><input form="<?= e($formId) ?>" type="number" min="0" max="255" name="attendance_permit" value="<?= e($student['attendance_permit'] ?? 0) ?>" aria-label="Izin" style="width:58px" <?= $student['report_id'] ? 'disabled' : '' ?>></td>
            <td><input form="<?= e($formId) ?>" type="number" min="0" max="255" name="attendance_absent" value="<?= e($student['attendance_absent'] ?? 0) ?>" aria-label="Alpa" style="width:58px" <?= $student['report_id'] ? 'disabled' : '' ?>></td>
            <td><input form="<?= e($formId) ?>" name="extracurricular" value="<?= e($student['extracurricular'] ?? '') ?>" placeholder="Pramuka..." aria-label="Ekstrakurikuler" style="width:140px" <?= $student['report_id'] ? 'disabled' : '' ?>></td>
            <td><input form="<?= e($formId) ?>" name="character_note" value="<?= e($student['character_note'] ?? '') ?>" placeholder="Catatan sikap" aria-label="Catatan sikap" required style="width:160px" <?= $student['report_id'] ? 'disabled' : '' ?>></td>
            <td><input form="<?= e($formId) ?>" name="homeroom_note" value="<?= e($student['homeroom_note'] ?? '') ?>" placeholder="Catatan wali kelas" aria-label="Catatan wali kelas" required style="width:170px" <?= $student['report_id'] ? 'disabled' : '' ?>></td>
            <td><?php if (!$student['report_id']): ?><button form="<?= e($formId) ?>" class="button secondary">Simpan</button><?php else: ?><span class="badge gray">Terkunci</span><?php endif; ?></td>
        </tr><?php endforeach; ?>
        </tbody></table></div>
        <?php if ($classHasPublishedReports): ?><div class="notice">Rapor sudah diterbitkan dan dikunci. Minta operator membatalkan penerbitan sebelum mengubah validasi kelas.</div><?php else: ?>
        <form method="post" class="form-actions" <?= $classHasValidation ? 'onsubmit="return confirm(\'Batalkan validasi kelas dan kembalikan nilai ke status menunggu?\')"' : '' ?>><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="<?= $classHasValidation ? 'cancel_class_validation' : 'validate_class' ?>"><input type="hidden" name="return_tab" value="homeroom"><input type="hidden" name="class_id" value="<?= $classId ?>"><input type="hidden" name="academic_period" value="<?= e($period) ?>"><button class="button <?= $classHasValidation ? 'outline' : 'primary' ?>"><?= $classHasValidation ? 'Batalkan validasi kelas' : 'Validasi seluruh kelas' ?></button></form>
        <?php endif; ?>
        </section>
    <?php endif; ?>
<?php elseif ($tab === 'extracurricular'): ?>
    <?php
    $period = (string) ($_GET['period'] ?? $activePeriod);
    if (!in_array($period, $periods, true)) {
        $period = $activePeriod;
    }
    $activityStatement = $pdo->prepare(
        'SELECT e.id, e.activity_code, e.activity_name
         FROM extracurricular_coordinators ec
         JOIN extracurriculars e ON e.id=ec.activity_id
         WHERE ec.teacher_id=:teacher_id AND ec.academic_period=:period
         ORDER BY e.activity_name'
    );
    $activityStatement->execute(['teacher_id' => $user['id'], 'period' => $period]);
    $teacherActivities = $activityStatement->fetchAll();
    $activityId = (int) ($_GET['activity_id'] ?? ($teacherActivities[0]['id'] ?? 0));
    $selectedActivity = null;
    foreach ($teacherActivities as $activity) {
        if ((int) $activity['id'] === $activityId) {
            $selectedActivity = $activity;
            break;
        }
    }
    $classList = $pdo->query(
        'SELECT id, class_name FROM classes ORDER BY grade_level, class_name'
    )->fetchAll();
    $classId = (int) ($_GET['class_id'] ?? ($classList[0]['id'] ?? 0));
    $selectedClassExists = false;
    foreach ($classList as $class) {
        if ((int) $class['id'] === $classId) {
            $selectedClassExists = true;
            break;
        }
    }
    $extracurricularStudents = [];
    if ($selectedActivity !== null && $selectedClassExists) {
        $studentStatement = $pdo->prepare(
            'SELECT s.id, s.nis, s.full_name, d.extracurricular, d.is_validated,
                    r.id AS report_id
             FROM students s
             LEFT JOIN report_details d ON d.student_id=s.id AND d.academic_period=:detail_period
             LEFT JOIN report_cards r ON r.student_id=s.id AND r.academic_period=:report_period
             WHERE s.class_id=:class_id AND s.status=\'active\'
             ORDER BY s.full_name'
        );
        $studentStatement->execute([
            'detail_period' => $period,
            'report_period' => $period,
            'class_id' => $classId,
        ]);
        $extracurricularStudents = $studentStatement->fetchAll();
        $activityPattern = '/^' . preg_quote((string) $selectedActivity['activity_name'], '/') . '\s*[:=(]\s*(Sangat Baik|Baik|Cukup|Kurang)\s*\)?$/iu';
        foreach ($extracurricularStudents as &$student) {
            $student['activity_grade'] = '';
            $items = preg_split('/[;,\r\n]+/', (string) ($student['extracurricular'] ?? ''));
            foreach (is_array($items) ? $items : [] as $item) {
                if (preg_match($activityPattern, trim($item), $match) === 1) {
                    $student['activity_grade'] = ucwords(mb_strtolower($match[1]));
                    break;
                }
            }
        }
        unset($student);
    }
    ?>
    <div class="page-heading"><div><h2>Nilai Ekstrakurikuler</h2><p>Isi nilai kegiatan yang Anda bina. Nilai akan diteruskan kepada wali kelas untuk divalidasi sebelum operator menerbitkan rapor.</p></div></div>
    <section class="panel">
        <form method="get" class="toolbar">
            <input type="hidden" name="tab" value="extracurricular">
            <label>Periode<select name="period"><?php foreach ($periods as $periodOption): ?><option value="<?= e($periodOption) ?>" <?= $periodOption === $period ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endforeach; ?></select></label>
            <label>Kegiatan<select name="activity_id"><?php foreach ($teacherActivities as $activity): ?><option value="<?= (int) $activity['id'] ?>" <?= (int) $activity['id'] === $activityId ? 'selected' : '' ?>><?= e($activity['activity_name']) ?></option><?php endforeach; ?></select></label>
            <label>Kelas<select name="class_id"><?php foreach ($classList as $class): ?><option value="<?= (int) $class['id'] ?>" <?= (int) $class['id'] === $classId ? 'selected' : '' ?>><?= e($class['class_name']) ?></option><?php endforeach; ?></select></label>
            <button class="button outline">Tampilkan</button>
        </form>
        <?php if ($teacherActivities === []): ?>
            <div class="notice">Belum ada kegiatan yang ditugaskan kepada Anda untuk periode ini. Hubungi operator untuk mengatur pembina di menu Ekstrakurikuler.</div>
        <?php elseif (!$selectedClassExists): ?>
            <div class="notice">Belum ada kelas yang dapat dipilih.</div>
        <?php elseif ($selectedActivity === null): ?>
            <div class="notice">Pilih kegiatan yang ditugaskan kepada Anda.</div>
        <?php else: ?>
            <div class="notice">Nilai yang disimpan akan masuk ke data rapor. Jika wali kelas sudah memvalidasi, perubahan ini meminta validasi ulang. Pilih “Belum mengikuti” untuk siswa yang tidak mengikuti kegiatan.</div>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="save_extracurricular_grades">
                <input type="hidden" name="return_tab" value="extracurricular">
                <input type="hidden" name="class_id" value="<?= $classId ?>">
                <input type="hidden" name="activity_id" value="<?= (int) $selectedActivity['id'] ?>">
                <input type="hidden" name="academic_period" value="<?= e($period) ?>">
                <div class="table-wrap"><table>
                    <thead><tr><th>NIS</th><th>NAMA SISWA</th><th>NILAI KEGIATAN</th><th>STATUS</th></tr></thead>
                    <tbody>
                    <?php foreach ($extracurricularStudents as $student): ?>
                        <tr>
                            <td><?= e($student['nis']) ?></td>
                            <td class="name-cell"><?= e($student['full_name']) ?></td>
                            <td><select name="students[<?= (int) $student['id'] ?>]" aria-label="Nilai ekstrakurikuler <?= e($student['full_name']) ?>" <?= $student['report_id'] ? 'disabled' : '' ?>>
                                <option value="">Belum mengikuti</option>
                                <?php foreach (['Sangat Baik', 'Baik', 'Cukup', 'Kurang'] as $grade): ?><option value="<?= e($grade) ?>" <?= $student['activity_grade'] === $grade ? 'selected' : '' ?>><?= e($grade) ?></option><?php endforeach; ?>
                            </select></td>
                            <td><?php if ($student['report_id']): ?><span class="badge gray">Terkunci</span><?php elseif ($student['activity_grade'] === ''): ?><span class="badge gray">Belum diisi</span><?php elseif ((int) ($student['is_validated'] ?? 0) === 1): ?><span class="badge green">Sudah divalidasi wali</span><?php else: ?><span class="badge amber">Menunggu validasi wali</span><?php endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if ($extracurricularStudents === []): ?><tr><td colspan="4" class="empty-state">Tidak ada siswa aktif di kelas ini.</td></tr><?php endif; ?>
                    </tbody>
                </table></div>
                <div class="form-actions"><button class="button primary" <?= $extracurricularStudents === [] || count(array_filter($extracurricularStudents, static function (array $student): bool { return $student['report_id'] !== null; })) > 0 ? 'disabled' : '' ?>>Simpan &amp; kirim ke wali kelas</button></div>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php render_footer(); ?>