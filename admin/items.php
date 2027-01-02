<?php
declare(strict_types=1);

if (ob_get_level() === 0) {
    ob_start();
}

$__inventrackRoot = is_dir(__DIR__ . '/config') ? __DIR__ : dirname(__DIR__);
require_once $__inventrackRoot . '/config/db.php';
require_once $__inventrackRoot . '/includes/auth.php';
require_once $__inventrackRoot . '/includes/functions.php';
require_once $__inventrackRoot . '/includes/icons.php';

requireBorrowerLogin();

$db = getDB();
$itemsCol = $db->selectCollection('items');
$loansCol = $db->selectCollection('loans');
$user = currentUser();

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$flyItemName = null;
$formError = '';
$minDateH2 = date('Y-m-d', strtotime('+2 days'));

$pushLoanNotification = static function (
    object $dbConn,
    string $targetRole,
    mixed $targetUserId,
    mixed $loanId,
    string $type,
    string $title,
    string $message
): void {
    try {
        $doc = [
            'target_role' => $targetRole,
            'user_id' => $targetUserId !== null ? parseObjectId($targetUserId) : null,
            'loan_id' => $loanId,
            'judul' => $title,
            'title' => $title,
            'pesan' => $message,
            'message' => $message,
            'tipe' => $type,
            'type' => $type,
            'is_read' => false,
            'created_at' => class_exists('MongoDB\BSON\UTCDateTime')
                ? new MongoDB\BSON\UTCDateTime()
                : date('c'),
        ];
        $dbConn->selectCollection('notifications')->insertOne($doc);
    } catch (Throwable) {
        // Jangan gagalkan pengajuan pinjam jika insert notifikasi bermasalah
    }
};

$resolveItemImageUrl = static function (mixed $rawGambar, string $kodeBarang = ''): ?string {
    $fallbackByCode = [
        'ELK-001' => 'tablet.png',
        'ELK-002' => 'vr.jpg',
        'ELK-003' => 'cooling_pad_laptop.png',
        'ELK-004' => 'proyektor_epson.png',
        'ELK-005' => 'laptop_naga.jpg',
        'ELK-006' => 'victus.jpg',
        'PRG-001' => 'piring.jpg',
        'PRG-002' => 'wine_glass.png',
        'PHO-001' => 'kamera_canon.jpg',
        'PHO-002' => 'tripod_kamera.png',
        'PHO-003' => 'godox_studio_lighting_kit.png',
        'RAK-001' => 'bookcase.png',
        'RAK-002' => 'tablet_stand.png',
        'TBD-001' => 'tiang_stainless_steel.png',
    ];

    $clean = trim((string) $rawGambar);
    $clean = str_replace('\\', '/', $clean);
    $clean = preg_replace('#^(?:\./|assets/images/)+#', '', $clean) ?? $clean;
    $clean = ltrim($clean, '/');

    $candidates = [];
    if ($clean !== '' && !str_contains($clean, '..')) {
        $candidates[] = $clean;
    }
    $codeKey = strtoupper(trim($kodeBarang));
    if ($codeKey !== '' && isset($fallbackByCode[$codeKey])) {
        $candidates[] = $fallbackByCode[$codeKey];
    }

    foreach ($candidates as $file) {
        $diskPath = (is_dir(__DIR__ . '/config') ? __DIR__ : dirname(__DIR__)) . '/assets/images/' . $file;
        if (is_file($diskPath)) {
            $ver = (string) @filemtime($diskPath);
            $url = baseUrl('assets/images/' . $file);
            return $url . (str_contains($url, '?') ? '&' : '?') . 'v=' . rawurlencode($ver);
        }
    }

    return null;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        setFlash('danger', 'Sesi keamanan tidak valid. Silakan coba lagi.');
        session_write_close();
        if (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Location: ' . baseUrl('items.php'), true, 303);
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');
    $returnQuery = trim((string) ($_POST['return_query'] ?? ''));
    $redirectBase = baseUrl('items.php' . ($returnQuery !== '' ? '?' . $returnQuery : ''));

    if ($action === 'add') {
        $oid = parseObjectId($_POST['item_id'] ?? null);
        $item = $oid ? $itemsCol->findOne(['_id' => $oid]) : null;
        if (!$item) {
            setFlash('danger', 'Barang tidak ditemukan.');
        } else {
            $key = (string) $item['_id'];
            $available = (int) ($item['stok_tersedia'] ?? 0);
            $currentQty = (int) ($_SESSION['cart'][$key] ?? 0);

            if ($available <= 0) {
                setFlash('warning', 'Maaf, stok barang "' . ($item['nama'] ?? '') . '" sedang habis.');
            } elseif ($currentQty + 1 > $available) {
                setFlash('warning', 'Jumlah maksimal untuk "' . ($item['nama'] ?? '') . '" adalah ' . $available . ' unit sesuai stok tersedia.');
            } else {
                $_SESSION['cart'][$key] = $currentQty + 1;
                $_SESSION['fly_item_name'] = (string) ($item['nama'] ?? '');
            }
        }
        session_write_close();
        if (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Location: ' . $redirectBase, true, 303);
        exit;
    }

    if ($action === 'inc' || $action === 'dec' || $action === 'remove') {
        $oid = parseObjectId($_POST['item_id'] ?? null);
        $key = $oid ? (string) $oid : '';
        if ($key !== '' && isset($_SESSION['cart'][$key])) {
            if ($action === 'remove') {
                unset($_SESSION['cart'][$key]);
            } elseif ($action === 'dec') {
                if ($_SESSION['cart'][$key] <= 1) {
                    unset($_SESSION['cart'][$key]);
                } else {
                    $_SESSION['cart'][$key]--;
                }
            } elseif ($action === 'inc') {
                $item = $itemsCol->findOne(['_id' => $oid]);
                $available = (int) ($item['stok_tersedia'] ?? 0);
                if ($_SESSION['cart'][$key] + 1 <= $available) {
                    $_SESSION['cart'][$key]++;
                } else {
                    setFlash('warning', 'Jumlah tidak boleh melebihi stok tersedia (' . $available . ' unit).');
                }
            }
        }
        session_write_close();
        if (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Location: ' . $redirectBase . '#cart-drawer', true, 303);
        exit;
    }

    if ($action === 'clear_cart') {
        $_SESSION['cart'] = [];
        session_write_close();
        if (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Location: ' . $redirectBase, true, 303);
        exit;
    }

    if ($action === 'submit_loan') {
        $namaPeminjam = trim((string) ($_POST['nama_peminjam'] ?? ''));
        $keperluan = trim((string) ($_POST['keperluan'] ?? ''));
        $tanggalButuhStr = trim((string) ($_POST['tanggal_butuh'] ?? ''));
        $durasiRaw = trim((string) ($_POST['durasi_hari'] ?? ''));
        $setujuJaminan = isset($_POST['setuju_jaminan']) && $_POST['setuju_jaminan'] === '1';
        $qtyOverrides = $_POST['qty'] ?? [];

        if (empty($_SESSION['cart'])) {
            $formError = 'Belum ada barang yang dimasukkan ke dalam baki peminjaman.';
        } elseif ($namaPeminjam === '' || $keperluan === '' || $tanggalButuhStr === '') {
            $formError = 'Nama peminjam, keperluan, dan tanggal dibutuhkan wajib diisi.';
        } elseif (!$setujuJaminan) {
            $formError = 'Anda wajib mencentang persetujuan uang jaminan Rp 50.000 dan Kartu Tanda Mahasiswa (KTM).';
        } else {
            $tz = new DateTimeZone('Asia/Jakarta');
            $tanggalButuhObj = DateTimeImmutable::createFromFormat('Y-m-d', $tanggalButuhStr, $tz);
            $minH2Timestamp = (new DateTimeImmutable('today + 2 days', $tz))->getTimestamp();

            if (!$tanggalButuhObj) {
                $formError = 'Format tanggal kebutuhan tidak valid.';
            } elseif ($tanggalButuhObj->getTimestamp() < $minH2Timestamp) {
                $formError = 'Pengajuan peminjaman barang wajib dilakukan minimal H-2 sebelum tanggal pemakaian.';
            } else {
                $validatedItems = [];
                $hasElectronics = false;
                $hasNonElectronics = false;

                foreach ($_SESSION['cart'] as $itemIdStr => $sessionQty) {
                    $oid = parseObjectId($itemIdStr);
                    $dbItem = $oid ? $itemsCol->findOne(['_id' => $oid]) : null;
                    if (!$dbItem) {
                        $formError = 'Salah satu barang di baki sudah tidak tersedia di database.';
                        break;
                    }
                    $requestedQty = isset($qtyOverrides[$itemIdStr])
                        ? (int) $qtyOverrides[$itemIdStr]
                        : (int) $sessionQty;
                    $available = (int) ($dbItem['stok_tersedia'] ?? 0);

                    if ($requestedQty < 1) {
                        $formError = 'Jumlah peminjaman minimal 1 unit untuk "' . ($dbItem['nama'] ?? '') . '".';
                        break;
                    }
                    if ($requestedQty > $available) {
                        $formError = 'Jumlah pinjam "' . ($dbItem['nama'] ?? '') . '" (' . $requestedQty . ') melebihi stok tersedia (' . $available . ').';
                        break;
                    }

                    $_SESSION['cart'][$itemIdStr] = $requestedQty;
                    $isElec = isElectronicItem($dbItem);
                    if ($isElec) {
                        $hasElectronics = true;
                    } else {
                        $hasNonElectronics = true;
                    }

                    $validatedItems[] = [
                        'item_id' => $oid,
                        'nama' => (string) ($dbItem['nama'] ?? ''),
                        'kategori' => (string) ($dbItem['kategori'] ?? 'Lainnya'),
                        'jumlah' => $requestedQty,
                        'is_elektronik' => $isElec,
                    ];
                }

                $durasiHari = null;
                $tenggatWaktu = null;
                if ($formError === '') {
                    if ($hasNonElectronics) {
                        if ($durasiRaw === '' || !ctype_digit($durasiRaw) || (int) $durasiRaw < 1) {
                            $formError = 'Masukkan keterangan berapa hari peminjaman (minimal 1 hari) untuk barang non-elektronik.';
                        } else {
                            $durasiHari = (int) $durasiRaw;
                            $dueObj = $tanggalButuhObj->modify('+' . $durasiHari . ' days')->setTime(17, 0, 0);
                            $tenggatWaktu = new MongoDB\BSON\UTCDateTime($dueObj->getTimestamp() * 1000);
                        }
                    } else {
                        $dueObj = $tanggalButuhObj->setTime(17, 0, 0);
                        $tenggatWaktu = new MongoDB\BSON\UTCDateTime($dueObj->getTimestamp() * 1000);
                    }
                }

                if ($formError === '') {
                    $kodePinjam = 'INV-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 4));
                    $uid = parseObjectId($user['id'] ?? null);
                    $neededUtc = new MongoDB\BSON\UTCDateTime($tanggalButuhObj->setTime(8, 0, 0)->getTimestamp() * 1000);

                    $insertRes = $loansCol->insertOne([
                        'kode_pinjam' => $kodePinjam,
                        'user_id' => $uid,
                        'username' => (string) ($user['username'] ?? ''),
                        'nama_peminjam' => $namaPeminjam,
                        'keperluan' => $keperluan,
                        'items' => $validatedItems,
                        'tanggal_butuh' => $neededUtc,
                        'durasi_hari' => $durasiHari,
                        'tenggat_waktu' => $tenggatWaktu,
                        'mengandung_elektronik' => $hasElectronics,
                        'jaminan_uang' => 50000,
                        'jaminan_ktm' => true,
                        'setuju_jaminan' => true,
                        'status' => 'pending',
                        'catatan_admin' => '',
                        'created_at' => new MongoDB\BSON\UTCDateTime(),
                        'approved_at' => null,
                        'returned_at' => null,
                    ]);

                    $loanId = $insertRes->getInsertedId();

                    $pushLoanNotification(
                        $db,
                        'peminjam',
                        $uid,
                        $loanId,
                        'pengajuan',
                        'Pengajuan ' . $kodePinjam . ' Terkirim',
                        'Permintaan peminjaman untuk keperluan "' . $keperluan . '" sedang menunggu konfirmasi Admin IT Centre.'
                    );
                    $pushLoanNotification(
                        $db,
                        'admin',
                        null,
                        $loanId,
                        'pengajuan',
                        'Pengajuan Baru: ' . $kodePinjam,
                        $namaPeminjam . ' mengajukan peminjaman ' . count($validatedItems) . ' jenis barang untuk: ' . $keperluan
                    );

                    $_SESSION['cart'] = [];
                    setFlash('success', 'Pengajuan peminjaman (' . $kodePinjam . ') berhasil dikirim! Silakan tunggu konfirmasi dari Admin IT Centre.');
                    session_write_close();
                    if (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    header('Location: ' . baseUrl('notifications.php'), true, 303);
                    exit;
                }
            }
        }
    }
}

if (!empty($_SESSION['fly_item_name'])) {
    $flyItemName = (string) $_SESSION['fly_item_name'];
    unset($_SESSION['fly_item_name']);
}

$search = trim((string) ($_GET['q'] ?? ''));
$selectedCat = trim((string) ($_GET['kategori'] ?? ''));
$filter = ['deleted_at' => null];

if ($selectedCat !== '' && in_array($selectedCat, getCategories(), true)) {
    $filter['kategori'] = $selectedCat;
}
if ($search !== '') {
    $regex = new MongoDB\BSON\Regex(preg_quote($search, '/'), 'i');
    $filter['$and'] = [
        ['deleted_at' => null],
        ['$or' => [
            ['nama' => $regex],
            ['deskripsi' => $regex],
            ['kode_barang' => $regex],
            ['kategori' => $regex],
        ]],
    ];
}

$items = $itemsCol->find($filter, ['sort' => ['kategori' => 1, 'nama' => 1]])->toArray();

$queryParams = [];
if ($search !== '') {
    $queryParams['q'] = $search;
}
if ($selectedCat !== '') {
    $queryParams['kategori'] = $selectedCat;
}
$currentQueryString = http_build_query($queryParams);

$cartItems = [];
$cartHasElectronics = false;
$cartHasNonElectronics = false;
$cartTotalUnits = 0;

foreach ($_SESSION['cart'] as $itemIdStr => $qty) {
    $oid = parseObjectId($itemIdStr);
    $dbItem = $oid ? $itemsCol->findOne(['_id' => $oid]) : null;
    if (!$dbItem) {
        unset($_SESSION['cart'][$itemIdStr]);
        continue;
    }
    $isElec = isElectronicItem($dbItem);
    if ($isElec) {
        $cartHasElectronics = true;
    } else {
        $cartHasNonElectronics = true;
    }
    $cartTotalUnits += (int) $qty;
    $cartItems[] = [
        'id' => $itemIdStr,
        'nama' => (string) ($dbItem['nama'] ?? ''),
        'kategori' => (string) ($dbItem['kategori'] ?? 'Lainnya'),
        'stok_tersedia' => (int) ($dbItem['stok_tersedia'] ?? 0),
        'qty' => (int) $qty,
        'is_elektronik' => $isElec,
    ];
}

$pageTitle = 'Barang Ditawarkan — InvenTrack';
$activeNav = 'items';
require_once $__inventrackRoot . '/includes/header.php';
?>

<style>
.item-thumb {
  position: relative;
  height: 190px;
  border-radius: 12px;
  overflow: hidden;
  display: grid;
  place-items: center;
  background: rgba(6, 14, 26, 0.85);
}
.item-thumb > img.item-photo {
  position: relative !important;
  z-index: 3 !important;
  width: 100% !important;
  height: 100% !important;
  object-fit: cover !important;
  display: block !important;
}
.item-thumb > svg:not(.item-photo) {
  display: none !important;
}
.item-thumb .item-cat-tag,
.item-thumb .item-elec-tag {
  z-index: 4;
}
</style>

<section class="page-header">
    <div class="container">
        <h1>Barang yang Ditawarkan</h1>
        <p>Pilih barang yang ingin dipinjam. Barang akan masuk ke ikon tangan &amp; kardus di sudut kanan bawah.</p>
    </div>
</section>

<div class="container section-pad-y">
    <?php if ($formError !== ''): ?>
        <div class="alert alert-danger"><?= e($formError) ?></div>
    <?php endif; ?>

    <div class="toolbar">
        <form method="GET" action="<?= e(baseUrl('items.php')) ?>" class="search-form">
            <?php if ($selectedCat !== ''): ?>
                <input type="hidden" name="kategori" value="<?= e($selectedCat) ?>">
            <?php endif; ?>
            <div class="search-input-wrap">
                <?= function_exists('svgSearch') ? svgSearch('icon-sm') : '' ?>
                <input class="form-control" type="search" name="q" value="<?= e($search) ?>" placeholder="Cari nama barang, kode, atau deskripsi...">
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Cari</button>
            <?php if ($search !== '' || $selectedCat !== ''): ?>
                <a href="<?= e(baseUrl('items.php')) ?>" class="btn btn-secondary btn-sm">Reset</a>
            <?php endif; ?>
        </form>
        <div style="font-size:0.88rem; color:var(--muted-blue);">
            Menampilkan <strong style="color:var(--deep-navy);"><?= count($items) ?></strong> barang
        </div>
    </div>

    <div class="chip-row" aria-label="Filter kategori">
        <a href="<?= e(baseUrl('items.php' . ($search !== '' ? '?q=' . urlencode($search) : ''))) ?>"
           class="chip <?= $selectedCat === '' ? 'active' : '' ?>">Semua Kategori</a>
        <?php foreach (getCategories() as $cat):
            $catUrl = baseUrl('items.php?' . http_build_query(array_filter(['kategori' => $cat, 'q' => $search])));
        ?>
            <a href="<?= e($catUrl) ?>" class="chip <?= $selectedCat === $cat ? 'active' : '' ?>"><?= e($cat) ?></a>
        <?php endforeach; ?>
    </div>

    <?php if (empty($items)): ?>
        <div class="empty-state">Tidak ada barang yang cocok dengan pencarian Anda.</div>
    <?php else: ?>
        <div class="grid-3">
            <?php foreach ($items as $item):
                $tersedia = (int) ($item['stok_tersedia'] ?? 0);
                $total = (int) ($item['stok_total'] ?? 0);
                $idStr = (string) $item['_id'];
                $inCart = (int) ($_SESSION['cart'][$idStr] ?? 0);
                $isElec = isElectronicItem($item);
                $imgUrl = $resolveItemImageUrl($item['gambar'] ?? '', (string) ($item['kode_barang'] ?? ''));
            ?>
                <article class="item-card">
                    <div class="item-thumb">
                        <span class="item-cat-tag"><?= e($item['kategori'] ?? 'Umum') ?></span>
                        <?php if ($isElec): ?>
                            <span class="item-elec-tag">Elektronik</span>
                        <?php endif; ?>

                        <?php if ($imgUrl !== null): ?>
                            <img class="item-photo"
                                 src="<?= e($imgUrl) ?>"
                                 alt="<?= e($item['nama'] ?? 'Barang') ?>"
                                 loading="eager"
                                 onerror="this.style.display='none'; if (this.nextElementSibling) this.nextElementSibling.style.display='grid';">
                            <span class="item-svg-fallback" style="display:none; position:relative; z-index:4; place-items:center;">
                                <?= function_exists('svgCategoryIcon') ? svgCategoryIcon((string) ($item['kategori'] ?? 'Lainnya')) : '' ?>
                            </span>
                        <?php elseif (function_exists('svgCategoryIcon')): ?>
                            <?= svgCategoryIcon((string) ($item['kategori'] ?? 'Lainnya')) ?>
                        <?php endif; ?>
                    </div>

                    <div class="item-body">
                        <span class="item-code"><?= e($item['kode_barang'] ?? '-') ?></span>
                        <h3><?= e($item['nama'] ?? '-') ?></h3>
                        <p class="item-desc"><?= e($item['deskripsi'] ?? '') ?></p>

                        <div class="item-footer">
                            <span class="stock-info">
                                <?php if ($tersedia > 0): ?>
                                    Tersedia: <strong><?= $tersedia ?></strong> / <?= $total ?>
                                    <?php if ($inCart > 0): ?>
                                        <br><small style="color:var(--elegant-blue);">Di baki: <?= $inCart ?></small>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="stock-empty">Stok Habis</span>
                                <?php endif; ?>
                            </span>

                            <form method="POST" action="<?= e(baseUrl('items.php')) ?>">
                                <input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">
                                <input type="hidden" name="action" value="add">
                                <input type="hidden" name="item_id" value="<?= e($idStr) ?>">
                                <input type="hidden" name="return_query" value="<?= e($currentQueryString) ?>">
                                <button type="submit" class="btn btn-primary btn-sm" <?= ($tersedia <= 0 || $inCart >= $tersedia) ? 'disabled' : '' ?>>
                                    <?= $tersedia <= 0 ? 'Habis' : ($inCart >= $tersedia ? 'Maks' : 'Pinjam') ?>
                                </button>
                            </form>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php if ($flyItemName !== null): ?>
    <div class="css-fly-token" aria-hidden="true">+1 <?= e($flyItemName) ?></div>
<?php endif; ?>

<a href="#cart-drawer"
   class="floating-tray-btn <?= $flyItemName !== null ? 'just-added' : '' ?>"
   title="Buka Daftar Barang yang Akan Dipinjam"
   aria-label="Buka Daftar Barang yang Akan Dipinjam (<?= $cartTotalUnits ?> unit)">
    <?= function_exists('svgHandBox') ? svgHandBox('icon-hand-box') : '' ?>
    <span class="tray-count"><?= $cartTotalUnits ?></span>
</a>

<div id="cart-drawer" class="overlay-panel" aria-label="Daftar peminjaman sementara">
    <a href="#close" class="overlay-backdrop" aria-label="Tutup panel"></a>
    <div class="drawer-box">
        <div class="drawer-head">
            <h3>
                <?= function_exists('svgHandBox') ? svgHandBox('icon-nav') : '' ?>
                <span>Baki Peminjaman (<?= $cartTotalUnits ?> unit)</span>
            </h3>
            <a href="#close" class="close-x" aria-label="Tutup">&times;</a>
        </div>

        <div class="drawer-body">
            <?php if (empty($cartItems)): ?>
                <div class="empty-state">
                    Belum ada barang yang dipilih. Klik tombol <strong>Pinjam</strong> pada kartu barang untuk menambahkannya.
                </div>
            <?php else: ?>
                <?php foreach ($cartItems as $ci): ?>
                    <div class="cart-row">
                        <div class="cart-row-top">
                            <div>
                                <div class="cart-row-title"><?= e($ci['nama']) ?></div>
                                <div class="cart-row-sub">
                                    <?= e($ci['kategori']) ?> &middot; Stok tersedia: <?= $ci['stok_tersedia'] ?>
                                    <?= $ci['is_elektronik'] ? ' &middot; Elektronik' : '' ?>
                                </div>
                            </div>
                            <form method="POST" action="<?= e(baseUrl('items.php')) ?>">
                                <input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">
                                <input type="hidden" name="action" value="remove">
                                <input type="hidden" name="item_id" value="<?= e($ci['id']) ?>">
                                <input type="hidden" name="return_query" value="<?= e($currentQueryString) ?>">
                                <button type="submit" class="btn btn-danger-outline btn-sm" title="Hapus barang">Hapus</button>
                            </form>
                        </div>

                        <div class="qty-controls">
                            <form method="POST" action="<?= e(baseUrl('items.php')) ?>">
                                <input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">
                                <input type="hidden" name="action" value="dec">
                                <input type="hidden" name="item_id" value="<?= e($ci['id']) ?>">
                                <input type="hidden" name="return_query" value="<?= e($currentQueryString) ?>">
                                <button type="submit" class="qty-btn" aria-label="Kurangi jumlah">&minus;</button>
                            </form>
                            <span class="qty-val"><?= $ci['qty'] ?></span>
                            <form method="POST" action="<?= e(baseUrl('items.php')) ?>">
                                <input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">
                                <input type="hidden" name="action" value="inc">
                                <input type="hidden" name="item_id" value="<?= e($ci['id']) ?>">
                                <input type="hidden" name="return_query" value="<?= e($currentQueryString) ?>">
                                <button type="submit" class="qty-btn" aria-label="Tambah jumlah" <?= $ci['qty'] >= $ci['stok_tersedia'] ? 'disabled' : '' ?>>+</button>
                            </form>
                            <span class="form-hint" style="margin:0 0 0 0.4rem;">maks. <?= $ci['stok_tersedia'] ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="drawer-foot">
            <?php if (!empty($cartItems)): ?>
                <a href="#loan-modal" class="btn btn-primary btn-block">Lakukan Peminjaman</a>
                <form method="POST" action="<?= e(baseUrl('items.php')) ?>" style="margin-top:0.55rem;">
                    <input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">
                    <input type="hidden" name="action" value="clear_cart">
                    <input type="hidden" name="return_query" value="<?= e($currentQueryString) ?>">
                    <button type="submit" class="btn btn-secondary btn-block btn-sm">Kosongkan Baki</button>
                </form>
            <?php else: ?>
                <a href="#close" class="btn btn-secondary btn-block">Kembali ke Katalog</a>
            <?php endif; ?>
        </div>
    </div>
</div>

<div id="loan-modal" class="overlay-panel" aria-label="Formulir pengajuan peminjaman">
    <a href="#close" class="overlay-backdrop" aria-label="Tutup formulir"></a>
    <div class="modal-box">
        <div class="modal-head">
            <h3>Formulir Pengajuan Peminjaman</h3>
            <a href="#cart-drawer" class="close-x" aria-label="Kembali ke baki">&times;</a>
        </div>
        <div class="modal-body">
            <?php if (empty($cartItems)): ?>
                <div class="empty-state">Baki peminjaman Anda masih kosong.</div>
            <?php else: ?>
                <form method="POST" action="<?= e(baseUrl('items.php')) ?>">
                    <input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">
                    <input type="hidden" name="action" value="submit_loan">
                    <input type="hidden" name="return_query" value="<?= e($currentQueryString) ?>">

                    <div class="form-group">
                        <label class="form-label" for="nama_peminjam">Nama</label>
                        <input class="form-control" type="text" id="nama_peminjam" name="nama_peminjam"
                               value="<?= e($_POST['nama_peminjam'] ?? ($user['nama_lengkap'] ?? '')) ?>" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="keperluan">Kepentingan</label>
                        <textarea class="form-control" id="keperluan" name="keperluan" rows="2"
                                  placeholder="Contoh: Seminar Teknologi Kampus / Dokumentasi Dies Natalis" required><?= e($_POST['keperluan'] ?? '') ?></textarea>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Jumlah Peminjaman (Maks. sesuai stok tersedia)</label>
                        <div class="card" style="padding:0.85rem; background:var(--broken-white);">
                            <?php foreach ($cartItems as $ci): ?>
                                <div style="display:flex; justify-content:space-between; align-items:center; gap:0.75rem; margin-bottom:0.55rem;">
                                    <span style="font-size:0.9rem;">
                                        <strong><?= e($ci['nama']) ?></strong>
                                        <small style="color:var(--muted-blue);">(stok: <?= $ci['stok_tersedia'] ?><?= $ci['is_elektronik'] ? ', Elektronik' : '' ?>)</small>
                                    </span>
                                    <input class="form-control" type="number" name="qty[<?= e($ci['id']) ?>]"
                                           min="1" max="<?= $ci['stok_tersedia'] ?>" value="<?= $ci['qty'] ?>"
                                           style="width:86px; text-align:center;" required>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="form-row-2">
                        <div class="form-group">
                            <label class="form-label" for="tanggal_butuh">4. Butuh Kapan? (Minimal H-2)</label>
                            <input class="form-control" type="date" id="tanggal_butuh" name="tanggal_butuh"
                                   min="<?= $minDateH2 ?>"
                                   value="<?= e($_POST['tanggal_butuh'] ?? $minDateH2) ?>" required>
                            <span class="form-hint" style="color:var(--muted-blue);">Peminjaman wajib diajukan minimal H-2 sebelum hari pemakaian.</span>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="durasi_hari">5. Keterangan Berapa Hari</label>
                            <?php if ($cartHasNonElectronics): ?>
                                <input class="form-control" type="number" id="durasi_hari" name="durasi_hari"
                                       min="1" max="30" value="<?= e($_POST['durasi_hari'] ?? '1') ?>" required>
                                <span class="form-hint">
                                    <?= $cartHasElectronics
                                        ? 'Berlaku hanya untuk barang non-elektronik; perangkat elektronik wajib kembali sesuai jadwal harian IT Centre.'
                                        : 'Isi jumlah hari peminjaman (maks. 30 hari).' ?>
                                </span>
                            <?php else: ?>
                                <input class="form-control" type="text" id="durasi_hari" value="Tidak berlaku untuk elektronik" disabled>
                                <span class="form-hint">Seluruh barang di baki adalah elektronik (laptop, VR, tablet, dll.).</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="checkbox-card">
                            <input type="checkbox" name="setuju_jaminan" value="1" required>
                            <span>
                                <strong>6. Jaminan Peminjaman:</strong> Saya bersedia menyerahkan
                                <strong>uang jaminan sebesar Rp 50.000</strong> dan
                                <strong>Kartu Tanda Mahasiswa (KTM)</strong> asli saat pengambilan barang di IT Centre.
                            </span>
                        </label>
                    </div>

                    <div class="inline-actions" style="justify-content:flex-end; margin-top:1.25rem;">
                        <a href="#cart-drawer" class="btn btn-secondary">Kembali</a>
                        <button type="submit" class="btn btn-primary">Pinjam</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php
require_once $__inventrackRoot . '/includes/footer.php';
if (ob_get_level() > 0) {
    ob_end_flush();
}
?>