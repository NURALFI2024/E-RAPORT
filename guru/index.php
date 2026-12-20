<?php
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/rapor.php';
$user = require_role('guru', 'wali');
$pdo = db();
$assessmentSystem = app_setting('assessment_system', 'Kurikulum Merdeka');
$tab = (string) ($_GET['tab'] ?? 'dashboard');
if (!in_array($tab, ['dashboard', 'grades', 'homeroom', 'print'], true)) {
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
    if (!in_array($returnTab, ['dashboard', 'grades', 'homeroom'], true)) {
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
        $__whileItems_0 = (
$students
        );
        $__whileKeys_0 = array_keys($__whileItems_0);
        $__whileIndex_0 = 0;
        while ($__whileIndex_0 < count($__whileKeys_0)) {
            $__whileKey_0 = $__whileKeys_0[$__whileIndex_0];
            $studentId = $__whileKey_0;
            $scores = $__whileItems_0[$studentId];
            ++$__whileIndex_0;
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
            $__whileItems_1 = (
['task', 'midterm', 'final']
            );
            $__whileKeys_1 = array_keys($__whileItems_1);
            $__whileIndex_1 = 0;
            while ($__whileIndex_1 < count($__whileKeys_1)) {
                $__whileKey_1 = $__whileKeys_1[$__whileIndex_1];
                $field = $__whileItems_1[$__whileKey_1];
                ++$__whileIndex_1;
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
        if (mb_strlen(trim((string) ($_POST['extracurricular'] ?? ''))) > 180) {
            flash('Isian ekstrakurikuler maksimal 180 karakter.', 'error');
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
        $__whileItems_2 = (
$rows
        );
        $__whileKeys_2 = array_keys($__whileItems_2);
        $__whileIndex_2 = 0;
        while ($__whileIndex_2 < count($__whileKeys_2)) {
            $__whileKey_2 = $__whileKeys_2[$__whileIndex_2];
            $row = $__whileItems_2[$__whileKey_2];
            ++$__whileIndex_2;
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
}

$teacherMenus = [
    ['dashboard', 'Ringkasan', 'index.php'],
];
if ($homerooms !== []) {
    $teacherMenus[] = ['homeroom', 'Wali kelas', 'index.php?tab=homeroom'];
    $teacherMenus[] = ['print', 'Cetak rapor', 'index.php?tab=print'];
}
$__whileItems_3 = (
$assignments
);
$__whileKeys_3 = array_keys($__whileItems_3);
$__whileIndex_3 = 0;
while ($__whileIndex_3 < count($__whileKeys_3)) {
    $__whileKey_3 = $__whileKeys_3[$__whileIndex_3];
    $assignment = $__whileItems_3[$__whileKey_3];
    ++$__whileIndex_3;
    $teacherMenus[] = [
        'assignment_' . $assignment['id'],
        $assignment['subject_name'] . ' · ' . $assignment['class_name'],
        'index.php?tab=grades&assignment_id=' . (int) $assignment['id'],
    ];
}
$activeMenu = $tab;
if ($tab === 'grades') {
    $selectedAssignmentId = (int) ($_GET['assignment_id'] ?? ($assignments[0]['id'] ?? 0));
    $__whileItems_4 = (
$assignments
    );
    $__whileKeys_4 = array_keys($__whileItems_4);
    $__whileIndex_4 = 0;
    while ($__whileIndex_4 < count($__whileKeys_4)) {
        $__whileKey_4 = $__whileKeys_4[$__whileIndex_4];
        $assignment = $__whileItems_4[$__whileKey_4];
        ++$__whileIndex_4;
        if ((int) $assignment['id'] === $selectedAssignmentId) {
            $activeMenu = 'assignment_' . $assignment['id'];
            break;
        }
    }
}
$titleMap = ['dashboard' => 'Dashboard', 'grades' => 'Input nilai', 'homeroom' => 'Wali kelas', 'print' => 'Cetak rapor'];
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
              AND (s.status = \'active\' OR s.graduation_year = :school_year)
         LEFT JOIN grades g ON g.student_id = s.id AND g.assignment_id = a.id AND g.academic_period = :grade_period
         LEFT JOIN report_cards r ON r.student_id = s.id AND r.academic_period = :report_period
         WHERE a.teacher_id = :teacher
         GROUP BY a.id'
    );
    $gradeStatusStatement->execute([
        'school_year' => substr($activePeriod, 0, 9),
        'grade_period' => $activePeriod,
        'report_period' => $activePeriod,
        'teacher' => $user['id'],
    ]);
    $assignmentStatuses = [];
    $__whileItems_5 = (
$gradeStatusStatement->fetchAll()
    );
    $__whileKeys_5 = array_keys($__whileItems_5);
    $__whileIndex_5 = 0;
    while ($__whileIndex_5 < count($__whileKeys_5)) {
        $__whileKey_5 = $__whileKeys_5[$__whileIndex_5];
        $statusRow = $__whileItems_5[$__whileKey_5];
        ++$__whileIndex_5;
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
        <?php $__whileItems_6 = (
$assignments
);
$__whileKeys_6 = array_keys($__whileItems_6);
$__whileIndex_6 = 0;
while ($__whileIndex_6 < count($__whileKeys_6)) :
    $__whileKey_6 = $__whileKeys_6[$__whileIndex_6];
    $assignment = $__whileItems_6[$__whileKey_6];
    ++$__whileIndex_6;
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
        <?php endwhile; ?>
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
    $__whileItems_7 = (
$assignments
    );
    $__whileKeys_7 = array_keys($__whileItems_7);
    $__whileIndex_7 = 0;
    while ($__whileIndex_7 < count($__whileKeys_7)) {
        $__whileKey_7 = $__whileKeys_7[$__whileIndex_7];
        $assignment = $__whileItems_7[$__whileKey_7];
        ++$__whileIndex_7;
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
        <form method="get" class="toolbar"><input type="hidden" name="tab" value="grades"><label>Penugasan<select name="assignment_id"><?php $__whileItems_8 = (
$assignments
);
$__whileKeys_8 = array_keys($__whileItems_8);
$__whileIndex_8 = 0;
while ($__whileIndex_8 < count($__whileKeys_8)) :
    $__whileKey_8 = $__whileKeys_8[$__whileIndex_8];
    $assignment = $__whileItems_8[$__whileKey_8];
    ++$__whileIndex_8; ?><option value="<?= (int) $assignment['id'] ?>" <?= (int) $assignment['id'] === $assignmentId ? 'selected' : '' ?>><?= e($assignment['class_name'] . ' · ' . $assignment['subject_name']) ?></option><?php endwhile; ?></select></label><label>Periode<select name="period"><?php $__whileItems_9 = (
$periods
);
$__whileKeys_9 = array_keys($__whileItems_9);
$__whileIndex_9 = 0;
while ($__whileIndex_9 < count($__whileKeys_9)) :
    $__whileKey_9 = $__whileKeys_9[$__whileIndex_9];
    $periodOption = $__whileItems_9[$__whileKey_9];
    ++$__whileIndex_9; ?><option <?= $periodOption === $period ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endwhile; ?></select></label><button class="button outline">Tampilkan</button></form>
        <?php if ($locked): ?><div class="alert error">Rapor untuk periode ini sudah diterbitkan operator dan nilainya dikunci.</div><?php endif; ?>
        <?php if ($selectedAssignment): ?>
            <?php if (!$studentRows): ?><div class="empty-state"><b>Belum ada siswa</b>Tambahkan siswa ke kelas ini melalui operator.</div><?php else: ?>
            <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_grades"><input type="hidden" name="return_tab" value="grades"><input type="hidden" name="assignment_id" value="<?= $assignmentId ?>"><input type="hidden" name="academic_period" value="<?= e($period) ?>">
                <div class="table-wrap"><table><thead><tr><th>SISWA</th><th>TUGAS / FORMATIF</th><th>SUMATIF TENGAH</th><th>SUMATIF AKHIR</th><th>RERATA</th><th>DESKRIPSI CAPAIAN PEMBELAJARAN</th><th>STATUS</th></tr></thead><tbody>
                <?php $__whileItems_10 = (
$studentRows
);
$__whileKeys_10 = array_keys($__whileItems_10);
$__whileIndex_10 = 0;
while ($__whileIndex_10 < count($__whileKeys_10)) :
    $__whileKey_10 = $__whileKeys_10[$__whileIndex_10];
    $student = $__whileItems_10[$__whileKey_10];
    ++$__whileIndex_10; ?><tr><td><div class="name-cell"><?= e($student['full_name']) ?></div><div class="sub-cell"><?= e($student['nis']) ?></div></td>
                    <td><input type="number" min="0" max="100" step="0.01" name="students[<?= (int) $student['id'] ?>][task]" value="<?= e($student['task_score']) ?>" aria-label="Nilai tugas formatif <?= e($student['full_name']) ?>" required <?= $locked ? 'disabled' : '' ?> style="width:92px"></td>
                    <td><input type="number" min="0" max="100" step="0.01" name="students[<?= (int) $student['id'] ?>][midterm]" value="<?= e($student['midterm_score']) ?>" aria-label="Nilai sumatif tengah semester <?= e($student['full_name']) ?>" required <?= $locked ? 'disabled' : '' ?> style="width:75px"></td>
                    <td><input type="number" min="0" max="100" step="0.01" name="students[<?= (int) $student['id'] ?>][final]" value="<?= e($student['final_exam_score']) ?>" aria-label="Nilai sumatif akhir semester <?= e($student['full_name']) ?>" required <?= $locked ? 'disabled' : '' ?> style="width:75px"></td>
                    <td class="score"><?= $student['average_score'] !== null ? e(number_format((float) $student['average_score'], 1, ',', '.')) : '—' ?></td>
                    <td><input name="students[<?= (int) $student['id'] ?>][note]" value="<?= e($student['achievement_note']) ?>" placeholder="Capaian belajar..." aria-label="Deskripsi capaian <?= e($student['full_name']) ?>" maxlength="255" required <?= $locked ? 'disabled' : '' ?> style="width:210px"></td>
                    <td><span class="badge <?= $student['status'] === 'validated' || $student['status'] === 'locked' ? 'green' : ($student['status'] === 'submitted' ? 'amber' : 'gray') ?>"><?= e($student['status'] ?? 'draft') ?></span></td></tr><?php endwhile; ?>
                </tbody></table></div>
                <?php if (!$locked): ?><div class="form-actions"><button class="button primary">Simpan &amp; kirim ke wali kelas</button><span class="muted">Nilai 0–100; isi komponen yang telah diasesmen.</span></div><?php endif; ?>
            </form>
            <?php endif; ?>
        <?php else: ?><div class="empty-state"><b>Belum ada penugasan</b>Hubungi operator untuk menambahkan penugasan mengajar.</div><?php endif; ?>
    </section>
<?php elseif ($tab === 'print'): ?>
    <?php
    // Wali kelas hanya boleh mencetak rapor kelas yang ia walii.
    $classId = (int) ($_GET['class_id'] ?? ($homerooms[0]['id'] ?? 0));
    if (!in_array($classId, array_map(static fn(array $class): int => (int) $class['id'], $homerooms), true)) {
        $classId = (int) ($homerooms[0]['id'] ?? 0);
    }
    $period = in_array((string) ($_GET['period'] ?? ''), $periods, true) ? (string) $_GET['period'] : $activePeriod;
    $printStudents = $classId > 0 ? rapor_load_students($pdo, $classId, $period) : [];
    $printAll = ($_GET['student_id'] ?? '') === 'all';
    $requestedStudentId = (int) ($_GET['student_id'] ?? 0);
    $pagesToPrint = $printAll ? $printStudents : array_values(array_filter($printStudents, static fn(array $row): bool => (int) $row['student_id'] === $requestedStudentId));
    $baseUrl = 'index.php?tab=print&amp;class_id=' . $classId . '&amp;period=' . rawurlencode($period);
    ?>
    <link rel="stylesheet" href="../assets/rapor-print.css?v=1">
    <div class="page-heading no-print"><div><h2>Cetak rapor</h2><p>Rapor yang sudah diterbitkan operator untuk kelas yang Anda walii.</p></div><button type="button" class="button primary" onclick="window.print()" <?= $pagesToPrint === [] ? 'disabled' : '' ?>>Cetak / Simpan PDF</button></div>
    <?php if (!$homerooms): ?><div class="notice no-print">Akun Anda belum ditetapkan sebagai wali kelas.</div>
    <?php else: ?>
        <section class="panel no-print"><form method="get" class="toolbar"><input type="hidden" name="tab" value="print">
            <label>Kelas<select name="class_id"><?php $__whileItems_11 = (
$homerooms
);
$__whileKeys_11 = array_keys($__whileItems_11);
$__whileIndex_11 = 0;
while ($__whileIndex_11 < count($__whileKeys_11)) :
    $__whileKey_11 = $__whileKeys_11[$__whileIndex_11];
    $class = $__whileItems_11[$__whileKey_11];
    ++$__whileIndex_11; ?><option value="<?= (int) $class['id'] ?>" <?= (int) $class['id'] === $classId ? 'selected' : '' ?>><?= e($class['class_name']) ?></option><?php endwhile; ?></select></label>
            <label>Periode<select name="period"><?php $__whileItems_12 = (
$periods
);
$__whileKeys_12 = array_keys($__whileItems_12);
$__whileIndex_12 = 0;
while ($__whileIndex_12 < count($__whileKeys_12)) :
    $__whileKey_12 = $__whileKeys_12[$__whileIndex_12];
    $periodOption = $__whileItems_12[$__whileKey_12];
    ++$__whileIndex_12; ?><option value="<?= e($periodOption) ?>" <?= $periodOption === $period ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endwhile; ?></select></label>
            <button class="button secondary">Tampilkan</button></form></section>
        <?php if ($printStudents === []): ?><div class="notice no-print">Belum ada rapor terbit untuk kelas dan periode ini. Operator menerbitkannya setelah nilai dan catatan divalidasi.</div>
        <?php else: ?>
            <section class="panel no-print"><div class="panel-head"><div><h3>Daftar rapor terbit</h3></div><a class="button outline" href="<?= $baseUrl ?>&amp;student_id=all">Tampilkan semua rapor</a></div>
                <div class="table-wrap"><table><thead><tr><th>#</th><th>NIS</th><th>NAMA SISWA</th><th>AKSI</th></tr></thead><tbody>
                <?php $__whileItems_13 = (
$printStudents
);
$__whileKeys_13 = array_keys($__whileItems_13);
$__whileIndex_13 = 0;
while ($__whileIndex_13 < count($__whileKeys_13)) :
    $__whileKey_13 = $__whileKeys_13[$__whileIndex_13];
    $index = $__whileKey_13;
    $row = $__whileItems_13[$index];
    ++$__whileIndex_13; ?><tr><td><?= $index + 1 ?></td><td><?= e($row['nis']) ?></td><td class="name-cell"><?= e($row['full_name']) ?></td><td><a class="button secondary" href="<?= $baseUrl ?>&amp;student_id=<?= (int) $row['student_id'] ?>">Lihat rapor</a></td></tr><?php endwhile; ?>
                </tbody></table></div></section>
        <?php endif; ?>
        <?php rapor_render_pages($pdo, $pagesToPrint, $classId, $period); ?>
    <?php endif; ?>
<?php elseif ($tab === 'homeroom'): ?>
    <?php
    $classId = (int) ($_GET['class_id'] ?? ($homerooms[0]['id'] ?? 0));
    $period = (string) ($_GET['period'] ?? $activePeriod);
    if (!in_array($period, $periods, true)) {
        $period = $activePeriod;
    }
    $selectedClass = null;
    $__whileItems_14 = (
$homerooms
    );
    $__whileKeys_14 = array_keys($__whileItems_14);
    $__whileIndex_14 = 0;
    while ($__whileIndex_14 < count($__whileKeys_14)) {
        $__whileKey_14 = $__whileKeys_14[$__whileIndex_14];
        $class = $__whileItems_14[$__whileKey_14];
        ++$__whileIndex_14;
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
            'period' => $period, 'grade_period' => $period, 'detail_period' => $period,
            'report_period' => $period, 'class_id' => $classId,
            'school_year' => substr($period, 0, 9),
        ]);
        $homeroomRows = $statement->fetchAll();
    }
    ?>
    <div class="page-heading"><div><h2>Validasi wali kelas</h2><p>Tinjau nilai guru mapel, kehadiran, kegiatan, dan catatan perkembangan siswa.</p></div></div>
    <?php if (!$homerooms): ?><div class="notice">Akun Anda belum ditetapkan sebagai wali kelas. Jika ditugaskan, akses validasi tetap berada di menu Guru.</div>
    <?php else: ?>
        <section class="panel"><form method="get" class="toolbar"><input type="hidden" name="tab" value="homeroom"><label>Kelas<select name="class_id"><?php $__whileItems_15 = (
$homerooms
);
$__whileKeys_15 = array_keys($__whileItems_15);
$__whileIndex_15 = 0;
while ($__whileIndex_15 < count($__whileKeys_15)) :
    $__whileKey_15 = $__whileKeys_15[$__whileIndex_15];
    $class = $__whileItems_15[$__whileKey_15];
    ++$__whileIndex_15; ?><option value="<?= (int) $class['id'] ?>" <?= (int) $class['id'] === $classId ? 'selected' : '' ?>><?= e($class['class_name']) ?></option><?php endwhile; ?></select></label><label>Periode<select name="period"><?php $__whileItems_16 = (
$periods
);
$__whileKeys_16 = array_keys($__whileItems_16);
$__whileIndex_16 = 0;
while ($__whileIndex_16 < count($__whileKeys_16)) :
    $__whileKey_16 = $__whileKeys_16[$__whileIndex_16];
    $periodOption = $__whileItems_16[$__whileKey_16];
    ++$__whileIndex_16; ?><option <?= $periodOption === $period ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endwhile; ?></select></label><button class="button outline">Tampilkan</button></form>
        <div class="notice">Nilai mapel dikirim masing-masing guru. Simpan catatan setiap siswa, lalu validasi kelas untuk meneruskan data lengkap kepada operator.</div>
        <div class="table-wrap" style="margin-top:16px"><table><thead><tr><th>SISWA</th><th>NILAI MAPEL</th><th>SAKIT</th><th>IZIN</th><th>ALPA</th><th>EKSTRAKURIKULER</th><th>CATATAN SIKAP</th><th>CATATAN WALI KELAS</th><th>AKSI</th></tr></thead><tbody>
        <?php $__whileItems_17 = (
$homeroomRows
);
$__whileKeys_17 = array_keys($__whileItems_17);
$__whileIndex_17 = 0;
while ($__whileIndex_17 < count($__whileKeys_17)) :
    $__whileKey_17 = $__whileKeys_17[$__whileIndex_17];
    $student = $__whileItems_17[$__whileKey_17];
    ++$__whileIndex_17; $formId = 'save-detail-' . (int) $student['id']; ?><tr>
            <td><form id="<?= e($formId) ?>" method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_detail"><input type="hidden" name="return_tab" value="homeroom"><input type="hidden" name="class_id" value="<?= $classId ?>"><input type="hidden" name="student_id" value="<?= (int) $student['id'] ?>"><input type="hidden" name="academic_period" value="<?= e($period) ?>"></form><div class="name-cell"><?= e($student['full_name']) ?></div><div class="sub-cell"><?= e($student['nis']) ?></div></td>
            <td><?= (int) $student['submitted'] ?> / <?= (int) $student['expected'] ?></td>
            <td><input form="<?= e($formId) ?>" type="number" min="0" max="255" name="attendance_sick" value="<?= e($student['attendance_sick'] ?? 0) ?>" aria-label="Sakit" style="width:58px" <?= $student['report_id'] ? 'disabled' : '' ?>></td>
            <td><input form="<?= e($formId) ?>" type="number" min="0" max="255" name="attendance_permit" value="<?= e($student['attendance_permit'] ?? 0) ?>" aria-label="Izin" style="width:58px" <?= $student['report_id'] ? 'disabled' : '' ?>></td>
            <td><input form="<?= e($formId) ?>" type="number" min="0" max="255" name="attendance_absent" value="<?= e($student['attendance_absent'] ?? 0) ?>" aria-label="Alpa" style="width:58px" <?= $student['report_id'] ? 'disabled' : '' ?>></td>
            <td><input form="<?= e($formId) ?>" name="extracurricular" value="<?= e($student['extracurricular'] ?? '') ?>" maxlength="180" placeholder="Pramuka:Baik, Futsal:Cukup" title="Format: Nama:Nilai, pisahkan dengan koma. Nilai: Sangat Baik, Baik, Cukup, Kurang" aria-label="Ekstrakurikuler" style="width:140px" <?= $student['report_id'] ? 'disabled' : '' ?>></td>
            <td><input form="<?= e($formId) ?>" name="character_note" value="<?= e($student['character_note'] ?? '') ?>" placeholder="Catatan sikap" aria-label="Catatan sikap" required style="width:160px" <?= $student['report_id'] ? 'disabled' : '' ?>></td>
            <td><input form="<?= e($formId) ?>" name="homeroom_note" value="<?= e($student['homeroom_note'] ?? '') ?>" placeholder="Catatan wali kelas" aria-label="Catatan wali kelas" required style="width:170px" <?= $student['report_id'] ? 'disabled' : '' ?>></td>
            <td><?php if (!$student['report_id']): ?><button form="<?= e($formId) ?>" class="button secondary">Simpan</button><?php else: ?><span class="badge gray">Terkunci</span><?php endif; ?></td>
        </tr><?php endwhile; ?>
        </tbody></table></div>
        <form method="post" class="form-actions"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="validate_class"><input type="hidden" name="return_tab" value="homeroom"><input type="hidden" name="class_id" value="<?= $classId ?>"><input type="hidden" name="academic_period" value="<?= e($period) ?>"><button class="button primary">Validasi seluruh kelas</button></form>
        </section>
    <?php endif; ?>
<?php endif; ?>
<?php render_footer(); ?>