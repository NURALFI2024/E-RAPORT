    <?php
    $studentGradeFilter = (string) ($_GET['grade_level'] ?? 'all');
    if (!in_array($studentGradeFilter, ['all', '7', '8', '9'], true)) {
        $studentGradeFilter = 'all';
    }
    $studentClassFilter = (int) ($_GET['class_id'] ?? 0);
    $studentSql = 'SELECT s.id, s.user_id, s.nis, s.nisn, s.full_name, s.gender, s.birth_place, s.birth_date,
                          s.photo_path, s.class_id, s.status, c.class_name, c.grade_level, u.username, u.is_active
         FROM students s JOIN classes c ON c.id = s.class_id
         LEFT JOIN users u ON u.id = s.user_id
         WHERE s.status = \'active\'';
    $studentParams = [];
    if ($studentGradeFilter !== 'all') {
        $studentSql .= ' AND c.grade_level = :grade_level';
        $studentParams['grade_level'] = (int) $studentGradeFilter;
    }
    if ($studentClassFilter > 0) {
        $studentSql .= ' AND c.id = :class_id';
        $studentParams['class_id'] = $studentClassFilter;
    }
    $studentSql .= ' ORDER BY c.grade_level, c.class_name, s.full_name';
    $studentStatement = $pdo->prepare($studentSql);
    $studentStatement->execute($studentParams);
    $students = $studentStatement->fetchAll();
    ?>
    <div class="page-heading student-page-heading">
        <div><h2>Data Siswa</h2><p>Master Data · <?= count($students) ?> siswa aktif</p></div>
        <div class="class-management-actions">
            <button type="button" class="button primary" data-open-dialog="student-create-dialog">Tambah Siswa</button>
        </div>
    </div>
    <section class="panel student-table-panel">
        <div class="student-filters class-no-print">
            <label>Tingkat<select id="student-grade-filter" data-filter-class="student-class-filter">
                <option value="all" <?= $studentGradeFilter === 'all' ? 'selected' : '' ?>>Semua Tingkat</option>
                <?php $__whileItems_0 = $gradeLabels;
$__whileKeys_0 = array_keys($__whileItems_0);
$__whileIndex_0 = -1;
while (++$__whileIndex_0 < count($__whileKeys_0)):
    $gradeValue = $__whileKeys_0[$__whileIndex_0];
    $gradeLabel = $__whileItems_0[$__whileKeys_0[$__whileIndex_0]]; ?>
                    <option value="<?= $gradeValue ?>" <?= $studentGradeFilter === (string) $gradeValue ? 'selected' : '' ?>><?= e($gradeLabel) ?></option>
                <?php endwhile; ?>
            </select></label>
            <label>Kelas<select id="student-class-filter" data-filter-grade="student-grade-filter">
                <option value="all">Semua Kelas</option>
                <?php $__whileItems_1 = $classes;
$__whileKeys_1 = array_keys($__whileItems_1);
$__whileIndex_1 = -1;
while (++$__whileIndex_1 < count($__whileKeys_1)):
    $class = $__whileItems_1[$__whileKeys_1[$__whileIndex_1]]; ?>
                    <option value="<?= (int) $class['id'] ?>" data-grade="<?= (int) $class['grade_level'] ?>" <?= (int) $class['id'] === $studentClassFilter ? 'selected' : '' ?>><?= e($class['class_name']) ?></option>
                <?php endwhile; ?>
            </select></label>
            <button class="button outline" type="button" id="apply-student-filter">Tampilkan</button>
        </div>
        <div class="class-table-tools student-table-tools class-no-print" data-table-tools="student-data">
            <div class="class-table-actions">
                <button class="class-tool-button" type="button" data-table-copy="student-data">Copy</button>
                <button class="class-tool-button" type="button" data-table-print="student-data">Print</button>
                <button class="class-tool-button" type="button" data-table-export="student-data">Excel</button>
                <label>Show <select data-table-size="student-data"><?php $__whileItems_2 = [10, 25, 50, 100];
$__whileKeys_2 = array_keys($__whileItems_2);
$__whileIndex_2 = -1;
while (++$__whileIndex_2 < count($__whileKeys_2)):
    $size = $__whileItems_2[$__whileKeys_2[$__whileIndex_2]]; ?><option value="<?= $size ?>"><?= $size ?></option><?php endwhile; ?></select> entries</label>
            </div>
            <label class="class-search">Search: <input type="search" data-table-search="student-data" autocomplete="off"></label>
        </div>
        <div class="table-wrap"><table class="subject-data-table student-data-table" id="student-data">
            <thead><tr>
                <th scope="col" data-sort-column="0" aria-sort="none" tabindex="0">No</th>
                <th scope="col" data-sort-column="1" aria-sort="none" tabindex="0">Foto</th>
                <th scope="col" data-sort-column="2" aria-sort="none" tabindex="0">NIS</th>
                <th scope="col" data-sort-column="3" aria-sort="none" tabindex="0">NISN</th>
                <th scope="col" data-sort-column="4" aria-sort="none" tabindex="0">Nama</th>
                <th scope="col" data-sort-column="5" aria-sort="none" tabindex="0">L/P</th>
                <th scope="col" data-sort-column="6" aria-sort="none" tabindex="0">TTL</th>
                <th scope="col" data-sort-column="7" aria-sort="none" tabindex="0">Password</th>
                <th scope="col" data-sort-column="8" aria-sort="none" tabindex="0">Status</th>
                <th scope="col">Aksi</th>
            </tr></thead><tbody>
            <?php $__whileItems_3 = $students;
$__whileKeys_3 = array_keys($__whileItems_3);
$__whileIndex_3 = -1;
while (++$__whileIndex_3 < count($__whileKeys_3)):
    $index = $__whileKeys_3[$__whileIndex_3];
    $student = $__whileItems_3[$__whileKeys_3[$__whileIndex_3]]; ?>
                <?php $studentPhoto = student_profile_photo_url(
                    is_string($student['photo_path']) ? $student['photo_path'] : null,
                    (string) $student['gender']
                ); ?>
                <tr data-table-row>
                    <td data-row-number><?= $index + 1 ?></td>
                    <td><?php if ($studentPhoto !== null): ?><img class="student-table-photo" src="<?= e($studentPhoto) ?>" alt="Foto <?= e($student['full_name']) ?>"><?php else: ?><span class="student-photo-placeholder" aria-label="Foto belum tersedia"></span><?php endif; ?></td>
                    <td><?= e($student['nis']) ?></td><td><?= e($student['nisn'] ?? '-') ?></td>
                    <td class="name-cell"><?= e($student['full_name']) ?></td><td><?= e($student['gender']) ?></td>
                    <td><?= e(teacher_birth_label((string) $student['birth_place'], $student['birth_date'] !== null ? (string) $student['birth_date'] : null)) ?></td>
                    <td data-export-value="••••••••"><span class="student-password-mask" aria-label="Kata sandi tersimpan sebagai hash">••••••••</span></td>
                    <td><span class="badge <?= (int) ($student['is_active'] ?? 0) === 1 ? 'green' : 'amber' ?>"><?= (int) ($student['is_active'] ?? 0) === 1 ? 'Aktif' : 'Akun nonaktif' ?></span></td>
                    <td><div class="student-row-actions">
                        <button type="button" class="student-edit-button" data-open-dialog="student-edit-<?= (int) $student['id'] ?>">Edit</button>
                        <a class="student-move-button" href="index.php?tab=student-transfer&amp;class_id=<?= (int) $student['class_id'] ?>&amp;student_id=<?= (int) $student['id'] ?>">Mutasi</a>
                        <form method="post" onsubmit="return confirm('Hapus data siswa ini? Siswa yang sudah memiliki riwayat akademik tidak dapat dihapus.')">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="delete_student">
                            <input type="hidden" name="return_tab" value="students">
                            <input type="hidden" name="student_id" value="<?= (int) $student['id'] ?>">
                            <button type="submit" class="student-delete-button">Hapus</button>
                        </form>
                    </div></td>
                </tr>
            <?php endwhile; ?>
            <tr class="subject-empty-row" data-table-empty hidden><td colspan="10">Tidak ada data siswa yang sesuai.</td></tr>
            </tbody>
        </table></div>
        <div class="class-table-footer class-no-print">
            <span data-table-status="student-data" aria-live="polite"></span>
            <nav class="class-pagination" data-table-pages="student-data" aria-label="Navigasi daftar siswa"></nav>
        </div>
    </section>
    <dialog class="class-dialog student-dialog" id="student-create-dialog">
        <div class="class-dialog-head"><div><h3>Tambah Siswa</h3><p>Buat data siswa dan akun rapor lokal.</p></div><button type="button" class="student-dialog-close" data-close-student-dialog>×</button></div>
        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="create_student"><input type="hidden" name="return_tab" value="students">
            <input type="hidden" name="return_grade_level" value="<?= e($studentGradeFilter) ?>"><input type="hidden" name="return_class_id" value="<?= $studentClassFilter ?>">
            <div class="form-grid">
                <label>Nama lengkap<input name="full_name" maxlength="120" required></label>
                <label>NIS<input name="nis" maxlength="30" required></label>
                <label>NISN<input name="nisn" maxlength="30"></label>
                <label>Jenis kelamin<select name="gender"><option value="L">Laki-laki</option><option value="P">Perempuan</option></select></label>
                <label>Tempat lahir<input name="birth_place" maxlength="100"></label>
                <label>Tanggal lahir<input type="date" name="birth_date"></label>
                <label>Rombongan belajar<select name="class_id" required><option value="">Pilih kelas</option><?php $__whileItems_4 = $classes;
$__whileKeys_4 = array_keys($__whileItems_4);
$__whileIndex_4 = -1;
while (++$__whileIndex_4 < count($__whileKeys_4)):
    $class = $__whileItems_4[$__whileKeys_4[$__whileIndex_4]]; ?><option value="<?= (int) $class['id'] ?>"><?= e($class['class_name']) ?> · Tingkat <?= e($gradeLabels[(int) $class['grade_level']] ?? $class['grade_level']) ?></option><?php endwhile; ?></select></label>
                <label>Foto (JPG/PNG/WebP, maks. 2 MB)<input type="file" name="student_photo" accept="image/jpeg,image/png,image/webp"></label>
                <label>Nama pengguna<input name="username" maxlength="40" autocomplete="username" required></label>
                <label>Kata sandi awal<input type="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
            </div>
            <div class="form-actions"><button class="button primary">Simpan siswa</button><button type="button" class="button outline" data-close-student-dialog>Batal</button></div>
        </form>
    </dialog>
    <?php $__whileItems_5 = $students;
$__whileKeys_5 = array_keys($__whileItems_5);
$__whileIndex_5 = -1;
while (++$__whileIndex_5 < count($__whileKeys_5)):
    $student = $__whileItems_5[$__whileKeys_5[$__whileIndex_5]]; ?>
        <?php $studentPhoto = student_profile_photo_url(
            is_string($student['photo_path']) ? $student['photo_path'] : null,
            (string) $student['gender']
        ); ?>
        <dialog class="class-dialog student-dialog" id="student-edit-<?= (int) $student['id'] ?>">
            <div class="class-dialog-head"><div><h3>Edit Data Siswa</h3><p>Perbarui profil dan akun siswa.</p></div><button type="button" class="student-dialog-close" data-close-student-dialog>×</button></div>
            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="update_student"><input type="hidden" name="return_tab" value="students"><input type="hidden" name="student_id" value="<?= (int) $student['id'] ?>">
                <input type="hidden" name="return_grade_level" value="<?= e($studentGradeFilter) ?>"><input type="hidden" name="return_class_id" value="<?= $studentClassFilter ?>">
                <div class="student-edit-layout"><div class="student-edit-photo">
                    <?php if ($studentPhoto !== null): ?><img class="student-table-photo" src="<?= e($studentPhoto) ?>" alt="Foto <?= e($student['full_name']) ?>"><?php else: ?><span class="student-photo-placeholder"></span><?php endif; ?>
                    <label>Ganti foto<input type="file" name="student_photo" accept="image/jpeg,image/png,image/webp"></label>
                </div><div class="form-grid">
                    <label>Nama lengkap<input name="full_name" maxlength="120" value="<?= e($student['full_name']) ?>" required></label>
                    <label>NIS<input name="nis" maxlength="30" value="<?= e($student['nis']) ?>" required></label>
                    <label>NISN<input name="nisn" maxlength="30" value="<?= e($student['nisn'] ?? '') ?>"></label>
                    <?php if ($student['user_id'] !== null): ?><label>Nama pengguna<input name="username" maxlength="40" value="<?= e($student['username']) ?>" required></label><?php endif; ?>
                    <label>Jenis kelamin<select name="gender"><option value="L" <?= $student['gender'] === 'L' ? 'selected' : '' ?>>Laki-laki</option><option value="P" <?= $student['gender'] === 'P' ? 'selected' : '' ?>>Perempuan</option></select></label>
                    <label>Tempat lahir<input name="birth_place" maxlength="100" value="<?= e($student['birth_place']) ?>"></label>
                    <label>Tanggal lahir<input type="date" name="birth_date" value="<?= e($student['birth_date'] ?? '') ?>"></label>
                    <label class="span-2">Kata sandi baru (opsional)<input type="password" name="new_password" minlength="8" maxlength="72" autocomplete="new-password"></label>
                </div></div>
                <div class="form-actions"><button class="button primary">Simpan perubahan</button><button type="button" class="button outline" data-close-student-dialog>Batal</button></div>
            </form>
        </dialog>
    <?php endwhile; ?>
