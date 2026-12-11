<?php
declare(strict_types=1);

function require_role(string ...$roles): array
{
    $user = current_user();
    if ($user === null) {
        redirect('../index.php');
    }
    if (!in_array((string) $user['role'], $roles, true)) {
        http_response_code(403);
        exit('Anda tidak memiliki akses ke halaman ini.');
    }
    return $user;
}

function rdm_school_name(): string
{
    return db()->query('SELECT school_name FROM school_profile WHERE id = 1')->fetchColumn() ?: 'MTsN Mojosari';
}

function render_header(
    string $title,
    string $activeMenu,
    array $user,
    array $teacherMenus = [],
    string $activePeriod = ''
): void
{
    $role = (string) $user['role'];
    $schoolName = rdm_school_name();
    $initial = mb_strtoupper(mb_substr((string) $user['full_name'], 0, 1));
    $periodLabel = $activePeriod;
    if (preg_match('/^(\d{4}\/\d{4})\s*-\s*(Ganjil|Genap)$/i', $activePeriod, $periodParts)) {
        $periodLabel = 'SEMESTER ' . mb_strtoupper($periodParts[2]) . ' ' . $periodParts[1];
    }
    ?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> · RDM <?= e($schoolName) ?></title>
    <link rel="stylesheet" href="../assets/assets/style.css">
</head>
<body class="app-page dashboard-shell">
<aside class="sidebar">
    <div class="sidebar-brand">
        <a class="brand" href="../index.php" aria-label="RDM <?= e($schoolName) ?>">
            <img class="brand-mark" src="../assets/assets/logo-kemenag.png" alt="Logo Kementerian Agama">
            <span><b>RDM Lite</b><small>Rapor Digital Madrasah</small></span>
        </a>
        <?php if ($periodLabel !== ''): ?><div class="side-period"><?= e($periodLabel) ?></div><?php endif; ?>
    </div>
    <nav class="side-nav" aria-label="Navigasi utama">
        <?php if ($role === 'operator'): ?>
            <div class="side-label">MENU UTAMA</div>
            <a class="<?= $activeMenu === 'dashboard' ? 'active' : '' ?>" href="index.php?tab=dashboard"><span class="nav-icon">⌂</span>Dashboard</a>
            <a class="<?= $activeMenu === 'profile' ? 'active' : '' ?>" href="index.php?tab=profile"><span class="nav-icon">▣</span>Profil Madrasah</a>
            <a class="<?= $activeMenu === 'students' ? 'active' : '' ?>" href="index.php?tab=students"><span class="nav-icon">♙</span>Siswa</a>
            <a class="<?= $activeMenu === 'staff' ? 'active' : '' ?>" href="index.php?tab=staff"><span class="nav-icon">♟</span>Guru</a>
            <a class="<?= $activeMenu === 'classes' ? 'active' : '' ?>" href="index.php?tab=classes"><span class="nav-icon">▦</span>Lembaga</a>
            <a class="<?= $activeMenu === 'activities' ? 'active' : '' ?>" href="index.php?tab=activities"><span class="nav-icon">◉</span>Kokurikuler</a>
            <a class="<?= $activeMenu === 'reports' ? 'active' : '' ?>" href="index.php?tab=reports"><span class="nav-icon">▤</span>Rapor</a>
            <a class="<?= $activeMenu === 'accounts' ? 'active' : '' ?>" href="index.php?tab=accounts"><span class="nav-icon">⚿</span>Admin Aplikasi</a>
            <a class="<?= $activeMenu === 'backup' ? 'active' : '' ?>" href="index.php?tab=backup"><span class="nav-icon">⤓</span>Backup Restore</a>
        <?php elseif ($role === 'guru' || $role === 'wali'): ?>
            <div class="side-label">MENU GURU</div>
            <a class="<?= $activeMenu === 'dashboard' ? 'active' : '' ?>" href="index.php?tab=dashboard"><span class="nav-icon">⌂</span>Dashboard</a>
            <a class="<?= $activeMenu === 'grades' ? 'active' : '' ?>" href="index.php?tab=grades"><span class="nav-icon">▤</span>Input nilai</a>
            <?php foreach ($teacherMenus as $menu): ?>
                <?php
                [$menuId, $menuLabel, $menuUrl, $menuIcon] = array_pad(array_values($menu), 4, '');
                ?>
                <?php if ($menuUrl !== '' && $menuLabel !== ''): ?>
                    <a class="<?= $activeMenu === $menuId ? 'active' : '' ?>" href="<?= e($menuUrl) ?>"><span class="nav-icon"><?= e($menuIcon ?: '•') ?></span><?= e($menuLabel) ?></a>
                <?php endif; ?>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="side-label">MENU SISWA</div>
            <a class="active" href="index.php"><span class="nav-icon">▤</span>Rapor saya</a>
        <?php endif; ?>
    </nav>
    <div class="sidebar-bottom">
        <div class="avatar"><?= e($initial) ?></div>
        <div class="user-meta"><b><?= e($user['full_name']) ?></b><small><?= e(ucfirst($role)) ?></small></div>
        <a class="logout-link" href="../logout.php" title="Keluar" aria-label="Keluar">↪</a>
    </div>
</aside>
<main class="main-content">
    <header class="topbar">
        <div class="topbar-left">
            <button type="button" class="menu-toggle" aria-label="Buka atau tutup menu" aria-expanded="true">☰</button>
            <div class="topbar-brand">
            <span class="topbar-brand-mark">RDM</span>
            <span>RAPOR DIGITAL MADRASAH</span>
            </div>
        </div>
        <div class="topbar-right">
            <span class="topbar-user"><?= e($user['full_name']) ?></span>
            <span class="topbar-avatar" aria-hidden="true"><?= e($initial) ?></span>
        </div>
    </header>
    <div class="app-breadcrumb">Home <span>/</span><?= e(ucfirst($role)) ?><span>/</span><b><?= e($title) ?></b></div>
    <div class="page-body">
<?php
}

function render_footer(): void
{
    ?>
    </div>
    <footer class="footer">RDM Lite <span>·</span> Raport Digital Madrasah</footer>
</main>
<script>
const menuToggle = document.querySelector('.menu-toggle');
const dashboardShell = document.querySelector('.dashboard-shell');
menuToggle?.addEventListener('click', function () {
    const collapsed = dashboardShell?.classList.toggle('sidebar-collapsed') ?? false;
    menuToggle.setAttribute('aria-expanded', String(!collapsed));
});
</script>
</body>
</html>
<?php
}
