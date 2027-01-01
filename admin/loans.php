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

    // 1. PROSES PERSETUJUAN (APPROVE)
    if ($action === 'approve' && ($loan['status'] ?? '') === 'pending') {
        $decremented = [];
        $stockError = '';

        foreach ($loan['items'] ?? [] as $li) {
            $rawId = $li['item_id'] ?? null;
            $itemOid = ($rawId instanceof MongoDB\BSON\ObjectId) ? $rawId : parseObjectId(is_string($rawId) ? $rawId : null);
            $qty = (int) ($li['jumlah'] ?? 0);
            if (!$itemOid) continue;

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

    // 2. PROSES PENOLAKAN (REJECT)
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

    // 3. PROSES PENGEMBALIAN & DENDA OTOMATIS (RETURN)
    if ($action === 'return' && ($loan['status'] ?? '') === 'approved') {
        $submittedItems = $_POST['items'] ?? [];
        $isOverdue = isLoanOverdue($loan);

        $gantiRugiTotal = 0;
        $adaLecet = false;
        $adaRusak = false;

        foreach ($loan['items'] ?? [] as $index => $li) {
            $rawItemId = $li['item_id'] ?? null;
            $itemIdStr = (string) $rawItemId;
            $itemOid = ($rawItemId instanceof MongoDB\BSON\ObjectId) ? $rawItemId : parseObjectId(is_string($rawItemId) ? $rawItemId : null);

            $itemPost = $submittedItems[$itemIdStr] ?? ($submittedItems[(string)$index] ?? []);

            $qtyBaik = max(0, (int) ($itemPost['baik'] ?? 0));
            $qtyLecet = max(0, (int) ($itemPost['lecet'] ?? 0));
            $qtyRusak = max(0, (int) ($itemPost['rusak'] ?? 0));

            $itemDb = $itemOid ? $itemsCol->findOne(['_id' => $itemOid]) : null;
            $hargaBarang = (int) ($itemDb['harga'] ?? 0);

            if ($qtyLecet > 0) {
                $adaLecet = true;
                $gantiRugiTotal += (0.80 * $hargaBarang * $qtyLecet);
            }
            if ($qtyRusak > 0) {
                $adaRusak = true;
                $gantiRugiTotal += (1.00 * $hargaBarang * $qtyRusak);
            }

            $stokKembali = $qtyBaik + $qtyLecet;
            if ($stokKembali > 0 && $itemOid) {
                $itemsCol->updateOne(
                    ['_id' => $itemOid],
                    [
                        '$inc' => ['stok_tersedia' => $stokKembali],
                        '$set' => ['updated_at' => new MongoDB\BSON\UTCDateTime()],
                    ]
                );
            }
        }

        $dendaJaminan = ($isOverdue || $adaLecet || $adaRusak) ? 50000 : 0;
        $dendaKeterlambatan = $isOverdue ? 50000 : 0;

        $dendaKeteledoran = 0;
        if ($adaRusak) {
            $dendaKeteledoran = 50000;
        } elseif ($adaLecet) {
            $dendaKeteledoran = 45000;
        }

        $totalDenda = (int) round($gantiRugiTotal + $dendaJaminan + $dendaKeterlambatan + $dendaKeteledoran);

        $loansCol->updateOne(
            ['_id' => $loanOid],
            ['$set' => [
                'status' => 'returned',
                'returned_at' => new MongoDB\BSON\UTCDateTime(),
                'total_denda' => $totalDenda,
                'terlambat' => $isOverdue,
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
            'Barang telah diterima kembali oleh IT Centre.' . ($totalDenda > 0 ? ' Total Denda: Rp ' . number_format($totalDenda, 0, ',', '.') : ' Terima kasih!')
        );

        setFlash('success', 'Pengembalian ' . $kodePinjam . ' dikonfirmasi. Total Denda: Rp ' . number_format($totalDenda, 0, ',', '.'));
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
                    <th style="min-width:200px;">Aksi Admin</th>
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

                        // Siapkan paket data barang & harga asli untuk JS Modal
                        $loanItemsPrepared = [];
                        foreach ($loan['items'] ?? [] as $li) {
                            $rawId = $li['item_id'] ?? null;
                            $itemOid = ($rawId instanceof MongoDB\BSON\ObjectId) ? $rawId : parseObjectId(is_string($rawId) ? $rawId : null);
                            $itemDb = $itemOid ? $itemsCol->findOne(['_id' => $itemOid]) : null;
                            
                            $loanItemsPrepared[] = [
                                'item_id' => (string) ($li['item_id'] ?? ''),
                                'nama' => (string) ($li['nama'] ?? 'Barang'),
                                'jumlah' => (int) ($li['jumlah'] ?? 0),
                                'harga' => (int) ($itemDb['harga'] ?? 0),
                            ];
                        }

                        $loanPayloadForJs = [
                            'id' => $idStr,
                            'kode_pinjam' => (string) ($loan['kode_pinjam'] ?? '-'),
                            'nama_peminjam' => (string) ($loan['nama_peminjam'] ?? '-'),
                            'is_overdue' => $overdue,
                            'items' => $loanItemsPrepared,
                        ];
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
                                <?php if (isset($loan['total_denda'])): ?>
                                    <br><strong style="font-size:0.8rem; color:var(--status-err-text);">Denda: Rp <?= number_format((int)$loan['total_denda'], 0, ',', '.') ?></strong>
                                <?php endif; ?>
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
                                    <button type="button" class="btn btn-primary btn-sm"
                                            data-loan="<?= e(json_encode($loanPayloadForJs)) ?>"
                                            onclick="openReturnModal(this)">
                                        Konfirmasi Pengembalian
                                    </button>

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

<!-- MODAL POP-UP FORM PENGEMBALIAN & KALKULASI DENDA OTOMATIS 🪟 -->
<div id="returnModal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:9999; align-items:center; justify-content:center;">
    <div style="background:#fff; border-radius:12px; padding:1.5rem; max-width:620px; width:92%; max-height:90vh; overflow-y:auto; box-shadow:0 10px 25px rgba(0,0,0,0.2);">
        <h2 style="margin-top:0; font-size:1.2rem; color:var(--deep-navy);" id="modalLoanTitle">
            Konfirmasi Pengembalian
        </h2>
        <p style="font-size:0.85rem; color:var(--muted-blue); margin-bottom:1rem;" id="modalLoanSub">
            Masukkan jumlah kondisi barang yang dikembalikan.
        </p>

        <form method="POST" action="<?= e(baseUrl('admin/loans.php')) ?>">
            <input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">
            <input type="hidden" name="action" value="return">
            <input type="hidden" name="loan_id" id="modalLoanId" value="">

            <!-- Container Rincian Barang -->
            <div id="modalItemsContainer" style="display:flex; flex-direction:column; gap:0.75rem;"></div>

            <!-- KOTAK INDIKATOR DENDA LIVE 🧮 -->
            <div style="background:#f8fafc; border:1px solid #cbd5e1; border-radius:8px; padding:1rem; margin-top:1.25rem;">
                <div style="font-size:0.82rem; color:var(--muted-blue); font-weight:600;">ESTIMASI TOTAL DENDA &amp; RETENSI JAMINAN:</div>
                <div id="liveTotalDenda" style="font-size:1.6rem; font-weight:bold; color:var(--status-err-text); margin:0.2rem 0;">Rp 0</div>
                <div id="liveDendaDetail" style="font-size:0.78rem; color:#475569; line-height:1.4;"></div>
            </div>

            <div class="form-group" style="margin-top:1rem;">
                <label class="form-label" for="modalCatatan">Catatan Admin (Opsional)</label>
                <input class="form-control" type="text" id="modalCatatan" name="catatan_admin" placeholder="Keterangan tambahan kondisi barang...">
            </div>

            <div class="inline-actions" style="justify-content:flex-end; gap:0.5rem; margin-top:1.25rem;">
                <button type="button" onclick="closeReturnModal()" class="btn btn-secondary">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan &amp; Konfirmasi Pengembalian</button>
            </div>
        </form>
    </div>
</div>

<script>
let currentLoanData = null;

function openReturnModal(btn) {
    const loanData = JSON.parse(btn.getAttribute('data-loan'));
    currentLoanData = loanData;

    document.getElementById('modalLoanId').value = loanData.id;
    document.getElementById('modalLoanTitle').innerText = 'Konfirmasi Pengembalian (' + loanData.kode_pinjam + ')';
    document.getElementById('modalLoanSub').innerText = 'Peminjam: ' + loanData.nama_peminjam + (loanData.is_overdue ? ' | Status: TERLAMBAT ⏱️' : ' | Status: Tepat Waktu 🟢');

    const container = document.getElementById('modalItemsContainer');
    container.innerHTML = '';

    loanData.items.forEach(item => {
        const itemBox = document.createElement('div');
        itemBox.style.cssText = 'background:#f1f5f9; padding:0.75rem; border-radius:8px;';
        
        itemBox.innerHTML = `
            <div style="font-size:0.88rem; font-weight:bold; margin-bottom:0.4rem; color:#1e293b;">
                📦 ${item.nama} <small style="color:#64748b; font-weight:normal;">(Dipinjam: ${item.jumlah} unit | Harga Unit: Rp ${item.harga.toLocaleString('id-ID')})</small>
            </div>
            <div style="display:grid; grid-template-columns: 1fr 1fr 1fr; gap:0.5rem;">
                <div>
                    <label style="font-size:0.72rem; color:var(--status-ok-text); font-weight:bold; display:block;">🟢 Baik</label>
                    <input type="number" name="items[${item.item_id}][baik]" class="form-control qty-input" data-itemid="${item.item_id}" data-type="baik" min="0" max="${item.jumlah}" value="${item.jumlah}" oninput="calculateLiveFine()" style="text-align:center; padding:0.3rem;" required>
                </div>
                <div>
                    <label style="font-size:0.72rem; color:#d97706; font-weight:bold; display:block;">🟡 Lecet (80%)</label>
                    <input type="number" name="items[${item.item_id}][lecet]" class="form-control qty-input" data-itemid="${item.item_id}" data-type="lecet" min="0" max="${item.jumlah}" value="0" oninput="calculateLiveFine()" style="text-align:center; padding:0.3rem;" required>
                </div>
                <div>
                    <label style="font-size:0.72rem; color:var(--status-err-text); font-weight:bold; display:block;">🔴 Rusak/Hilang</label>
                    <input type="number" name="items[${item.item_id}][rusak]" class="form-control qty-input" data-itemid="${item.item_id}" data-type="rusak" min="0" max="${item.jumlah}" value="0" oninput="calculateLiveFine()" style="text-align:center; padding:0.3rem;" required>
                </div>
            </div>
        `;
        container.appendChild(itemBox);
    });

    document.getElementById('returnModal').style.display = 'flex';
    calculateLiveFine();
}

function closeReturnModal() {
    document.getElementById('returnModal').style.display = 'none';
}

function calculateLiveFine() {
    if (!currentLoanData) return;

    let gantiRugiTotal = 0;
    let adaLecet = false;
    let adaRusak = false;

    currentLoanData.items.forEach(item => {
        const baikInput = document.querySelector(`.qty-input[data-itemid="${item.item_id}"][data-type="baik"]`);
        const lecetInput = document.querySelector(`.qty-input[data-itemid="${item.item_id}"][data-type="lecet"]`);
        const rusakInput = document.querySelector(`.qty-input[data-itemid="${item.item_id}"][data-type="rusak"]`);

        const qLecet = lecetInput ? parseInt(lecetInput.value) || 0 : 0;
        const qRusak = rusakInput ? parseInt(rusakInput.value) || 0 : 0;

        if (qLecet > 0) {
            adaLecet = true;
            gantiRugiTotal += (0.80 * item.harga * qLecet);
        }
        if (qRusak > 0) {
            adaRusak = true;
            gantiRugiTotal += (1.00 * item.harga * qRusak);
        }
    });

    const isOverdue = currentLoanData.is_overdue;
    const dendaJaminan = (isOverdue || adaLecet || adaRusak) ? 50000 : 0;
    const dendaKeterlambatan = isOverdue ? 50000 : 0;

    let dendaKeteledoran = 0;
    if (adaRusak) {
        dendaKeteledoran = 50000;
    } else if (adaLecet) {
        dendaKeteledoran = 45000;
    }

    const totalDenda = Math.round(gantiRugiTotal + dendaJaminan + dendaKeterlambatan + dendaKeteledoran);

    document.getElementById('liveTotalDenda').innerText = 'Rp ' + totalDenda.toLocaleString('id-ID');

    let detailParts = [];
    if (gantiRugiTotal > 0) detailParts.push('Ganti Rugi Barang: Rp ' + Math.round(gantiRugiTotal).toLocaleString('id-ID'));
    if (dendaJaminan > 0) detailParts.push('Uang Jaminan Ditahan: Rp ' + dendaJaminan.toLocaleString('id-ID'));
    if (dendaKeteledoran > 0) detailParts.push('Uang Keteledoran: Rp ' + dendaKeteledoran.toLocaleString('id-ID'));
    if (dendaKeterlambatan > 0) detailParts.push('Uang Keterlambatan: Rp ' + dendaKeterlambatan.toLocaleString('id-ID'));

    if (detailParts.length === 0) {
        document.getElementById('liveDendaDetail').innerText = '🟢 Pengembalian tepat waktu dan seluruh barang dalam kondisi baik. Tidak ada denda.';
    } else {
        document.getElementById('liveDendaDetail').innerText = 'Rincian: ' + detailParts.join(' + ');
    }
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>