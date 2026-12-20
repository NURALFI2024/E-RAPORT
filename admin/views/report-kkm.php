<?php
$classId = (int) ($_GET['class_id'] ?? ($classes[0]['id'] ?? 0));
$period = (string) ($_GET['period'] ?? $activePeriod);
$kkmRows = [];
if ($classId > 0 && $period !== '') {
    $statement = $pdo->prepare(
        'SELECT s.id, s.subject_name, s.curriculum_group, k.kkm
         FROM class_subjects cs
         JOIN subjects s ON s.id = cs.subject_id
         LEFT JOIN class_subject_kkm k
           ON k.class_id = cs.class_id AND k.subject_id = cs.subject_id AND k.academic_period = :period
         WHERE cs.class_id = :class_id
         ORDER BY s.curriculum_group, s.sort_order, s.subject_name'
    );
    $statement->execute(['period' => $period, 'class_id' => $classId]);
    $kkmRows = $statement->fetchAll();
}
?>
<div class="page-heading"><div><h2>KKM Mata Pelajaran</h2><p>Atur batas ketuntasan per kelas dan periode.</p></div></div>
<section class="panel">
    <form method="get" class="toolbar">
        <input type="hidden" name="tab" value="report-kkm">
        <label>Kelas<select name="class_id">
            <?php $classIndex = 0; while ($classIndex < count($classes)): $class = $classes[$classIndex]; ?>
                <option value="<?= (int) $class['id'] ?>" <?= (int) $class['id'] === $classId ? 'selected' : '' ?>><?= e($class['class_name']) ?></option>
            <?php ++$classIndex; endwhile; ?>
        </select></label>
        <label>Periode<select name="period">
            <?php $periodIndex = 0; while ($periodIndex < count($periods)): $periodOption = $periods[$periodIndex]; ?>
                <option value="<?= e($periodOption) ?>" <?= $periodOption === $period ? 'selected' : '' ?>><?= e($periodOption) ?></option>
            <?php ++$periodIndex; endwhile; ?>
        </select></label>
        <button class="button outline">Tampilkan</button>
    </form>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="save_kkm">
        <input type="hidden" name="return_tab" value="report-kkm">
        <input type="hidden" name="class_id" value="<?= $classId ?>">
        <input type="hidden" name="academic_period" value="<?= e($period) ?>">
        <div class="table-wrap"><table><thead><tr><th>MATA PELAJARAN</th><th>KELOMPOK</th><th>KKM (0–100)</th></tr></thead><tbody>
            <?php $kkmIndex = 0; while ($kkmIndex < count($kkmRows)): $row = $kkmRows[$kkmIndex]; ?>
                <tr><td class="name-cell"><?= e($row['subject_name']) ?></td><td><?= e($row['curriculum_group']) ?></td><td><input type="number" min="0" max="100" step="0.01" name="kkm[<?= (int) $row['id'] ?>]" value="<?= e($row['kkm']) ?>" required style="width:120px"></td></tr>
            <?php ++$kkmIndex; endwhile; ?>
            <?php if ($kkmRows === []): ?><tr><td colspan="3" class="empty-state">Belum ada mapel yang terhubung ke kelas ini.</td></tr><?php endif; ?>
        </tbody></table></div>
        <?php if ($kkmRows !== []): ?><div class="form-actions"><button class="button primary">Simpan KKM</button></div><?php endif; ?>
    </form>
</section>
