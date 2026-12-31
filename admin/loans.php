<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/icons.php';

requireAdminLogin();

$db = getDB();
$loansCol = $db->selectCollection('loans');
$itemsCol = $db->selectCollection('items');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        setFlash('danger', 'Token keamanan tidak valid.');
        header('Location: ' . baseUrl('admin/loans.php'));
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');
    $loanOid = parseObjectId($_POST['loan_id'] ?? null);
    $catatan = trim((string) ($_POST['catatan_admin'] ?? ''));

    $loan = $loanOid ? $loansCol->findOne(['_id' => $loanOid]) : null;
    if (!$loan) {
        setFlash('danger', 'Data peminjaman tidak ditemukan.');
        header('Location: ' . baseUrl('admin/loans.php'));
        exit;
    }

    $borrowerId = $loan['user_id'] ?? null;
    $kodePinjam = (string) ($loan['kode_pinjam'] ?? '-');

    if ($action === 'approve' && ($loan['status'] ?? '') === 'pending') {
        // Kurangi stok secara atomik per item; rollback jika salah satu tidak cukup
        $decremented = [];
        $stockError = '';

        foreach ($loan['items'] ?? [] as $li) {
            $itemOid = $li['item_id'] ?? null;
            $qty = (int) ($li['jumlah'] ?? 0);
            $res = $itemsCol->updateOne(
                [
                    '_id' => $itemOid,
                    'stok_tersedia' => ['$gte' => $qty],
                ],
                [
                    '$inc' => ['stok_tersedia' => -$qty],
                    '$set' => ['updated_at' => new MongoDB\BSON\UTCDateTime()],
                ]
            );
            if ($res->getModifiedCount() === 0) {
                $stockError = 'Stok tidak mencukupi untuk "' . ($li['nama'] ?? 'barang') . '" (butuh ' . $qty . ' unit).';
                break;
            }
            $decremented[] = ['item_id' => $itemOid, 'qty' => $qty];
        }

        if ($stockError !== '') {
            // Rollback stok yang terlanjur berkurang
            foreach ($decremented as $dec) {
                $itemsCol->updateOne(
                    ['_id' => $dec['item_id']],
                    ['$inc' => ['stok_tersedia' => $dec['qty']]]
                );
            }
            setFlash('danger', 'Gagal menyetujui: ' . $stockError);
        } else {
            $loansCol->updateOne(
                ['_id' => $loanOid],
                ['$set' => [
                    'status' => 'approved',
                    'catatan_admin' => $catatan,
                    'approved_at' => new MongoDB\BSON\UTCDateTime(),
                ]]
            );
            createNotification(
                $db,
                'peminjam',
                $borrowerId,
                $loanOid,
                'disetujui',
                'Peminjaman ' . $kodePinjam . ' Disetujui',
                'Pengajuan Anda telah disetujui. Silakan ambil barang di IT Centre dengan membawa uang jaminan Rp 50.000 dan KTM asli.'
                    . ($catatan !== '' ? ' Catatan: ' . $catatan : '')
            );
            setFlash('success', 'Peminjaman ' . $kodePinjam . ' disetujui dan stok barang otomatis berkurang.');
        }
        header('Location: ' . baseUrl('admin/loans.php'));
        exit;
    }

    if ($action === 'reject' && ($loan['status'] ?? '') === 'pending') {
        $loansCol->updateOne(
            ['_id' => $loanOid],
            ['$set' => [
                'status' => 'rejected',
                'catatan_admin' => $catatan !== '' ? $catatan : 'Pengajuan belum dapat disetujui saat ini.',
            ]]
        );
        createNotification(
            $db,
            'peminjam',
            $borrowerId,
            $loanOid,
            'ditolak',
            'Peminjaman ' . $kodePinjam . ' Ditolak',
            'Mohon maaf, pengajuan peminjaman Anda ditolak.'
                . ($catatan !== '' ? ' Alasan: ' . $catatan : ' Silakan hubungi Admin IT Centre.')
        );
        setFlash('info', 'Peminjaman ' . $kodePinjam . ' telah ditolak.');
        header('Location: ' . baseUrl('admin/loans.php'));
        exit;
    }

    if ($action === 'return' && ($loan['status'] ?? '') === 'approved') {
        // Tambahkan stok kembali
        foreach ($loan['items'] ?? [] as $li) {
            $itemOid = $li['item_id'] ?? null;
            $qty = (int) ($li['jumlah'] ?? 0);
            $itemsCol->updateOne(
                ['_id' => $itemOid],
                [
                    '$inc' => ['stok_tersedia' => $qty],
                    '$set' => ['updated_at' => new MongoDB\BSON\UTCDateTime()],
                ]
            );
        }

        $loansCol->updateOne(
            ['_id' => $loanOid],
            ['$set' => [
                'status' => 'returned',
                'returned_at' => new MongoDB\BSON\UTCDateTime(),
                'catatan_admin' => $catatan !== '' ? $catatan : ($loan['catatan_admin'] ?? ''),
            ]]
        );
        createNotification(
            $db,
            'peminjam',
            $borrowerId,
            $loanOid,
            'dikembalikan',
            'Pengembalian ' . $kodePinjam . ' Selesai',
            'Barang telah diterima kembali oleh IT Centre. Terima kasih telah menjaga inventaris.'
        );
        setFlash('success', 'Pengembalian ' . $kodePinjam . ' dikonfirmasi dan stok barang telah bertambah kembali.');
        header('Location: ' . baseUrl('admin/loans.php'));
        exit;
    }
}

$statusFilter = trim((string) ($_GET['status'] ?? ''));
$queryFilter = [];
if (in_array($statusFilter, ['pending', 'approved', 'returned', 'rejected'], true)) {
    $queryFilter['status'] = $statusFilter;
}

$allLoans = $loansCol->find($queryFilter, ['sort' => ['created_at' => -1]])->toArray();

$pageTitle = 'Pengajuan & Riwayat Peminjaman — Admin InvenTrack';
$activeNav = 'admin_loans';
$isAdminArea = true;
require_once __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="container">
        <h1>Persetujuan &amp; Riwayat Seluruh Peminjaman</h1>
        <p>Setujui atau tolak pengajuan peminjaman, konfirmasi pengembalian barang, serta telusuri seluruh riwayat.</p>
    </div>
</section>

<div class="container section-pad-y">
    <div class="chip-row">
        <a href="<?= e(baseUrl('admin/loans.php')) ?>" class="chip <?= $statusFilter === '' ? 'active' : '' ?>">Semua</a>
        <a href="<?= e(baseUrl('admin/loans.php?status=pending')) ?>" class="chip <?= $statusFilter === 'pending' ? 'active' : '' ?>">Menunggu Konfirmasi</a>
        <a href="<?= e(baseUrl('admin/loans.php?status=approved')) ?>" class="chip <?= $statusFilter === 'approved' ? 'active' : '' ?>">Sedang Dipinjam</a>
        <a href="<?= e(baseUrl('admin/loans.php?status=returned')) ?>" class="chip <?= $statusFilter === 'returned' ? 'active' : '' ?>">Dikembalikan</a>
        <a href="<?= e(baseUrl('admin/loans.php?status=rejected')) ?>" class="chip <?= $statusFilter === 'rejected' ? 'active' : '' ?>">Ditolak</a>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Kode &amp; Peminjam</th>
                    <th>Daftar Barang</th>
                    <th>Keperluan &amp; Jaminan</th>
                    <th>Jadwal &amp; Tenggat</th>
                    <th>Status</th>
                    <th style="min-width:230px;">Aksi Admin</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($allLoans)): ?>
                    <tr><td colspan="6" style="text-align:center; color:var(--muted-blue);">Tidak ada data peminjaman pada filter ini.</td></tr>
                <?php else: ?>
                    <?php foreach ($allLoans as $loan):
                        $idStr = (string) $loan['_id'];
                        $status = (string) ($loan['status'] ?? 'pending');
                        $badge = statusBadgeLabel($status);
                        $overdue = isLoanOverdue($loan);
                    ?>
                        <tr>
                            <td>
                                <strong><?= e($loan['kode_pinjam'] ?? '-') ?></strong><br>
                                <?= e($loan['nama_peminjam'] ?? '-') ?><br>
                                <small style="color:var(--muted-blue);">@<?= e($loan['username'] ?? '-') ?></small>
                            </td>
                            <td>
                                <ul class="mini-list">
                                    <?php foreach ($loan['items'] ?? [] as $li): ?>
                                        <li><?= e($li['nama'] ?? '-') ?> &times; <?= (int) ($li['jumlah'] ?? 0) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </td>
                            <td>
                                <?= e($loan['keperluan'] ?? '-') ?><br>
                                <small style="color:var(--muted-blue);">Jaminan: Rp 50.000 &amp; KTM</small>
                            </td>
                            <td>
                                Butuh: <?= e(formatDateId($loan['tanggal_butuh'] ?? null)) ?><br>
                                <small style="color:<?= $overdue ? 'var(--status-err-text)' : 'var(--muted-blue)' ?>;">
                                    Tenggat: <?= e(formatDateId($loan['tenggat_waktu'] ?? null, true)) ?>
                                    <?= $overdue ? ' (TERLAMBAT)' : '' ?>
                                </small>
                                <?php if (!empty($loan['returned_at'])): ?>
                                    <br><small style="color:var(--status-ok-text);">Kembali: <?= e(formatDateId($loan['returned_at'], true)) ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= e($overdue ? 'badge-rejected' : $badge['class']) ?>">
                                    <?= e($overdue ? 'Melewati Tenggat' : $badge['label']) ?>
                                </span>
                                <?php if (!empty($loan['catatan_admin'])): ?>
                                    <br><small style="color:var(--muted-blue);"><?= e($loan['catatan_admin']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($status === 'pending'): ?>
                                    <form method="POST" action="<?= e(baseUrl('admin/loans.php')) ?>" style="display:flex; flex-direction:column; gap:0.45rem;">
                                        <input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">
                                        <input type="hidden" name="loan_id" value="<?= e($idStr) ?>">
                                        <input class="form-control" type="text" name="catatan_admin" placeholder="Catatan opsional..." style="padding:0.4rem 0.6rem; font-size:0.82rem;">
                                        <div class="inline-actions">
                                            <button type="submit" name="action" value="approve" class="btn btn-ok btn-sm">Setujui</button>
                                            <button type="submit" name="action" value="reject" class="btn btn-danger-outline btn-sm">Tolak</button>
                                        </div>
                                    </form>
                                <?php elseif ($status === 'approved'): ?>
                                    <form method="POST" action="<?= e(baseUrl('admin/loans.php')) ?>">
                                        <input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">
                                        <input type="hidden" name="loan_id" value="<?= e($idStr) ?>">
                                        <input type="hidden" name="action" value="return">
                                        <button type="submit" class="btn btn-primary btn-sm">Tandai Dikembalikan</button>
                                    </form>
                                <?php else: ?>
                                    <span style="font-size:0.82rem; color:var(--muted-blue);">Selesai diproses</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
