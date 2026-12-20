<?php
declare(strict_types=1);

function render_header(string $title, string $active, array $user, ?array $menuOverride = null): void
{
    $periods = academic_periods();
    $currentPeriod = $periods[0] ?? '';
    $periodParts = explode(' - ', $currentPeriod, 2);
    $schoolYear = $periodParts[0] !== '' ? $periodParts[0] : '2026/2027';
    $semester = $periodParts[1] ?? '';
    $periodLabel = $semester !== ''
        ? 'SEMESTER ' . mb_strtoupper($semester) . ' · ' . $schoolYear
        : 'PERIODE BELUM DIATUR';
    $schoolName = db()->query('SELECT school_name FROM school_profile WHERE id = 1')->fetchColumn()
        ?: 'MTsN Mojosari';
    $assessmentSystem = app_setting('assessment_system', 'Kurikulum Merdeka');
    $dashboardLayout = in_array($user['role'], ['operator', 'guru', 'wali'], true);
    $menus = $menuOverride ?? match ($user['role']) {
        'operator' => [
            ['dashboard', 'Dashboard', 'index.php', '▦', null],
            ['profile', 'Profil Madrasah', 'index.php?tab=profile', '⚙', null],
            ['lembaga', 'Lembaga', '#', '▤', 'PENGATURAN', [
                ['lembaga-settings', 'Pengaturan', 'index.php?tab=lembaga-settings'],
                ['subjects', 'Mata Pelajaran', 'index.php?tab=subjects'],
                ['classes', 'Kelas', 'index.php?tab=classes'],
            ]],
            ['guru', 'Guru', '#', '♟', 'PENGATURAN', [
                ['staff', 'Data Guru', 'index.php?tab=staff'],
                ['teaching', 'Mengajar', 'index.php?tab=teaching'],
            ]],
            ['siswa', 'Siswa', '#', '♙', 'PENGATURAN', [
                ['students', 'Data Siswa', 'index.php?tab=students'],
                ['student-promotion', 'Naik Kelas', 'index.php?tab=student-promotion'],
                ['student-transfer', 'Pindah Kelas', 'index.php?tab=student-transfer'],
                ['student-history', 'Riwayat Siswa', 'index.php?tab=student-history'],
                ['student-alumni', 'Data Alumni', 'index.php?tab=student-alumni'],
            ]],
            ['activities', 'Kokurikuler', '#', '✿', 'PENGATURAN', [
                ['activities', 'Koordinator', 'index.php?tab=activities'],
            ]],
            ['rapor', 'Rapor', '#', '▤', 'PENGATURAN', [
                ['report-extracurricular', 'Ekstrakurikuler', 'index.php?tab=report-extracurricular'],
                ['report-kkm', 'Nilai KKM', 'index.php?tab=report-kkm'],
                ['report-settings', 'Pengaturan Cetak', 'index.php?tab=report-settings'],
                ['report-status', 'Status Nilai', 'index.php?tab=report-status'],
                ['report-print', 'Cetak Rapor', 'index.php?tab=report-print'],
                ['report-average', 'Rata-rata Rapor', 'index.php?tab=report-average'],
                ['report-send', 'Kirim Nilai', 'index.php?tab=report-send'],
            ]],
            ['accounts', 'Admin Aplikasi', 'index.php?tab=accounts', '⚙', 'ADMINISTRASI'],
            ['backup', 'Backup Restore', 'index.php?tab=backup', '⇧', 'ADMINISTRASI'],
            ...($user['role'] === 'operator' ? [['akun-siswa', 'Akun siswa', '../admin/akun_siswa.php', '♙', 'AKUN']] : []),
            ['sandi', 'Ganti sandi', '../sandi.php', '✱', 'AKUN'],
            ['logout', 'Logout', '../logout.php', '↪', 'AKUN'],
        ],
        'guru', 'wali' => [
            ['dashboard', 'Ringkasan', 'index.php'],
            ['grades', 'Input nilai', 'index.php?tab=grades'],
            ['homeroom', 'Wali kelas', 'index.php?tab=homeroom'],
        ],
        default => [
            ['dashboard', 'Rapor saya', 'index.php'],
        ],
    };
    if ($dashboardLayout && $user['role'] !== 'operator') {
        $__whileKeys_0 = array_keys($menus);
        $__whileIndex_0 = 0;
        while ($__whileIndex_0 < count($__whileKeys_0)) {
            $__whileKey_0 = $__whileKeys_0[$__whileIndex_0];
            $menu =& $menus[$__whileKey_0];
            ++$__whileIndex_0;
            $menu = array_pad($menu, 6, null);
            $menu[3] = $menu[3] ?? match ($menu[0]) {
                'dashboard' => '▦',
                'homeroom' => '⚑',
                default => '▤',
            };
            $menu[4] = $menu[4] ?? null;
        }
        unset($menu);
        $menus[] = ['sandi', 'Ganti sandi', '../sandi.php', '✱', 'AKUN'];
        $menus[] = ['logout', 'Logout', '../logout.php', '↪', 'AKUN'];
    }
    if (!$dashboardLayout && $user['role'] !== 'operator') {
        $menus[] = ['sandi', 'Ganti sandi', '../sandi.php'];
    }
    ?>
    <!doctype html>
    <html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?= e($title) ?> · RDM Lite</title>
        <link rel="stylesheet" href="../assets/style.css">
    </head>
    <body class="app-page<?= $dashboardLayout ? ' dashboard-shell' : ' student-shell' ?>">
    <aside class="sidebar" id="app-sidebar">
        <?php if ($dashboardLayout): ?>
            <div class="sidebar-brand">
                <a class="brand" href="<?= e($menus[0][2]) ?>">
                    <img class="brand-mark small" src="../assets/logo-kemenag.png" alt="Logo Kementerian Agama">
                    <span><b>RDM</b><small><?= e($schoolName) ?></small></span>
                </a>
                <?php if ($user['role'] === 'operator' && $periods !== []): ?>
                    <details class="side-period-picker">
                        <summary class="side-period"><?= e($periodLabel) ?></summary>
                        <div class="side-period-menu">
                            <?php $__whileItems_1 = (
$periods
);
$__whileKeys_1 = array_keys($__whileItems_1);
$__whileIndex_1 = 0;
while ($__whileIndex_1 < count($__whileKeys_1)) :
    $__whileKey_1 = $__whileKeys_1[$__whileIndex_1];
    $periodOption = $__whileItems_1[$__whileKey_1];
    ++$__whileIndex_1;
                                $optionParts = explode(' - ', $periodOption, 2);
                                $optionLabel = isset($optionParts[1])
                                    ? 'SEMESTER ' . mb_strtoupper($optionParts[1]) . ' · ' . $optionParts[0]
                                    : $periodOption;
                            ?>
                                <form method="post">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="set_active_period">
                                    <input type="hidden" name="return_tab" value="<?= e($active) ?>">
                                    <input type="hidden" name="period" value="<?= e($periodOption) ?>">
                                    <button class="side-period-option<?= $periodOption === $currentPeriod ? ' active' : '' ?>" type="submit">
                                        <?= e($optionLabel) ?>
                                    </button>
                                </form>
                            <?php endwhile; ?>
                        </div>
                    </details>
                <?php else: ?>
                    <div class="side-period"><?= e($periodLabel) ?></div>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <a class="brand" href="<?= e($menus[0][2]) ?>">
                <span class="brand-mark small">R</span>
                <span><b>RDM Lite</b><small>MTs · <?= e($assessmentSystem) ?></small></span>
            </a>
        <?php endif; ?>
        <?php if (!$dashboardLayout): ?><div class="side-label">MENU UTAMA</div><?php endif; ?>
        <nav class="side-nav">
            <?php if ($dashboardLayout): ?>
                <?php $currentGroup = null; ?>
                <?php $__whileItems_2 = (
$menus
);
$__whileKeys_2 = array_keys($__whileItems_2);
$__whileIndex_2 = 0;
while ($__whileIndex_2 < count($__whileKeys_2)) :
    $__whileKey_2 = $__whileKeys_2[$__whileIndex_2];
    $menu = $__whileItems_2[$__whileKey_2];
    ++$__whileIndex_2; ?>
                    <?php [$key, $label, $href, $icon, $group, $children] = array_pad($menu, 6, null); ?>
                    <?php if ($group !== $currentGroup): ?>
                        <?php if ($group !== null): ?><div class="side-label"><?= e($group) ?></div><?php endif; ?>
                        <?php $currentGroup = $group; ?>
                    <?php endif; ?>
                    <?php if (is_array($children)): ?>
                        <?php $childIsActive = in_array($active, array_column($children, 0), true); ?>
                        <details class="side-submenu" <?= $childIsActive ? 'open' : '' ?>>
                            <summary class="<?= $childIsActive ? 'active' : '' ?>">
                                <span class="nav-icon" aria-hidden="true"><?= e($icon) ?></span><?= e($label) ?>
                                <span class="submenu-chevron" aria-hidden="true">⌄</span>
                            </summary>
                            <div class="submenu-links">
                                <?php $__whileItems_3 = (
$children
);
$__whileKeys_3 = array_keys($__whileItems_3);
$__whileIndex_3 = 0;
while ($__whileIndex_3 < count($__whileKeys_3)) :
    $__whileKey_3 = $__whileKeys_3[$__whileIndex_3];
    [$childKey, $childLabel, $childHref] = $__whileItems_3[$__whileKey_3];
    ++$__whileIndex_3; ?>
                                    <a class="<?= $active === $childKey ? 'active' : '' ?>" href="<?= e($childHref) ?>"><?= e($childLabel) ?></a>
                                <?php endwhile; ?>
                            </div>
                        </details>
                    <?php else: ?>
                        <a class="<?= $active === $key ? 'active' : '' ?>" href="<?= e($href) ?>">
                            <span class="nav-icon" aria-hidden="true"><?= e($icon) ?></span><?= e($label) ?>
                        </a>
                    <?php endif; ?>
                <?php endwhile; ?>
            <?php else: ?>
                <?php $__whileItems_4 = (
$menus
);
$__whileKeys_4 = array_keys($__whileItems_4);
$__whileIndex_4 = 0;
while ($__whileIndex_4 < count($__whileKeys_4)) :
    $__whileKey_4 = $__whileKeys_4[$__whileIndex_4];
    [$key, $label, $href] = $__whileItems_4[$__whileKey_4];
    ++$__whileIndex_4; ?>
                    <a class="<?= $active === $key ? 'active' : '' ?>" href="<?= e($href) ?>">
                        <span class="nav-dot"></span><?= e($label) ?>
                    </a>
                <?php endwhile; ?>
            <?php endif; ?>
        </nav>
        <?php if (!$dashboardLayout): ?>
            <div class="sidebar-bottom">
                <span class="avatar"><?= e(mb_strtoupper(mb_substr($user['full_name'], 0, 1))) ?></span>
                <span class="user-meta"><b><?= e($user['full_name']) ?></b><small><?= e(ucfirst($user['role'])) ?></small></span>
                <a class="logout-link" href="../logout.php" title="Keluar">↗</a>
            </div>
        <?php endif; ?>
    </aside>
    <main class="main-content">
        <?php if ($dashboardLayout): ?>
            <?php $breadcrumbRole = $user['role'] === 'operator' ? 'Admin' : ($user['role'] === 'wali' ? 'Wali Kelas' : 'Guru'); ?>
            <header class="topbar">
                <button class="menu-toggle" id="sidebar-toggle" type="button" aria-label="Tampilkan atau sembunyikan menu" aria-controls="app-sidebar" aria-expanded="true">☰</button>
                <div class="topbar-right">
                    <span class="topbar-user"><?= e($user['role'] === 'operator' ? $schoolName : $user['full_name']) ?></span>
                    <?php if ($user['role'] === 'operator'): ?>
                        <img class="topbar-avatar" src="../assets/logo-kemenag.png" alt="Logo Kementerian Agama">
                    <?php else: ?>
                        <span class="avatar pale"><?= e(mb_strtoupper(mb_substr($user['full_name'], 0, 1))) ?></span>
                    <?php endif; ?>
                </div>
            </header>
            <div class="app-breadcrumb">
                <a href="<?= e($menus[0][2]) ?>">Home</a><span>/</span><?= e($breadcrumbRole) ?><span>/</span><h1><?= e($title) ?></h1>
            </div>
            <script>
                (function () {
                    var toggle = document.getElementById('sidebar-toggle');
                    if (!toggle) return;
                    toggle.addEventListener('click', function () {
                        var collapsed = document.body.classList.toggle('sidebar-collapsed');
                        toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
                    });
                }());
            </script>
        <?php else: ?>
            <header class="topbar">
                <div><p class="breadcrumb">MTs · <?= e(ucfirst($user['role'])) ?></p><h1><?= e($title) ?></h1></div>
                <div class="topbar-right"><span class="school-year">TA <?= e($schoolYear) ?></span><span class="avatar pale"><?= e(mb_strtoupper(mb_substr($user['full_name'], 0, 1))) ?></span></div>
            </header>
        <?php endif; ?>
        <section class="page-body<?= $dashboardLayout && $active === 'dashboard' ? ' dashboard-home' : '' ?>">
            <?php if ($message = take_flash()): ?>
                <div class="alert <?= e($message['type']) ?>"><?= e($message['message']) ?></div>
            <?php endif; ?>
    <?php
}

function render_footer(): void
{
    ?>
        </section>
        <footer class="footer">RDM Lite <span>·</span> Raport Digital Madrasah</footer>
    </main>
    </body>
    </html>
    <?php
}
