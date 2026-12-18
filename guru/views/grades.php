    <?php
    $assignmentId = (int) ($_GET['assignment_id'] ?? ($assignments[0]['id'] ?? 0));
    $period = (string) ($_GET['period'] ?? $activePeriod);
    if (!in_array($period, $periods, true)) {
        $period = $activePeriod;
    }
    $selectedAssignment = null;
    $__whileItems_0 = $assignments;
    $__whileKeys_0 = array_keys($__whileItems_0);
    $__whileIndex_0 = -1;
    while (++$__whileIndex_0 < count($__whileKeys_0)) {
        $assignment = $__whileItems_0[$__whileKeys_0[$__whileIndex_0]];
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
        <form method="get" class="toolbar"><input type="hidden" name="tab" value="grades"><label>Penugasan<select name="assignment_id"><?php $__whileItems_1 = $assignments;
$__whileKeys_1 = array_keys($__whileItems_1);
$__whileIndex_1 = -1;
while (++$__whileIndex_1 < count($__whileKeys_1)):
    $assignment = $__whileItems_1[$__whileKeys_1[$__whileIndex_1]]; ?><option value="<?= (int) $assignment['id'] ?>" <?= (int) $assignment['id'] === $assignmentId ? 'selected' : '' ?>><?= e($assignment['class_name'] . ' · ' . $assignment['subject_name']) ?></option><?php endwhile; ?></select></label><label>Periode<select name="period"><?php $__whileItems_2 = $periods;
$__whileKeys_2 = array_keys($__whileItems_2);
$__whileIndex_2 = -1;
while (++$__whileIndex_2 < count($__whileKeys_2)):
    $periodOption = $__whileItems_2[$__whileKeys_2[$__whileIndex_2]]; ?><option <?= $periodOption === $period ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endwhile; ?></select></label><button class="button outline">Tampilkan</button></form>
        <?php if ($locked): ?><div class="alert error">Rapor untuk periode ini sudah diterbitkan operator dan nilainya dikunci.</div><?php endif; ?>
        <?php if ($selectedAssignment): ?>
            <?php if (!$studentRows): ?><div class="empty-state"><b>Belum ada siswa</b>Tambahkan siswa ke kelas ini melalui operator.</div><?php else: ?>
            <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_grades"><input type="hidden" name="return_tab" value="grades"><input type="hidden" name="assignment_id" value="<?= $assignmentId ?>"><input type="hidden" name="academic_period" value="<?= e($period) ?>">
                <div class="table-wrap"><table><thead><tr><th>SISWA</th><th>TUGAS / FORMATIF</th><th>SUMATIF TENGAH</th><th>SUMATIF AKHIR</th><th>RERATA</th><th>DESKRIPSI CAPAIAN PEMBELAJARAN</th><th>STATUS</th></tr></thead><tbody>
                <?php $__whileItems_3 = $studentRows;
$__whileKeys_3 = array_keys($__whileItems_3);
$__whileIndex_3 = -1;
while (++$__whileIndex_3 < count($__whileKeys_3)):
    $student = $__whileItems_3[$__whileKeys_3[$__whileIndex_3]]; ?><tr><td><div class="name-cell"><?= e($student['full_name']) ?></div><div class="sub-cell"><?= e($student['nis']) ?></div></td>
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
