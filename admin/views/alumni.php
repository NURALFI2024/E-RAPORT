    <?php
    $gradeNineStudents = $pdo->query(
        'SELECT s.id, s.nis, s.nisn, s.full_name, s.gender, s.birth_place, s.birth_date, c.class_name
         FROM students s JOIN classes c ON c.id = s.class_id
         WHERE s.status = \'active\' AND c.grade_level = 9
         ORDER BY c.class_name, s.full_name'
    )->fetchAll();
    $alumniRows = $pdo->query(
        'SELECT s.id, s.nis, s.nisn, s.full_name, s.gender, s.birth_place, s.birth_date,
                s.photo_path, s.graduation_year, c.class_name
         FROM students s JOIN classes c ON c.id = s.class_id
         WHERE s.status = \'alumni\' ORDER BY s.graduation_year DESC, s.full_name'
    )->fetchAll();
    $alumniYears = array_values(array_unique(array_filter(array_column($alumniRows, 'graduation_year'))));
    $alumniYear = (string) ($_GET['year'] ?? '');
    if (in_array($alumniYear, $alumniYears, true)) {
        $alumniRows = array_values(array_filter($alumniRows, static function (array $row) use ($alumniYear): bool {
            return $row['graduation_year'] === $alumniYear;
        }));
    } else {
        $alumniYear = '';
    }
    ?>
    <div class="page-heading student-page-heading"><div><h2>Data Alumni Madrasah</h2></div><button type="button" class="button primary" data-open-dialog="graduate-students-dialog">Proses Kelulusan</button></div>
    <form method="get" class="student-alumni-filter class-no-print"><input type="hidden" name="tab" value="student-alumni"><label>Tahun ajaran kelulusan<select name="year" onchange="this.form.submit()"><option value="">Semua tahun</option><?php $__whileItems_0 = $alumniYears;
$__whileKeys_0 = array_keys($__whileItems_0);
$__whileIndex_0 = -1;
while (++$__whileIndex_0 < count($__whileKeys_0)):
    $year = $__whileItems_0[$__whileKeys_0[$__whileIndex_0]]; ?><option value="<?= e($year) ?>" <?= $year === $alumniYear ? 'selected' : '' ?>><?= e($year) ?></option><?php endwhile; ?></select></label></form>
    <section class="panel student-table-panel">
        <div class="class-table-tools student-table-tools class-no-print" data-table-tools="alumni-data">
            <div class="class-table-actions"><button class="class-tool-button" type="button" data-table-copy="alumni-data">Copy</button><button class="class-tool-button" type="button" data-table-print="alumni-data">Print</button><button class="class-tool-button" type="button" data-table-export="alumni-data">Excel</button><label>Show <select data-table-size="alumni-data"><?php $__whileItems_1 = [10, 25, 50, 100];
$__whileKeys_1 = array_keys($__whileItems_1);
$__whileIndex_1 = -1;
while (++$__whileIndex_1 < count($__whileKeys_1)):
    $size = $__whileItems_1[$__whileKeys_1[$__whileIndex_1]]; ?><option value="<?= $size ?>"><?= $size ?></option><?php endwhile; ?></select> entries</label></div>
            <label class="class-search">Search: <input type="search" data-table-search="alumni-data" autocomplete="off"></label>
        </div>
        <div class="table-wrap"><table class="subject-data-table student-data-table" id="alumni-data">
            <thead><tr><th>No</th><th>Foto</th><th>NIS</th><th>NISN</th><th>Nama</th><th>L/P</th><th>TTL</th><th>Kelas Akhir</th><th>Keterangan</th><th>Aksi</th></tr></thead><tbody>
            <?php $alumniIndex = 0; while ($alumniIndex < count($alumniRows)): ?><?php $alumni = $alumniRows[$alumniIndex]; $alumniPhoto = student_profile_photo_url(
                is_string($alumni['photo_path']) ? $alumni['photo_path'] : null,
                (string) $alumni['gender']
            ); ?>
                <tr data-table-row><td data-row-number><?= $alumniIndex + 1 ?></td><td><?php if ($alumniPhoto !== null): ?><img class="student-table-photo" src="<?= e($alumniPhoto) ?>" alt="Foto <?= e($alumni['full_name']) ?>"><?php else: ?><span class="student-photo-placeholder"></span><?php endif; ?></td><td><?= e($alumni['nis']) ?></td><td><?= e($alumni['nisn'] ?? '-') ?></td><td class="name-cell"><?= e($alumni['full_name']) ?></td><td><?= e($alumni['gender']) ?></td><td><?= e(teacher_birth_label((string) $alumni['birth_place'], $alumni['birth_date'] !== null ? (string) $alumni['birth_date'] : null)) ?></td><td><?= e($alumni['class_name']) ?></td><td><span class="badge green">Lulus · <?= e($alumni['graduation_year']) ?></span></td><td><a class="student-edit-button" href="index.php?tab=student-history&amp;q=<?= rawurlencode((string) $alumni['nis']) ?>">Riwayat</a></td></tr>
            <?php $alumniIndex++; endwhile; ?>
            <tr class="subject-empty-row" data-table-empty hidden><td colspan="10">Tidak ada alumni yang sesuai.</td></tr>
            </tbody></table></div>
        <div class="class-table-footer class-no-print"><span data-table-status="alumni-data" aria-live="polite"></span><nav class="class-pagination" data-table-pages="alumni-data"></nav></div>
    </section>
    <dialog class="class-dialog student-dialog" id="graduate-students-dialog">
        <div class="class-dialog-head"><div><h3>Proses Kelulusan</h3><p>Pilih siswa aktif kelas IX untuk dipindahkan ke Data Alumni.</p></div><button type="button" class="student-dialog-close" data-close-student-dialog>×</button></div>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="graduate_students"><input type="hidden" name="return_tab" value="student-alumni">
            <div class="form-grid"><label>Periode kelulusan (tahun alumni mengikuti periode ini)<select name="academic_period" required><?php $__whileItems_2 = $periods;
$__whileKeys_2 = array_keys($__whileItems_2);
$__whileIndex_2 = -1;
while (++$__whileIndex_2 < count($__whileKeys_2)):
    $periodOption = $__whileItems_2[$__whileKeys_2[$__whileIndex_2]]; ?><option value="<?= e($periodOption) ?>" <?= $periodOption === $activePeriod ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endwhile; ?></select></label></div>
            <div class="table-wrap student-graduation-table"><table class="subject-data-table"><thead><tr><th>Pilih</th><th>NIS</th><th>Nama</th><th>Kelas</th></tr></thead><tbody>
            <?php $__whileItems_3 = $gradeNineStudents;
$__whileKeys_3 = array_keys($__whileItems_3);
$__whileIndex_3 = -1;
while (++$__whileIndex_3 < count($__whileKeys_3)):
    $student = $__whileItems_3[$__whileKeys_3[$__whileIndex_3]]; ?><tr><td><input type="checkbox" name="student_ids[]" value="<?= (int) $student['id'] ?>" aria-label="Pilih <?= e($student['full_name']) ?>"></td><td><?= e($student['nis']) ?></td><td><?= e($student['full_name']) ?></td><td><?= e($student['class_name']) ?></td></tr><?php endwhile; ?>
            <?php if ($gradeNineStudents === []): ?><tr><td colspan="4" class="empty-state">Tidak ada siswa aktif kelas IX.</td></tr><?php endif; ?>
            </tbody></table></div>
            <div class="form-actions"><button class="button primary" onclick="return confirm('Arsipkan siswa terpilih sebagai alumni?')">Arsipkan sebagai alumni</button></div>
        </form>
    </dialog>
