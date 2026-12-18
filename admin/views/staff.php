    <?php
    $teacherRows = $pdo->query(
        'SELECT u.id, u.full_name, u.employee_number, u.is_active,
                COALESCE(p.identity_number, \'\') AS identity_number,
                COALESCE(p.gender, \'L\') AS gender,
                COALESCE(p.birth_place, \'\') AS birth_place,
                p.birth_date, COALESCE(p.education, \'\') AS education, p.photo_path,
                GROUP_CONCAT(DISTINCT c.class_name ORDER BY c.class_name SEPARATOR \', \') AS homeroom_classes,
                (SELECT COALESCE(SUM(subject.weekly_hours), 0)
                 FROM teaching_assignments assignment
                 JOIN subjects subject ON subject.id = assignment.subject_id
                 WHERE assignment.teacher_id = u.id) AS weekly_hours
         FROM users u
         LEFT JOIN teacher_profiles p ON p.teacher_id = u.id
         LEFT JOIN classes c ON c.homeroom_id = u.id
         WHERE u.role IN (\'guru\', \'wali\')
         GROUP BY u.id, u.full_name, u.employee_number, u.is_active,
                  p.identity_number, p.gender, p.birth_place, p.birth_date, p.education, p.photo_path
         ORDER BY u.full_name'
    )->fetchAll();
    ?>
    <div class="page-heading teacher-page-heading">
        <div><h2>Data Guru</h2><p>Master Data</p></div>
        <div class="class-management-actions teacher-page-actions">
            <button type="button" class="button primary" data-open-dialog="teacher-create-dialog">Tambah</button>
            <button type="button" class="button outline" data-open-dialog="teacher-upload-dialog">Upload Guru</button>
        </div>
    </div>
    <section class="panel teacher-table-panel">
        <div class="panel-head"><div><h3>Daftar Guru</h3></div></div>
        <div class="class-table-tools teacher-table-tools class-no-print">
            <div class="class-table-actions">
                <button class="class-tool-button" id="copy-teachers" type="button">Copy</button>
                <button class="class-tool-button" id="print-teachers" type="button">Print</button>
                <button class="class-tool-button" id="export-teachers" type="button">Excel</button>
                <label>Show
                    <select id="teacher-page-size">
                        <?php $__whileItems_0 = [10, 25, 50, 100];
$__whileKeys_0 = array_keys($__whileItems_0);
$__whileIndex_0 = -1;
while (++$__whileIndex_0 < count($__whileKeys_0)):
    $pageSize = $__whileItems_0[$__whileKeys_0[$__whileIndex_0]]; ?>
                            <option value="<?= $pageSize ?>" <?= $pageSize === 10 ? 'selected' : '' ?>><?= $pageSize ?></option>
                        <?php endwhile; ?>
                    </select>
                    entries
                </label>
            </div>
            <label class="class-search">Search:
                <input id="teacher-search" type="search" autocomplete="off" placeholder="Cari guru">
            </label>
        </div>
        <div class="table-wrap">
            <table class="subject-data-table teacher-data-table" id="teacher-data-table">
                <thead><tr>
                    <th scope="col" data-sort-column="0" aria-sort="none" tabindex="0">No</th>
                    <th scope="col" data-sort-column="1" aria-sort="none" tabindex="0">Foto</th>
                    <th scope="col" data-sort-column="2" aria-sort="none" tabindex="0">NIK/NUPTK</th>
                    <th scope="col" data-sort-column="3" aria-sort="none" tabindex="0">Nama</th>
                    <th scope="col" data-sort-column="4" aria-sort="none" tabindex="0">L/P</th>
                    <th scope="col" data-sort-column="5" aria-sort="none" tabindex="0">TTL</th>
                    <th scope="col" data-sort-column="6" aria-sort="none" tabindex="0">Pendidikan</th>
                    <th scope="col" data-sort-column="7" aria-sort="none" tabindex="0">Password</th>
                    <th scope="col" data-sort-column="8" aria-sort="none" tabindex="0">Wali Kelas</th>
                    <th scope="col" data-sort-column="9" aria-sort="none" tabindex="0">JTM</th>
                    <th scope="col">Aksi</th>
                </tr></thead>
                <tbody>
                <?php $__whileItems_1 = $teacherRows;
$__whileKeys_1 = array_keys($__whileItems_1);
$__whileIndex_1 = -1;
while (++$__whileIndex_1 < count($__whileKeys_1)):
    $index = $__whileKeys_1[$__whileIndex_1];
    $teacher = $__whileItems_1[$__whileKeys_1[$__whileIndex_1]]; ?>
                    <?php $photoUrl = teacher_profile_photo_url(
                        is_string($teacher['photo_path']) ? $teacher['photo_path'] : null,
                        (string) $teacher['gender']
                    ); ?>
                    <tr data-teacher-row>
                        <td data-row-number><?= $index + 1 ?></td>
                        <td data-export-value="Foto">
                            <?php if ($photoUrl !== null): ?>
                                <img class="teacher-table-photo" src="<?= e($photoUrl) ?>" alt="Foto <?= e($teacher['full_name']) ?>">
                            <?php else: ?>
                                <span class="teacher-photo-placeholder" aria-label="Tidak ada foto"></span>
                            <?php endif; ?>
                        </td>
                        <td><?= e($teacher['identity_number'] ?: '-') ?></td>
                        <td class="name-cell"><?= e($teacher['full_name']) ?></td>
                        <td><?= e($teacher['gender']) ?></td>
                        <td><?= e(teacher_birth_label((string) $teacher['birth_place'], $teacher['birth_date'] !== null ? (string) $teacher['birth_date'] : null)) ?></td>
                        <td><?= e($teacher['education'] ?: '-') ?></td>
                        <td data-export-value="••••••••">
                            <button type="button" class="teacher-password-button" data-open-password="<?= (int) $teacher['id'] ?>" data-teacher-name="<?= e($teacher['full_name']) ?>" aria-label="Atur ulang kata sandi <?= e($teacher['full_name']) ?>">••••••••</button>
                        </td>
                        <td><?= e($teacher['homeroom_classes'] ?: '-') ?></td>
                        <td><?= (int) $teacher['weekly_hours'] ?> jam</td>
                        <td>
                            <div class="inline-form teacher-row-actions">
                                <button type="button" class="teacher-edit-button" data-open-dialog="teacher-edit-<?= (int) $teacher['id'] ?>">Edit</button>
                                <form method="post" onsubmit="return confirm('Ubah status akun guru ini?')">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="toggle_teacher_status">
                                    <input type="hidden" name="return_tab" value="staff">
                                    <input type="hidden" name="teacher_id" value="<?= (int) $teacher['id'] ?>">
                                    <button class="teacher-status-button <?= (int) $teacher['is_active'] === 1 ? 'is-active' : 'is-inactive' ?>">
                                        <?= (int) $teacher['is_active'] === 1 ? 'Non Aktif' : 'Aktifkan' ?>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endwhile; ?>
                <tr id="teacher-empty-row" class="subject-empty-row" hidden><td colspan="11">Tidak ada data guru yang sesuai.</td></tr>
                </tbody>
            </table>
        </div>
        <div class="class-table-footer class-no-print">
            <span id="teacher-table-status" role="status"></span>
            <nav class="class-pagination teacher-pagination" aria-label="Paginasi guru">
                <button type="button" data-page="first">First</button>
                <button type="button" data-page="previous">Previous</button>
                <span id="teacher-current-page">1</span>
                <button type="button" data-page="next">Next</button>
                <button type="button" data-page="last">Last</button>
            </nav>
        </div>

        <?php $__whileItems_2 = $teacherRows;
$__whileKeys_2 = array_keys($__whileItems_2);
$__whileIndex_2 = -1;
while (++$__whileIndex_2 < count($__whileKeys_2)):
    $teacher = $__whileItems_2[$__whileKeys_2[$__whileIndex_2]]; ?>
            <?php $photoUrl = teacher_profile_photo_url(
                is_string($teacher['photo_path']) ? $teacher['photo_path'] : null,
                (string) $teacher['gender']
            ); ?>
            <dialog class="class-dialog teacher-dialog" id="teacher-edit-<?= (int) $teacher['id'] ?>">
                <div class="class-dialog-head">
                    <div><h3>Edit Data Guru</h3></div>
                    <button type="button" class="teacher-dialog-close" data-close-dialog aria-label="Tutup">×</button>
                </div>
                <form method="post" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="update_teacher">
                    <input type="hidden" name="return_tab" value="staff">
                    <input type="hidden" name="teacher_id" value="<?= (int) $teacher['id'] ?>">
                    <div class="teacher-edit-layout">
                        <div class="teacher-edit-photo">
                            <?php if ($photoUrl !== null): ?>
                                <img class="teacher-table-photo" src="<?= e($photoUrl) ?>" alt="Foto <?= e($teacher['full_name']) ?>">
                            <?php else: ?>
                                <span class="teacher-photo-placeholder" aria-label="Tidak ada foto"></span>
                            <?php endif; ?>
                            <label>Foto<input type="file" name="teacher_photo" accept="image/jpeg,image/png,image/webp"></label>
                        </div>
                        <div class="form-grid">
                            <label>Nama<input name="full_name" maxlength="120" value="<?= e($teacher['full_name']) ?>" required></label>
                            <label>NIP / Nomor GTK<input name="employee_number" maxlength="30" value="<?= e($teacher['employee_number'] ?? '') ?>"></label>
                            <label>NIK/NUPTK<input name="identity_number" maxlength="30" value="<?= e($teacher['identity_number']) ?>"></label>
                            <label>L/P<select name="gender" required><option value="L" <?= $teacher['gender'] === 'L' ? 'selected' : '' ?>>L</option><option value="P" <?= $teacher['gender'] === 'P' ? 'selected' : '' ?>>P</option></select></label>
                            <label>Tempat lahir<input name="birth_place" maxlength="100" value="<?= e($teacher['birth_place']) ?>"></label>
                            <label>Tanggal lahir<input type="date" name="birth_date" value="<?= e($teacher['birth_date'] ?? '') ?>"></label>
                            <label>Pendidikan<input name="education" maxlength="60" value="<?= e($teacher['education']) ?>"></label>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button class="button primary">Simpan</button>
                        <button type="button" class="button outline" data-close-dialog>Batal</button>
                    </div>
                </form>
            </dialog>
        <?php endwhile; ?>
    </section>

    <dialog class="class-dialog teacher-dialog" id="teacher-create-dialog">
        <div class="class-dialog-head"><div><h3>Tambah Guru</h3></div><button type="button" class="teacher-dialog-close" data-close-dialog aria-label="Tutup">×</button></div>
        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="create_teacher">
            <input type="hidden" name="return_tab" value="staff">
            <div class="teacher-edit-layout">
                <div class="teacher-edit-photo"><span class="teacher-photo-placeholder" aria-label="Foto belum dipilih"></span><label>Foto<input type="file" name="teacher_photo" accept="image/jpeg,image/png,image/webp"></label></div>
                <div class="form-grid">
                    <label>Nama<input name="full_name" maxlength="120" required></label>
                    <label>NIP / Nomor GTK<input name="employee_number" maxlength="30"></label>
                    <label>NIK/NUPTK<input name="identity_number" maxlength="30"></label>
                    <label>L/P<select name="gender" required><option value="L">L</option><option value="P">P</option></select></label>
                    <label>Tempat lahir<input name="birth_place" maxlength="100"></label>
                    <label>Tanggal lahir<input type="date" name="birth_date"></label>
                    <label>Pendidikan<input name="education" maxlength="60"></label>
                    <label>Nama pengguna<input name="username" maxlength="40" required></label>
                    <label>Kata sandi awal<input type="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
                </div>
            </div>
            <div class="form-actions"><button class="button primary">Simpan</button><button type="button" class="button outline" data-close-dialog>Batal</button></div>
        </form>
    </dialog>

    <dialog class="class-dialog teacher-dialog" id="teacher-upload-dialog">
        <div class="class-dialog-head"><div><h3>Upload Guru</h3></div><button type="button" class="teacher-dialog-close" data-close-dialog aria-label="Tutup">×</button></div>
        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="upload_teachers">
            <input type="hidden" name="return_tab" value="staff">
            <label>File CSV<input type="file" name="teacher_csv" accept=".csv,text/csv" required><small class="muted">Maksimal 2 MB.</small></label>
            <div class="teacher-upload-template">
                <span>Format: nama pengguna, kata sandi awal, nomor GTK, NIK/NUPTK, nama, jenis kelamin (L/P), tempat/tanggal lahir, pendidikan.</span>
                <button type="submit" class="button outline" form="teacher-template-form">Download Template</button>
            </div>
            <div class="form-actions"><button class="button primary">Upload Guru</button><button type="button" class="button outline" data-close-dialog>Batal</button></div>
        </form>
        <form method="post" id="teacher-template-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="download_teacher_template">
            <input type="hidden" name="return_tab" value="staff">
        </form>
    </dialog>

    <dialog class="class-dialog teacher-dialog" id="teacher-password-dialog">
        <div class="class-dialog-head"><div><h3>Atur Ulang Kata Sandi</h3><p id="teacher-password-name"></p></div><button type="button" class="teacher-dialog-close" data-close-dialog aria-label="Tutup">×</button></div>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="reset_teacher_password">
            <input type="hidden" name="return_tab" value="staff">
            <input type="hidden" name="teacher_id" id="teacher-password-id" value="">
            <div class="form-grid">
                <label>Kata sandi baru<input type="password" name="new_password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
                <label>Konfirmasi kata sandi<input type="password" name="confirm_password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
            </div>
            <div class="form-actions"><button class="button primary">Simpan</button><button type="button" class="button outline" data-close-dialog>Batal</button></div>
        </form>
    </dialog>

    <script>
        (function () {
            var table = document.getElementById('teacher-data-table');
            var search = document.getElementById('teacher-search');
            var pageSize = document.getElementById('teacher-page-size');
            var status = document.getElementById('teacher-table-status');
            var pageLabel = document.getElementById('teacher-current-page');
            var emptyRow = document.getElementById('teacher-empty-row');
            if (!table || !search || !pageSize || !status || !pageLabel || !emptyRow) return;
            var rows = Array.prototype.slice.call(table.querySelectorAll('[data-teacher-row]'));
            var sortHeaders = Array.prototype.slice.call(table.querySelectorAll('thead th[data-sort-column]'));
            var currentPage = 1;
            var sortColumn = -1;
            var sortDirection = 1;

            function matchingRows() {
                var term = search.value.trim().toLocaleLowerCase();
                var matches = rows.filter(function (row) {
                    return Array.prototype.slice.call(row.cells, 0, -1).map(function (cell) {
                        return cell.textContent;
                    }).join(' ').toLocaleLowerCase().includes(term);
                });
                if (sortColumn >= 0) {
                    matches.sort(function (left, right) {
                        if (sortColumn === 0) return (rows.indexOf(left) - rows.indexOf(right)) * sortDirection;
                        var leftValue = left.cells[sortColumn].textContent.trim();
                        var rightValue = right.cells[sortColumn].textContent.trim();
                        if (sortColumn === 9) {
                            return ((parseInt(leftValue, 10) || 0) - (parseInt(rightValue, 10) || 0)) * sortDirection;
                        }
                        return leftValue.localeCompare(rightValue, 'id', {numeric: true, sensitivity: 'base'}) * sortDirection;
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
                var visibleRows = matches.slice(firstIndex, firstIndex + size);
                var otherRows = rows.filter(function (row) { return visibleRows.indexOf(row) === -1; });
                visibleRows.concat(otherRows).forEach(function (row) {
                    table.tBodies[0].insertBefore(row, emptyRow);
                    row.hidden = visibleRows.indexOf(row) === -1;
                });
                visibleRows.forEach(function (row, index) {
                    row.querySelector('[data-row-number]').textContent = String(firstIndex + index + 1);
                });
                emptyRow.hidden = matches.length > 0;
                status.textContent = matches.length
                    ? 'Showing ' + (firstIndex + 1) + ' to ' + Math.min(firstIndex + size, matches.length) + ' of ' + matches.length + ' entries'
                    : 'Showing 0 to 0 of 0 entries';
                pageLabel.textContent = String(currentPage);
                document.querySelectorAll('.teacher-pagination [data-page]').forEach(function (button) {
                    button.disabled = button.getAttribute('data-page') === 'first' || button.getAttribute('data-page') === 'previous'
                        ? currentPage === 1
                        : currentPage === pageCount;
                });
            }

            search.addEventListener('input', function () { currentPage = 1; renderTable(); });
            pageSize.addEventListener('change', function () { currentPage = 1; renderTable(); });
            function sortByHeader(header) {
                var column = parseInt(header.getAttribute('data-sort-column'), 10);
                sortDirection = sortColumn === column ? sortDirection * -1 : 1;
                sortColumn = column;
                sortHeaders.forEach(function (item) { item.setAttribute('aria-sort', 'none'); });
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
            document.querySelectorAll('.teacher-pagination [data-page]').forEach(function (button) {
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
                    var values = Array.prototype.slice.call(row.cells, 0, -1).map(function (cell) {
                        return cell.getAttribute('data-export-value') || cell.textContent.trim();
                    });
                    values[0] = String(index + 1);
                    return values;
                });
                return [headers].concat(data);
            }
            document.getElementById('copy-teachers').addEventListener('click', function () {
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
            document.getElementById('print-teachers').addEventListener('click', function () { window.print(); });
            document.getElementById('export-teachers').addEventListener('click', function () {
                var csv = tableData().map(function (row) {
                    return row.map(function (cell) {
                        var safeCell = /^[=+\-@\t\r]/.test(cell) ? "'" + cell : cell;
                        return '"' + safeCell.replace(/"/g, '""') + '"';
                    }).join(',');
                }).join('\r\n');
                var file = new Blob(['\uFEFF' + csv], {type: 'text/csv;charset=utf-8'});
                var link = document.createElement('a');
                var downloadUrl = URL.createObjectURL(file);
                link.href = downloadUrl;
                link.download = 'data-guru.csv';
                document.body.appendChild(link);
                link.click();
                link.remove();
                window.setTimeout(function () { URL.revokeObjectURL(downloadUrl); }, 1000);
            });
            window.addEventListener('beforeprint', function () {
                var printableRows = matchingRows();
                rows.forEach(function (row) { row.hidden = printableRows.indexOf(row) === -1; });
            });
            window.addEventListener('afterprint', renderTable);

            document.querySelectorAll('[data-open-dialog]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var dialog = document.getElementById(button.getAttribute('data-open-dialog'));
                    if (dialog && typeof dialog.showModal === 'function') dialog.showModal();
                });
            });
            document.querySelectorAll('[data-close-dialog]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var dialog = button.closest('dialog');
                    if (dialog) dialog.close();
                });
            });
            document.querySelectorAll('[data-open-password]').forEach(function (button) {
                button.addEventListener('click', function () {
                    document.getElementById('teacher-password-id').value = button.getAttribute('data-open-password');
                    document.getElementById('teacher-password-name').textContent = button.getAttribute('data-teacher-name');
                    document.getElementById('teacher-password-dialog').showModal();
                });
            });
            renderTable();
        }());
    </script>
