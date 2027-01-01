<?php
declare(strict_types=1);
$pageTitle = $pageTitle ?? 'InvenTrack — IT Centre';
$activeNav = $activeNav ?? '';
$user = currentUser();
$flash = getFlash();
$isAdminArea = $isAdminArea ?? false;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?></title>
    <link rel="stylesheet" href="<?= e(baseUrl('assets/css/style.css')) ?>">
</head>
<body>
<header class="navbar">
    <div class="container navbar-inner">
        <a href="<?= e($isAdminArea ? baseUrl('admin/dashboard.php') : baseUrl('index.php')) ?>" class="brand">
            <span class="brand-mark" aria-hidden="true">IT</span>
            <span class="brand-text">
                <strong>InvenTrack</strong>
                <small><?= $isAdminArea ? 'Admin Console' : 'IT Centre' ?></small>
            </span>
        </a>

        <nav class="nav-links" aria-label="Navigasi utama">
            <?php if ($isAdminArea): ?>
                <a href="<?= e(baseUrl('admin/dashboard.php')) ?>" class="nav-link <?= $activeNav === 'admin_dashboard' ? 'active' : '' ?>">Dashboard</a>
                <a href="<?= e(baseUrl('admin/items.php')) ?>" class="nav-link <?= $activeNav === 'admin_items' ? 'active' : '' ?>">Kelola Barang</a>
                <a href="<?= e(baseUrl('admin/loans.php')) ?>" class="nav-link <?= $activeNav === 'admin_loans' ? 'active' : '' ?>">Pengajuan &amp; Riwayat</a>
            <?php else: ?>
                <a href="<?= e(baseUrl('index.php')) ?>" class="nav-link <?= $activeNav === 'dashboard' ? 'active' : '' ?>">Dashboard</a>
                <a href="<?= e(baseUrl('items.php')) ?>" class="nav-link <?= $activeNav === 'items' ? 'active' : '' ?>">Barang Ditawarkan</a>
                <a href="<?= e(baseUrl('notifications.php')) ?>" class="nav-link <?= $activeNav === 'notifications' ? 'active' : '' ?>">Notifikasi &amp; Riwayat</a>
            <?php endif; ?>
        </nav>

        <div class="nav-actions">
            <?php if ($user): ?>
                <span class="nav-user-pill">
                    <span class="nav-user-avatar"><?= e(strtoupper(substr((string) ($user['nama_lengkap'] ?? 'U'), 0, 1))) ?></span>
                    <span class="nav-user-name"><?= e($user['nama_lengkap'] ?? $user['username']) ?></span>
                </span>
                <a href="<?= e(baseUrl('logout.php')) ?>" class="btn-logout-door" title="Keluar (Log Out)" aria-label="Keluar (Log Out)">
                    <?= svgLogoutDoor('icon-nav') ?>
                    <span class="sr-only">Log Out</span>
                </a>
            <?php else: ?>
                <a href="<?= e(baseUrl('login.php')) ?>" class="btn-nav-ghost">
                    <?= svgLoginDoor('icon-nav') ?>
                    <span>Login</span>
                </a>
                <a href="<?= e(baseUrl('signup.php')) ?>" class="btn-nav-solid">
                    <?= svgUserPlus('icon-nav') ?>
                    <span>Sign Up</span>
                </a>
            <?php endif; ?>
        </div>
    </div>
</header>

<?php if ($flash): ?>
    <div class="container flash-wrap">
        <div class="alert alert-<?= e($flash['type']) ?>" role="status">
            <?= e($flash['message']) ?>
        </div>
    </div>
<?php endif; ?>
<main class="main-content">
