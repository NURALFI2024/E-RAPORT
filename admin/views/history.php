    <?php
    $historySearch = trim((string) ($_GET['q'] ?? ''));
    $historyStudentId = (int) ($_GET['student_id'] ?? 0);
    $historyStudentSql = 'SELECT id, nis, nisn, full_name, gender, status FROM students';
    $historyStudentParams = [];
    if ($historySearch !== '') {
        $historyStudentSql .= ' WHERE nis LIKE :nis OR nisn LIKE :nisn OR full_name LIKE :name';
        $historyStudentParams = [
            'nis' => '%' . $historySearch . '%',
            'nisn' => '%' . $historySearch . '%',
            'name' => '%' . $historySearch . '%',
        ];
    }
    $historyStudentSql .= ' ORDER BY full_name LIMIT 200';
    $historyStudentStatement = $pdo->prepare($historyStudentSql);
    $historyStudentStatement->execute($historyStudentParams);
    $historyStudents = $historyStudentStatement->fetchAll();
    $selectedHistoryStudent = null;
    $__whileItems_0 = $historyStudents;
    $__whileKeys_0 = array_keys($__whileItems_0);
    $__whileIndex_0 = -1;
    while (++$__whileIndex_0 < count($__whileKeys_0)) {
        $historyStudent = $__whileItems_0[$__whileKeys_0[$__whileIndex_0]];
        if ((int) $historyStudent['id'] === $historyStudentId) {
            $selectedHistoryStudent = $historyStudent;
            break;
        }
    }
    if ($selectedHistoryStudent === null && $historySearch !== '' && count($historyStudents) === 1) {
        $selectedHistoryStudent = $historyStudents[0];
        $historyStudentId = (int) $selectedHistoryStudent['id'];
    }
    $movementRows = [];
    if ($selectedHistoryStudent !== null) {
        $movementStatement = $pdo->prepare(
            'SELECT m.movement_type, m.academic_period, m.note, m.created_at,
                    source_class.class_name AS from_class, destination_class.class_name AS to_class,
                    u.full_name AS operator_name
         FROM student_movements m
         LEFT JOIN classes source_class ON source_class.id = m.from_class_id
         LEFT JOIN classes destination_class ON destination_class.id = m.to_class_id
         LEFT JOIN users u ON u.id = m.changed_by
         WHERE m.student_id = :student_id
         ORDER BY m.created_at DESC, m.id DESC'
        );
        $movementStatement->execute(['student_id' => $historyStudentId]);
        $movementRows = $movementStatement->fetchAll();
    }
    ?>
    <div class="page-heading student-page-heading"><div><h2>Riwayat Siswa</h2></div></div>
    <form method="get" class="student-history-search"><input type="hidden" name="tab" value="student-history"><input name="q" value="<?= e($historySearch) ?>" placeholder="Masukkan NIS, NISN atau nama siswa ..." autocomplete="off"><button class="button primary">Cari</button></form>
    <div class="student-history-grid">
        <section class="panel student-history-panel"><div class="panel-head"><div><h3>Data Siswa</h3></div></div>
            <div class="class-table-tools student-table-tools class-no-print" data-table-tools="history-students"><div class="class-table-actions"><label>Show <select data-table-size="history-students"><?php $__whileItems_1 = [10, 25, 50, 100];
$__whileKeys_1 = array_keys($__whileItems_1);
$__whileIndex_1 = -1;
while (++$__whileIndex_1 < count($__whileKeys_1)):
    $size = $__whileItems_1[$__whileKeys_1[$__whileIndex_1]]; ?><option value="<?= $size ?>"><?= $size ?></option><?php endwhile; ?></select> entries</label></div><label class="class-search">Search: <input type="search" data-table-search="history-students" autocomplete="off"></label></div>
            <div class="table-wrap"><table class="subject-data-table student-compact-table" id="history-students"><thead><tr><th>NIS</th><th>NISN</th><th>Nama</th><th>L/P</th></tr></thead><tbody>
            <?php $__whileItems_2 = $historyStudents;
$__whileKeys_2 = array_keys($__whileItems_2);
$__whileIndex_2 = -1;
while (++$__whileIndex_2 < count($__whileKeys_2)):
    $student = $__whileItems_2[$__whileKeys_2[$__whileIndex_2]]; ?><tr data-table-row class="<?= (int) $student['id'] === $historyStudentId ? 'student-selected-row' : '' ?>"><td><a href="index.php?tab=student-history&amp;q=<?= rawurlencode($historySearch) ?>&amp;student_id=<?= (int) $student['id'] ?>"><?= e($student['nis']) ?></a></td><td><?= e($student['nisn'] ?? '-') ?></td><td class="name-cell"><?= e($student['full_name']) ?></td><td><?= e($student['gender']) ?></td></tr><?php endwhile; ?>
            <tr class="subject-empty-row" data-table-empty hidden><td colspan="4">Tidak ada siswa yang cocok.</td></tr>
            <?php if ($historyStudents === []): ?><tr class="subject-empty-row"><td colspan="4">Siswa tidak ditemukan.</td></tr><?php endif; ?>
            </tbody></table></div>
            <div class="class-table-footer class-no-print"><span data-table-status="history-students" aria-live="polite"></span><nav class="class-pagination" data-table-pages="history-students"></nav></div>
        </section>
        <section class="panel student-history-panel"><div class="panel-head"><div><h3>Data Riwayat<?= $selectedHistoryStudent ? ' · ' . e($selectedHistoryStudent['full_name']) : '' ?></h3></div></div>
            <div class="class-table-tools student-table-tools class-no-print" data-table-tools="history-movements"><div class="class-table-actions"><label>Show <select data-table-size="history-movements"><?php $__whileItems_3 = [10, 25, 50, 100];
$__whileKeys_3 = array_keys($__whileItems_3);
$__whileIndex_3 = -1;
while (++$__whileIndex_3 < count($__whileKeys_3)):
    $size = $__whileItems_3[$__whileKeys_3[$__whileIndex_3]]; ?><option value="<?= $size ?>"><?= $size ?></option><?php endwhile; ?></select> entries</label></div><label class="class-search">Search: <input type="search" data-table-search="history-movements" autocomplete="off"></label></div>
            <div class="table-wrap"><table class="subject-data-table student-compact-table" id="history-movements"><thead><tr><th>Tahun Ajaran</th><th>Semester</th><th>Kelas</th><th>Jenis</th></tr></thead><tbody>
            <?php $__whileItems_4 = $movementRows;
$__whileKeys_4 = array_keys($__whileItems_4);
$__whileIndex_4 = -1;
while (++$__whileIndex_4 < count($__whileKeys_4)):
    $row = $__whileItems_4[$__whileKeys_4[$__whileIndex_4]]; ?><?php $periodParts = explode(' - ', (string) $row['academic_period'], 2); ?>
                <tr data-table-row><td><?= e($periodParts[0] ?? $row['academic_period']) ?></td><td><?= e($periodParts[1] ?? '-') ?></td><td><?= e($row['to_class'] ?? $row['from_class'] ?? '-') ?></td><td><?= e(match ($row['movement_type']) { 'promotion' => 'Naik kelas', 'transfer' => 'Pindah kelas', default => 'Lulus' }) ?></td></tr>
            <?php endwhile; ?>
            <tr class="subject-empty-row" data-table-empty hidden><td colspan="4">Tidak ada riwayat siswa yang cocok.</td></tr>
            <?php if ($selectedHistoryStudent !== null && $movementRows === []): ?><tr class="subject-empty-row"><td colspan="4">Belum ada riwayat kelas untuk siswa ini.</td></tr><?php elseif ($selectedHistoryStudent === null): ?><tr class="subject-empty-row"><td colspan="4">Cari dan pilih siswa untuk melihat riwayatnya.</td></tr><?php endif; ?>
            </tbody></table></div>
            <div class="class-table-footer class-no-print"><span data-table-status="history-movements" aria-live="polite"></span><nav class="class-pagination" data-table-pages="history-movements"></nav></div>
        </section>
    </div>
