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
    $__whileItems_0 = $classes;
    $__whileKeys_0 = array_keys($__whileItems_0);
    $__whileIndex_0 = -1;
    while (++$__whileIndex_0 < count($__whileKeys_0)) {
        $class = $__whileItems_0[$__whileKeys_0[$__whileIndex_0]];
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
    $__whileItems_1 = $summaryStudents;
    $__whileKeys_1 = array_keys($__whileItems_1);
    $__whileIndex_1 = -1;
    while (++$__whileIndex_1 < count($__whileKeys_1)) {
        $studentRow = $__whileItems_1[$__whileKeys_1[$__whileIndex_1]];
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
        <form method="get" class="toolbar"><input type="hidden" name="tab" value="report-send"><label>Periode<select name="period"><?php $__whileItems_2 = $periods;
$__whileKeys_2 = array_keys($__whileItems_2);
$__whileIndex_2 = -1;
while (++$__whileIndex_2 < count($__whileKeys_2)):
    $periodOption = $__whileItems_2[$__whileKeys_2[$__whileIndex_2]]; ?><option value="<?= e($periodOption) ?>" <?= $periodOption === $period ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endwhile; ?></select></label><button class="button outline">Tampilkan</button></form>
        <div class="table-wrap"><table><thead><tr><th>#</th><th>KELAS</th><th>WALI KELAS</th><th>JURUSAN</th><th>SEMESTER</th><th>PERSENTASE NILAI</th><th>JUMLAH SISWA</th><th>AKSI</th></tr></thead><tbody>
        <?php $summaryIndex = 0; $__whileItems_3 = $classReportSummary;
$__whileKeys_3 = array_keys($__whileItems_3);
$__whileIndex_3 = -1;
while (++$__whileIndex_3 < count($__whileKeys_3)):
    $summaryId = $__whileKeys_3[$__whileIndex_3];
    $summary = $__whileItems_3[$__whileKeys_3[$__whileIndex_3]]; $summaryClass = $summary['class']; $summaryIndex++; $scorePercent = $summary['expected_scores'] > 0 ? 100 * $summary['completed_scores'] / $summary['expected_scores'] : 0; ?><tr><td><?= $summaryIndex ?></td><td><?= e($summaryClass['class_name']) ?></td><td><?= e($summary['homeroom_name'] ?: 'Belum ditentukan') ?></td><td><?= e($summaryClass['major']) ?></td><td><?= e(substr($period, 12)) ?></td><td><?= e(number_format($scorePercent, 2, '.', '')) ?>%</td><td><?= (int) $summary['student_count'] ?></td><td><?php if ($summary['issued_count'] > 0): ?><form method="post" style="display:inline" onsubmit="return confirm('Batalkan penerbitan rapor kelas ini dan buka kembali rapor?')"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="cancel_report_publication"><input type="hidden" name="return_tab" value="report-send"><input type="hidden" name="return_class_id" value="<?= (int) $summaryId ?>"><input type="hidden" name="return_period" value="<?= e($period) ?>"><input type="hidden" name="class_id" value="<?= (int) $summaryId ?>"><input type="hidden" name="academic_period" value="<?= e($period) ?>"><button class="button outline">Batalkan terbitan (<?= (int) $summary['issued_count'] ?>)</button></form><?php else: ?><form method="post" style="display:inline"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="issue_reports"><input type="hidden" name="return_tab" value="report-send"><input type="hidden" name="class_id" value="<?= (int) $summaryId ?>"><input type="hidden" name="academic_period" value="<?= e($period) ?>"><button class="button primary" <?= $summary['ready_count'] === 0 ? 'disabled' : '' ?>>Kirim</button></form><?php endif; ?> <a class="button outline" href="index.php?tab=report-send&amp;class_id=<?= (int) $summaryId ?>&amp;period=<?= rawurlencode($period) ?>">Rincian</a></td></tr><?php endwhile; ?>
        <?php if ($classReportSummary === []): ?><tr><td colspan="8" class="empty-state">Belum ada data kelas.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
    <section class="panel">
        <form method="get" class="toolbar"><input type="hidden" name="tab" value="report-send"><label>Rombongan belajar<select name="class_id"><?php $__whileItems_4 = $classes;
$__whileKeys_4 = array_keys($__whileItems_4);
$__whileIndex_4 = -1;
while (++$__whileIndex_4 < count($__whileKeys_4)):
    $class = $__whileItems_4[$__whileKeys_4[$__whileIndex_4]]; ?><option value="<?= (int) $class['id'] ?>" <?= (int) $class['id'] === $classId ? 'selected' : '' ?>><?= e($class['class_name']) ?></option><?php endwhile; ?></select></label><label>Periode<select name="period"><?php $__whileItems_5 = $periods;
$__whileKeys_5 = array_keys($__whileItems_5);
$__whileIndex_5 = -1;
while (++$__whileIndex_5 < count($__whileKeys_5)):
    $periodOption = $__whileItems_5[$__whileKeys_5[$__whileIndex_5]]; ?><option <?= $periodOption === $period ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endwhile; ?></select></label><button class="button outline">Tampilkan</button></form>
        <div class="table-wrap"><table><thead><tr><th>NIS</th><th>NAMA SISWA</th><th>PROGRES NILAI</th><th>VALIDASI WALI</th><th>STATUS RAPOR</th></tr></thead><tbody>
        <?php $__whileItems_6 = $reportList;
$__whileKeys_6 = array_keys($__whileItems_6);
$__whileIndex_6 = -1;
while (++$__whileIndex_6 < count($__whileKeys_6)):
    $row = $__whileItems_6[$__whileKeys_6[$__whileIndex_6]]; ?><tr><td><?= e($row['nis']) ?></td><td class="name-cell"><?= e($row['full_name']) ?></td><td><?= (int) $row['completed'] ?> / <?= (int) $row['expected'] ?> mapel</td><td><span class="badge <?= (int) $row['details_validated'] === 1 && (int) $row['completed'] === (int) $row['expected'] ? 'green' : 'amber' ?>"><?= (int) $row['details_validated'] === 1 && (int) $row['completed'] === (int) $row['expected'] ? 'Lengkap' : 'Menunggu' ?></span></td><td><?= $row['report_id'] ? '<span class="badge green">Terbit</span>' : '<span class="badge gray">Belum terbit</span>' ?></td></tr><?php endwhile; ?>
        </tbody></table></div>
        <?php $issuedInSelectedClass = count(array_filter($reportList, static function (array $row): bool { return $row['report_id'] !== null; })); ?>
        <form method="post" class="form-actions" onsubmit="<?= $issuedInSelectedClass > 0 ? "return confirm('Batalkan penerbitan rapor kelas ini dan buka kembali rapor?')" : '' ?>"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="<?= $issuedInSelectedClass > 0 ? 'cancel_report_publication' : 'issue_reports' ?>"><input type="hidden" name="return_tab" value="report-send"><input type="hidden" name="return_class_id" value="<?= $classId ?>"><input type="hidden" name="return_period" value="<?= e($period) ?>"><input type="hidden" name="class_id" value="<?= $classId ?>"><input type="hidden" name="academic_period" value="<?= e($period) ?>"><button class="button <?= $issuedInSelectedClass > 0 ? 'outline' : 'primary' ?>"><?= $issuedInSelectedClass > 0 ? 'Batalkan terbitan (' . $issuedInSelectedClass . ')' : 'Terbitkan &amp; kunci rapor kelas' ?></button></form>
    </section>
