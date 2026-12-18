    <?php
    $classId = (int) ($_GET['class_id'] ?? ($homerooms[0]['id'] ?? 0));
    $period = (string) ($_GET['period'] ?? $activePeriod);
    if (!in_array($period, $periods, true)) {
        $period = $activePeriod;
    }
    $selectedClass = null;
    $__whileItems_0 = $homerooms;
    $__whileKeys_0 = array_keys($__whileItems_0);
    $__whileIndex_0 = -1;
    while (++$__whileIndex_0 < count($__whileKeys_0)) {
        $class = $__whileItems_0[$__whileKeys_0[$__whileIndex_0]];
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
        <section class="panel"><form method="get" class="toolbar"><input type="hidden" name="tab" value="homeroom"><label>Kelas<select name="class_id"><?php $__whileItems_1 = $homerooms;
$__whileKeys_1 = array_keys($__whileItems_1);
$__whileIndex_1 = -1;
while (++$__whileIndex_1 < count($__whileKeys_1)):
    $class = $__whileItems_1[$__whileKeys_1[$__whileIndex_1]]; ?><option value="<?= (int) $class['id'] ?>" <?= (int) $class['id'] === $classId ? 'selected' : '' ?>><?= e($class['class_name']) ?></option><?php endwhile; ?></select></label><label>Periode<select name="period"><?php $__whileItems_2 = $periods;
$__whileKeys_2 = array_keys($__whileItems_2);
$__whileIndex_2 = -1;
while (++$__whileIndex_2 < count($__whileKeys_2)):
    $periodOption = $__whileItems_2[$__whileKeys_2[$__whileIndex_2]]; ?><option <?= $periodOption === $period ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endwhile; ?></select></label><button class="button outline">Tampilkan</button></form>
        <div class="notice">Nilai mapel dikirim masing-masing guru. Simpan catatan setiap siswa, lalu validasi kelas untuk meneruskan data lengkap kepada operator.</div>
        <div class="table-wrap" style="margin-top:16px"><table><thead><tr><th>SISWA</th><th>NILAI MAPEL</th><th>SAKIT</th><th>IZIN</th><th>ALPA</th><th>EKSTRAKURIKULER</th><th>CATATAN SIKAP</th><th>CATATAN WALI KELAS</th><th>AKSI</th></tr></thead><tbody>
        <?php $__whileItems_3 = $homeroomRows;
$__whileKeys_3 = array_keys($__whileItems_3);
$__whileIndex_3 = -1;
while (++$__whileIndex_3 < count($__whileKeys_3)):
    $student = $__whileItems_3[$__whileKeys_3[$__whileIndex_3]]; $formId = 'save-detail-' . (int) $student['id']; ?><tr>
            <td><form id="<?= e($formId) ?>" method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_detail"><input type="hidden" name="return_tab" value="homeroom"><input type="hidden" name="class_id" value="<?= $classId ?>"><input type="hidden" name="student_id" value="<?= (int) $student['id'] ?>"><input type="hidden" name="academic_period" value="<?= e($period) ?>"></form><div class="name-cell"><?= e($student['full_name']) ?></div><div class="sub-cell"><?= e($student['nis']) ?></div></td>
            <td><?= (int) $student['submitted'] ?> / <?= (int) $student['expected'] ?></td>
            <td><input form="<?= e($formId) ?>" type="number" min="0" max="255" name="attendance_sick" value="<?= e($student['attendance_sick'] ?? 0) ?>" aria-label="Sakit" style="width:58px" <?= $student['report_id'] ? 'disabled' : '' ?>></td>
            <td><input form="<?= e($formId) ?>" type="number" min="0" max="255" name="attendance_permit" value="<?= e($student['attendance_permit'] ?? 0) ?>" aria-label="Izin" style="width:58px" <?= $student['report_id'] ? 'disabled' : '' ?>></td>
            <td><input form="<?= e($formId) ?>" type="number" min="0" max="255" name="attendance_absent" value="<?= e($student['attendance_absent'] ?? 0) ?>" aria-label="Alpa" style="width:58px" <?= $student['report_id'] ? 'disabled' : '' ?>></td>
            <td><input form="<?= e($formId) ?>" name="extracurricular" value="<?= e($student['extracurricular'] ?? '') ?>" placeholder="Pramuka..." aria-label="Ekstrakurikuler" style="width:140px" <?= $student['report_id'] ? 'disabled' : '' ?>></td>
            <td><input form="<?= e($formId) ?>" name="character_note" value="<?= e($student['character_note'] ?? '') ?>" placeholder="Catatan sikap" aria-label="Catatan sikap" required style="width:160px" <?= $student['report_id'] ? 'disabled' : '' ?>></td>
            <td><input form="<?= e($formId) ?>" name="homeroom_note" value="<?= e($student['homeroom_note'] ?? '') ?>" placeholder="Catatan wali kelas" aria-label="Catatan wali kelas" required style="width:170px" <?= $student['report_id'] ? 'disabled' : '' ?>></td>
            <td><?php if (!$student['report_id']): ?><button form="<?= e($formId) ?>" class="button secondary">Simpan</button><?php else: ?><span class="badge gray">Terkunci</span><?php endif; ?></td>
        </tr><?php endwhile; ?>
        </tbody></table></div>
        <form method="post" class="form-actions"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="validate_class"><input type="hidden" name="return_tab" value="homeroom"><input type="hidden" name="class_id" value="<?= $classId ?>"><input type="hidden" name="academic_period" value="<?= e($period) ?>"><button class="button primary">Validasi seluruh kelas</button></form>
        </section>
    <?php endif; ?>
