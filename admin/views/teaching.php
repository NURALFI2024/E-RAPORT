    <?php
    $requestedTeachingGrade = $_GET['teaching_grade'] ?? '7';
    $selectedTeachingGrade = is_string($requestedTeachingGrade)
        && in_array($requestedTeachingGrade, ['7', '8', '9'], true)
        ? (int) $requestedTeachingGrade
        : 7;
    $teachingClasses = array_values(array_filter($classes, static function (array $class) use ($selectedTeachingGrade): bool {
        return (int) $class['grade_level'] === $selectedTeachingGrade;
    }));
    $requestedTeachingClassId = $_GET['class_id'] ?? 0;
    $requestedTeachingClassId = is_scalar($requestedTeachingClassId) ? (int) $requestedTeachingClassId : 0;
    $selectedTeachingClassId = 0;
    $__whileItems_0 = $teachingClasses;
    $__whileKeys_0 = array_keys($__whileItems_0);
    $__whileIndex_0 = -1;
    while (++$__whileIndex_0 < count($__whileKeys_0)) {
        $teachingClass = $__whileItems_0[$__whileKeys_0[$__whileIndex_0]];
        if ((int) $teachingClass['id'] === $requestedTeachingClassId) {
            $selectedTeachingClassId = $requestedTeachingClassId;
            break;
        }
    }
    if ($selectedTeachingClassId === 0 && $teachingClasses !== []) {
        $selectedTeachingClassId = (int) $teachingClasses[0]['id'];
    }
    $availableTeachingSubjects = $pdo->query(
        'SELECT cs.class_id, s.id AS subject_id, s.subject_name
         FROM class_subjects cs
         JOIN subjects s ON s.id = cs.subject_id
         JOIN classes c ON c.id = cs.class_id
         ORDER BY c.grade_level, c.class_name, s.sort_order, s.subject_name'
    )->fetchAll();
    $assignments = [];
    if ($selectedTeachingClassId > 0) {
        $statement = $pdo->prepare(
            'SELECT s.id AS subject_id, s.subject_name, s.parent_group, s.curriculum_group,
                    s.major, s.weekly_hours, a.id AS assignment_id, a.teacher_id,
                    assigned_teacher.full_name AS teacher_name, assigned_teacher.is_active AS teacher_active
             FROM class_subjects cs
             JOIN subjects s ON s.id = cs.subject_id
             LEFT JOIN teaching_assignments a
               ON a.class_id = cs.class_id AND a.subject_id = cs.subject_id
             LEFT JOIN users assigned_teacher ON assigned_teacher.id = a.teacher_id
             WHERE cs.class_id = :class_id
             ORDER BY s.sort_order, s.subject_name'
        );
        $statement->execute(['class_id' => $selectedTeachingClassId]);
        $assignments = $statement->fetchAll();
    }
    ?>
    <div class="page-heading class-management-heading teaching-page-heading">
        <div><h2>Data Mengajar Guru</h2><p>Master Data</p></div>
        <div class="class-management-actions teaching-page-actions">
            <button type="button" class="button teaching-add-button" data-open-teaching-dialog="teaching-add-dialog">+ Tambah</button>
            <button type="button" class="button teaching-copy-button" data-open-teaching-dialog="teaching-copy-dialog">Salin Mengajar</button>
            <a class="button teaching-teachers-button" href="index.php?tab=staff">Daftar Guru</a>
        </div>
    </div>
    <section class="panel teaching-panel">
        <form method="get" class="teaching-filters class-no-print" id="teaching-filter-form">
            <input type="hidden" name="tab" value="teaching">
            <label>Tingkat
                <select name="teaching_grade" id="teaching-grade-filter">
                    <?php $__whileItems_1 = [7 => 'VII', 8 => 'VIII', 9 => 'IX'];
$__whileKeys_1 = array_keys($__whileItems_1);
$__whileIndex_1 = -1;
while (++$__whileIndex_1 < count($__whileKeys_1)):
    $grade = $__whileKeys_1[$__whileIndex_1];
    $label = $__whileItems_1[$__whileKeys_1[$__whileIndex_1]]; ?>
                        <option value="<?= $grade ?>" <?= $selectedTeachingGrade === $grade ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endwhile; ?>
                </select>
            </label>
            <label>Kelas
                <select name="class_id" id="teaching-class-filter">
                    <option value="">Pilih Kelas</option>
                    <?php $__whileItems_2 = $classes;
$__whileKeys_2 = array_keys($__whileItems_2);
$__whileIndex_2 = -1;
while (++$__whileIndex_2 < count($__whileKeys_2)):
    $class = $__whileItems_2[$__whileKeys_2[$__whileIndex_2]]; ?>
                        <option value="<?= (int) $class['id'] ?>" data-grade="<?= (int) $class['grade_level'] ?>"
                            <?= (int) $class['id'] === $selectedTeachingClassId ? 'selected' : '' ?>
                            <?= (int) $class['grade_level'] !== $selectedTeachingGrade ? 'hidden' : '' ?>>
                            <?= e($class['class_name']) ?>
                        </option>
                    <?php endwhile; ?>
                </select>
            </label>
        </form>
        <div class="class-table-tools teaching-table-tools class-no-print">
            <div class="class-table-actions">
                <button class="class-tool-button" id="copy-teaching" type="button">Copy</button>
                <button class="class-tool-button" id="print-teaching" type="button">Print</button>
                <button class="class-tool-button" id="export-teaching" type="button">Excel</button>
                <label>Show
                    <select id="teaching-page-size">
                        <?php $__whileItems_3 = [10, 25, 50, 100];
$__whileKeys_3 = array_keys($__whileItems_3);
$__whileIndex_3 = -1;
while (++$__whileIndex_3 < count($__whileKeys_3)):
    $pageSize = $__whileItems_3[$__whileKeys_3[$__whileIndex_3]]; ?>
                            <option value="<?= $pageSize ?>" <?= $pageSize === 10 ? 'selected' : '' ?>><?= $pageSize ?></option>
                        <?php endwhile; ?>
                    </select>
                    entries
                </label>
            </div>
            <label class="class-search">Search:
                <input id="teaching-search" type="search" autocomplete="off" placeholder="Cari">
            </label>
        </div>
        <div class="table-wrap">
            <table class="subject-data-table teaching-data-table" id="teaching-data-table">
                <thead><tr>
                    <th scope="col" data-sort-column="0" aria-sort="none" tabindex="0">No</th>
                    <th scope="col" data-sort-column="1" aria-sort="none" tabindex="0">Mata Pelajaran</th>
                    <th scope="col" data-sort-column="2" aria-sort="none" tabindex="0">Induk</th>
                    <th scope="col" data-sort-column="3" aria-sort="none" tabindex="0">Kelompok</th>
                    <th scope="col" data-sort-column="4" aria-sort="none" tabindex="0">Jurusan</th>
                    <th scope="col" data-sort-column="5" aria-sort="none" tabindex="0">JJM</th>
                    <th scope="col" data-sort-column="6" aria-sort="none" tabindex="0">Guru</th>
                    <th scope="col">Aksi</th>
                </tr></thead>
                <tbody>
                <?php $__whileItems_4 = $assignments;
$__whileKeys_4 = array_keys($__whileItems_4);
$__whileIndex_4 = -1;
while (++$__whileIndex_4 < count($__whileKeys_4)):
    $index = $__whileKeys_4[$__whileIndex_4];
    $assignment = $__whileItems_4[$__whileKeys_4[$__whileIndex_4]]; ?>
                    <?php
                    $assignmentId = $assignment['assignment_id'] !== null ? (int) $assignment['assignment_id'] : 0;
                    $assignedTeacherId = $assignment['teacher_id'] !== null ? (int) $assignment['teacher_id'] : 0;
                    $assignedTeacherName = (string) ($assignment['teacher_name'] ?? '');
                    $activeTeacherExists = false;
                    $__whileItems_5 = $teachers;
                    $__whileKeys_5 = array_keys($__whileItems_5);
                    $__whileIndex_5 = -1;
                    while (++$__whileIndex_5 < count($__whileKeys_5)) {
                        $teacher = $__whileItems_5[$__whileKeys_5[$__whileIndex_5]];
                        if ((int) $teacher['id'] === $assignedTeacherId) {
                            $activeTeacherExists = true;
                            break;
                        }
                    }
                    $teacherExportValue = $assignedTeacherName !== ''
                        ? $assignedTeacherName . ((int) $assignment['teacher_active'] === 1 ? '' : ' (Nonaktif)')
                        : '-';
                    ?>
                    <tr data-teaching-row>
                        <td data-row-number><?= $index + 1 ?></td>
                        <td class="name-cell"><?= e($assignment['subject_name']) ?></td>
                        <td><?= e($assignment['parent_group'] ?: '-') ?></td>
                        <td><?= e($assignment['curriculum_group'] ?: '-') ?></td>
                        <td><?= e($assignment['major'] ?: '-') ?></td>
                        <td><?= (int) $assignment['weekly_hours'] ?: '-' ?></td>
                        <td data-export-value="<?= e($teacherExportValue) ?>" data-search-value="<?= e($teacherExportValue) ?>">
                            <form method="post" class="teaching-inline-form">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="create_assignment">
                                <input type="hidden" name="return_tab" value="teaching">
                                <input type="hidden" name="return_teaching_grade" value="<?= $selectedTeachingGrade ?>">
                                <input type="hidden" name="return_teaching_class_id" value="<?= $selectedTeachingClassId ?>">
                                <input type="hidden" name="class_id" value="<?= $selectedTeachingClassId ?>">
                                <input type="hidden" name="subject_id" value="<?= (int) $assignment['subject_id'] ?>">
                                <select name="teacher_id" class="teaching-teacher-select" aria-label="Guru untuk <?= e($assignment['subject_name']) ?>" required>
                                    <?php if ($assignmentId === 0): ?><option value="" selected>Pilih Guru</option><?php endif; ?>
                                    <?php if ($assignmentId > 0 && !$activeTeacherExists): ?>
                                        <option value="<?= $assignedTeacherId ?>" selected><?= e($teacherExportValue) ?></option>
                                    <?php endif; ?>
                                    <?php $__whileItems_6 = $teachers;
$__whileKeys_6 = array_keys($__whileItems_6);
$__whileIndex_6 = -1;
while (++$__whileIndex_6 < count($__whileKeys_6)):
    $teacher = $__whileItems_6[$__whileKeys_6[$__whileIndex_6]]; ?>
                                        <option value="<?= (int) $teacher['id'] ?>" <?= (int) $teacher['id'] === $assignedTeacherId ? 'selected' : '' ?>>
                                            <?= e($teacher['full_name']) ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                                <noscript><button class="button secondary teaching-save-button">Simpan</button></noscript>
                            </form>
                        </td>
                        <td>
                            <?php if ($assignmentId > 0): ?>
                                <form method="post" onsubmit="return confirm('Hapus penugasan guru ini?')">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="delete_assignment">
                                    <input type="hidden" name="return_tab" value="teaching">
                                    <input type="hidden" name="return_teaching_grade" value="<?= $selectedTeachingGrade ?>">
                                    <input type="hidden" name="return_teaching_class_id" value="<?= $selectedTeachingClassId ?>">
                                    <input type="hidden" name="assignment_id" value="<?= $assignmentId ?>">
                                    <button class="button danger teaching-delete-button">Hapus Ajar</button>
                                </form>
                            <?php else: ?>- <?php endif; ?>
                        </td>
                    </tr>
                <?php endwhile; ?>
                <tr id="teaching-empty-row" class="subject-empty-row" hidden><td colspan="8">Tidak ada mata pelajaran pada kelas ini.</td></tr>
                </tbody>
            </table>
        </div>
        <div class="class-table-footer class-no-print">
            <span id="teaching-table-status" role="status"></span>
            <nav class="class-pagination teaching-pagination" aria-label="Paginasi mata pelajaran">
                <button type="button" data-page="first">First</button>
                <button type="button" data-page="previous">Previous</button>
                <span id="teaching-current-page">1</span>
                <button type="button" data-page="next">Next</button>
                <button type="button" data-page="last">Last</button>
            </nav>
        </div>

        <dialog class="class-dialog teaching-dialog" id="teaching-add-dialog">
            <div class="class-dialog-head"><div><h3>Tambah Mengajar</h3></div><button type="button" class="teaching-dialog-close" data-close-teaching-dialog aria-label="Tutup">×</button></div>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="create_assignment">
                <input type="hidden" name="return_tab" value="teaching">
                <input type="hidden" name="return_teaching_grade" value="<?= $selectedTeachingGrade ?>">
                <input type="hidden" name="return_teaching_class_id" value="<?= $selectedTeachingClassId ?>">
                <div class="form-grid">
                    <label>Kelas
                        <select name="class_id" id="teaching-add-class" required>
                            <?php $__whileItems_7 = $classes;
$__whileKeys_7 = array_keys($__whileItems_7);
$__whileIndex_7 = -1;
while (++$__whileIndex_7 < count($__whileKeys_7)):
    $class = $__whileItems_7[$__whileKeys_7[$__whileIndex_7]]; ?>
                                <option value="<?= (int) $class['id'] ?>" <?= (int) $class['id'] === $selectedTeachingClassId ? 'selected' : '' ?>><?= e($class['class_name']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </label>
                    <label>Mata Pelajaran
                        <select name="subject_id" id="teaching-add-subject" required>
                            <option value="">Pilih Mata Pelajaran</option>
                            <?php $__whileItems_8 = $availableTeachingSubjects;
$__whileKeys_8 = array_keys($__whileItems_8);
$__whileIndex_8 = -1;
while (++$__whileIndex_8 < count($__whileKeys_8)):
    $subjectOption = $__whileItems_8[$__whileKeys_8[$__whileIndex_8]]; ?>
                                <option value="<?= (int) $subjectOption['subject_id'] ?>" data-class-id="<?= (int) $subjectOption['class_id'] ?>"
                                    <?= (int) $subjectOption['class_id'] !== $selectedTeachingClassId ? 'hidden' : '' ?>>
                                    <?= e($subjectOption['subject_name']) ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </label>
                    <label>Guru
                        <select name="teacher_id" required>
                            <option value="">Pilih Guru</option>
                            <?php $__whileItems_9 = $teachers;
$__whileKeys_9 = array_keys($__whileItems_9);
$__whileIndex_9 = -1;
while (++$__whileIndex_9 < count($__whileKeys_9)):
    $teacher = $__whileItems_9[$__whileKeys_9[$__whileIndex_9]]; ?>
                                <option value="<?= (int) $teacher['id'] ?>"><?= e($teacher['full_name']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </label>
                </div>
                <div class="form-actions"><button class="button primary">Tambah</button><button type="button" class="button outline" data-close-teaching-dialog>Batal</button></div>
            </form>
        </dialog>

        <dialog class="class-dialog teaching-dialog" id="teaching-copy-dialog">
            <div class="class-dialog-head"><div><h3>Salin Mengajar</h3></div><button type="button" class="teaching-dialog-close" data-close-teaching-dialog aria-label="Tutup">×</button></div>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="copy_assignments">
                <input type="hidden" name="return_tab" value="teaching">
                <input type="hidden" name="return_teaching_grade" value="<?= $selectedTeachingGrade ?>">
                <input type="hidden" name="return_teaching_class_id" value="<?= $selectedTeachingClassId ?>">
                <input type="hidden" name="source_class_id" value="<?= $selectedTeachingClassId ?>">
                <label>Kelas Tujuan
                    <select name="target_class_id" required>
                        <option value="">Pilih Kelas</option>
                        <?php $__whileItems_10 = $teachingClasses;
$__whileKeys_10 = array_keys($__whileItems_10);
$__whileIndex_10 = -1;
while (++$__whileIndex_10 < count($__whileKeys_10)):
    $class = $__whileItems_10[$__whileKeys_10[$__whileIndex_10]]; ?>
                            <?php if ((int) $class['id'] !== $selectedTeachingClassId): ?>
                                <option value="<?= (int) $class['id'] ?>"><?= e($class['class_name']) ?></option>
                            <?php endif; ?>
                        <?php endwhile; ?>
                    </select>
                </label>
                <div class="form-actions"><button class="button primary">Salin Mengajar</button><button type="button" class="button outline" data-close-teaching-dialog>Batal</button></div>
            </form>
        </dialog>
    </section>
    <script>
        (function () {
            var table = document.getElementById('teaching-data-table');
            var search = document.getElementById('teaching-search');
            var pageSize = document.getElementById('teaching-page-size');
            var status = document.getElementById('teaching-table-status');
            var pageLabel = document.getElementById('teaching-current-page');
            var emptyRow = document.getElementById('teaching-empty-row');
            if (!table || !search || !pageSize || !status || !pageLabel || !emptyRow) return;
            var rows = Array.prototype.slice.call(table.querySelectorAll('[data-teaching-row]'));
            var sortHeaders = Array.prototype.slice.call(table.querySelectorAll('thead th[data-sort-column]'));
            var currentPage = 1;
            var sortColumn = -1;
            var sortDirection = 1;

            function matchingRows() {
                var term = search.value.trim().toLocaleLowerCase();
                var matches = rows.filter(function (row) {
                    return Array.prototype.slice.call(row.cells, 0, -1).map(function (cell) {
                        return cell.getAttribute('data-search-value') || cell.textContent;
                    }).join(' ').toLocaleLowerCase().includes(term);
                });
                if (sortColumn >= 0) {
                    matches.sort(function (left, right) {
                        if (sortColumn === 0) return (rows.indexOf(left) - rows.indexOf(right)) * sortDirection;
                        var leftCell = left.cells[sortColumn];
                        var rightCell = right.cells[sortColumn];
                        var leftValue = leftCell.getAttribute('data-search-value') || leftCell.textContent.trim();
                        var rightValue = rightCell.getAttribute('data-search-value') || rightCell.textContent.trim();
                        if (sortColumn === 5) {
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
                document.querySelectorAll('.teaching-pagination [data-page]').forEach(function (button) {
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
            document.querySelectorAll('.teaching-pagination [data-page]').forEach(function (button) {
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
            document.getElementById('copy-teaching').addEventListener('click', function () {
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
            document.getElementById('print-teaching').addEventListener('click', function () { window.print(); });
            document.getElementById('export-teaching').addEventListener('click', function () {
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
                link.download = 'data-mengajar-guru.csv';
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

            var filterForm = document.getElementById('teaching-filter-form');
            var gradeFilter = document.getElementById('teaching-grade-filter');
            var classFilter = document.getElementById('teaching-class-filter');
            function updateClassOptions(resetSelection) {
                var firstOption = '';
                Array.prototype.slice.call(classFilter.options).forEach(function (option) {
                    var available = option.value === '' || option.getAttribute('data-grade') === gradeFilter.value;
                    option.hidden = !available;
                    option.disabled = !available;
                    if (!firstOption && available && option.value !== '') firstOption = option.value;
                });
                var selectedOption = classFilter.options[classFilter.selectedIndex];
                if (resetSelection || !selectedOption || selectedOption.hidden) {
                    classFilter.value = firstOption;
                }
            }
            gradeFilter.addEventListener('change', function () {
                updateClassOptions(true);
                filterForm.submit();
            });
            classFilter.addEventListener('change', function () { filterForm.submit(); });
            updateClassOptions(false);

            var addClass = document.getElementById('teaching-add-class');
            var addSubject = document.getElementById('teaching-add-subject');
            function updateAddSubjectOptions() {
                Array.prototype.slice.call(addSubject.options).forEach(function (option) {
                    var available = option.value === '' || option.getAttribute('data-class-id') === addClass.value;
                    option.hidden = !available;
                    option.disabled = !available;
                });
                addSubject.value = '';
            }
            addClass.addEventListener('change', updateAddSubjectOptions);
            updateAddSubjectOptions();

            document.querySelectorAll('.teaching-teacher-select').forEach(function (select) {
                select.addEventListener('change', function () {
                    if (select.value !== '') select.form.submit();
                });
            });
            document.querySelectorAll('[data-open-teaching-dialog]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var dialog = document.getElementById(button.getAttribute('data-open-teaching-dialog'));
                    if (dialog && typeof dialog.showModal === 'function') dialog.showModal();
                });
            });
            document.querySelectorAll('[data-close-teaching-dialog]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var dialog = button.closest('dialog');
                    if (dialog) dialog.close();
                });
            });
            renderTable();
        }());
    </script>
