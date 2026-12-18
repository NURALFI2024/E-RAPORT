    <section class="panel class-management-panel">
        <div class="class-management-heading">
            <div><h2>Data Kelas</h2><p>Master Data</p></div>
            <div class="class-management-actions class-no-print">
                <button class="button class-add-button" id="open-create-class" type="button">+ Tambah</button>
                <button class="button class-bulk-button" id="open-bulk-class" type="button">+ Tambah Sekaligus</button>
            </div>
        </div>
        <div class="class-grade-filter class-no-print">
            <label for="class-grade-filter">Tingkat</label>
            <select id="class-grade-filter">
                <option value="all" <?= $selectedClassGrade === 'all' ? 'selected' : '' ?>>Semua</option>
                <?php $__whileItems_0 = $gradeLabels;
$__whileKeys_0 = array_keys($__whileItems_0);
$__whileIndex_0 = -1;
while (++$__whileIndex_0 < count($__whileKeys_0)):
    $gradeValue = $__whileKeys_0[$__whileIndex_0];
    $gradeLabel = $__whileItems_0[$__whileKeys_0[$__whileIndex_0]]; ?>
                    <option value="<?= $gradeValue ?>" <?= $selectedClassGrade === (string) $gradeValue ? 'selected' : '' ?>><?= e($gradeLabel) ?></option>
                <?php endwhile; ?>
            </select>
        </div>
        <div class="class-table-tools class-no-print">
            <div class="class-table-actions">
                <button class="class-tool-button" id="copy-classes" type="button">Copy</button>
                <button class="class-tool-button" id="print-classes" type="button">Print</button>
                <button class="class-tool-button" id="export-classes" type="button">Excel</button>
                <label>Show
                    <select id="class-page-size">
                        <?php $__whileItems_1 = [10, 25, 50, 100];
$__whileKeys_1 = array_keys($__whileItems_1);
$__whileIndex_1 = -1;
while (++$__whileIndex_1 < count($__whileKeys_1)):
    $pageSize = $__whileItems_1[$__whileKeys_1[$__whileIndex_1]]; ?>
                            <option value="<?= $pageSize ?>"><?= $pageSize ?></option>
                        <?php endwhile; ?>
                    </select>
                    entries
                </label>
            </div>
            <label class="class-search">Search:
                <input id="class-search" type="search" autocomplete="off">
            </label>
        </div>
        <div class="table-wrap">
            <table class="class-data-table" id="class-data-table">
                <thead><tr><th>No</th><th>Nama Kelas</th><th>Jumlah Siswa</th><th>Wali Kelas</th><th>Tingkat</th><th>Jurusan</th><th>Jenis</th><th>Kurikulum</th><th>Aksi</th></tr></thead>
                <tbody>
                    <?php $__whileItems_2 = $classRows;
$__whileKeys_2 = array_keys($__whileItems_2);
$__whileIndex_2 = -1;
while (++$__whileIndex_2 < count($__whileKeys_2)):
    $class = $__whileItems_2[$__whileKeys_2[$__whileIndex_2]]; ?>
                        <?php $curriculumLabel = $class['curriculum'] === 'Kurikulum Merdeka' ? 'Kurmer' : ($class['curriculum'] === 'Kurikulum 2013' ? 'K13' : $class['curriculum']); ?>
                        <tr data-class-row data-grade-level="<?= (int) $class['grade_level'] ?>">
                            <td data-row-number></td>
                            <td class="name-cell"><?= e($class['class_name']) ?></td>
                            <td><?= (int) $class['students'] ?></td>
                            <td><?= e($class['homeroom_name'] ?? 'Belum ditentukan') ?></td>
                            <td><?= e($gradeLabels[(int) $class['grade_level']] ?? (string) $class['grade_level']) ?></td>
                            <td><?= e($class['major']) ?></td>
                            <td><?= e($class['class_type']) ?></td>
                            <td><?= e($curriculumLabel) ?></td>
                            <td><a class="button class-edit-button" href="index.php?tab=classes&amp;edit_class_id=<?= (int) $class['id'] ?>">✎ Edit</a></td>
                        </tr>
                    <?php endwhile; ?>
                    <tr class="class-empty-row" id="class-empty-row" hidden><td colspan="9">Tidak ada data kelas.</td></tr>
                </tbody>
            </table>
        </div>
        <div class="class-table-footer class-no-print">
            <span id="class-table-status" aria-live="polite"></span>
            <nav class="class-pagination" aria-label="Navigasi halaman tabel kelas">
                <button type="button" data-page="first">First</button>
                <button type="button" data-page="previous">Previous</button>
                <span id="class-current-page">1</span>
                <button type="button" data-page="next">Next</button>
                <button type="button" data-page="last">Last</button>
            </nav>
        </div>
    </section>

    <dialog class="class-dialog" id="create-class-dialog" aria-labelledby="create-class-title">
        <div class="class-dialog-head"><div><h3 id="create-class-title">Tambah Kelas</h3><p>Isi data rombongan belajar.</p></div><button class="button outline" type="button" data-close-class-dialog>Tutup</button></div>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="create_class"><input type="hidden" name="return_tab" value="classes">
            <div class="form-grid">
                <label>Nama kelas<input name="class_name" maxlength="30" placeholder="VII-D" required></label>
                <label>Tingkat<select name="grade_level"><?php $__whileItems_3 = $gradeLabels;
$__whileKeys_3 = array_keys($__whileItems_3);
$__whileIndex_3 = -1;
while (++$__whileIndex_3 < count($__whileKeys_3)):
    $gradeValue = $__whileKeys_3[$__whileIndex_3];
    $gradeLabel = $__whileItems_3[$__whileKeys_3[$__whileIndex_3]]; ?><option value="<?= $gradeValue ?>"><?= e($gradeLabel) ?></option><?php endwhile; ?></select></label>
                <label>Jurusan<input name="major" maxlength="100" value="UMUM" required></label>
                <label>Jenis<select name="class_type"><option>Reguler</option></select></label>
                <label>Kurikulum<select name="curriculum"><?php $__whileItems_4 = curriculum_options();
$__whileKeys_4 = array_keys($__whileItems_4);
$__whileIndex_4 = -1;
while (++$__whileIndex_4 < count($__whileKeys_4)):
    $curriculumOption = $__whileItems_4[$__whileKeys_4[$__whileIndex_4]]; ?><option value="<?= e($curriculumOption) ?>" <?= $activeCurriculum === $curriculumOption ? 'selected' : '' ?>><?= e($curriculumOption) ?></option><?php endwhile; ?></select></label>
            </div>
            <div class="form-actions"><button class="button primary">Tambah kelas</button><button class="button outline" type="button" data-close-class-dialog>Batal</button></div>
        </form>
    </dialog>

    <dialog class="class-dialog" id="bulk-class-dialog" aria-labelledby="bulk-class-title">
        <div class="class-dialog-head"><div><h3 id="bulk-class-title">Tambah Kelas Sekaligus</h3><p>Rentang rombel dibuat dalam satu proses.</p></div><button class="button outline" type="button" data-close-class-dialog>Tutup</button></div>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="create_classes_bulk"><input type="hidden" name="return_tab" value="classes">
            <div class="form-grid">
                <label>Tingkat<select name="grade_level"><?php $__whileItems_5 = $gradeLabels;
$__whileKeys_5 = array_keys($__whileItems_5);
$__whileIndex_5 = -1;
while (++$__whileIndex_5 < count($__whileKeys_5)):
    $gradeValue = $__whileKeys_5[$__whileIndex_5];
    $gradeLabel = $__whileItems_5[$__whileKeys_5[$__whileIndex_5]]; ?><option value="<?= $gradeValue ?>"><?= e($gradeLabel) ?></option><?php endwhile; ?></select></label>
                <label>Rombel pertama<input name="first_section" maxlength="1" pattern="[A-Za-z]" placeholder="A" required></label>
                <label>Rombel terakhir<input name="last_section" maxlength="1" pattern="[A-Za-z]" placeholder="D" required></label>
                <label>Jurusan<input name="major" maxlength="100" value="UMUM" required></label>
                <label>Jenis<select name="class_type"><option>Reguler</option></select></label>
                <label>Kurikulum<select name="curriculum"><?php $__whileItems_6 = curriculum_options();
$__whileKeys_6 = array_keys($__whileItems_6);
$__whileIndex_6 = -1;
while (++$__whileIndex_6 < count($__whileKeys_6)):
    $curriculumOption = $__whileItems_6[$__whileKeys_6[$__whileIndex_6]]; ?><option value="<?= e($curriculumOption) ?>" <?= $activeCurriculum === $curriculumOption ? 'selected' : '' ?>><?= e($curriculumOption) ?></option><?php endwhile; ?></select></label>
            </div>
            <div class="form-actions"><button class="button primary">Buat rentang kelas</button><button class="button outline" type="button" data-close-class-dialog>Batal</button></div>
        </form>
    </dialog>

    <?php if ($classToEdit): ?>
        <dialog class="class-dialog" id="edit-class-dialog" aria-labelledby="edit-class-title">
            <div class="class-dialog-head"><div><h3 id="edit-class-title">Edit Data Kelas</h3><p>Perbarui data rombongan belajar.</p></div><a class="button outline" href="index.php?tab=classes">Tutup</a></div>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="update_class"><input type="hidden" name="return_tab" value="classes"><input type="hidden" name="class_id" value="<?= (int) $classToEdit['id'] ?>">
                <div class="form-grid">
                    <label>Nama kelas<input name="class_name" maxlength="30" required value="<?= e($classToEdit['class_name']) ?>"></label>
                    <label>Tingkat<select name="grade_level"><?php $__whileItems_7 = $gradeLabels;
$__whileKeys_7 = array_keys($__whileItems_7);
$__whileIndex_7 = -1;
while (++$__whileIndex_7 < count($__whileKeys_7)):
    $gradeValue = $__whileKeys_7[$__whileIndex_7];
    $gradeLabel = $__whileItems_7[$__whileKeys_7[$__whileIndex_7]]; ?><option value="<?= $gradeValue ?>" <?= (int) $classToEdit['grade_level'] === $gradeValue ? 'selected' : '' ?>><?= e($gradeLabel) ?></option><?php endwhile; ?></select></label>
                    <label>Wali kelas<select name="teacher_id"><option value="0">Belum ditentukan</option><?php $__whileItems_8 = $teachers;
$__whileKeys_8 = array_keys($__whileItems_8);
$__whileIndex_8 = -1;
while (++$__whileIndex_8 < count($__whileKeys_8)):
    $teacher = $__whileItems_8[$__whileKeys_8[$__whileIndex_8]]; ?><option value="<?= (int) $teacher['id'] ?>" <?= (int) $classToEdit['homeroom_id'] === (int) $teacher['id'] ? 'selected' : '' ?>><?= e($teacher['full_name']) ?></option><?php endwhile; ?></select></label>
                    <label>Jurusan<input name="major" maxlength="100" required value="<?= e($classToEdit['major']) ?>"></label>
                    <label>Jenis<select name="class_type"><option>Reguler</option></select></label>
                    <label>Kurikulum<select name="curriculum"><?php $__whileItems_9 = curriculum_options();
$__whileKeys_9 = array_keys($__whileItems_9);
$__whileIndex_9 = -1;
while (++$__whileIndex_9 < count($__whileKeys_9)):
    $curriculumOption = $__whileItems_9[$__whileKeys_9[$__whileIndex_9]]; ?><option value="<?= e($curriculumOption) ?>" <?= $classToEdit['curriculum'] === $curriculumOption ? 'selected' : '' ?>><?= e($curriculumOption) ?></option><?php endwhile; ?></select></label>
                </div>
                <div class="form-actions"><button class="button primary">Simpan perubahan</button><a class="button outline" href="index.php?tab=classes">Batal</a></div>
            </form>
        </dialog>
    <?php endif; ?>
    <script>
        (function () {
            var createDialog = document.getElementById('create-class-dialog');
            var bulkDialog = document.getElementById('bulk-class-dialog');
            var editDialog = document.getElementById('edit-class-dialog');
            var createButton = document.getElementById('open-create-class');
            var bulkButton = document.getElementById('open-bulk-class');
            var closeButtons = document.querySelectorAll('[data-close-class-dialog]');
            if (createButton && createDialog) createButton.addEventListener('click', function () { createDialog.showModal(); });
            if (bulkButton && bulkDialog) bulkButton.addEventListener('click', function () { bulkDialog.showModal(); });
            closeButtons.forEach(function (button) {
                button.addEventListener('click', function () {
                    var dialog = button.closest('dialog');
                    if (dialog) dialog.close();
                });
            });
            [createDialog, bulkDialog, editDialog].forEach(function (dialog) {
                if (!dialog) return;
                dialog.addEventListener('click', function (event) {
                    if (event.target === dialog) dialog.close();
                });
            });
            if (editDialog) editDialog.showModal();

            var table = document.getElementById('class-data-table');
            var gradeFilter = document.getElementById('class-grade-filter');
            var search = document.getElementById('class-search');
            var pageSize = document.getElementById('class-page-size');
            var status = document.getElementById('class-table-status');
            var pageLabel = document.getElementById('class-current-page');
            var emptyRow = document.getElementById('class-empty-row');
            if (!table || !gradeFilter || !search || !pageSize || !status || !pageLabel || !emptyRow) return;
            var rows = Array.prototype.slice.call(table.querySelectorAll('[data-class-row]'));
            var currentPage = 1;
            function matchingRows() {
                var term = search.value.trim().toLocaleLowerCase();
                return rows.filter(function (row) {
                    var matchesGrade = gradeFilter.value === 'all' || row.getAttribute('data-grade-level') === gradeFilter.value;
                    return matchesGrade && row.textContent.toLocaleLowerCase().includes(term);
                });
            }
            function renderTable() {
                var matches = matchingRows();
                var size = parseInt(pageSize.value, 10) || 10;
                var pageCount = Math.max(1, Math.ceil(matches.length / size));
                currentPage = Math.min(currentPage, pageCount);
                var firstIndex = (currentPage - 1) * size;
                rows.forEach(function (row) { row.hidden = true; });
                matches.slice(firstIndex, firstIndex + size).forEach(function (row, index) {
                    row.hidden = false;
                    row.querySelector('[data-row-number]').textContent = String(firstIndex + index + 1);
                });
                emptyRow.hidden = matches.length > 0;
                status.textContent = matches.length
                    ? 'Showing ' + (firstIndex + 1) + ' to ' + Math.min(firstIndex + size, matches.length) + ' of ' + matches.length + ' entries'
                    : 'Showing 0 to 0 of 0 entries';
                pageLabel.textContent = String(currentPage);
                document.querySelectorAll('.class-pagination [data-page]').forEach(function (button) {
                    button.disabled = button.getAttribute('data-page') === 'first' || button.getAttribute('data-page') === 'previous'
                        ? currentPage === 1
                        : currentPage === pageCount;
                });
            }
            gradeFilter.addEventListener('change', function () { currentPage = 1; renderTable(); });
            search.addEventListener('input', function () { currentPage = 1; renderTable(); });
            pageSize.addEventListener('change', function () { currentPage = 1; renderTable(); });
            document.querySelectorAll('.class-pagination [data-page]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var pageCount = Math.max(1, Math.ceil(matchingRows().length / (parseInt(pageSize.value, 10) || 10)));
                    var direction = button.getAttribute('data-page');
                    if (direction === 'first') currentPage = 1;
                    if (direction === 'previous') currentPage -= 1;
                    if (direction === 'next') currentPage += 1;
                    if (direction === 'last') currentPage = pageCount;
                    renderTable();
                });
            });
            function tableText() {
                var headers = Array.prototype.slice.call(table.querySelectorAll('thead th'), 0, -1).map(function (cell) {
                    return cell.textContent.trim();
                });
                var data = matchingRows().map(function (row) {
                    return Array.prototype.slice.call(row.cells, 0, -1).map(function (cell) { return cell.textContent.trim(); });
                });
                return [headers].concat(data);
            }
            document.getElementById('copy-classes').addEventListener('click', function () {
                var text = tableText().map(function (row) { return row.join('\t'); }).join('\n');
                var field = document.createElement('textarea');
                field.value = text;
                field.setAttribute('readonly', '');
                field.style.position = 'fixed';
                field.style.opacity = '0';
                document.body.appendChild(field);
                field.select();
                var copied = document.execCommand('copy');
                field.remove();
                if (!copied) alert('Penyalinan tidak tersedia di browser ini.');
            });
            document.getElementById('print-classes').addEventListener('click', function () { window.print(); });
            document.getElementById('export-classes').addEventListener('click', function () {
                var csv = tableText().map(function (row) {
                    return row.map(function (cell) { return '"' + cell.replace(/"/g, '""') + '"'; }).join(',');
                }).join('\r\n');
                var file = new Blob(['\uFEFF' + csv], {type: 'text/csv;charset=utf-8'});
                var link = document.createElement('a');
                var downloadUrl = URL.createObjectURL(file);
                link.href = downloadUrl;
                link.download = 'data-kelas.csv';
                document.body.appendChild(link);
                link.click();
                link.remove();
                window.setTimeout(function () { URL.revokeObjectURL(downloadUrl); }, 1000);
            });
            renderTable();
        }());
    </script>