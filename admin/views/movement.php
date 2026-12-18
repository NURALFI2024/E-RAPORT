    <?php
    $movementType = $tab === 'student-promotion' ? 'promotion' : 'transfer';
    $sourceClassId = (int) ($_GET['class_id'] ?? 0);
    $sourceGrade = 0;
    $__whileItems_0 = $classes;
    $__whileKeys_0 = array_keys($__whileItems_0);
    $__whileIndex_0 = -1;
    while (++$__whileIndex_0 < count($__whileKeys_0)) {
        $class = $__whileItems_0[$__whileKeys_0[$__whileIndex_0]];
        if ((int) $class['id'] === $sourceClassId) {
            $sourceGrade = (int) $class['grade_level'];
            break;
        }
    }
    $sourceGradeFilter = (string) ($_GET['source_grade_level'] ?? ($sourceGrade > 0 ? (string) $sourceGrade : 'all'));
    if (!in_array($sourceGradeFilter, ['all', '7', '8', '9'], true)) {
        $sourceGradeFilter = 'all';
    }
    if ($sourceClassId > 0 && $sourceGradeFilter !== 'all'
        && (int) $sourceGradeFilter !== $sourceGrade) {
        $sourceClassId = 0;
        $sourceGrade = 0;
    }
    $effectiveSourceGrade = $sourceGrade > 0 ? $sourceGrade : (int) $sourceGradeFilter;
    $defaultTargetGrade = $movementType === 'promotion'
        ? min(9, max(7, $effectiveSourceGrade > 0 ? $effectiveSourceGrade + 1 : 8))
        : ($effectiveSourceGrade > 0 ? $effectiveSourceGrade : 7);
    $targetGradeRaw = (string) ($_GET['target_grade_level'] ?? (string) $defaultTargetGrade);
    $targetGrade = in_array($targetGradeRaw, ['7', '8', '9'], true) ? (int) $targetGradeRaw : $defaultTargetGrade;
    $targetClassId = (int) ($_GET['target_class_id'] ?? 0);
    $selectedStudentId = (int) ($_GET['student_id'] ?? 0);
    $studentQuery = 'SELECT s.id, s.nis, s.nisn, s.full_name, s.gender, c.class_name, c.grade_level
                     FROM students s JOIN classes c ON c.id = s.class_id
                     WHERE s.status = \'active\'';
    if ($sourceClassId > 0) {
        $studentQuery .= ' AND c.id = ' . $sourceClassId;
    } else {
        $studentQuery .= ' AND 1 = 0';
    }
    $studentQuery .= ' ORDER BY c.grade_level, c.class_name, s.full_name';
    $movementStudents = $pdo->query($studentQuery)->fetchAll();
    // Kelas akhir (IX): tampilkan proses kelulusan. Di Pindah Kelas, pindah rombel tetap tersedia lewat mode=move.
    $isFinalClass = $sourceGrade === 9;
    $moveMode = $movementType === 'transfer' && ($_GET['mode'] ?? '') === 'move';
    $isGraduation = $isFinalClass && !$moveMode;
    $reportedStudentIds = [];
    $classAlumni = [];
    if ($isGraduation) {
        $reportStatement = $pdo->prepare('SELECT student_id FROM report_cards WHERE academic_period = :period');
        $reportStatement->execute(['period' => $activePeriod]);
        $reportedStudentIds = array_flip($reportStatement->fetchAll(PDO::FETCH_COLUMN));
        $alumniStatement = $pdo->prepare(
            'SELECT nis, nisn, full_name, graduation_year FROM students
             WHERE class_id = :class_id AND status = \'alumni\'
             ORDER BY graduation_year DESC, full_name'
        );
        $alumniStatement->execute(['class_id' => $sourceClassId]);
        $classAlumni = $alumniStatement->fetchAll();
    }
    $targetClasses = array_values(array_filter($classes, static function (array $class) use ($targetGrade): bool {
        return (int) $class['grade_level'] === $targetGrade;
    }));
    $targetClassExists = false;
    $__whileItems_1 = $targetClasses;
    $__whileKeys_1 = array_keys($__whileItems_1);
    $__whileIndex_1 = -1;
    while (++$__whileIndex_1 < count($__whileKeys_1)) {
        $class = $__whileItems_1[$__whileKeys_1[$__whileIndex_1]];
        if ((int) $class['id'] === $targetClassId) {
            $targetClassExists = true;
            break;
        }
    }
    if (!$targetClassExists) {
        $targetClassId = 0;
    }
    $targetStudents = [];
    if ($targetClassId > 0) {
        $targetStudentStatement = $pdo->prepare(
            'SELECT s.id, s.nis, s.nisn, s.full_name, s.gender
             FROM students s WHERE s.class_id = :class_id AND s.status = \'active\'
             ORDER BY s.full_name'
        );
        $targetStudentStatement->execute(['class_id' => $targetClassId]);
        $targetStudents = $targetStudentStatement->fetchAll();
    }
    ?>
    <div class="page-heading student-page-heading"><div><h2><?= $movementType === 'promotion' ? 'Kenaikan Kelas' : 'Pindah Kelas' ?></h2></div></div>
    <form method="get" class="student-movement-filters class-no-print">
        <input type="hidden" name="tab" value="<?= e($tab) ?>">
        <label>Tingkat asal<select name="source_grade_level"><option value="all" <?= $sourceGradeFilter === 'all' ? 'selected' : '' ?>>Pilih tingkat</option><?php $__whileItems_2 = $gradeLabels;
$__whileKeys_2 = array_keys($__whileItems_2);
$__whileIndex_2 = -1;
while (++$__whileIndex_2 < count($__whileKeys_2)):
    $gradeValue = $__whileKeys_2[$__whileIndex_2];
    $gradeLabel = $__whileItems_2[$__whileKeys_2[$__whileIndex_2]]; ?><option value="<?= $gradeValue ?>" <?= $sourceGradeFilter === (string) $gradeValue ? 'selected' : '' ?>><?= e($gradeLabel) ?></option><?php endwhile; ?></select></label>
        <label>Kelas asal<select name="class_id" data-source-grade-filter="source_grade_level"><option value="">Pilih kelas asal</option><?php $__whileItems_3 = $classes;
$__whileKeys_3 = array_keys($__whileItems_3);
$__whileIndex_3 = -1;
while (++$__whileIndex_3 < count($__whileKeys_3)):
    $class = $__whileItems_3[$__whileKeys_3[$__whileIndex_3]]; ?><option value="<?= (int) $class['id'] ?>" data-grade="<?= (int) $class['grade_level'] ?>" <?= (int) $class['id'] === $sourceClassId ? 'selected' : '' ?>><?= e($class['class_name']) ?></option><?php endwhile; ?></select></label>
        <?php if (!$isGraduation): ?><label>Tingkat tujuan<select name="target_grade_level"><?php $__whileItems_4 = $gradeLabels;
$__whileKeys_4 = array_keys($__whileItems_4);
$__whileIndex_4 = -1;
while (++$__whileIndex_4 < count($__whileKeys_4)):
    $gradeValue = $__whileKeys_4[$__whileIndex_4];
    $gradeLabel = $__whileItems_4[$__whileKeys_4[$__whileIndex_4]]; ?><option value="<?= $gradeValue ?>" <?= $targetGrade === $gradeValue ? 'selected' : '' ?>><?= e($gradeLabel) ?></option><?php endwhile; ?></select></label>
        <label>Kelas tujuan<select name="target_class_id"><option value="">Pilih kelas tujuan</option><?php $__whileItems_5 = $classes;
$__whileKeys_5 = array_keys($__whileItems_5);
$__whileIndex_5 = -1;
while (++$__whileIndex_5 < count($__whileKeys_5)):
    $class = $__whileItems_5[$__whileKeys_5[$__whileIndex_5]]; ?><option value="<?= (int) $class['id'] ?>" data-grade="<?= (int) $class['grade_level'] ?>" <?= (int) $class['id'] === $targetClassId ? 'selected' : '' ?>><?= e($class['class_name']) ?></option><?php endwhile; ?></select></label><?php endif; ?>
        <?php if ($moveMode): ?><input type="hidden" name="mode" value="move"><?php endif; ?>
        <input type="hidden" name="student_id" value="<?= $selectedStudentId ?>"><button class="button outline">Tampilkan</button>
    </form>
    <?php if ($isFinalClass && $movementType === 'transfer'): ?>
        <div class="student-mode-switch class-no-print">
            <a class="button <?= $isGraduation ? 'primary' : 'outline' ?>" href="index.php?tab=student-transfer&amp;class_id=<?= $sourceClassId ?>">Kelulusan (ke Alumni)</a>
            <a class="button <?= $moveMode ? 'primary' : 'outline' ?>" href="index.php?tab=student-transfer&amp;class_id=<?= $sourceClassId ?>&amp;mode=move">Pindah rombel IX</a>
        </div>
    <?php endif; ?>
    <?php if ($isGraduation): ?>
    <form method="post" class="student-movement-form" data-graduation-form>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="graduate_students"><input type="hidden" name="return_tab" value="<?= e($tab) ?>">
        <input type="hidden" name="source_class_id" value="<?= $sourceClassId ?>"><input type="hidden" name="return_class_id" value="<?= $sourceClassId ?>"><input type="hidden" name="return_source_grade_level" value="9">
        <div class="student-movement-grid">
            <section class="panel student-movement-panel">
                <div class="panel-head"><div><h3>Siswa Kelas Akhir (IX)</h3></div></div>
                <div class="class-table-tools student-table-tools class-no-print" data-table-tools="movement-source">
                    <div class="class-table-actions"><label>Show <select data-table-size="movement-source"><?php $__whileItems_6 = [10, 25, 50, 100];
$__whileKeys_6 = array_keys($__whileItems_6);
$__whileIndex_6 = -1;
while (++$__whileIndex_6 < count($__whileKeys_6)):
    $size = $__whileItems_6[$__whileKeys_6[$__whileIndex_6]]; ?><option value="<?= $size ?>"><?= $size ?></option><?php endwhile; ?></select> entries</label></div>
                    <label class="class-search">Search: <input type="search" data-table-search="movement-source" autocomplete="off"></label>
                </div>
                <label class="student-check-all"><input type="checkbox" data-graduate-all> Pilih semua siswa di kelas ini (<?= count($movementStudents) ?>)</label>
                <div class="table-wrap"><table class="subject-data-table student-compact-table" id="movement-source">
                    <thead><tr><th>Pilih</th><th>NISN</th><th>Nama</th><th>L/P</th><th>Rapor</th><th>Keterangan</th></tr></thead><tbody>
                    <?php $__whileItems_7 = $movementStudents;
$__whileKeys_7 = array_keys($__whileItems_7);
$__whileIndex_7 = -1;
while (++$__whileIndex_7 < count($__whileKeys_7)):
    $student = $__whileItems_7[$__whileKeys_7[$__whileIndex_7]]; ?><tr data-table-row><td><input type="checkbox" name="student_ids[]" value="<?= (int) $student['id'] ?>" aria-label="Pilih <?= e($student['full_name']) ?>" <?= (int) $student['id'] === $selectedStudentId ? 'checked' : '' ?>></td><td><?= e($student['nisn'] ?? $student['nis']) ?></td><td class="name-cell"><?= e($student['full_name']) ?></td><td><?= e($student['gender']) ?></td><td><?php if (isset($reportedStudentIds[$student['id']])): ?><span class="badge green">Terbit</span><?php else: ?><span class="badge amber">Belum</span><?php endif; ?></td><td><span class="badge gray" data-graduation-label>Belum diproses</span></td></tr><?php endwhile; ?>
                    <tr class="subject-empty-row" data-table-empty hidden><td colspan="6">Tidak ada siswa yang cocok.</td></tr>
                    <?php if ($movementStudents === []): ?><tr class="subject-empty-row"><td colspan="6">Tidak ada siswa aktif di kelas ini.</td></tr><?php endif; ?>
                    </tbody></table></div>
                <div class="class-table-footer class-no-print"><span data-table-status="movement-source" aria-live="polite"></span><nav class="class-pagination" data-table-pages="movement-source"></nav></div>
                <div class="student-attention"><b>Perhatikan:</b><p>Centang siswa yang dinyatakan <b>lulus</b>; yang tidak dicentang tetap di kelas IX. Terbitkan rapor lebih dulu (menu Kirim Nilai), karena rapor alumni tidak bisa diterbitkan lagi dan akun siswanya dinonaktifkan. Kolom Rapor mengacu pada periode <?= e($activePeriod ?: '-') ?>.</p></div>
            </section>
            <section class="panel student-movement-panel">
                <div class="panel-head"><div><h3>Keterangan Kelulusan</h3></div></div>
                <label class="student-target-period">Periode kelulusan<select name="academic_period" required data-graduation-period><?php $__whileItems_8 = $periods;
$__whileKeys_8 = array_keys($__whileItems_8);
$__whileIndex_8 = -1;
while (++$__whileIndex_8 < count($__whileKeys_8)):
    $periodOption = $__whileItems_8[$__whileKeys_8[$__whileIndex_8]]; ?><option value="<?= e($periodOption) ?>" data-year="<?= e(school_year_from_period($periodOption) ?? '') ?>" <?= $periodOption === $activePeriod ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endwhile; ?></select></label>
                <p class="student-movement-period">Masuk alumni tahun ajaran: <span data-graduation-year><?= e(school_year_from_period($activePeriod) ?? '-') ?></span></p>
                <label class="student-target-period">Catatan<input name="note" maxlength="200" placeholder="Opsional, mis. nomor SK kelulusan"></label>
                <div class="table-wrap"><table class="subject-data-table student-compact-table">
                    <thead><tr><th>NISN</th><th>Alumni dari kelas ini</th><th>Keterangan</th></tr></thead><tbody>
                    <?php $__whileItems_9 = $classAlumni;
$__whileKeys_9 = array_keys($__whileItems_9);
$__whileIndex_9 = -1;
while (++$__whileIndex_9 < count($__whileKeys_9)):
    $alumnus = $__whileItems_9[$__whileKeys_9[$__whileIndex_9]]; ?><tr><td><?= e($alumnus['nisn'] ?? $alumnus['nis']) ?></td><td class="name-cell"><?= e($alumnus['full_name']) ?></td><td><span class="badge green">Lulus · <?= e($alumnus['graduation_year']) ?></span></td></tr><?php endwhile; ?>
                    <?php if ($classAlumni === []): ?><tr class="subject-empty-row"><td colspan="3">Belum ada alumni dari kelas ini.</td></tr><?php endif; ?>
                    </tbody></table></div>
            </section>
        </div>
        <div class="form-actions"><button class="button primary" <?= $movementStudents === [] ? 'disabled' : '' ?>>Luluskan siswa terpilih</button></div>
    </form>
    <?php else: ?>
    <form method="post" class="student-movement-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="move_students"><input type="hidden" name="return_tab" value="<?= e($tab) ?>"><input type="hidden" name="movement_type" value="<?= e($movementType) ?>">
            <input type="hidden" name="source_class_id" value="<?= $sourceClassId ?>"><?php if ($moveMode): ?><input type="hidden" name="return_mode" value="move"><?php endif; ?>
            <input type="hidden" name="return_class_id" value="<?= $sourceClassId ?>"><input type="hidden" name="return_source_grade_level" value="<?= e($sourceGradeFilter) ?>"><input type="hidden" name="return_target_grade_level" value="<?= $targetGrade ?>"><input type="hidden" name="return_target_class_id" value="<?= $targetClassId ?>"><input type="hidden" name="return_student_id" value="<?= $selectedStudentId ?>">
            <div class="student-movement-grid">
                <section class="panel student-movement-panel">
                    <div class="panel-head"><div><h3><?= $movementType === 'promotion' ? 'Tahun Ajaran Asal' : 'Kelas Asal' ?></h3></div></div>
                    <p class="student-movement-period"><?= e($activePeriod ?: 'Periode belum diatur') ?></p>
                    <div class="class-table-tools student-table-tools class-no-print" data-table-tools="movement-source">
                        <div class="class-table-actions"><label>Show <select data-table-size="movement-source"><?php $__whileItems_10 = [10, 25, 50, 100];
$__whileKeys_10 = array_keys($__whileItems_10);
$__whileIndex_10 = -1;
while (++$__whileIndex_10 < count($__whileKeys_10)):
    $size = $__whileItems_10[$__whileKeys_10[$__whileIndex_10]]; ?><option value="<?= $size ?>"><?= $size ?></option><?php endwhile; ?></select> entries</label></div>
                        <label class="class-search">Search: <input type="search" data-table-search="movement-source" autocomplete="off"></label>
                    </div>
                    <div class="table-wrap"><table class="subject-data-table student-compact-table" id="movement-source">
                        <thead><tr><th>Pilih</th><th>NISN</th><th>Nama</th><th>L/P</th></tr></thead><tbody>
                        <?php $__whileItems_11 = $movementStudents;
$__whileKeys_11 = array_keys($__whileItems_11);
$__whileIndex_11 = -1;
while (++$__whileIndex_11 < count($__whileKeys_11)):
    $student = $__whileItems_11[$__whileKeys_11[$__whileIndex_11]]; ?><tr data-table-row><td><input type="checkbox" name="student_ids[]" value="<?= (int) $student['id'] ?>" aria-label="Pilih <?= e($student['full_name']) ?>" <?= (int) $student['id'] === $selectedStudentId ? 'checked' : '' ?>></td><td><?= e($student['nisn'] ?? $student['nis']) ?></td><td class="name-cell"><?= e($student['full_name']) ?></td><td><?= e($student['gender']) ?></td></tr><?php endwhile; ?>
                        <tr class="subject-empty-row" data-table-empty hidden><td colspan="4">Tidak ada siswa yang cocok.</td></tr>
                        <?php if ($movementStudents === []): ?><tr class="subject-empty-row"><td colspan="4">Pilih kelas asal untuk menampilkan siswa.</td></tr><?php endif; ?>
                        </tbody></table></div>
                    <div class="class-table-footer class-no-print"><span data-table-status="movement-source" aria-live="polite"></span><nav class="class-pagination" data-table-pages="movement-source"></nav></div>
                    <?php if ($movementType === 'promotion'): ?><div class="student-attention"><b>Perhatikan:</b><p>Pilih kelas asal dan siswa yang akan dinaikkan. Tujuan harus tingkat berikutnya.</p></div><?php endif; ?>
                </section>
                <section class="panel student-movement-panel">
                    <div class="panel-head"><div><h3><?= $movementType === 'promotion' ? 'Tahun Ajaran Tujuan' : 'Kelas Tujuan' ?></h3></div></div>
                    <label class="student-target-period">Periode<select name="academic_period" required><?php $__whileItems_12 = $periods;
$__whileKeys_12 = array_keys($__whileItems_12);
$__whileIndex_12 = -1;
while (++$__whileIndex_12 < count($__whileKeys_12)):
    $periodOption = $__whileItems_12[$__whileKeys_12[$__whileIndex_12]]; ?><option value="<?= e($periodOption) ?>" <?= $periodOption === $activePeriod ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endwhile; ?></select></label>
                    <label class="student-target-period">Catatan<input name="note" maxlength="255" placeholder="Opsional"></label>
                    <div class="class-table-tools student-table-tools class-no-print" data-table-tools="movement-target">
                        <div class="class-table-actions"><label>Show <select data-table-size="movement-target"><?php $__whileItems_13 = [10, 25, 50, 100];
$__whileKeys_13 = array_keys($__whileItems_13);
$__whileIndex_13 = -1;
while (++$__whileIndex_13 < count($__whileKeys_13)):
    $size = $__whileItems_13[$__whileKeys_13[$__whileIndex_13]]; ?><option value="<?= $size ?>"><?= $size ?></option><?php endwhile; ?></select> entries</label></div>
                        <label class="class-search">Search: <input type="search" data-table-search="movement-target" autocomplete="off"></label>
                    </div>
                    <div class="table-wrap"><table class="subject-data-table student-compact-table" id="movement-target">
                        <thead><tr><th>NISN</th><th>Nama</th><th>L/P</th></tr></thead><tbody>
                        <?php $__whileItems_14 = $targetStudents;
$__whileKeys_14 = array_keys($__whileItems_14);
$__whileIndex_14 = -1;
while (++$__whileIndex_14 < count($__whileKeys_14)):
    $student = $__whileItems_14[$__whileKeys_14[$__whileIndex_14]]; ?><tr data-table-row><td><?= e($student['nisn'] ?? $student['nis']) ?></td><td class="name-cell"><?= e($student['full_name']) ?></td><td><?= e($student['gender']) ?></td></tr><?php endwhile; ?>
                        <tr class="subject-empty-row" data-table-empty hidden><td colspan="3">Tidak ada siswa di kelas tujuan.</td></tr>
                        <?php if ($targetClassId === 0): ?><tr class="subject-empty-row"><td colspan="3">Pilih kelas tujuan untuk melihat daftar siswa.</td></tr><?php endif; ?>
                        </tbody></table></div>
                    <div class="class-table-footer class-no-print"><span data-table-status="movement-target" aria-live="polite"></span><nav class="class-pagination" data-table-pages="movement-target"></nav></div>
                    <?php if ($movementType === 'transfer'): ?><div class="student-attention"><b>Perhatikan:</b><p>Pilih kelas asal, siswa, dan kelas tujuan. Setiap mutasi disimpan dalam riwayat.</p></div><?php endif; ?>
                </section>
            </div>
            <label class="student-destination-select">Kelas tujuan<select name="destination_class_id" required><option value="">Pilih kelas tujuan</option><?php $__whileItems_15 = $targetClasses;
$__whileKeys_15 = array_keys($__whileItems_15);
$__whileIndex_15 = -1;
while (++$__whileIndex_15 < count($__whileKeys_15)):
    $class = $__whileItems_15[$__whileKeys_15[$__whileIndex_15]]; ?><option value="<?= (int) $class['id'] ?>" <?= (int) $class['id'] === $targetClassId ? 'selected' : '' ?>><?= e($class['class_name']) ?> · <?= e($gradeLabels[(int) $class['grade_level']] ?? $class['grade_level']) ?></option><?php endwhile; ?></select></label>
            <div class="form-actions"><button class="button primary"><?= $movementType === 'promotion' ? 'Naikkan siswa terpilih' : 'Pindahkan siswa terpilih' ?></button></div>
    </form>
    <?php endif; ?>
