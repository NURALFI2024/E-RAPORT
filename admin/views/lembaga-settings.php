    <div class="page-heading"><div><h2>Pengaturan Lembaga</h2><p>Periode akademik aktif dan preferensi aplikasi madrasah.</p></div></div>
    <section class="panel"><div class="panel-head"><div><h3>Periode akademik aktif</h3><p>Perubahan periode tersinkron ke badge operator serta proses nilai dan rapor.</p></div></div>
        <?php if ($activePeriodRow): ?>
            <form method="post" class="toolbar">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="update_academic_period_settings"><input type="hidden" name="return_tab" value="lembaga-settings">
                <label>Tahun ajaran<select name="school_year" required><?php foreach ($availableSchoolYears as $schoolYearOption): ?><option value="<?= e($schoolYearOption) ?>" <?= $schoolYearOption === $activePeriodRow['school_year'] ? 'selected' : '' ?>><?= e($schoolYearOption) ?></option><?php endforeach; ?></select></label>
                <label>Semester<select name="semester" id="active-semester" required><?php foreach ($periodRows as $periodOption): ?><option value="<?= e($periodOption['semester']) ?>" data-school-year="<?= e($periodOption['school_year']) ?>" <?= $periodOption['period_name'] === $activePeriodRow['period_name'] ? 'selected' : '' ?>><?= e($periodOption['semester']) ?></option><?php endforeach; ?></select></label>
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
            <?php if (!$recaptchaKeysConfigured): ?><input type="hidden" name="recaptcha_enabled" value="0"><?php endif; ?>
            <div class="form-grid">
                <label>Kurikulum aktif
                    <select name="active_curriculum" required>
                        <?php foreach (curriculum_options() as $curriculumOption): ?>
                            <option value="<?= e($curriculumOption) ?>" <?= $activeCurriculum === $curriculumOption ? 'selected' : '' ?>><?= e($curriculumOption) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small class="muted">Perubahan akan diterapkan ke semua kelas dan menyinkronkan mapelnya.</small>
                </label>
                <?php if ($recaptchaKeysConfigured): ?>
                    <label>Google reCAPTCHA<select name="recaptcha_enabled"><option value="0" <?= $recaptchaEnabled ? '' : 'selected' ?>>Nonaktif</option><option value="1" <?= $recaptchaEnabled ? 'selected' : '' ?>>Aktif</option></select></label>
                <?php else: ?>
                    <label>Google reCAPTCHA<input value="Belum dikonfigurasi" disabled></label>
                <?php endif; ?>
            </div>
            <div class="form-actions"><button class="button primary">Simpan pengaturan</button></div>
        </form>
    </section>
