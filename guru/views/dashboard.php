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
    $__whileItems_0 = $gradeStatusStatement->fetchAll();
    $__whileKeys_0 = array_keys($__whileItems_0);
    $__whileIndex_0 = -1;
    while (++$__whileIndex_0 < count($__whileKeys_0)) {
        $statusRow = $__whileItems_0[$__whileKeys_0[$__whileIndex_0]];
        $assignmentStatuses[(int) $statusRow['assignment_id']] = $statusRow;
    }
    ?>
    <div class="page-heading"><div><h2>Dashboard Guru</h2><p>Profil guru dan ringkasan penugasan · <?= e($activePeriod ?: 'Periode belum diatur') ?></p></div></div>
    <div class="teacher-profile-grid">
        <section class="teacher-profile-card">
            <img class="teacher-avatar" src="<?= e($teacherPhotoUrl) ?>" alt="Foto <?= e($user['full_name']) ?>">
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
        <?php $__whileItems_1 = $assignments;
$__whileKeys_1 = array_keys($__whileItems_1);
$__whileIndex_1 = -1;
while (++$__whileIndex_1 < count($__whileKeys_1)):
    $assignment = $__whileItems_1[$__whileKeys_1[$__whileIndex_1]];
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
