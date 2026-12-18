    <div class="page-heading"><div><h2>Mata Pelajaran</h2><p>Data mapel, induk, kelompok, jurusan, JJM, dan urutan tersimpan pada database.</p></div><button class="button primary" id="open-subject-dialog" type="button">Tambah mapel</button></div>
    <dialog class="subject-dialog" id="subject-dialog" aria-labelledby="subject-dialog-title">
        <div class="subject-dialog-head"><div><h3 id="subject-dialog-title"><?= $subjectToEdit ? 'Ubah mata pelajaran' : 'Tambah mata pelajaran' ?></h3><p>Kode mapel harus unik. JJM diisi dalam jumlah jam per minggu.</p></div><button class="button outline" id="close-subject-dialog" type="button">Tutup</button></div>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="<?= $subjectToEdit ? 'update_subject' : 'create_subject' ?>"><input type="hidden" name="return_tab" value="subjects">
            <?php if ($subjectToEdit): ?><input type="hidden" name="subject_id" value="<?= (int) $subjectToEdit['id'] ?>"><?php endif; ?>
            <div class="form-grid">
                <label>Kode<input name="subject_code" maxlength="15" required value="<?= e($subjectToEdit['subject_code'] ?? '') ?>"></label>
                <label>Nama mata pelajaran<input id="subject-name" name="subject_name" maxlength="100" required value="<?= e($subjectToEdit['subject_name'] ?? '') ?>"></label>
                <label>Induk<select id="subject-parent-group" name="parent_group"><option value="" <?= ($subjectToEdit['parent_group'] ?? '') === '' ? 'selected' : '' ?>>Kosong</option><option value="Agama" <?= ($subjectToEdit['parent_group'] ?? '') === 'Agama' ? 'selected' : '' ?>>Agama</option></select><small class="muted">Otomatis untuk SKI, Akidah, Akidah Akhlak, Al-Qur'an Hadist, dan Fiqih.</small></label>
                <label>Kelompok<select name="curriculum_group"><option <?= ($subjectToEdit['curriculum_group'] ?? 'Intrakurikuler') === 'Intrakurikuler' ? 'selected' : '' ?>>Intrakurikuler</option><option <?= ($subjectToEdit['curriculum_group'] ?? '') === 'Madrasah' ? 'selected' : '' ?>>Madrasah</option><option <?= ($subjectToEdit['curriculum_group'] ?? '') === 'Muatan Lokal' ? 'selected' : '' ?>>Muatan Lokal</option></select></label>
                <fieldset class="curriculum-checkboxes"><legend>Kurikulum berlaku</legend>
                    <?php $__whileItems_0 = curriculum_options();
$__whileKeys_0 = array_keys($__whileItems_0);
$__whileIndex_0 = -1;
while (++$__whileIndex_0 < count($__whileKeys_0)):
    $curriculumOption = $__whileItems_0[$__whileKeys_0[$__whileIndex_0]]; ?>
                        <label><input type="checkbox" name="curriculums[]" value="<?= e($curriculumOption) ?>" <?= in_array($curriculumOption, $subjectCurriculums, true) ? 'checked' : '' ?>> <?= e($curriculumOption) ?></label>
                    <?php endwhile; ?>
                    <small class="muted">Mapel Madrasah dan Muatan Lokal tetap dapat dipakai sebagai tambahan.</small>
                </fieldset>
                <label>Jurusan<input name="major" maxlength="100" required value="<?= e($subjectToEdit['major'] ?? 'UMUM') ?>"></label>
                <label>JJM / minggu<input name="weekly_hours" type="number" min="0" max="60" required value="<?= (int) ($subjectToEdit['weekly_hours'] ?? 0) ?>"></label>
            </div>
            <div class="form-actions"><button class="button primary"><?= $subjectToEdit ? 'Simpan perubahan' : 'Tambah mapel' ?></button><?php if ($subjectToEdit): ?><a class="button outline" href="index.php?tab=subjects">Batal</a><?php endif; ?></div>
        </form>
    </dialog>
    <script>
        (function () {
            var dialog = document.getElementById('subject-dialog');
            var openButton = document.getElementById('open-subject-dialog');
            var closeButton = document.getElementById('close-subject-dialog');
            var nameField = document.getElementById('subject-name');
            var parentField = document.getElementById('subject-parent-group');
            var religiousSubjects = [
                'ski', 'skisejarahkebudayaanislam', 'sejarahkebudayaanislam',
                'akidah', 'aqidah', 'akidahakhlak', 'aqidahakhlak',
                'alquranhadist', 'alquranhadis', 'alquranhadits', 'alquranhadith',
                'quranhadist', 'quranhadis', 'quranhadits', 'quranhadith',
                'fiqih', 'fikih'
            ];
            function updateParentGroup() {
                var name = nameField.value.toLocaleLowerCase().replace(/[^a-z0-9]/g, '');
                parentField.value = religiousSubjects.some(function (subject) {
                    return name === subject;
                }) ? 'Agama' : '';
            }
            if (!dialog || !openButton || !closeButton || !nameField || !parentField) return;
            openButton.addEventListener('click', function () { dialog.showModal(); });
            closeButton.addEventListener('click', function () { dialog.close(); });
            dialog.addEventListener('click', function (event) {
                if (event.target === dialog) dialog.close();
            });
            nameField.addEventListener('input', updateParentGroup);
            updateParentGroup();
            <?php if ($subjectToEdit): ?>dialog.showModal();<?php endif; ?>
        }());
    </script>
    <section class="panel subject-table-panel"><div class="panel-head"><div><h3>Daftar mata pelajaran</h3><p><?= count($subjects) ?> mata pelajaran · ubah posisi dengan tombol panah.</p></div></div>
        <div class="subject-curriculum-filter subject-no-print">
            <label for="subject-curriculum-filter">Kurikulum</label>
            <select id="subject-curriculum-filter">
                <option value="all">Semua kurikulum</option>
                <?php $__whileItems_1 = curriculum_options();
$__whileKeys_1 = array_keys($__whileItems_1);
$__whileIndex_1 = -1;
while (++$__whileIndex_1 < count($__whileKeys_1)):
    $curriculumOption = $__whileItems_1[$__whileKeys_1[$__whileIndex_1]]; ?>
                    <option value="<?= e($curriculumOption) ?>" <?= $activeCurriculum === $curriculumOption ? 'selected' : '' ?>><?= e($curriculumOption) ?></option>
                <?php endwhile; ?>
            </select>
        </div>
        <div class="class-table-tools subject-no-print">
            <div class="class-table-actions">
                <button class="class-tool-button" id="copy-subjects" type="button">Copy</button>
                <button class="class-tool-button" id="print-subjects" type="button">Print</button>
                <button class="class-tool-button" id="export-subjects" type="button">Excel</button>
                <label>Show
                    <select id="subject-page-size">
                        <?php $__whileItems_2 = [10, 25, 50, 100];
$__whileKeys_2 = array_keys($__whileItems_2);
$__whileIndex_2 = -1;
while (++$__whileIndex_2 < count($__whileKeys_2)):
    $pageSize = $__whileItems_2[$__whileKeys_2[$__whileIndex_2]]; ?>
                            <option value="<?= $pageSize ?>"><?= $pageSize ?></option>
                        <?php endwhile; ?>
                    </select>
                    entries
                </label>
            </div>
            <label class="class-search">Search:
                <input id="subject-search" type="search" autocomplete="off" placeholder="Kode atau nama mapel">
            </label>
        </div>
        <div class="table-wrap"><table class="subject-data-table" id="subject-data-table"><thead><tr><th scope="col" data-sort-column="0" aria-sort="none" tabindex="0" aria-label="Urutkan berdasarkan nomor">Nomor</th><th scope="col" data-sort-column="1" aria-sort="none" tabindex="0" aria-label="Urutkan berdasarkan kode">Kode</th><th scope="col" data-sort-column="2" aria-sort="none" tabindex="0" aria-label="Urutkan berdasarkan mata pelajaran">Mata Pelajaran</th><th scope="col" data-sort-column="3" aria-sort="none" tabindex="0" aria-label="Urutkan berdasarkan induk">Induk</th><th scope="col" data-sort-column="4" aria-sort="none" tabindex="0" aria-label="Urutkan berdasarkan kelompok">Kelompok</th><th scope="col" data-sort-column="5" aria-sort="none" tabindex="0" aria-label="Urutkan berdasarkan jurusan">Jurusan</th><th scope="col" data-sort-column="6" aria-sort="none" tabindex="0" aria-label="Urutkan berdasarkan JJM">JJM</th><th scope="col" data-sort-column="7" aria-sort="none" tabindex="0" aria-label="Urutkan berdasarkan urutan">Urutan</th><th scope="col">Aksi</th></tr></thead><tbody>
        <?php $__whileItems_3 = $subjects;
$__whileKeys_3 = array_keys($__whileItems_3);
$__whileIndex_3 = -1;
while (++$__whileIndex_3 < count($__whileKeys_3)):
    $subject = $__whileItems_3[$__whileKeys_3[$__whileIndex_3]]; ?><tr data-subject-row data-curriculums="<?= e((string) $subject['curricula']) ?>"><td data-row-number></td><td><?= e($subject['subject_code']) ?></td><td class="name-cell"><?= e($subject['subject_name']) ?></td><td><?= e($subject['parent_group'] ?: '-') ?></td><td><?= e($subject['curriculum_group']) ?></td><td><?= e($subject['major']) ?></td><td><?= (int) $subject['weekly_hours'] ?: '-' ?></td><td><?= (int) $subject['sort_order'] ?></td><td><div class="inline-form">
            <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="move_subject"><input type="hidden" name="return_tab" value="subjects"><input type="hidden" name="subject_id" value="<?= (int) $subject['id'] ?>"><input type="hidden" name="direction" value="up"><button class="button secondary" aria-label="Naikkan urutan">↑</button></form>
            <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="move_subject"><input type="hidden" name="return_tab" value="subjects"><input type="hidden" name="subject_id" value="<?= (int) $subject['id'] ?>"><input type="hidden" name="direction" value="down"><button class="button secondary" aria-label="Turunkan urutan">↓</button></form>
            <a class="button outline" href="index.php?tab=subjects&amp;edit_subject_id=<?= (int) $subject['id'] ?>">Ubah</a>
            <form method="post" onsubmit="return confirm('Hapus mata pelajaran ini? Mapel yang sudah memiliki penugasan tidak dapat dihapus.')"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete_subject"><input type="hidden" name="return_tab" value="subjects"><input type="hidden" name="subject_id" value="<?= (int) $subject['id'] ?>"><button class="button danger">Hapus</button></form>
        </div></td></tr><?php endwhile; ?>
        <tr id="subject-empty-row" class="subject-empty-row" hidden><td colspan="9">Tidak ada mata pelajaran yang cocok.</td></tr>
        </tbody></table></div>
        <div class="class-table-footer subject-no-print">
            <span id="subject-table-status" aria-live="polite"></span>
            <nav class="class-pagination subject-pagination" aria-label="Navigasi halaman tabel mata pelajaran">
                <button type="button" data-page="first">First</button>
                <button type="button" data-page="previous">Previous</button>
                <span id="subject-current-page">1</span>
                <button type="button" data-page="next">Next</button>
                <button type="button" data-page="last">Last</button>
            </nav>
        </div>
        <script>
            (function () {
                var search = document.getElementById('subject-search');
                var table = document.getElementById('subject-data-table');
                var pageSize = document.getElementById('subject-page-size');
                var curriculumFilter = document.getElementById('subject-curriculum-filter');
                var status = document.getElementById('subject-table-status');
                var pageLabel = document.getElementById('subject-current-page');
                var emptyRow = document.getElementById('subject-empty-row');
                if (!search || !table || !pageSize || !curriculumFilter || !status || !pageLabel || !emptyRow) return;
                var rows = Array.prototype.slice.call(table.querySelectorAll('[data-subject-row]'));
                var sortHeaders = Array.prototype.slice.call(table.querySelectorAll('thead th[data-sort-column]'));
                var currentPage = 1;
                var sortColumn = -1;
                var sortDirection = 1;
                function matchingRows() {
                    var term = search.value.trim().toLocaleLowerCase();
                    var selectedCurriculum = curriculumFilter.value;
                    var matches = rows.filter(function (row) {
                        var searchableText = Array.prototype.slice.call(row.cells, 0, -1)
                            .map(function (cell) { return cell.textContent; })
                            .join(' ')
                            .toLocaleLowerCase();
                        var curriculums = (row.getAttribute('data-curriculums') || '').split(',').map(function (value) {
                            return value.trim();
                        });
                        return searchableText.includes(term)
                            && (selectedCurriculum === 'all' || curriculums.includes(selectedCurriculum));
                    });
                    if (sortColumn >= 0) {
                        matches.sort(function (left, right) {
                            var comparison;
                            if (sortColumn === 0) {
                                comparison = rows.indexOf(left) - rows.indexOf(right);
                            } else if (sortColumn === 6 || sortColumn === 7) {
                                var leftValue = parseFloat(left.cells[sortColumn].textContent.trim());
                                var rightValue = parseFloat(right.cells[sortColumn].textContent.trim());
                                comparison = isNaN(leftValue) ? (isNaN(rightValue) ? 0 : 1)
                                    : (isNaN(rightValue) ? -1 : leftValue - rightValue);
                            } else {
                                comparison = left.cells[sortColumn].textContent.trim().localeCompare(
                                    right.cells[sortColumn].textContent.trim(),
                                    'id',
                                    {numeric: true, sensitivity: 'base'}
                                );
                            }
                            return comparison * sortDirection;
                        });
                    }
                    return matches;
                }
                function renderTable() {
                    var matches = matchingRows();
                    var size = parseInt(pageSize.value, 10) || 10;
                    var pageCount = Math.max(1, Math.ceil(matches.length / size));
                    currentPage = Math.min(currentPage, pageCount);
                    var firstIndex = (currentPage - 1) * size;
                    rows.forEach(function (row) { row.hidden = true; });
                    var visibleRows = matches.slice(firstIndex, firstIndex + size);
                    var otherRows = rows.filter(function (row) { return visibleRows.indexOf(row) === -1; });
                    visibleRows.concat(otherRows).forEach(function (row) {
                        table.tBodies[0].insertBefore(row, emptyRow);
                    });
                    visibleRows.forEach(function (row, index) {
                        row.hidden = false;
                        row.querySelector('[data-row-number]').textContent = String(firstIndex + index + 1);
                    });
                    emptyRow.hidden = matches.length > 0;
                    status.textContent = matches.length
                        ? 'Showing ' + (firstIndex + 1) + ' to ' + Math.min(firstIndex + size, matches.length) + ' of ' + matches.length + ' entries'
                        : 'Showing 0 to 0 of 0 entries';
                    pageLabel.textContent = String(currentPage);
                    document.querySelectorAll('.subject-pagination [data-page]').forEach(function (button) {
                        button.disabled = button.getAttribute('data-page') === 'first' || button.getAttribute('data-page') === 'previous'
                            ? currentPage === 1
                            : currentPage === pageCount;
                    });
                }
                search.addEventListener('input', function () { currentPage = 1; renderTable(); });
                curriculumFilter.addEventListener('change', function () { currentPage = 1; renderTable(); });
                pageSize.addEventListener('change', function () { currentPage = 1; renderTable(); });
                function sortByHeader(header) {
                    var column = parseInt(header.getAttribute('data-sort-column'), 10);
                    if (sortColumn === column) {
                        sortDirection *= -1;
                    } else {
                        sortColumn = column;
                        sortDirection = 1;
                    }
                    sortHeaders.forEach(function (sortHeader) { sortHeader.setAttribute('aria-sort', 'none'); });
                    header.setAttribute('aria-sort', sortDirection === 1 ? 'ascending' : 'descending');
                    currentPage = 1;
                    renderTable();
                }
                sortHeaders.forEach(function (header) {
                    header.addEventListener('click', function () { sortByHeader(header); });
                    header.addEventListener('keydown', function (event) {
                        if (event.key === 'Enter' || event.key === ' ') {
                            event.preventDefault();
                            sortByHeader(header);
                        }
                    });
                });
                document.querySelectorAll('.subject-pagination [data-page]').forEach(function (button) {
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
                function tableData() {
                    var headers = Array.prototype.slice.call(table.querySelectorAll('thead th'), 0, -1)
                        .map(function (cell) { return cell.textContent.trim(); });
                    var data = matchingRows().map(function (row, index) {
                        var values = Array.prototype.slice.call(row.cells, 0, -1)
                            .map(function (cell) { return cell.textContent.trim(); });
                        values[0] = String(index + 1);
                        return values;
                    });
                    return [headers].concat(data);
                }
                document.getElementById('copy-subjects').addEventListener('click', function () {
                    var text = tableData().map(function (row) { return row.join('\t'); }).join('\n');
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
                document.getElementById('print-subjects').addEventListener('click', function () { window.print(); });
                document.getElementById('export-subjects').addEventListener('click', function () {
                    var csv = tableData().map(function (row) {
                        return row.map(function (cell) { return '"' + cell.replace(/"/g, '""') + '"'; }).join(',');
                    }).join('\r\n');
                    var file = new Blob(['\uFEFF' + csv], {type: 'text/csv;charset=utf-8'});
                    var link = document.createElement('a');
                    var downloadUrl = URL.createObjectURL(file);
                    link.href = downloadUrl;
                    link.download = 'data-mata-pelajaran.csv';
                    document.body.appendChild(link);
                    link.click();
                    link.remove();
                    window.setTimeout(function () { URL.revokeObjectURL(downloadUrl); }, 1000);
                });
                renderTable();
            }());
        </script>
    </section>
