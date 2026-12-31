<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/icons.php';

requireAdminLogin();

$db = getDB();
$itemsCol = $db->selectCollection('items');
$loansCol = $db->selectCollection('loans');

// 1-4. Hitung KPI aset
$allItems = $itemsCol->find()->toArray();
$totalTersedia = 0;
$totalRusak = 0;
$totalPerbaikan = 0;
foreach ($allItems as $it) {
    $totalTersedia += (int) ($it['stok_tersedia'] ?? 0);
    $totalRusak += (int) ($it['stok_rusak'] ?? 0);
    $totalPerbaikan += (int) ($it['stok_perbaikan'] ?? 0);
}

$activeLoans = $loansCol->find(['status' => 'approved'])->toArray();
$totalDipinjam = 0;
foreach ($activeLoans as $al) {
    foreach ($al['items'] ?? [] as $li) {
        $totalDipinjam += (int) ($li['jumlah'] ?? 0);
    }
}

// 5. Notifikasi pengajuan peminjaman (pending)
$pendingLoans = $loansCol->find(
    ['status' => 'pending'],
    ['sort' => ['created_at' => -1], 'limit' => 10]
)->toArray();

// 6. Notifikasi pengguna yang melewati tenggat waktu yang disetujui
$overdueLoans = getOverdueLoans($db);

$pageTitle = 'Dashboard Admin — InvenTrack';
$activeNav = 'admin_dashboard';
$isAdminArea = true;
require_once __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="container">
        <h1>Dashboard Administrator</h1>
        <p>Ringkasan kondisi inventaris IT Centre, pengajuan peminjaman masuk, serta pemantauan tenggat waktu.</p>
    </div>
</section>

<div class="container section-pad-y">
    <!-- 1-4. KPI Cards -->
    <div class="grid-4" style="margin-bottom:2rem;">
        <div class="kpi-card">
            <span class="kpi-label"><h2>Aset Tersedia</h2></span>
            <div class="kpi-value"><?= $totalTersedia ?></div>
            <span class="kpi-sub">Unit siap dipinjam</span>
        </div>
        <div class="kpi-card kpi-borrowed">
            <span class="kpi-label"><h2>Sedang Dipinjam</h2></span>
            <div class="kpi-value"><?= $totalDipinjam ?></div>
            <span class="kpi-sub">Unit pada peminjaman aktif</span>
        </div>
        <div class="kpi-card kpi-damaged">
            <span class="kpi-label"><h2>Aset Rusak</h2></span>
            <div class="kpi-value"><?= $totalRusak ?></div>
            <span class="kpi-sub">Memerlukan tindak lanjut</span>
        </div>
        <div class="kpi-card kpi-repair">
            <span class="kpi-label"><h2>Dalam Perbaikan</h2></span>
            <div class="kpi-value"><?= $totalPerbaikan ?></div>
            <span class="kpi-sub">Sedang diservis / dicek</span>
        </div>
    </div>

    <!-- 5 & 6. Notifikasi Admin -->
    <div class="grid-2" style="align-items:start;">
        <section class="card">
            <div class="notif-card-head">
                <h2>Notifikasi Pengajuan Peminjaman</h2>
                <span class="badge badge-pending"><?= count($pendingLoans) ?></span>
            </div>
            <?php if (empty($pendingLoans)): ?>
                <div class="empty-state">Tidak ada pengajuan peminjaman yang menunggu konfirmasi.</div>
            <?php else: ?>
                <?php foreach ($pendingLoans as $pl): ?>
                    <div class="notif-item">
                        <div class="notif-item-title">
                            <?= e($pl['kode_pinjam'] ?? '-') ?> &mdash; <?= e($pl['nama_peminjam'] ?? '-') ?>
                        </div>
                        <div class="notif-item-meta">
                            Keperluan: <?= e($pl['keperluan'] ?? '-') ?> &middot;
                            <?= count($pl['items'] ?? []) ?> jenis barang &middot;
                            <?= e(formatDateId($pl['created_at'] ?? null, true)) ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                <a href="<?= e(baseUrl('admin/loans.php?status=pending')) ?>" class="btn btn-primary btn-sm" style="margin-top:0.75rem;">
                    Tinjau &amp; Konfirmasi Pengajuan
                </a>
            <?php endif; ?>
        </section>

        <section class="card">
            <div class="notif-card-head">
                <h2>Pengguna Melewati Tenggat Waktu</h2>
                <span class="badge <?= count($overdueLoans) > 0 ? 'badge-rejected' : 'badge-returned' ?>"><?= count($overdueLoans) ?></span>
            </div>
            <?php if (empty($overdueLoans)): ?>
                <div class="empty-state">Semua peminjaman aktif berada dalam batas waktu yang disetujui.</div>
            <?php else: ?>
                <?php foreach ($overdueLoans as $ov): ?>
                    <div class="notif-item overdue">
                        <div class="notif-item-title">
                            <?= e($ov['nama_peminjam'] ?? '-') ?> (<?= e($ov['kode_pinjam'] ?? '-') ?>)
                        </div>
                        <div class="notif-item-meta">
                            Tenggat: <strong><?= e(formatDateId($ov['tenggat_waktu'] ?? null, true)) ?></strong> &middot;
                            <?= count($ov['items'] ?? []) ?> jenis barang
                        </div>
                    </div>
                <?php endforeach; ?>
                <a href="<?= e(baseUrl('admin/loans.php?status=approved')) ?>" class="btn btn-danger-outline btn-sm" style="margin-top:0.75rem;">
                    Kelola Pengembalian
                </a>
            <?php endif; ?>
        </section>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
