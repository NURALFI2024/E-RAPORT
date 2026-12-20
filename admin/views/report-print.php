    <?php
    $classId = (int) ($_GET['class_id'] ?? ($classes[0]['id'] ?? 0));
    $period = (string) ($_GET['period'] ?? $activePeriod);
    $printStudents = [];
    if ($classId > 0 && $period !== '') {
        $statement = $pdo->prepare(
            'SELECT r.student_id, r.generated_at, s.nis, s.nisn, s.full_name,
                    c.class_name, c.grade_level, homeroom.full_name AS homeroom_name,
                    d.attendance_sick, d.attendance_permit, d.attendance_absent, d.extracurricular,
                    d.character_note, d.homeroom_note
             FROM report_cards r
             JOIN students s ON s.id = r.student_id
             JOIN classes c ON c.id = COALESCE(r.class_id, s.class_id)
             LEFT JOIN users homeroom ON homeroom.id = c.homeroom_id
             LEFT JOIN report_details d ON d.student_id = s.id AND d.academic_period = :detail_period
             WHERE COALESCE(r.class_id, s.class_id) = :class_id AND r.academic_period = :report_period
             ORDER BY s.full_name'
        );
        $statement->execute([
            'detail_period' => $period,
            'class_id' => $classId,
            'report_period' => $period,
        ]);
        $printStudents = $statement->fetchAll();
        $gradeStatement = $pdo->prepare(
            'SELECT sub.subject_name, sub.curriculum_group, sub.sort_order, g.task_score, g.midterm_score,
                    g.final_exam_score, g.achievement_note,
                    ROUND((COALESCE(g.task_score, 0) + COALESCE(g.midterm_score, 0) + COALESCE(g.final_exam_score, 0)) /
                        NULLIF((g.task_score IS NOT NULL) + (g.midterm_score IS NOT NULL) + (g.final_exam_score IS NOT NULL), 0), 1) AS average_score
             FROM grades g
             JOIN teaching_assignments a ON a.id = g.assignment_id
             JOIN subjects sub ON sub.id = a.subject_id
             WHERE g.student_id = :student_id AND g.academic_period = :grade_period
               AND g.status IN (\'validated\', \'locked\')
             ORDER BY sub.curriculum_group, sub.sort_order, sub.subject_name'
        );
        $__whileItems_0 =& $printStudents;
        $__whileKeys_0 = array_keys($__whileItems_0);
        $__whileIndex_0 = -1;
        while (++$__whileIndex_0 < count($__whileKeys_0)) {
            $printStudent =& $__whileItems_0[$__whileKeys_0[$__whileIndex_0]];
            $gradeStatement->execute([
                'student_id' => $printStudent['student_id'],
                'grade_period' => $period,
            ]);
            $printStudent['grades'] = $gradeStatement->fetchAll();
        }
        unset($printStudent);
    }
    $requestedStudentId = (int) ($_GET['student_id'] ?? 0);
    $selectedPrintStudent = null;
    $__whileItems_1 = $printStudents;
    $__whileKeys_1 = array_keys($__whileItems_1);
    $__whileIndex_1 = -1;
    while (++$__whileIndex_1 < count($__whileKeys_1)) {
        $candidateStudent = $__whileItems_1[$__whileKeys_1[$__whileIndex_1]];
        if ((int) $candidateStudent['student_id'] === $requestedStudentId) {
            $selectedPrintStudent = $candidateStudent;
            break;
        }
    }
    // student_id=all mencetak seluruh rapor satu kelas sekaligus.
    $printAll = ($_GET['student_id'] ?? '') === 'all';
    $pagesToPrint = $printAll ? $printStudents : ($selectedPrintStudent !== null ? [$selectedPrintStudent] : []);
    $movementStatement = $pdo->prepare(
        'SELECT m.movement_type, destination.class_name AS destination_class
         FROM student_movements m
         LEFT JOIN classes destination ON destination.id = m.to_class_id
         WHERE m.student_id = :student_id AND m.academic_period = :period
           AND m.movement_type IN (\'promotion\', \'graduation\')
         ORDER BY m.created_at DESC, m.id DESC LIMIT 1'
    );
    // Kelulusan kelas ini sudah diproses? Jika ya, yang tidak ikut diluluskan dicetak TIDAK LULUS.
    $graduationCheck = $pdo->prepare(
        'SELECT COUNT(*) FROM student_movements
         WHERE from_class_id = :class_id AND academic_period = :period AND movement_type = \'graduation\''
    );
    $graduationCheck->execute(['class_id' => $classId, 'period' => $period]);
    $graduationProcessed = (int) $graduationCheck->fetchColumn() > 0;
    $printLocation = app_setting('report_print_location');
    $printFooter = app_setting('report_print_footer');
    $printDate = app_setting('report_print_date');
    $printWatermark = app_setting('report_print_watermark');
    $periodParts = explode(' - ', $period, 2);
    $reportSchoolYear = $periodParts[0] ?? $period;
    $reportSemester = $periodParts[1] ?? '';
    $schoolAdministrativeAddress = implode(', ', array_filter([
        $schoolProfile['district'] !== '' ? 'Kecamatan ' . $schoolProfile['district'] : '',
        $schoolProfile['regency'] !== '' ? 'Kabupaten ' . $schoolProfile['regency'] : '',
    ]));
    if ($schoolProfile['province'] !== '') {
        $schoolAdministrativeAddress .= ($schoolAdministrativeAddress !== '' ? ' - ' : '') . $schoolProfile['province'];
    }
    $indonesianMonths = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    ?>
    <link rel="stylesheet" href="../assets/rapor-print.css?v=1">
    <div class="page-heading no-print"><div><h2>Cetak rapor</h2><p>Pratinjau cetak hanya tersedia untuk rapor yang sudah diterbitkan.</p></div><button type="button" class="button primary" onclick="window.print()" <?= $pagesToPrint === [] ? 'disabled' : '' ?>>Cetak / Simpan PDF</button></div>
    <section class="panel no-print"><form method="get" class="toolbar"><input type="hidden" name="tab" value="report-print"><label>Kelas<select name="class_id"><?php $__whileItems_2 = $classes;
$__whileKeys_2 = array_keys($__whileItems_2);
$__whileIndex_2 = -1;
while (++$__whileIndex_2 < count($__whileKeys_2)):
    $class = $__whileItems_2[$__whileKeys_2[$__whileIndex_2]]; ?><option value="<?= (int) $class['id'] ?>" <?= (int) $class['id'] === $classId ? 'selected' : '' ?>><?= e($class['class_name']) ?></option><?php endwhile; ?></select></label><label>Periode<select name="period"><?php $__whileItems_3 = $periods;
$__whileKeys_3 = array_keys($__whileItems_3);
$__whileIndex_3 = -1;
while (++$__whileIndex_3 < count($__whileKeys_3)):
    $periodOption = $__whileItems_3[$__whileKeys_3[$__whileIndex_3]]; ?><option value="<?= e($periodOption) ?>" <?= $periodOption === $period ? 'selected' : '' ?>><?= e($periodOption) ?></option><?php endwhile; ?></select></label><button class="button outline">Tampilkan</button></form></section>
    <?php if ($printStudents === []): ?>
        <div class="notice no-print">Belum ada rapor terbit untuk kelas dan periode yang dipilih. Gunakan menu Kirim Nilai setelah semua syarat validasi terpenuhi.</div>
    <?php else: ?>
        <section class="panel no-print"><div class="panel-head"><div><h3>Daftar rapor terbit</h3><p>Pilih siswa untuk melihat dan mencetak rapornya.</p></div><a class="button outline" href="index.php?tab=report-print&amp;class_id=<?= $classId ?>&amp;period=<?= e(urlencode($period)) ?>&amp;student_id=all">Tampilkan semua rapor</a></div>
            <div class="table-wrap"><table><thead><tr><th>#</th><th>NIS</th><th>NAMA SISWA</th><th>AKSI</th></tr></thead><tbody>
            <?php $__whileItems_4 = $printStudents;
$__whileKeys_4 = array_keys($__whileItems_4);
$__whileIndex_4 = -1;
while (++$__whileIndex_4 < count($__whileKeys_4)):
    $index = $__whileKeys_4[$__whileIndex_4];
    $printStudent = $__whileItems_4[$__whileKeys_4[$__whileIndex_4]]; ?><tr><td><?= $index + 1 ?></td><td><?= e($printStudent['nis']) ?></td><td class="name-cell"><?= e($printStudent['full_name']) ?></td><td><a class="button primary" href="index.php?tab=report-print&amp;class_id=<?= $classId ?>&amp;period=<?= rawurlencode($period) ?>&amp;student_id=<?= (int) $printStudent['student_id'] ?>">Cetak rapor</a></td></tr><?php endwhile; ?>
            </tbody></table></div>
        </section>
    <?php endif; ?>
    <?php if (!$printAll && $requestedStudentId > 0 && $selectedPrintStudent === null): ?><div class="notice no-print">Rapor siswa tidak ditemukan untuk kelas dan periode yang dipilih.</div><?php endif; ?>
    <?php $__whileItems_5 = $pagesToPrint;
$__whileKeys_5 = array_keys($__whileItems_5);
$__whileIndex_5 = -1;
while (++$__whileIndex_5 < count($__whileKeys_5)):
    $printStudent = $__whileItems_5[$__whileKeys_5[$__whileIndex_5]]; ?>
        <?php
        // Kelompok PAI selalu di urutan pertama: Al Qur'an Hadis, Akidah Akhlak, Fikih, SKI.
        $religiousGrades = [];
        $otherGrades = [];
        $reportTotalScore = 0;
        $__whileItems_6 = $printStudent['grades'];
        $__whileKeys_6 = array_keys($__whileItems_6);
        $__whileIndex_6 = -1;
        while (++$__whileIndex_6 < count($__whileKeys_6)) {
            $grade = $__whileItems_6[$__whileKeys_6[$__whileIndex_6]];
            if ($grade['average_score'] !== null) {
                $reportTotalScore += (int) round((float) $grade['average_score']);
            }
            if (subject_parent_group((string) $grade['subject_name']) === 'Agama') {
                $religiousGrades[] = $grade;
            } else {
                $otherGrades[] = $grade;
            }
        }
        $religiousRank = static function (string $name): int {
            $__whileItems_7 = ['/qur/i', '/a(k|q)idah/i', '/fi(k|q)/i', '/sejarah|ski/i'];
            $__whileKeys_7 = array_keys($__whileItems_7);
            $__whileIndex_7 = -1;
            while (++$__whileIndex_7 < count($__whileKeys_7)) {
                $rank = $__whileKeys_7[$__whileIndex_7];
                $pattern = $__whileItems_7[$__whileKeys_7[$__whileIndex_7]];
                if (preg_match($pattern, $name)) {
                    return $rank;
                }
            }
            return 9;
        };
        usort($religiousGrades, static function (array $left, array $right) use ($religiousRank): int {
            return $religiousRank((string) $left['subject_name']) <=> $religiousRank((string) $right['subject_name']);
        });

        // Format isian: "Banjari:Sangat Baik, Futsal:Baik"
        $activityRowsByName = [];
        $__whileItems_8 = preg_split('/[;,\r\n]+/', (string) ($printStudent['extracurricular'] ?? ''));
        $__whileKeys_8 = array_keys($__whileItems_8);
        $__whileIndex_8 = -1;
        while (++$__whileIndex_8 < count($__whileKeys_8)) {
            $item = $__whileItems_8[$__whileKeys_8[$__whileIndex_8]];
            $item = trim($item);
            if ($item === '') {
                continue;
            }
            $activityName = $item;
            $predicate = '';
            $description = '';
            if (preg_match('/^(.+?)\s*[:=(]\s*(sangat baik|baik|cukup|kurang)\s*\)?$/i', $item, $match)) {
                $activityName = trim($match[1]);
                $predicate = ucwords(strtolower($match[2]));
                $prefix = ['Sangat Baik' => 'Sangat aktif', 'Baik' => 'Aktif', 'Cukup' => 'Cukup aktif', 'Kurang' => 'Kurang aktif'][$predicate];
                $description = $prefix . ' dalam kegiatan ' . $activityName;
            }
            $activityKey = mb_strtolower(preg_replace('/\s+/', ' ', $activityName));
            if (!array_key_exists($activityKey, $activityRowsByName) || $predicate !== '') {
                $activityRowsByName[$activityKey] = [$activityName, $predicate, $description];
            }
        }
        $activityRows = array_values($activityRowsByName);
        if ($activityRows === []) {
            $activityRows[] = ['', '', ''];
        }

        $gradeLevel = (int) $printStudent['grade_level'];
        $isEvenSemester = strcasecmp(trim($reportSemester), 'Genap') === 0;
        $movementStatement->execute(['student_id' => $printStudent['student_id'], 'period' => $period]);
        $reportMovement = $movementStatement->fetch() ?: null;
        $resultTitle = $gradeLevel === 9 ? 'Keterangan Kelulusan' : 'Keterangan Kenaikan Kelas';
        $resultLabel = '';
        if (($reportMovement['movement_type'] ?? '') === 'graduation') {
            $resultLabel = 'LULUS';
        } elseif (($reportMovement['movement_type'] ?? '') === 'promotion') {
            $resultLabel = 'Naik ke ' . ($reportMovement['destination_class'] ?: 'kelas berikutnya');
        } elseif ($gradeLevel === 9 && $graduationProcessed) {
            $resultLabel = 'TIDAK LULUS';
        }

        $signedAt = strtotime($printDate ?: $printStudent['generated_at']);
        $signedDate = date('j', $signedAt) . ' ' . $indonesianMonths[(int) date('n', $signedAt)] . ' ' . date('Y', $signedAt);
        $signedPlace = $printLocation ?: ($schoolProfile['district'] ?: $schoolProfile['regency']);
        $pageLabel = $printStudent['class_name'] . '. _ ' . $printStudent['full_name'] . ' _ ' . ($printStudent['nisn'] ?: $printStudent['nis']);
        $qrText = implode(' | ', [$schoolProfile['school_name'], $printStudent['full_name'], $printStudent['nisn'] ?: $printStudent['nis'], $printStudent['class_name'], $period]);
        ?>
        <article class="rapor-page">
            <img class="rapor-seal" src="../assets/logo-kemenag.png" alt="">
            <?php if ($printWatermark !== ''): ?><div class="rapor-watermark-text" aria-hidden="true"><?= e($printWatermark) ?></div><?php endif; ?>
            <header class="rapor-kop">
                <img src="../assets/logo-kemenag.png" alt="Logo Kementerian Agama">
                <p class="rapor-ministry">KEMENTERIAN AGAMA REPUBLIK INDONESIA</p>
                <p class="rapor-school"><?= e($schoolProfile['school_name']) ?></p>
                <p class="rapor-address"><?= e($schoolProfile['address']) ?></p>
                <p class="rapor-address"><?= e($schoolAdministrativeAddress) ?></p>
            </header>
            <div class="rapor-identity">
                <dl>
                    <dt>NAMA</dt><dd><?= e($printStudent['full_name']) ?></dd>
                    <dt>NIS/NISN</dt><dd><?= e($printStudent['nis']) ?> / <?= e($printStudent['nisn'] ?: '-') ?></dd>
                    <dt>Madrasah</dt><dd><?= e($schoolProfile['school_name']) ?></dd>
                    <dt>Alamat</dt><dd><?= e($schoolProfile['address']) ?></dd>
                </dl>
                <dl>
                    <dt>Kelas</dt><dd><?= e($printStudent['class_name']) ?></dd>
                    <dt>Fase</dt><dd><?= $gradeLevel >= 7 && $gradeLevel <= 9 ? 'D' : '-' ?></dd>
                    <dt>Semester</dt><dd><?= e($reportSemester) ?></dd>
                    <dt>Tahun Ajaran</dt><dd><?= e($reportSchoolYear) ?></dd>
                </dl>
            </div>
            <h1 class="rapor-title">CAPAIAN HASIL BELAJAR</h1>
            <table class="rapor-table rapor-grades">
                <colgroup><col style="width:16pt"><col style="width:128pt"><col style="width:52pt"><col></colgroup>
                <thead><tr><th colspan="2">Mata Pelajaran</th><th>Nilai Akhir</th><th>Capaian Kompetensi</th></tr></thead>
                <tbody>
                <?php $subjectNumber = 0; ?>
                <?php if ($religiousGrades !== []): $subjectNumber = 1; ?>
                    <tr><td class="rapor-number" rowspan="<?= count($religiousGrades) + 1 ?>">1</td><td>Pendidikan Agama Islam</td><td></td><td></td></tr>
                    <?php $__whileItems_9 = $religiousGrades;
$__whileKeys_9 = array_keys($__whileItems_9);
$__whileIndex_9 = -1;
while (++$__whileIndex_9 < count($__whileKeys_9)):
    $index = $__whileKeys_9[$__whileIndex_9];
    $grade = $__whileItems_9[$__whileKeys_9[$__whileIndex_9]]; ?>
                        <tr><td><?= chr(65 + $index) ?>. <?= e($grade['subject_name']) ?></td><td class="rapor-score"><?= $grade['average_score'] !== null ? (int) round((float) $grade['average_score']) : '' ?></td><td class="rapor-competency" dir="auto"><?= e($grade['achievement_note']) ?></td></tr>
                    <?php endwhile; ?>
                <?php endif; ?>
                <?php $__whileItems_10 = $otherGrades;
$__whileKeys_10 = array_keys($__whileItems_10);
$__whileIndex_10 = -1;
while (++$__whileIndex_10 < count($__whileKeys_10)):
    $grade = $__whileItems_10[$__whileKeys_10[$__whileIndex_10]]; ?>
                    <tr><td class="rapor-number"><?= ++$subjectNumber ?></td><td><?= e($grade['subject_name']) ?></td><td class="rapor-score"><?= $grade['average_score'] !== null ? (int) round((float) $grade['average_score']) : '' ?></td><td class="rapor-competency"><?= e($grade['achievement_note']) ?></td></tr>
                <?php endwhile; ?>
                    <tr class="rapor-total"><td colspan="2">Jumlah</td><td class="rapor-score"><?= $reportTotalScore ?></td><td></td></tr>
                </tbody>
            </table>
            <footer class="rapor-footer"><span><?= e($pageLabel) ?></span><span>Halaman 1</span></footer>
        </article>
        <article class="rapor-page">
            <img class="rapor-seal" src="../assets/logo-kemenag.png" alt="">
            <?php if ($printWatermark !== ''): ?><div class="rapor-watermark-text" aria-hidden="true"><?= e($printWatermark) ?></div><?php endif; ?>
            <h2 class="rapor-section">Ekstrakurikuler</h2>
            <table class="rapor-table rapor-activities">
                <colgroup><col style="width:27pt"><col style="width:156pt"><col style="width:81pt"><col></colgroup>
                <thead><tr><th>No</th><th>Kegiatan Ekstrakurikuler</th><th>Nilai</th><th>Keterangan</th></tr></thead>
                <tbody>
                <?php $__whileItems_11 = $activityRows;
$__whileKeys_11 = array_keys($__whileItems_11);
$__whileIndex_11 = -1;
while (++$__whileIndex_11 < count($__whileKeys_11)):
    $index = $__whileKeys_11[$__whileIndex_11];
    [$activityName, $predicate, $description] = $__whileItems_11[$__whileKeys_11[$__whileIndex_11]]; ?>
                    <tr><th><?= $index + 1 ?></th><td class="rapor-bold"><?= e($activityName) ?></td><td class="rapor-center"><?= e($predicate) ?></td><td><?= e($description) ?></td></tr>
                <?php endwhile; ?>
                </tbody>
            </table>
            <h2 class="rapor-section">Prestasi</h2>
            <table class="rapor-table">
                <colgroup><col style="width:30pt"><col style="width:156pt"><col></colgroup>
                <thead><tr><th>No</th><th>Jenis Prestasi</th><th>Keterangan</th></tr></thead>
                <tbody><?php for ($number = 1; $number <= 3; $number++): ?><tr><th><?= $number ?></th><td></td><td></td></tr><?php endfor; ?></tbody>
            </table>
            <h2 class="rapor-section">Ketidakhadiran</h2>
            <table class="rapor-table rapor-attendance">
                <colgroup><col style="width:183pt"><col style="width:82pt"><col></colgroup>
                <tbody>
                    <tr><td class="rapor-bold">Sakit</td><td class="rapor-center"><?= (int) ($printStudent['attendance_sick'] ?? 0) ?></td><td>Hari</td></tr>
                    <tr><td class="rapor-bold">Izin</td><td class="rapor-center"><?= (int) ($printStudent['attendance_permit'] ?? 0) ?></td><td>Hari</td></tr>
                    <tr><td class="rapor-bold">Alpa</td><td class="rapor-center"><?= (int) ($printStudent['attendance_absent'] ?? 0) ?></td><td>Hari</td></tr>
                </tbody>
            </table>
            <h2 class="rapor-section">Catatan Wali Kelas</h2>
            <div class="rapor-box">
                <?php if (trim((string) ($printStudent['character_note'] ?? '')) !== ''): ?><p><?= nl2br(e($printStudent['character_note'])) ?></p><?php endif; ?>
                <?php if (trim((string) ($printStudent['homeroom_note'] ?? '')) !== ''): ?><p><?= nl2br(e($printStudent['homeroom_note'])) ?></p><?php endif; ?>
            </div>
            <h2 class="rapor-section">Tanggapan Orang Tua/Wali</h2>
            <div class="rapor-box rapor-box-parent"></div>
            <?php if ($isEvenSemester): ?><div class="rapor-result"><?= e($resultTitle) ?>:<b><?= e($resultLabel) ?></b></div><?php endif; ?>
            <div class="rapor-signatures">
                <div class="rapor-sign-parent">Orang Tua/Wali<span></span></div>
                <div class="rapor-sign-homeroom"><?= e(implode(', ', array_filter([$signedPlace, $signedDate]))) ?><br>Wali Kelas<br><b><?= e($printStudent['homeroom_name'] ?: '') ?></b>NIP.</div>
                <div class="rapor-qr" data-qr="<?= e($qrText) ?>"><img src="../assets/logo-kemenag.png" alt=""></div>
                <div class="rapor-sign-head">Mengetahui<br>Kepala Madrasah<br><b><?= e($schoolProfile['headmaster_name']) ?></b>NIP. <?= e($schoolProfile['headmaster_employee_number']) ?></div>
            </div>
            <?php if ($printFooter !== ''): ?><p class="rapor-note"><?= e($printFooter) ?></p><?php endif; ?>
            <footer class="rapor-footer"><span><?= e($pageLabel) ?></span><span>Halaman 2</span></footer>
        </article>
    <?php endwhile; ?>
    <?php if ($pagesToPrint !== []): ?>
        <script src="../assets/qrcode.js"></script>
        <script>
            qrcode.stringToBytes = qrcode.stringToBytesFuncs['UTF-8'];
            document.querySelectorAll('[data-qr]').forEach(function (box) {
                var code = qrcode(0, 'H');
                code.addData(box.getAttribute('data-qr'));
                code.make();
                box.insertAdjacentHTML('afterbegin', code.createSvgTag({scalable: true, margin: 0}));
            });
        </script>
    <?php endif; ?>
