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
                  AND c.curriculum = :curriculum
             WHERE s.class_id = :class_id AND s.status = \'active\'
               AND g.academic_period = :grade_period AND g.status IN (\'validated\', \'locked\')
             GROUP BY s.id, sub.id
             ORDER BY s.full_name, sub.subject_name'
        );
        $statement->execute([
            'kkm_period' => $period,
            'level_period' => $period,
            'curriculum' => $activeCurriculum,
            'class_id' => $classId,
            'grade_period' => $period,
        ]);
        $averageRows = $statement->fetchAll();
    }
    ?>
    <div class="page-heading"><div><h2>Kirim Rata-Rata Nilai Rapor</h2></div></div>
    <section class="panel">
        <div class="panel-head"><div><h3>Ringkasan nilai per semester</h3></div><form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="issue_reports_all"><input type="hidden" name="return_tab" value="report-average"><input type="hidden" name="academic_period" value="<?= e($period) ?>"><button class="button primary" onclick="return confirm('Terbitkan dan kunci semua rapor yang siap pada periode terpilih?')">Kirim Semua</button></form></div>
        <form method="get" class="toolbar"><input type="hidden" name="tab" value="report-average"><label>Periode untuk kirim semua<select name="period"><?php $__whileItems_0 = $periods;
$__whileKeys_0 = array_keys($__whileItems_0);
$__whileIndex_0 = -1;
while (++$__whileIndex_0 < count($__whileKeys_0)):
    $periodOption = $__whileItems_0[$__whileKeys_0[$__whileIndex_0]]; ?><option value="<?= e($periodOption) ?>" <?= $periodOption === $period ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endwhile; ?></select></label><button class="button outline">Pilih Periode</button></form>
        <div class="table-wrap"><table><thead><tr><th>#</th><th>TAHUN AJARAN</th><th>SEMESTER</th><th>JUMLAH SISWA</th><th>RATA-RATA NILAI</th><th>NILAI MAX</th><th>NILAI MIN</th><th>STATUS</th><th>AKSI</th></tr></thead><tbody>
        <?php $__whileItems_1 = $averageSummary;
$__whileKeys_1 = array_keys($__whileItems_1);
$__whileIndex_1 = -1;
while (++$__whileIndex_1 < count($__whileKeys_1)):
    $index = $__whileKeys_1[$__whileIndex_1];
    $summary = $__whileItems_1[$__whileKeys_1[$__whileIndex_1]]; $summaryReady = (int) $summary['student_count'] > 0 && (int) $summary['sent_count'] >= (int) $summary['student_count']; ?><tr><td><?= $index + 1 ?></td><td><?= e($summary['school_year']) ?></td><td><?= e($summary['semester']) ?></td><td><?= (int) $summary['student_count'] ?></td><td><?= $summary['average_score'] !== null ? e(number_format((float) $summary['average_score'], 2, ',', '.')) : '—' ?></td><td><?= $summary['max_score'] !== null ? e(number_format((float) $summary['max_score'], 2, ',', '.')) : '—' ?></td><td><?= $summary['min_score'] !== null ? e(number_format((float) $summary['min_score'], 2, ',', '.')) : '—' ?></td><td><span class="badge <?= $summaryReady ? 'green' : 'amber' ?>"><?= $summaryReady ? 'Terkirim' : 'Belum dikirim' ?></span></td><td><form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="issue_reports_all"><input type="hidden" name="return_tab" value="report-average"><input type="hidden" name="academic_period" value="<?= e($summary['period_name']) ?>"><button class="button secondary" onclick="return confirm('Terbitkan dan kunci rapor yang siap pada periode ini?')" <?= $summaryReady ? 'disabled' : '' ?>>Kirim</button></form></td></tr><?php endwhile; ?>
        <?php if ($averageSummary === []): ?><tr><td colspan="9" class="empty-state">Belum ada periode akademik.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
    <div class="page-heading"><div><h2>Rincian rata-rata per kelas</h2><p>Perbandingan nilai akhir dan KKM mata pelajaran.</p></div></div>
    <section class="panel"><form method="get" class="toolbar"><input type="hidden" name="tab" value="report-average"><label>Kelas<select name="class_id"><?php $__whileItems_2 = $classes;
$__whileKeys_2 = array_keys($__whileItems_2);
$__whileIndex_2 = -1;
while (++$__whileIndex_2 < count($__whileKeys_2)):
    $class = $__whileItems_2[$__whileKeys_2[$__whileIndex_2]]; ?><option value="<?= (int) $class['id'] ?>" <?= (int) $class['id'] === $classId ? 'selected' : '' ?>><?= e($class['class_name']) ?></option><?php endwhile; ?></select></label><label>Periode<select name="period"><?php $__whileItems_3 = $periods;
$__whileKeys_3 = array_keys($__whileItems_3);
$__whileIndex_3 = -1;
while (++$__whileIndex_3 < count($__whileKeys_3)):
    $periodOption = $__whileItems_3[$__whileKeys_3[$__whileIndex_3]]; ?><option value="<?= e($periodOption) ?>" <?= $periodOption === $period ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endwhile; ?></select></label><button class="button outline">Tampilkan</button></form>
        <div class="table-wrap"><table><thead><tr><th>NIS</th><th>NAMA</th><th>MATA PELAJARAN</th><th>RATA-RATA</th><th>STATUS KKM</th></tr></thead><tbody>
        <?php $__whileItems_4 = $averageRows;
$__whileKeys_4 = array_keys($__whileItems_4);
$__whileIndex_4 = -1;
while (++$__whileIndex_4 < count($__whileKeys_4)):
    $row = $__whileItems_4[$__whileKeys_4[$__whileIndex_4]]; $score = $row['average_score'] !== null ? (float) $row['average_score'] : null; $kkm = $row['kkm'] !== null ? (float) $row['kkm'] : null; ?><tr><td><?= e($row['nis']) ?></td><td><?= e($row['full_name']) ?></td><td class="name-cell"><?= e($row['subject_name']) ?></td><td><?= $score !== null ? e(number_format($score, 1, ',', '.')) : '—' ?></td><td><?php if ($kkm === null): ?><span class="badge gray">KKM belum diatur</span><?php else: ?><span class="badge <?= $score !== null && $score >= $kkm ? 'green' : 'amber' ?>"><?= $score !== null && $score >= $kkm ? 'Tuntas' : 'Belum tuntas' ?></span><?php endif; ?></td></tr><?php endwhile; ?>
        <?php if ($averageRows === []): ?><tr><td colspan="5" class="empty-state">Belum ada nilai tervalidasi pada kelas dan periode ini.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
