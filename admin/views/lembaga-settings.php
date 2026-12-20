    <div class="page-heading"><div><h2>Pengaturan Lembaga</h2><p>Periode akademik aktif dan preferensi aplikasi madrasah.</p></div></div>
    <section class="panel"><div class="panel-head"><div><h3>Periode akademik aktif</h3><p>Perubahan periode tersinkron ke badge operator serta proses nilai dan rapor.</p></div></div>
        <?php if ($activePeriodRow): ?>
            <form method="post" class="toolbar">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="update_academic_period_settings"><input type="hidden" name="return_tab" value="lembaga-settings">
                <label>Tahun ajaran<select name="school_year" required><?php $__whileItems_0 = (
$availableSchoolYears
);
$__whileKeys_0 = array_keys($__whileItems_0);
$__whileIndex_0 = 0;
while ($__whileIndex_0 < count($__whileKeys_0)) :
    $__whileKey_0 = $__whileKeys_0[$__whileIndex_0];
    $schoolYearOption = $__whileItems_0[$__whileKey_0];
    ++$__whileIndex_0; ?><option value="<?= e($schoolYearOption) ?>" <?= $schoolYearOption === $activePeriodRow['school_year'] ? 'selected' : '' ?>><?= e($schoolYearOption) ?></option><?php endwhile; ?></select></label>
                <label>Semester<select name="semester" id="active-semester" required><?php $__whileItems_1 = (
$periodRows
);
$__whileKeys_1 = array_keys($__whileItems_1);
$__whileIndex_1 = 0;
while ($__whileIndex_1 < count($__whileKeys_1)) :
    $__whileKey_1 = $__whileKeys_1[$__whileIndex_1];
    $periodOption = $__whileItems_1[$__whileKey_1];
    ++$__whileIndex_1; ?><option value="<?= e($periodOption['semester']) ?>" data-school-year="<?= e($periodOption['school_year']) ?>" <?= $periodOption['period_name'] === $activePeriodRow['period_name'] ? 'selected' : '' ?>><?= e($periodOption['semester']) ?></option><?php endwhile; ?></select></label>
                <button class="button primary">Simpan periode aktif</button>
            </form>
            <script>
                (function () {
                    var year = document.querySelector('[name="school_year"]');
                    var semester = document.getElementById('active-semester');
                    if (!year || !semester) return;
                    function filterSemesters() {
                        Array.prototype.forEach.call(semester.options, function (option) {
                            option.disabled = option.getAttribute('data-school-year') !== year.value;
                            option.hidden = option.disabled;
                        });
                        if (semester.selectedOptions.length && semester.selectedOptions[0].disabled) {
                            var available = Array.prototype.find.call(semester.options, function (option) {
                                return !option.disabled;
                            });
                            if (available) semester.value = available.value;
                        }
                    }
                    year.addEventListener('change', filterSemesters);
                    filterSemesters();
                }());
            </script>
        <?php else: ?>
            <p>Belum ada periode akademik. Buat periode terlebih dahulu pada halaman <a href="index.php?tab=reports">Rapor</a>.</p>
        <?php endif; ?>
    </section>
    <section class="panel"><div class="panel-head"><div><h3>Kurikulum dan integrasi</h3><p>Pengaturan tersimpan di database; rahasia integrasi tidak disimpan di aplikasi.</p></div></div>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="update_app_settings"><input type="hidden" name="return_tab" value="lembaga-settings">
            <div class="form-grid">
                <label>Kurikulum aktif
                    <select name="active_curriculum" required>
                        <?php $__whileItems_2 = (
curriculum_options()
);
$__whileKeys_2 = array_keys($__whileItems_2);
$__whileIndex_2 = 0;
while ($__whileIndex_2 < count($__whileKeys_2)) :
    $__whileKey_2 = $__whileKeys_2[$__whileIndex_2];
    $curriculumOption = $__whileItems_2[$__whileKey_2];
    ++$__whileIndex_2; ?>
                            <option value="<?= e($curriculumOption) ?>" <?= $activeCurriculum === $curriculumOption ? 'selected' : '' ?>><?= e($curriculumOption) ?></option>
                        <?php endwhile; ?>
                    </select>
                    <small class="muted">Perubahan akan diterapkan ke semua kelas dan menyinkronkan mapelnya.</small>
                </label>
            </div>
            <div class="form-actions"><button class="button primary">Simpan pengaturan</button></div>
        </form>
    </section>
