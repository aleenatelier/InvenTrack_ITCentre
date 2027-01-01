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

<!-- Tailwind CSS & Lucide Icons CDN (Jika belum dimuat di header.php) -->
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://unpkg.com/lucide@latest"></script>
<script>
    tailwind.config = {
        theme: {
            extend: {
                colors: {
                    navy: {
                        800: '#0f223a',
                        900: '#0b192c',
                        950: '#07111e',
                    }
                }
            }
        }
    }
</script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
    body { font-family: 'Inter', sans-serif; background-color: #f8fafc; }
</style>

<div class="bg-slate-50 min-h-screen py-8">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        
        <!-- HEADER SECTION -->
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-8">
            <div>
                <div class="flex items-center space-x-2 text-xs font-semibold text-blue-600 tracking-wider uppercase mb-1">
                    <span class="bg-blue-100 text-blue-700 px-2 py-0.5 rounded-md">Admin Console</span>
                </div>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-navy-800 tracking-tight">Dashboard Administrator</h1>
                <p class="text-sm text-slate-500 mt-1.5 max-w-2xl leading-relaxed">
                    Dashboard admin memantau kondisi inventaris, verifikasi pengajuan peminjaman masuk, serta menindak lanjuti aset rusak dan tenggat waktu peminjaman secara real-time.
                </p>
            </div>
            
            <!-- Quick Action Buttons -->
            <div class="flex flex-wrap items-center gap-2.5">
                <a href="<?= e(baseUrl('admin/items.php?action=add')) ?>" class="inline-flex items-center space-x-1.5 bg-white hover:bg-slate-50 text-slate-800 border border-slate-200 hover:border-slate-300 rounded-lg px-3.5 py-2 text-xs font-semibold shadow-sm transition">
                    <i data-lucide="plus" class="w-3.5 h-3.5 text-blue-600"></i>
                    <span>Tambah Barang</span>
                </a>
            </div>
        </div>

        <!-- 1-4. KPI CARDS ROW -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-8">
            
            <!-- Card 1: Aset Tersedia -->
            <div class="bg-white rounded-xl shadow-sm border-t-4 border-blue-500 border border-slate-200/80 p-5 flex flex-col justify-between hover:shadow-md transition duration-200">
                <div class="flex justify-between items-start">
                    <div>
                        <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Aset Tersedia</span>
                        <div class="text-3xl font-extrabold text-slate-900 mt-1"><?= $totalTersedia ?></div>
                        <span class="text-xs text-slate-500 mt-1 block">Unit siap dipinjam</span>
                    </div>
                    <div class="bg-blue-50 text-blue-600 p-3.5 rounded-xl">
                        <i data-lucide="laptop" class="w-8 h-8"></i>
                    </div>
                </div>
                <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between">
                    <span class="inline-flex items-center text-[10px] font-semibold text-emerald-600 bg-emerald-50 px-2 py-0.5 rounded-full">
                        <i data-lucide="check-circle" class="w-3 h-3 mr-1"></i> Siap Pinjam
                    </span>
                    <span class="text-[11px] font-medium text-slate-400">Total Unit</span>
                </div>
            </div>

            <!-- Card 2: Sedang Dipinjam -->
            <div class="bg-white rounded-xl shadow-sm border-t-4 border-slate-600 border border-slate-200/80 p-5 flex flex-col justify-between hover:shadow-md transition duration-200">
                <div class="flex justify-between items-start">
                    <div>
                        <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Sedang Dipinjam</span>
                        <div class="text-3xl font-extrabold text-slate-900 mt-1"><?= $totalDipinjam ?></div>
                        <span class="text-xs text-slate-500 mt-1 block">Unit pada peminjaman aktif</span>
                    </div>
                    <div class="bg-slate-50 text-slate-600 p-3.5 rounded-xl">
                        <i data-lucide="handshake" class="w-8 h-8"></i>
                    </div>
                </div>
                <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between">
                    <span class="inline-flex items-center text-[10px] font-semibold text-slate-500 bg-slate-100 px-2 py-0.5 rounded-full">
                        <?= $totalDipinjam > 0 ? 'Peminjaman Aktif' : 'Tidak ada aktivitas' ?>
                    </span>
                    <span class="text-[11px] font-medium text-slate-400">Aktif</span>
                </div>
            </div>

            <!-- Card 3: Aset Rusak -->
            <div class="bg-white rounded-xl shadow-sm border-t-4 border-rose-500 border border-slate-200/80 p-5 flex flex-col justify-between hover:shadow-md transition duration-200">
                <div class="flex justify-between items-start">
                    <div>
                        <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Aset Rusak</span>
                        <div class="text-3xl font-extrabold text-slate-900 mt-1"><?= $totalRusak ?></div>
                        <span class="text-xs text-slate-500 mt-1 block">Memerlukan tindak lanjut</span>
                    </div>
                    <div class="bg-rose-50 text-rose-600 p-3.5 rounded-xl">
                        <i data-lucide="alert-triangle" class="w-8 h-8"></i>
                    </div>
                </div>
                <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between">
                    <span class="inline-flex items-center text-[10px] font-bold text-rose-600 bg-rose-50 px-3.5 py-0.5 rounded-full">
                        <span class="w-1.5 h-1.5 bg-rose-500 rounded-full mr-1.5 <?= $totalRusak > 0 ? 'animate-pulse' : '' ?>"></span> Perlu Tindakan
                    </span>
                    <span class="text-[11px] font-medium text-slate-400">Segera cek</span>
                </div>
            </div>

            <!-- Card 4: Dalam Perbaikan -->
            <div class="bg-white rounded-xl shadow-sm border-t-4 border-amber-500 border border-slate-200/80 p-5 flex flex-col justify-between hover:shadow-md transition duration-200">
                <div class="flex justify-between items-start">
                    <div>
                        <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Dalam Perbaikan</span>
                        <div class="text-3xl font-extrabold text-slate-900 mt-1"><?= $totalPerbaikan ?></div>
                        <span class="text-xs text-slate-500 mt-1 block">Sedang diservis / dicek</span>
                    </div>
                    <div class="bg-amber-50 text-amber-600 p-3.5 rounded-xl">
                        <i data-lucide="wrench" class="w-8 h-8"></i>
                    </div>
                </div>
                <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between">
                    <span class="inline-flex items-center text-[10px] font-semibold text-amber-600 bg-amber-50 px-2.5 py-0.5 rounded-full">
                        Dalam Proses
                    </span>
                    <span class="text-[11px] font-medium text-slate-400">Servis</span>
                </div>
            </div>

        </div>

        <!-- 5 & 6. NOTIFIKASI ADMIN SECTION -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
            
            <!-- Left: Notifikasi Pengajuan Peminjaman -->
            <section class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden flex flex-col">
                <div class="p-4 sm:p-5 border-b border-slate-100 flex items-center justify-between bg-slate-50/50">
                    <div class="flex items-center space-x-2.5">
                        <div class="bg-blue-100 text-blue-600 p-2.5 rounded-lg">
                            <i data-lucide="file-text" class="w-6 h-6"></i>
                        </div>
                        <h2 class="font-bold text-slate-800 text-sm sm:text-base">Notifikasi Pengajuan Peminjaman</h2>
                    </div>
                    <span class="bg-blue-100 text-blue-700 text-xs font-bold px-2.5 py-0.5 rounded-full">
                        <?= count($pendingLoans) ?>
                    </span>
                </div>
                
                <div class="p-5 flex-grow">
                    <?php if (empty($pendingLoans)): ?>
                        <div class="py-10 flex flex-col items-center justify-center text-center">
                            <div class="w-14 h-14 bg-slate-50 text-slate-300 rounded-full flex items-center justify-center mb-3.5 border border-slate-100">
                                <i data-lucide="inbox" class="w-7 h-7"></i>
                            </div>
                            <p class="text-sm font-semibold text-slate-700">Tidak ada pengajuan peminjaman yang menunggu konfirmasi.</p>
                        </div>
                    <?php else: ?>
                        <div class="divide-y divide-slate-100 space-y-3 max-h-[380px] overflow-y-auto pr-1">
                            <?php foreach ($pendingLoans as $pl): ?>
                                <div class="pt-3 first:pt-0 pb-3 flex items-start justify-between hover:bg-slate-50/70 p-2 rounded-lg transition">
                                    <div class="space-y-1">
                                        <div class="flex items-center space-x-2">
                                            <span class="text-xs font-bold text-blue-600 bg-blue-50 px-2 py-0.5 rounded">
                                                <?= e($pl['kode_pinjam'] ?? '-') ?>
                                            </span>
                                            <span class="text-sm font-semibold text-slate-800">
                                                <?= e($pl['nama_peminjam'] ?? '-') ?>
                                            </span>
                                        </div>
                                        <div class="text-xs text-slate-500 leading-relaxed">
                                            <span class="font-medium text-slate-600">Keperluan:</span> <?= e($pl['keperluan'] ?? '-') ?>
                                        </div>
                                        <div class="flex items-center space-x-2 text-[11px] text-slate-400">
                                            <span class="flex items-center">
                                                <i data-lucide="package" class="w-3 h-3 mr-1"></i> <?= count($pl['items'] ?? []) ?> jenis barang
                                            </span>
                                            <span>•</span>
                                            <span class="flex items-center">
                                                <i data-lucide="calendar" class="w-3 h-3 mr-1"></i> <?= e(formatDateId($pl['created_at'] ?? null, true)) ?>
                                            </span>
                                        </div>
                                    </div>
                                    <span class="text-[10px] font-medium bg-amber-50 text-amber-700 border border-amber-200 px-2 py-0.5 rounded-full">
                                        Pending
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="mt-4 pt-4 border-t border-slate-100">
                            <a href="<?= e(baseUrl('admin/loans.php?status=pending')) ?>" class="inline-flex items-center justify-center w-full sm:w-auto space-x-1.5 bg-blue-600 hover:bg-blue-700 text-white font-semibold px-4 py-2 rounded-lg text-xs shadow-sm transition">
                                <i data-lucide="check-square" class="w-3.5 h-3.5"></i>
                                <span>Tinjau &amp; Konfirmasi Pengajuan</span>
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Right: Pengguna Melewati Tenggat Waktu -->
            <section class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden flex flex-col">
                <div class="p-4 sm:p-5 border-b border-slate-100 flex items-center justify-between bg-slate-50/50">
                    <div class="flex items-center space-x-2.5">
                        <div class="bg-rose-100 text-rose-600 p-2.5 rounded-lg">
                            <i data-lucide="clock" class="w-6 h-6"></i>
                        </div>
                        <h2 class="font-bold text-slate-800 text-sm sm:text-base">Pengguna Melewati Tenggat Waktu</h2>
                    </div>
                    <span class="text-xs font-bold px-2.5 py-0.5 rounded-full <?= count($overdueLoans) > 0 ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700' ?>">
                        <?= count($overdueLoans) ?>
                    </span>
                </div>

                <div class="p-5 flex-grow">
                    <?php if (empty($overdueLoans)): ?>
                        <div class="py-10 flex flex-col items-center justify-center text-center">
                            <div class="w-14 h-14 bg-emerald-50 text-emerald-500 rounded-full flex items-center justify-center mb-3.5 border border-emerald-100">
                                <i data-lucide="check-circle" class="w-7 h-7"></i>
                            </div>
                            <p class="text-sm font-semibold text-slate-700">Semua peminjaman aktif berada dalam batas waktu yang disetujui.</p>
                        </div>
                    <?php else: ?>
                        <div class="divide-y divide-slate-100 space-y-3 max-h-[380px] overflow-y-auto pr-1">
                            <?php foreach ($overdueLoans as $ov): ?>
                                <div class="pt-3 first:pt-0 pb-3 flex items-start justify-between hover:bg-rose-50/30 p-2 rounded-lg transition">
                                    <div class="space-y-1">
                                        <div class="flex items-center space-x-2">
                                            <span class="text-xs font-bold text-rose-600 bg-rose-50 px-2 py-0.5 rounded">
                                                <?= e($ov['kode_pinjam'] ?? '-') ?>
                                            </span>
                                            <span class="text-sm font-semibold text-slate-800">
                                                <?= e($ov['nama_peminjam'] ?? '-') ?>
                                            </span>
                                        </div>
                                        <div class="text-xs text-slate-600">
                                            Tenggat: <strong class="text-rose-600"><?= e(formatDateId($ov['tenggat_waktu'] ?? null, true)) ?></strong>
                                        </div>
                                        <div class="flex items-center space-x-2 text-[11px] text-slate-400">
                                            <span class="flex items-center">
                                                <i data-lucide="package" class="w-3 h-3 mr-1"></i> <?= count($ov['items'] ?? []) ?> jenis barang
                                            </span>
                                        </div>
                                    </div>
                                    <span class="text-[10px] font-bold bg-rose-100 text-rose-700 px-2 py-0.5 rounded-full uppercase tracking-wider">
                                        Terlambat
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="mt-4 pt-4 border-t border-slate-100">
                            <a href="<?= e(baseUrl('admin/loans.php?status=approved')) ?>" class="inline-flex items-center justify-center w-full sm:w-auto space-x-1.5 border border-rose-200 hover:bg-rose-50 text-rose-700 font-semibold px-4 py-2 rounded-lg text-xs shadow-sm transition">
                                <i data-lucide="alert-circle" class="w-3.5 h-3.5"></i>
                                <span>Kelola Pengembalian</span>
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

        </div>
    </div>
</div>

<script>
    // Inisialisasi ikon Lucide
    lucide.createIcons();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>