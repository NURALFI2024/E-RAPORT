    <?php
    $coordinatorGrade = $_GET['grade_level'] ?? 'all';
    if (!is_string($coordinatorGrade) || !in_array($coordinatorGrade, ['all', '7', '8', '9'], true)) {
        $coordinatorGrade = 'all';
    }
    $coordinatorPeriod = (string) ($activePeriodRow['period_name'] ?? $activePeriod);
    $coordinatorSql = 'SELECT c.id AS class_id, c.class_name, c.grade_level, c.major, c.class_type, c.curriculum,
                              (SELECT COUNT(*) FROM students s WHERE s.class_id = c.id AND s.status = \'active\') AS student_count,
                              cc.id AS coordinator_id, u.id AS teacher_id, u.full_name AS coordinator_name
                       FROM classes c
                       LEFT JOIN class_coordinators cc
                         ON cc.class_id = c.id AND cc.academic_period = :period
                       LEFT JOIN users u ON u.id = cc.teacher_id
                       WHERE (:grade_level = \'all\' OR c.grade_level = :grade_level_filter)
                       ORDER BY c.grade_level, c.class_name';
    $coordinatorStatement = $pdo->prepare($coordinatorSql);
    $coordinatorStatement->execute([
        'period' => $coordinatorPeriod,
        'grade_level' => $coordinatorGrade,
        'grade_level_filter' => (int) $coordinatorGrade,
    ]);
    $coordinatorClasses = $coordinatorStatement->fetchAll();
    ?>
    <section class="panel coordinator-panel">
        <div class="coordinator-heading"><h2>Data Koordinator Kokurikuler</h2><p>Master Data</p></div>
        <form method="get" class="coordinator-grade-filter class-no-print" id="coordinator-grade-form">
            <input type="hidden" name="tab" value="activities">
            <label for="coordinator-grade-filter">Tingkat</label>
            <select id="coordinator-grade-filter" name="grade_level">
                <option value="all" <?= $coordinatorGrade === 'all' ? 'selected' : '' ?>>--Pilih--</option>
                <?php $__whileItems_0 = $gradeLabels;
$__whileKeys_0 = array_keys($__whileItems_0);
$__whileIndex_0 = -1;
while (++$__whileIndex_0 < count($__whileKeys_0)):
    $gradeValue = $__whileKeys_0[$__whileIndex_0];
    $gradeLabel = $__whileItems_0[$__whileKeys_0[$__whileIndex_0]]; ?>
                    <option value="<?= $gradeValue ?>" <?= $coordinatorGrade === (string) $gradeValue ? 'selected' : '' ?>><?= e($gradeLabel) ?></option>
                <?php endwhile; ?>
            </select>
        </form>
        <div class="class-table-tools coordinator-table-tools class-no-print" data-table-tools="coordinator-data">
            <div class="class-table-actions">
                <button class="class-tool-button" type="button" data-table-copy="coordinator-data">Copy</button>
                <button class="class-tool-button" type="button" data-table-print="coordinator-data">Print</button>
                <button class="class-tool-button" type="button" data-table-export="coordinator-data">Excel</button>
                <label>Show
                    <select data-table-size="coordinator-data">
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
                <input type="search" data-table-search="coordinator-data" autocomplete="off">
            </label>
        </div>
        <div class="table-wrap">
            <table class="class-data-table coordinator-data-table" id="coordinator-data">
                <thead><tr>
                    <th>No</th><th data-sort-column="1">Nama Kelas</th><th data-sort-column="2">Jumlah Siswa</th>
                    <th data-sort-column="3">Tingkat</th><th data-sort-column="4">Jurusan</th>
                    <th data-sort-column="5">Jenis</th><th data-sort-column="6">Kurikulum</th>
                    <th data-sort-column="7">Koordinator</th><th>Aksi</th>
                </tr></thead>
                <tbody>
                    <?php $__whileItems_2 = $coordinatorClasses;
$__whileKeys_2 = array_keys($__whileItems_2);
$__whileIndex_2 = -1;
while (++$__whileIndex_2 < count($__whileKeys_2)):
    $class = $__whileItems_2[$__whileKeys_2[$__whileIndex_2]]; ?>
                        <?php $curriculumLabel = $class['curriculum'] === 'Kurikulum Merdeka' ? 'Kurmer' : ($class['curriculum'] === 'Kurikulum 2013' ? 'K13' : $class['curriculum']); ?>
                        <tr data-table-row>
                            <td data-row-number></td>
                            <td class="name-cell"><?= e($class['class_name']) ?></td>
                            <td><?= (int) $class['student_count'] ?></td>
                            <td><?= e($gradeLabels[(int) $class['grade_level']] ?? (string) $class['grade_level']) ?></td>
                            <td><?= e($class['major']) ?></td>
                            <td><?= e($class['class_type']) ?></td>
                            <td><?= e($curriculumLabel) ?></td>
                            <td><?= e($class['coordinator_name'] ?? 'Belum ditentukan') ?></td>
                            <td>
                                <div class="coordinator-row-actions">
                                    <button class="coordinator-change-button" type="button"
                                        data-open-coordinator-dialog
                                        data-class-id="<?= (int) $class['class_id'] ?>"
                                        data-class-name="<?= e($class['class_name']) ?>"
                                        data-teacher-id="<?= (int) ($class['teacher_id'] ?? 0) ?>">
                                        <?= $class['coordinator_id'] ? 'Ganti' : 'Atur' ?>
                                    </button>
                                    <?php if ($class['coordinator_id']): ?>
                                        <form method="post" onsubmit="return confirm('Hapus koordinator kelas ini?')">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="delete_class_coordinator">
                                            <input type="hidden" name="return_tab" value="activities">
                                            <input type="hidden" name="return_grade_level" value="<?= e($coordinatorGrade) ?>">
                                            <input type="hidden" name="coordinator_id" value="<?= (int) $class['coordinator_id'] ?>">
                                            <button class="coordinator-delete-button" type="submit">Hapus</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                    <tr class="class-empty-row" data-table-empty><td colspan="9">Tidak ada data kelas.</td></tr>
                </tbody>
            </table>
        </div>
        <div class="class-table-footer class-no-print">
            <span data-table-status="coordinator-data" aria-live="polite"></span>
            <nav class="class-pagination" data-table-pages="coordinator-data" aria-label="Navigasi daftar koordinator"></nav>
        </div>
    </section>
    <dialog class="class-dialog coordinator-dialog" id="coordinator-dialog" aria-labelledby="coordinator-dialog-title">
        <div class="class-dialog-head">
            <div><h3 id="coordinator-dialog-title">Atur Koordinator Kokurikuler</h3><p id="coordinator-dialog-class"></p></div>
            <button class="button outline" type="button" data-close-coordinator-dialog>Tutup</button>
        </div>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="save_class_coordinator">
            <input type="hidden" name="return_tab" value="activities">
            <input type="hidden" name="return_grade_level" value="<?= e($coordinatorGrade) ?>">
            <input type="hidden" name="class_id" id="coordinator-dialog-class-id">
            <label>Koordinator
                <select name="teacher_id" id="coordinator-dialog-teacher" required>
                    <option value="">Pilih koordinator</option>
                    <?php $__whileItems_3 = $teachers;
$__whileKeys_3 = array_keys($__whileItems_3);
$__whileIndex_3 = -1;
while (++$__whileIndex_3 < count($__whileKeys_3)):
    $teacher = $__whileItems_3[$__whileKeys_3[$__whileIndex_3]]; ?>
                        <option value="<?= (int) $teacher['id'] ?>"><?= e($teacher['full_name']) ?></option>
                    <?php endwhile; ?>
                </select>
            </label>
            <div class="form-actions"><button class="button primary" type="submit">Simpan</button></div>
        </form>
    </dialog>
    <script>
        (function () {
            var gradeForm = document.getElementById('coordinator-grade-form');
            var gradeFilter = document.getElementById('coordinator-grade-filter');
            if (gradeForm && gradeFilter) {
                gradeFilter.addEventListener('change', function () { gradeForm.submit(); });
            }
            var dialog = document.getElementById('coordinator-dialog');
            var classId = document.getElementById('coordinator-dialog-class-id');
            var teacherSelect = document.getElementById('coordinator-dialog-teacher');
            var classLabel = document.getElementById('coordinator-dialog-class');
            if (dialog && classId && teacherSelect && classLabel) {
                document.querySelectorAll('[data-open-coordinator-dialog]').forEach(function (button) {
                    button.addEventListener('click', function () {
                        classId.value = button.getAttribute('data-class-id') || '';
                        classLabel.textContent = button.getAttribute('data-class-name') || '';
                        teacherSelect.value = button.getAttribute('data-teacher-id') || '';
                        dialog.showModal();
                    });
                });
                document.querySelectorAll('[data-close-coordinator-dialog]').forEach(function (button) {
                    button.addEventListener('click', function () { dialog.close(); });
                });
            }
        }());
    </script>