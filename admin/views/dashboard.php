    <?php
    $stats = [
        'siswa' => (int) $pdo->query('SELECT COUNT(*) FROM students WHERE status = \'active\'')->fetchColumn(),
        'guru' => (int) $pdo->query('SELECT COUNT(*) FROM users WHERE role IN (\'guru\', \'wali\') AND is_active = 1')->fetchColumn(),
        'kelas' => (int) $pdo->query('SELECT COUNT(*) FROM classes')->fetchColumn(),
        'kokurikuler' => count($activities),
    ];
    $recentActivities = $pdo->query(
        'SELECT actor, actor_role, action_text, occurred_at
         FROM (
             SELECT COALESCE(u.full_name, \'Operator\') AS actor, \'Operator\' AS actor_role,
                    CONCAT(\'Menerbitkan rapor · \', r.academic_period) AS action_text, r.generated_at AS occurred_at
             FROM report_cards r
             LEFT JOIN users u ON u.id = r.generated_by
             UNION ALL
             SELECT u.full_name AS actor,
                    CASE WHEN u.role = \'wali\' THEN \'Wali kelas\' ELSE \'Guru\' END AS actor_role,
                    CONCAT(\'Memperbarui nilai · \', s.subject_name, \' · \', c.class_name) AS action_text,
                    g.updated_at AS occurred_at
             FROM grades g
             JOIN teaching_assignments a ON a.id = g.assignment_id
             JOIN users u ON u.id = a.teacher_id
             JOIN subjects s ON s.id = a.subject_id
             JOIN classes c ON c.id = a.class_id
             WHERE g.status IN (\'submitted\', \'validated\', \'locked\')
         ) AS activity_feed
         ORDER BY occurred_at DESC LIMIT 10'
    );
    $recentActivities = $recentActivities->fetchAll();
    ?>
    <div class="page-heading"><div><h2>Assalamu'alaikum, <?= e($user['full_name']) ?></h2><p>Ringkasan pengelolaan madrasah · <?= e($activePeriod) ?></p></div><a class="button primary" href="index.php?tab=reports">Kelola rapor <span>→</span></a></div>
    <div class="stats-grid operator-metrics">
        <div class="stat-card"><div><span class="stat-label">GURU AKTIF</span><strong class="stat-value"><?= $stats['guru'] ?></strong></div><span class="stat-icon" aria-hidden="true">♟</span></div>
        <div class="stat-card"><div><span class="stat-label">SISWA</span><strong class="stat-value"><?= $stats['siswa'] ?></strong></div><span class="stat-icon" aria-hidden="true">♙</span></div>
        <div class="stat-card"><div><span class="stat-label">KELAS</span><strong class="stat-value"><?= $stats['kelas'] ?></strong></div><span class="stat-icon" aria-hidden="true">▦</span></div>
        <div class="stat-card"><div><span class="stat-label">KOKURIKULER</span><strong class="stat-value"><?= $stats['kokurikuler'] ?></strong></div><span class="stat-icon" aria-hidden="true">✿</span></div>
    </div>
    <section class="rdm-info"><h3>Info RDM</h3><p>Selamat datang di Rapor Digital Madrasah <?= e($schoolProfile['school_name']) ?>. Gunakan menu di samping untuk mengelola data guru, siswa, kegiatan kokurikuler, dan penerbitan rapor.</p><p>Periode akademik aktif: <b><?= e($activePeriod ?: 'Belum diatur') ?></b>.</p><b>Madrasah Maju, Bermutu, Mendunia</b></section>
    <section class="panel dashboard-section"><div class="panel-head"><div><h3>Aktivitas rapor &amp; nilai</h3><p>Catatan data terbaru yang tersimpan di sistem</p></div></div>
        <div class="table-wrap"><table class="activity-table"><thead><tr><th>USER</th><th>LEVEL</th><th>AKTIVITAS</th><th>WAKTU</th></tr></thead><tbody>
        <?php $__whileItems_0 = $recentActivities;
$__whileKeys_0 = array_keys($__whileItems_0);
$__whileIndex_0 = -1;
while (++$__whileIndex_0 < count($__whileKeys_0)):
    $activity = $__whileItems_0[$__whileKeys_0[$__whileIndex_0]]; ?><tr>
            <td><div class="activity-person"><span class="activity-avatar"><?= e(mb_strtoupper(mb_substr($activity['actor'], 0, 1))) ?></span><?= e($activity['actor']) ?></div></td>
            <td><?= e($activity['actor_role']) ?></td><td><?= e($activity['action_text']) ?></td>
            <td><?= e(date('d M Y H:i', strtotime($activity['occurred_at']))) ?></td>
        </tr><?php endwhile; ?>
        <?php if ($recentActivities === []): ?><tr><td colspan="4" class="empty-state">Belum ada aktivitas rapor atau nilai.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
