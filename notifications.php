<?php
declare(strict_types=1);

if (!function_exists('ntScalarText')) {
    function ntScalarText(mixed $val, string $fallback = '-'): string {
        if ($val === null) {
            return $fallback;
        }
        if (is_scalar($val) || $val instanceof \Stringable) {
            $str = trim((string) $val);
            return $str !== '' ? $str : $fallback;
        }
        if ($val instanceof \MongoDB\Model\BSONArray || $val instanceof \MongoDB\Model\BSONDocument) {
            $val = $val->getArrayCopy();
        }
        if ($val instanceof \stdClass) {
            $val = (array) $val;
        }
        if (is_array($val)) {
            $parts = [];
            foreach ($val as $entry) {
                if (is_array($entry) || $entry instanceof \Traversable || $entry instanceof \stdClass) {
                    $arr = $entry instanceof \Traversable ? iterator_to_array($entry) : (array) $entry;
                    $name = $arr['nama'] ?? $arr['nama_barang'] ?? $arr['kode_barang'] ?? null;
                    $qty  = $arr['jumlah'] ?? $arr['qty'] ?? null;
                    if ($name !== null) {
                        $parts[] = (string) $name . ($qty ? ' (' . (int) $qty . ')' : '');
                        continue;
                    }
                }
                $txt = ntScalarText($entry, '');
                if ($txt !== '') {
                    $parts[] = $txt;
                }
            }
            return !empty($parts) ? implode(', ', $parts) : $fallback;
        }
        return $fallback;
    }
}
if (!function_exists('ntCleanStatusLabel')) {
    function ntCleanStatusLabel(mixed $val): string {
        $txt = ntScalarText($val, 'Menunggu Konfirmasi');
        $txt = preg_replace('/,\s*badge-[a-z0-9_-]+/i', '', $txt) ?? $txt;
        return trim($txt);
    }
}

if (!function_exists('ntE')) {
    function ntE(mixed $val, string $fallback = '-'): string {
        return e(ntScalarText($val, $fallback));
    }
}

if (ob_get_level() === 0) {
    ob_start();
}

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/icons.php';

if (!function_exists('parseObjectId')) {
    function parseObjectId(mixed $id): mixed
    {
        if (class_exists('MongoDB\BSON\ObjectId') && $id instanceof MongoDB\BSON\ObjectId) {
            return $id;
        }
        if (is_string($id) && preg_match('/^[a-f0-9]{24}$/i', $id) && class_exists('MongoDB\BSON\ObjectId')) {
            try {
                return new MongoDB\BSON\ObjectId($id);
            } catch (Throwable) {
                return $id;
            }
        }
        return $id;
    }
}

if (!function_exists('statusBadgeLabel')) {
    function statusBadgeLabel(string $status): string
    {
        return match (strtolower(trim($status))) {
            'pending', 'diajukan', 'menunggu' => 'Menunggu',
            'approved', 'disetujui' => 'Disetujui',
            'borrowed', 'dipinjam', 'sedang_dipinjam' => 'Sedang Dipinjam',
            'returned', 'dikembalikan' => 'Dikembalikan',
            'rejected', 'ditolak' => 'Ditolak',
            'overdue', 'terlambat' => 'Terlambat',
            default => $status !== '' ? ucfirst(str_replace('_', ' ', $status)) : 'Menunggu',
        };
    }
}

if (!function_exists('ntFormatDate')) {
    function ntFormatDate(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '-';
        }
        if (is_object($value) && method_exists($value, 'toDateTime')) {
            try {
                return $value->toDateTime()->format('d M Y');
            } catch (Throwable) {
                return '-';
            }
        }
        if (is_string($value)) {
            $ts = strtotime($value);
            return $ts !== false ? date('d M Y', $ts) : $value;
        }
        return '-';
    }
}

if (!function_exists('ntStatusTone')) {
    function ntStatusTone(string $status): string
    {
        return match (strtolower(trim($status))) {
            'pending', 'diajukan', 'menunggu' => 'pending',
            'approved', 'disetujui', 'borrowed', 'dipinjam', 'sedang_dipinjam' => 'active',
            'returned', 'dikembalikan' => 'returned',
            'rejected', 'ditolak', 'overdue', 'terlambat' => 'danger',
            default => 'pending',
        };
    }
}

if (function_exists('requireBorrowerLogin')) {
    requireBorrowerLogin();
} elseif (!isLoggedIn()) {
    session_write_close();
    if (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Location: ' . baseUrl('login.php'), true, 303);
    exit;
}

$user = currentUser() ?? [];
$uid = parseObjectId($user['id'] ?? null);

$db = getDB();
$loansCol = $db->selectCollection('loans');
$notifsCol = $db->selectCollection('notifications');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mark_read') {
    if (verifyCsrfToken($_POST['csrf_token'] ?? null) && $uid !== null) {
        try {
            $notifsCol->updateMany(
                ['user_id' => $uid, 'is_read' => ['$ne' => true]],
                ['$set' => ['is_read' => true]]
            );
            setFlash('success', 'Semua notifikasi ditandai sudah dibaca.');
        } catch (Throwable) {
            setFlash('error', 'Gagal memperbarui status notifikasi.');
        }
    }
    session_write_close();
    if (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Location: ' . baseUrl('notifications.php'), true, 303);
    exit;
}

$notifications = [];
$loans = [];
$counts = [
    'pending' => 0,
    'active' => 0,
    'returned' => 0,
    'rejected' => 0,
];

if ($uid !== null) {
    try {
        $notifications = $notifsCol->find(
            ['user_id' => $uid],
            ['sort' => ['created_at' => -1], 'limit' => 25]
        )->toArray();
    } catch (Throwable) {
        $notifications = [];
    }

    try {
        $loans = $loansCol->find(
            ['user_id' => $uid],
            ['sort' => ['created_at' => -1]]
        )->toArray();
    } catch (Throwable) {
        $loans = [];
    }
}

$normalizedLoans = [];
foreach ($loans as $loanDoc) {
    $loan = is_object($loanDoc) && method_exists($loanDoc, 'getArrayCopy')
        ? $loanDoc->getArrayCopy()
        : (array) $loanDoc;

    $st = strtolower(trim((string) ($loan['status'] ?? 'pending')));
    if (in_array($st, ['pending', 'diajukan', 'menunggu'], true)) {
        $counts['pending']++;
    } elseif (in_array($st, ['approved', 'borrowed', 'disetujui', 'dipinjam', 'sedang_dipinjam'], true)) {
        $counts['active']++;
    } elseif (in_array($st, ['returned', 'dikembalikan'], true)) {
        $counts['returned']++;
    } elseif (in_array($st, ['rejected', 'ditolak'], true)) {
        $counts['rejected']++;
    }

    $itemsList = [];
    $rawItems = $loan['items'] ?? $loan['barang'] ?? [];
    if (is_iterable($rawItems)) {
        foreach ($rawItems as $it) {
            $row = is_object($it) && method_exists($it, 'getArrayCopy')
                ? $it->getArrayCopy()
                : (array) $it;
            $nama = (string) ($row['nama'] ?? $row['name'] ?? 'Barang');
            $qty = (int) ($row['jumlah'] ?? $row['qty'] ?? 1);
            $itemsList[] = $nama . ' (' . $qty . ')';
        }
    }
    $barangText = !empty($itemsList) ? implode(', ', $itemsList) : (string) ($loan['nama_barang'] ?? '-');
    $keperluan = (string) ($loan['keperluan'] ?? $loan['tujuan'] ?? '-');
    $tglButuh = ntFormatDate($loan['tanggal_pinjam'] ?? $loan['needed_date'] ?? $loan['created_at'] ?? null);
    $tglTenggat = ntFormatDate($loan['due_date'] ?? $loan['tanggal_kembali'] ?? null);
    $kode = (string) ($loan['kode_peminjaman'] ?? $loan['kode'] ?? substr((string) ($loan['_id'] ?? ''), -6));
    $fingerprint = md5(strtolower($barangText . '|' . $keperluan . '|' . $tglButuh . '|' . $st));

    $normalizedLoans[] = [
        'kode' => $kode !== '' ? $kode : '-',
        'barang' => $barangText,
        'keperluan' => $keperluan,
        'tgl_butuh' => $tglButuh,
        'tgl_tenggat' => $tglTenggat,
        'jaminan' => (string) ($loan['jaminan'] ?? 'Rp 50.000 + KTM'),
        'status_raw' => $st,
        'status_label' => statusBadgeLabel($st),
        'tone' => ntStatusTone($st),
        'catatan' => trim((string) ($loan['catatan_admin'] ?? $loan['admin_note'] ?? '')),
        'fingerprint' => $fingerprint,
    ];
}

$dupeGroups = [];
foreach ($normalizedLoans as $row) {
    $dupeGroups[$row['fingerprint']] = ($dupeGroups[$row['fingerprint']] ?? 0) + 1;
}
$hasDupes = max($dupeGroups ?: [0]) > 1;
$latestLoan = $normalizedLoans[0] ?? null;

$pageTitle = 'Notifikasi & Riwayat Peminjaman — InvenTrack';
$activeNav = 'notifications';
require_once __DIR__ . '/includes/header.php';
?>

<style>
.nt-pulse-banner {
  position: relative;
  border-radius: 20px;
  padding: 1.15rem 1.35rem;
  margin-bottom: 1.5rem;
  background:
    radial-gradient(420px 140px at 95% 0%, rgba(56, 189, 248, 0.22), transparent 70%),
    linear-gradient(135deg, rgba(15, 29, 52, 0.96), rgba(9, 19, 34, 0.98));
  border: 1px solid rgba(56, 189, 248, 0.35);
  box-shadow: 0 16px 38px rgba(2, 6, 23, 0.45);
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
}
.nt-pulse-left {
  display: flex;
  align-items: center;
  gap: 0.95rem;
  min-width: 0;
}
.nt-beacon {
  width: 12px;
  height: 12px;
  border-radius: 999px;
  background: #38bdf8;
  box-shadow: 0 0 0 0 rgba(56, 189, 248, 0.7);
  animation: ntBeacon 2s infinite;
  flex: 0 0 auto;
}
@keyframes ntBeacon {
  0% { box-shadow: 0 0 0 0 rgba(56, 189, 248, 0.7); }
  70% { box-shadow: 0 0 0 12px rgba(56, 189, 248, 0); }
  100% { box-shadow: 0 0 0 0 rgba(56, 189, 248, 0); }
}
.nt-pulse-eyebrow {
  font-size: 0.7rem;
  font-weight: 800;
  letter-spacing: 0.09em;
  text-transform: uppercase;
  color: #7dd3fc;
}
.nt-pulse-title {
  margin: 0.15rem 0 0;
  font-size: 1.02rem;
  font-weight: 800;
  color: #f8fafc;
}
.nt-pulse-sub {
  margin: 0.2rem 0 0;
  font-size: 0.85rem;
  color: #94a3b8;
}
.nt-table-shell {
  border-radius: 20px;
  overflow: hidden;
  border: 1px solid rgba(148, 163, 184, 0.22);
  background: linear-gradient(180deg, rgba(13, 25, 45, 0.96), rgba(8, 16, 30, 0.98));
  box-shadow: 0 20px 44px rgba(2, 6, 23, 0.5);
}
.nt-table-headbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  padding: 1.1rem 1.35rem;
  border-bottom: 1px solid rgba(148, 163, 184, 0.16);
}
.nt-table-headbar h3 {
  margin: 0;
  font-size: 1.08rem;
  font-weight: 800;
  color: #f8fafc;
}
.nt-toggle-btn {
  border: 1px solid rgba(125, 211, 252, 0.35);
  background: rgba(14, 165, 233, 0.14);
  color: #bae6fd;
  font-size: 0.78rem;
  font-weight: 700;
  padding: 0.42rem 0.82rem;
  border-radius: 999px;
  cursor: pointer;
  transition: all 0.2s ease;
}
.nt-toggle-btn:hover,
.nt-toggle-btn.is-active {
  background: #0284c7;
  border-color: #38bdf8;
  color: #ffffff;
}
.nt-table {
  width: 100%;
  border-collapse: collapse;
}
.nt-table thead th {
  background: rgba(15, 34, 61, 0.95);
  color: #7dd3fc;
  font-size: 0.72rem;
  font-weight: 800;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  padding: 0.9rem 1.05rem;
  text-align: left;
  border-bottom: 1px solid rgba(56, 189, 248, 0.25);
  white-space: nowrap;
}
.nt-table tbody tr {
  border-bottom: 1px solid rgba(148, 163, 184, 0.12);
  transition: background-color 0.2s ease;
}
.nt-table tbody tr:last-child {
  border-bottom: none;
}
.nt-table tbody tr:hover {
  background: rgba(56, 189, 248, 0.08);
}
.nt-table tbody td {
  padding: 0.92rem 1.05rem;
  font-size: 0.88rem;
  color: #e2e8f0;
  vertical-align: middle;
}
.nt-code-pill {
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
  font-size: 0.78rem;
  font-weight: 700;
  color: #93c5fd;
  background: rgba(30, 58, 95, 0.65);
  border: 1px solid rgba(147, 197, 253, 0.28);
  padding: 0.24rem 0.55rem;
  border-radius: 8px;
}
.nt-pill {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  padding: 0.28rem 0.72rem;
  border-radius: 999px;
  font-size: 0.76rem;
  font-weight: 800;
  white-space: nowrap;
}
.nt-pill-pending {
  background: rgba(251, 191, 36, 0.16);
  color: #fde047;
  border: 1px solid rgba(251, 191, 36, 0.4);
}
.nt-pill-active {
  background: rgba(56, 189, 248, 0.18);
  color: #7dd3fc;
  border: 1px solid rgba(56, 189, 248, 0.45);
}
.nt-pill-returned {
  background: rgba(52, 211, 153, 0.16);
  color: #6ee7b7;
  border: 1px solid rgba(52, 211, 153, 0.45);
}
.nt-pill-danger {
  background: rgba(251, 113, 133, 0.16);
  color: #fda4af;
  border: 1px solid rgba(251, 113, 133, 0.45);
}
.nt-dupe-tag {
  margin-left: 0.4rem;
  font-size: 0.7rem;
  font-weight: 700;
  color: #fbbf24;
  background: rgba(251, 191, 36, 0.14);
  padding: 0.14rem 0.48rem;
  border-radius: 999px;
}
.nt-row-hidden {
  display: none;
}
</style>

<section class="section">
    <div class="container">
        <div class="section-head" style="display:flex; flex-wrap:wrap; align-items:flex-end; justify-content:space-between; gap:1rem;">
            <div>
                <span class="hero-eyebrow">Telemetry &amp; Inbox</span>
                <h2>Notifikasi &amp; Riwayat Peminjaman</h2>
                <p>Pantau seluruh kabar pengajuan (diajukan, disetujui, ditolak, dikembalikan) serta riwayat peminjaman Anda.</p>
            </div>
            <?php if (!empty($notifications)): ?>
                <form method="POST" action="<?= e(baseUrl('notifications.php')) ?>" style="margin:0;">
                    <input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">
                    <input type="hidden" name="action" value="mark_read">
                    <button type="submit" class="btn btn-secondary btn-sm">Tandai Semua Dibaca</button>
                </form>
            <?php endif; ?>
        </div>

        <?php if ($latestLoan !== null): ?>
            <div class="nt-pulse-banner">
                <div class="nt-pulse-left">
                    <span class="nt-beacon" aria-hidden="true"></span>
                    <div>
                        <span class="nt-pulse-eyebrow">Pemberitahuan Terakhir</span>
                        <h3 class="nt-pulse-title">
                            <?= ntE($latestLoan['barang']) ?> — untuk <?= ntE($latestLoan['keperluan']) ?>
                        </h3>
                        <p class="nt-pulse-sub">
                            Kode <strong><?= ntE($latestLoan['kode']) ?></strong> &middot; Tanggal butuh <?= ntE($latestLoan['tgl_butuh']) ?> &middot; Jaminan <?= ntE($latestLoan['jaminan']) ?>
                        </p>
                    </div>
                </div>
                <span class="nt-pill nt-pill-<?= ntE($latestLoan['tone']) ?>">
                    <?= ntE($latestLoan['status_label']) ?>
                </span>
            </div>
        <?php endif; ?>

        <div class="grid-2" style="margin-bottom:2rem; align-items:start;">
            <div class="card">
                <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:1rem;">
                    <h3 style="margin:0;">Semua Notifikasi Anda</h3>
                    <span class="badge"><?= count($notifications) ?></span>
                </div>

                <?php if (empty($notifications)): ?>
                    <div style="text-align:center; padding:1.75rem 1rem; border:1px dashed rgba(148,163,184,0.35); border-radius:14px; color:var(--muted-blue);">
                        Belum ada notifikasi peminjaman.
                    </div>
                <?php else: ?>
                    <div style="display:flex; flex-direction:column; gap:0.75rem;">
                        <?php foreach ($notifications as $nDoc):
                            $n = is_object($nDoc) && method_exists($nDoc, 'getArrayCopy')
                                ? $nDoc->getArrayCopy()
                                : (array) $nDoc;
                            $judul = (string) ($n['judul'] ?? $n['title'] ?? 'Notifikasi');
                            $pesan = (string) ($n['pesan'] ?? $n['message'] ?? '');
                            $tgl = ntFormatDate($n['created_at'] ?? null);
                            $unread = empty($n['is_read']);
                        ?>
                            <div style="padding:0.85rem 1rem; border-radius:14px; border:1px solid <?= $unread ? 'rgba(56,189,248,0.45)' : 'rgba(148,163,184,0.2)' ?>; background:<?= $unread ? 'rgba(56,189,248,0.08)' : 'rgba(15,23,42,0.45)' ?>;">
                                <div style="display:flex; justify-content:space-between; gap:0.5rem; margin-bottom:0.25rem;">
                                    <strong><?= ntE($judul) ?></strong>
                                    <span style="font-size:0.78rem; color:var(--muted-blue);"><?= ntE($tgl) ?></span>
                                </div>
                                <p style="margin:0; font-size:0.88rem; color:var(--muted-blue);"><?= ntE($pesan) ?></p>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="card">
                <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:1rem;">
                    <h3 style="margin:0;">Ringkasan Status Peminjaman</h3>
                    <span style="font-size:0.75rem; font-weight:700; letter-spacing:0.08em; color:#34d399;">LIVE</span>
                </div>
                <div class="grid-2" style="gap:0.85rem;">
                    <div class="why-card" style="padding:1rem;">
                        <strong style="font-size:1.5rem; display:block; color:#fbbf24;"><?= (int) $counts['pending'] ?></strong>
                        <span style="font-size:0.85rem; color:var(--muted-blue);">Menunggu</span>
                    </div>
                    <div class="why-card" style="padding:1rem;">
                        <strong style="font-size:1.5rem; display:block; color:#38bdf8;"><?= (int) $counts['active'] ?></strong>
                        <span style="font-size:0.85rem; color:var(--muted-blue);">Sedang Dipinjam</span>
                    </div>
                    <div class="why-card" style="padding:1rem;">
                        <strong style="font-size:1.5rem; display:block; color:#34d399;"><?= (int) $counts['returned'] ?></strong>
                        <span style="font-size:0.85rem; color:var(--muted-blue);">Dikembalikan</span>
                    </div>
                    <div class="why-card" style="padding:1rem;">
                        <strong style="font-size:1.5rem; display:block; color:#fb7185;"><?= (int) $counts['rejected'] ?></strong>
                        <span style="font-size:0.85rem; color:var(--muted-blue);">Ditolak</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="nt-table-shell">
            <div class="nt-table-headbar">
                <h3>Riwayat Peminjaman Anda</h3>
                <?php if ($hasDupes): ?>
                    <button type="button" class="nt-toggle-btn" id="toggleCompactLoans">
                        Ringkas Pengajuan Kembar
                    </button>
                <?php endif; ?>
            </div>

            <?php if (empty($normalizedLoans)): ?>
                <p style="margin:0; padding:1.35rem; color:var(--muted-blue);">Belum ada riwayat peminjaman.</p>
            <?php else: ?>
                <div style="overflow-x:auto;">
                    <table class="nt-table">
                        <thead>
                            <tr>
                                <th>Kode</th>
                                <th>Barang Dipinjam</th>
                                <th>Keperluan</th>
                                <th>Tgl Butuh &amp; Tenggat</th>
                                <th>Jaminan</th>
                                <th>Status</th>
                                <th>Catatan Admin</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $seenFp = [];
                            foreach ($normalizedLoans as $row):
                                $fp = $row['fingerprint'];
                                $isDupeRow = isset($seenFp[$fp]);
                                $seenFp[$fp] = true;
                                $dupeTotal = $dupeGroups[$fp] ?? 1;
                            ?>
                                <tr data-dupe-row="<?= $isDupeRow ? '1' : '0' ?>">
                                    <td><span class="nt-code-pill"><?= ntE($row['kode']) ?></span></td>
                                    <td>
                                        <strong><?= ntE($row['barang']) ?></strong>
                                        <?php if (!$isDupeRow && $dupeTotal > 1): ?>
                                            <span class="nt-dupe-tag">&times;<?= (int) $dupeTotal ?> pengajuan</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= ntE($row['keperluan']) ?></td>
                                    <td>
                                        <?= ntE($row['tgl_butuh']) ?>
                                        <?php if ($row['tgl_tenggat'] !== '-'): ?>
                                            <br><small style="color:#94a3b8;">Tenggat: <?= e($row['tgl_tenggat']) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= ntE($row['jaminan']) ?></td>
                                    <td>
                                        <span class="nt-pill nt-pill-<?= ntE($row['tone']) ?>">
                                            <?= ntE($row['status_label']) ?>
                                        </span>
                                    </td>
                                    <td><?= e($row['catatan'] !== '' ? $row['catatan'] : '-') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<script>
(function () {
    var btn = document.getElementById('toggleCompactLoans');
    if (!btn) return;
    var compact = false;
    btn.addEventListener('click', function () {
        compact = !compact;
        btn.classList.toggle('is-active', compact);
        btn.textContent = compact ? 'Tampilkan Semua Baris' : 'Ringkas Pengajuan Kembar';
        document.querySelectorAll('tr[data-dupe-row="1"]').forEach(function (tr) {
            tr.classList.toggle('nt-row-hidden', compact);
        });
    });
})();
</script>

<?php
require_once __DIR__ . '/includes/footer.php';
if (ob_get_level() > 0) {
    ob_end_flush();
}
?>


<style id="nt-summary-anim">
@keyframes ntDashRise {
  0%   { opacity: 0; transform: translateY(14px) scale(0.985); }
  100% { opacity: 1; transform: translateY(0) scale(1); }
}
@keyframes ntGlowPulse {
  0%, 100% { box-shadow: 0 0 0 0 rgba(56, 189, 248, 0.45), 0 0 10px var(--nt-dot, #38bdf8); }
  50%      { box-shadow: 0 0 0 5px rgba(56, 189, 248, 0), 0 0 16px var(--nt-dot, #38bdf8); }
}

.nt-dash-like-box {
  position: relative;
  overflow: hidden;
  border-radius: 18px !important;
  background: radial-gradient(circle at 85% 0%, rgba(14, 116, 144, 0.28), rgba(7, 15, 30, 0.96) 62%) !important;
  border: 1px solid rgba(56, 189, 248, 0.22) !important;
  box-shadow: 0 18px 40px -24px rgba(2, 132, 199, 0.55) !important;
}

.nt-dash-card {
  position: relative !important;
  overflow: hidden !important;
  border-radius: 16px !important;
  background: linear-gradient(180deg, rgba(16, 31, 56, 0.96) 0%, rgba(9, 19, 36, 0.98) 100%) !important;
  border: 1px solid rgba(148, 163, 184, 0.16) !important;
  padding: 1.15rem 1.25rem !important;
  animation: ntDashRise 0.45s cubic-bezier(0.22, 1, 0.36, 1) both !important;
  transition: transform 0.24s cubic-bezier(0.22, 1, 0.36, 1),
              border-color 0.24s ease,
              box-shadow 0.24s ease !important;
}

.nt-dash-card::before {
  content: "" !important;
  position: absolute !important;
  top: 0 !important;
  left: 14px !important;
  right: 14px !important;
  height: 3.5px !important;
  border-radius: 0 0 999px 999px !important;
  background: var(--nt-accent, #38bdf8) !important;
  box-shadow: 0 0 16px var(--nt-accent, #38bdf8) !important;
}

.nt-dash-card:hover {
  transform: translateY(-4px) !important;
  border-color: rgba(125, 211, 252, 0.45) !important;
  box-shadow: 0 16px 32px -14px rgba(14, 165, 233, 0.42) !important;
}

.nt-dash-num {
  color: #f8fafc !important;
  font-size: 1.95rem !important;
  font-weight: 800 !important;
  letter-spacing: -0.02em !important;
  line-height: 1.1 !important;
  margin-bottom: 0.55rem !important;
}

.nt-dash-label-row {
  display: inline-flex !important;
  align-items: center !important;
  gap: 0.5rem !important;
  color: #cbd5e1 !important;
  font-size: 0.92rem !important;
  font-weight: 500 !important;
}

.nt-dash-dot {
  width: 9px !important;
  height: 9px !important;
  border-radius: 999px !important;
  flex: 0 0 9px !important;
  background: var(--nt-accent, #38bdf8) !important;
  --nt-dot: var(--nt-accent, #38bdf8);
  animation: ntGlowPulse 2.4s ease-in-out infinite !important;
}
</style>
<script id="nt-summary-enhancer">
(() => {
  const headings = Array.from(document.querySelectorAll('h1,h2,h3,h4,div,span'));
  const titleEl = headings.find(el => el.children.length === 0 && /Ringkasan Status Peminjaman/i.test(el.textContent || ''));
  if (!titleEl) return;

  const box = titleEl.closest('section, article, .card, [class*="panel"], [class*="box"]') || titleEl.parentElement?.parentElement;
  if (box) box.classList.add('nt-dash-like-box');

  const grid = box ? Array.from(box.querySelectorAll('div')).find(d => {
    const cards = Array.from(d.children).filter(c => c.tagName === 'DIV');
    return cards.length === 4 && cards.every(c => /\d/.test(c.textContent || ''));
  }) : null;
  if (!grid) return;

  const accents = ['#38bdf8', '#10b981', '#a78bfa', '#f59e0b'];
  Array.from(grid.children).forEach((card, idx) => {
    const accent = accents[idx % accents.length];
    card.style.setProperty('--nt-accent', accent);
    card.style.animationDelay = (idx * 0.08) + 's';
    card.classList.add('nt-dash-card');

    if (card.dataset.ntStyled === '1') return;
    card.dataset.ntStyled = '1';

    const blocks = Array.from(card.children);
    if (blocks.length >= 2) {
      blocks[0].classList.add('nt-dash-num');
      const labelEl = blocks[1];
      if (!labelEl.querySelector('.nt-dash-dot')) {
        const dot = document.createElement('span');
        dot.className = 'nt-dash-dot';
        labelEl.classList.add('nt-dash-label-row');
        labelEl.prepend(dot);
      }
    }
  });
})();
</script>

<script id="it-summary-countup">
(() => {
  if (window.__itSummaryCountUpBound) return;
  window.__itSummaryCountUpBound = true;

  function animateNumber(el, target, duration) {
    const start = 0;
    const t0 = performance.now();
    el.textContent = '0';

    function step(now) {
      const p = Math.min(1, (now - t0) / duration);
      const eased = 1 - Math.pow(1 - p, 3);
      const current = Math.round(start + (target - start) * eased);
      el.textContent = current.toLocaleString('id-ID');
      if (p < 1) {
        requestAnimationFrame(step);
      } else {
        el.textContent = target.toLocaleString('id-ID');
      }
    }
    requestAnimationFrame(step);
  }

  function runCountUps() {
    const headings = Array.from(document.querySelectorAll('h1,h2,h3,h4,div,span'));
    const targets = headings.filter(el =>
      el.children.length === 0 &&
      /Ringkasan Inventaris|Ringkasan Status Peminjaman/i.test(el.textContent || '')
    );

    targets.forEach(titleEl => {
      const box = titleEl.closest('section, article, .card, [class*="panel"], [class*="box"]') || titleEl.parentElement?.parentElement;
      if (!box) return;

      const cards = Array.from(box.querySelectorAll('.nt-dash-card, [class*="stat"], [class*="metric"]'));
      const pool = cards.length ? cards : Array.from(box.querySelectorAll('div')).filter(d => {
        const kids = Array.from(d.children).filter(c => c.tagName === 'DIV');
        return kids.length === 4;
      }).flatMap(g => Array.from(g.children));

      pool.forEach((card, idx) => {
        const numEl = card.querySelector('.nt-dash-num') || card.firstElementChild;
        if (!numEl) return;
        const raw = (numEl.dataset.rawCount ?? numEl.textContent ?? '').trim();
        if (/^\d{1,3}(?:[.,]\d{3})*$/.test(raw)) {
          const val = parseInt(raw.replace(/[.,]/g, ''), 10);
          if (!Number.isNaN(val)) {
            numEl.dataset.rawCount = String(val);
            setTimeout(() => animateNumber(numEl, val, 680), idx * 90);
          }
        }
      });
    });
  }

  window.addEventListener('DOMContentLoaded', runCountUps, { once: true });
  window.addEventListener('pageshow', (e) => {
    if (e.persisted) runCountUps();
  });
})();
</script>
