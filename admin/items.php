<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/icons.php';

requireAdminLogin();

$db = getDB();
$itemsCol = $db->selectCollection('items');

$error = '';
$editItem = null;

// Tab View Mode: 'active' (Barang Aktif) atau 'trash' (Tempat Sampah) 🗑️
$viewMode = trim((string) ($_GET['view'] ?? 'active'));
if (!in_array($viewMode, ['active', 'trash'], true)) {
    $viewMode = 'active';
}

// Tangani POST (Create, Update, Soft Delete, Restore, Force Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        setFlash('danger', 'Token keamanan tidak valid.');
        header('Location: ' . baseUrl('admin/items.php?view=' . $viewMode));
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');
    $oid = parseObjectId($_POST['item_id'] ?? null);

    // SOFT DELETE (Pindahkan ke Tempat Sampah) 
    if ($action === 'soft_delete' && $oid) {
        $itemsCol->updateOne(
            ['_id' => $oid],
            ['$set' => ['deleted_at' => new MongoDB\BSON\UTCDateTime()]]
        );
        setFlash('warning', 'Barang dipindahkan ke Tempat Sampah (Recycle Bin).');
        header('Location: ' . baseUrl('admin/items.php?view=active'));
        exit;
    }

    // RESTORE (Pulihkan dari Tempat Sampah) 
    if ($action === 'restore' && $oid) {
        $itemsCol->updateOne(
            ['_id' => $oid],
            ['$unset' => ['deleted_at' => '']]
        );
        setFlash('success', 'Barang berhasil dipulihkan ke daftar aktif.');
        header('Location: ' . baseUrl('admin/items.php?view=trash'));
        exit;
    }

    // FORCE DELETE (Hapus Permanen dari MongoDB)
    if ($action === 'force_delete' && $oid) {
        $itemsCol->deleteOne(['_id' => $oid]);
        setFlash('danger', 'Barang telah dihapus permanen dari sistem.');
        header('Location: ' . baseUrl('admin/items.php?view=trash'));
        exit;
    }

    // CREATE & UPDATE 
    if ($action === 'create' || $action === 'update') {
        $kode = strtoupper(trim((string) ($_POST['kode_barang'] ?? '')));
        $nama = trim((string) ($_POST['nama'] ?? ''));
        $kategori = trim((string) ($_POST['kategori'] ?? 'Lainnya'));
        $deskripsi = trim((string) ($_POST['deskripsi'] ?? ''));
        $stokTotal = max(0, (int) ($_POST['stok_total'] ?? 0));
        $stokTersedia = max(0, (int) ($_POST['stok_tersedia'] ?? 0));
        $stokRusak = max(0, (int) ($_POST['stok_rusak'] ?? 0));
        $stokPerbaikan = max(0, (int) ($_POST['stok_perbaikan'] ?? 0));
        $isElektronik = isset($_POST['is_elektronik']) && $_POST['is_elektronik'] === '1';
        $harga = max(0, (int) ($_POST['harga'] ?? 0));

        if (!in_array($kategori, getCategories(), true)) {
            $kategori = 'Lainnya';
        }

        // Unggahan Foto
        $gambarName = '';
        if ($action === 'update' && $oid) {
            $existingItem = $itemsCol->findOne(['_id' => $oid]);
            $gambarName = (string) ($existingItem['gambar'] ?? '');
        }

        if (isset($_FILES['gambar']) && $_FILES['gambar']['error'] === UPLOAD_ERR_OK) {
            $tmpName = $_FILES['gambar']['tmp_name'];
            $origName = $_FILES['gambar']['name'];
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];

            if (in_array($ext, $allowedExts, true)) {
                $newName = 'item_' . time() . '_' . bin2hex(random_bytes(2)) . '.' . $ext;
                $targetDir = __DIR__ . '/../assets/images/';
                if (!is_dir($targetDir)) {
                    mkdir($targetDir, 0777, true);
                }
                if (move_uploaded_file($tmpName, $targetDir . $newName)) {
                    $gambarName = $newName;
                }
            }
        }

        if ($kode === '' || $nama === '') {
            $error = 'Kode barang dan nama barang wajib diisi.';
        } elseif ($stokTersedia + $stokRusak + $stokPerbaikan > $stokTotal) {
            $error = 'Jumlah (Tersedia + Rusak + Perbaikan) tidak boleh melebihi Stok Total.';
        } else {
            $payload = [
                'kode_barang' => $kode,
                'nama' => $nama,
                'kategori' => $kategori,
                'harga' => $harga,
                'deskripsi' => $deskripsi,
                'stok_total' => $stokTotal,
                'stok_tersedia' => $stokTersedia,
                'stok_rusak' => $stokRusak,
                'stok_perbaikan' => $stokPerbaikan,
                'is_elektronik' => $isElektronik,
                'gambar' => $gambarName,
                'updated_at' => new MongoDB\BSON\UTCDateTime(),
            ];

            if ($action === 'create') {
                $dup = $itemsCol->findOne(['kode_barang' => $kode]);
                if ($dup) {
                    $error = 'Kode barang "' . $kode . '" sudah digunakan.';
                } else {
                    $payload['created_at'] = new MongoDB\BSON\UTCDateTime();
                    $itemsCol->insertOne($payload);
                    setFlash('success', 'Barang baru "' . $nama . '" berhasil ditambahkan.');
                    header('Location: ' . baseUrl('admin/items.php?view=active'));
                    exit;
                }
            } else {
                if (!$oid) {
                    $error = 'ID barang tidak valid.';
                } else {
                    $dup = $itemsCol->findOne(['kode_barang' => $kode, '_id' => ['$ne' => $oid]]);
                    if ($dup) {
                        $error = 'Kode barang "' . $kode . '" sudah dipakai barang lain.';
                    } else {
                        $itemsCol->updateOne(['_id' => $oid], ['$set' => $payload]);
                        setFlash('success', 'Data barang "' . $nama . '" berhasil diperbarui.');
                        header('Location: ' . baseUrl('admin/items.php?view=active'));
                        exit;
                    }
                }
            }
        }
    }
}

// Mode edit via query string
if (!empty($_GET['edit'])) {
    $editOid = parseObjectId((string) $_GET['edit']);
    if ($editOid) {
        $editItem = $itemsCol->findOne(['_id' => $editOid]);
    }
}

// Filter Dasar: Tampilkan berdasarkan status Soft Delete (Aktif vs Tempat Sampah) 🔍
$filter = [];
if ($viewMode === 'trash') {
    $filter['deleted_at'] = ['$ne' => null];
} else {
    $filter['deleted_at'] = null; // Menampilkan barang aktif (deleted_at null / tidak ada)
}

// Filter Pencarian tambahan
$search = trim((string) ($_GET['q'] ?? ''));
if ($search !== '') {
    $regex = new MongoDB\BSON\Regex(preg_quote($search, '/'), 'i');
    $filter['$and'] = [
        ['deleted_at' => $viewMode === 'trash' ? ['$ne' => null] : null],
        ['$or' => [
            ['nama' => $regex],
            ['kode_barang' => $regex],
            ['kategori' => $regex],
            ['deskripsi' => $regex],
        ]]
    ];
}

$items = $itemsCol->find($filter, ['sort' => ['kategori' => 1, 'nama' => 1]])->toArray();

$pageTitle = 'Kelola Barang — Admin InvenTrack';
$activeNav = 'admin_items';
$isAdminArea = true;
require_once __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="container" style="display:flex; justify-content:space-between; align-items:center;">
        <div>
            <h1>Kelola Aset dan Barang</h1>
            <p>Pengelolaan inventaris IT Centre, Barang Baru, dan Tempat Sampah.</p>
        </div>
        <?php if ($viewMode === 'active'): ?>
            <button type="button" class="btn btn-primary" onclick="openItemModal()">+ Tambah Barang Baru</button>
        <?php endif; ?>
    </div>
</section>

<div class="container section-pad-y">
    <?php if ($error !== ''): ?>
        <div class="alert alert-danger"><?= e($error) ?></div>
    <?php endif; ?>

    <!-- NAVIGASI BARANG AKTIF dan TEMPAT SAMPAH -->
    <div class="chip-row" style="margin-bottom: 1.5rem;">
        <a href="<?= e(baseUrl('admin/items.php?view=active')) ?>" class="chip <?= $viewMode === 'active' ? 'active' : '' ?>">
            Barang Aktif
        </a>
        <a href="<?= e(baseUrl('admin/items.php?view=trash')) ?>" class="chip <?= $viewMode === 'trash' ? 'active' : '' ?>" style="<?= $viewMode === 'trash' ? 'background:var(--status-err-text); color:#fff;' : '' ?>">
            Tempat Sampah
        </a>
    </div>

    <!-- Pencarian & Toolbar -->
    <div class="toolbar">
        <form method="GET" action="<?= e(baseUrl('admin/items.php')) ?>" class="search-form">
            <input type="hidden" name="view" value="<?= e($viewMode) ?>">
            <div class="search-input-wrap">
                <?= svgSearch('icon-sm') ?>
                <input class="form-control" type="search" name="q" value="<?= e($search) ?>" placeholder="Cari kode, nama, atau kategori...">
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Cari</button>
            <?php if ($search !== ''): ?>
                <a href="<?= e(baseUrl('admin/items.php?view=' . $viewMode)) ?>" class="btn btn-secondary btn-sm">Reset</a>
            <?php endif; ?>
        </form>
        <span style="font-size:0.88rem; color:var(--muted-blue);">
            Total <?= $viewMode === 'trash' ? 'di tempat sampah' : 'barang aktif' ?>: <strong><?= count($items) ?></strong>
        </span>
    </div>

    <!-- TABEL DATA BARANG -->
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Foto</th>
                    <th>Kode</th>
                    <th>Nama Barang</th>
                    <th>Kategori</th>
                    <th>Harga Unit</th>
                    <th>Total</th>
                    <th>Tersedia</th>
                    <th>Rusak</th>
                    <th>Perbaikan</th>
                    <th style="min-width:180px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($items)): ?>
                    <tr>
                        <td colspan="10" style="text-align:center; color:var(--muted-blue); padding: 2rem;">
                            <?= $viewMode === 'trash' ? 'Tempat Sampah kosong.' : 'Tidak ada barang aktif ditemukan.' ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($items as $it):
                        $idStr = (string) $it['_id'];
                        $imgFile = (string) ($it['gambar'] ?? '');
                        $hargaUnit = (int) ($it['harga'] ?? 0);
                    ?>
                        <tr>
                            <td style="width:60px; text-align:center;">
                                <?php if ($imgFile !== ''): ?>
                                    <img src="<?= e(baseUrl('assets/images/' . $imgFile)) ?>" alt="Foto" style="width:45px; height:45px; object-fit:cover; border-radius:6px;">
                                <?php else: ?>
                                    <div style="width:45px; height:45px; background:#f1f5f9; border-radius:6px; display:flex; align-items:center; justify-content:center; color:#94a3b8; font-size:0.75rem;">No Img</div>
                                <?php endif; ?>
                            </td>
                            <td><strong><?= e($it['kode_barang'] ?? '-') ?></strong></td>
                            <td>
                                <strong><?= e($it['nama'] ?? '-') ?></strong>
                                <?php if (isElectronicItem($it)): ?>
                                    <span class="badge badge-neutral" style="margin-left:0.25rem;">Elektronik</span>
                                <?php endif; ?>
                                <br><small style="color:var(--muted-blue);"><?= e($it['deskripsi'] ?? '') ?></small>
                            </td>
                            <td><?= e($it['kategori'] ?? '-') ?></td>
                            <td><strong>Rp <?= number_format($hargaUnit, 0, ',', '.') ?></strong></td>
                            <td><?= (int) ($it['stok_total'] ?? 0) ?></td>
                            <td><strong style="color:var(--status-ok-text);"><?= (int) ($it['stok_tersedia'] ?? 0) ?></strong></td>
                            <td><?= (int) ($it['stok_rusak'] ?? 0) ?></td>
                            <td><?= (int) ($it['stok_perbaikan'] ?? 0) ?></td>
                            <td>
                                <div class="inline-actions">
                                    <?php if ($viewMode === 'active'): ?>
                                        <!--BARANG AKTIF-->
                                        <a href="<?= e(baseUrl('admin/items.php?edit=' . urlencode($idStr))) ?>" class="btn btn-secondary btn-sm">Edit</a>
                                        
                                        <!-- Form Soft Delete -->
                                        <form method="POST" action="<?= e(baseUrl('admin/items.php?view=active')) ?>">
                                            <input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">
                                            <input type="hidden" name="action" value="soft_delete">
                                            <input type="hidden" name="item_id" value="<?= e($idStr) ?>">
                                            <button type="submit" class="btn btn-danger-outline btn-sm" onclick="return confirm('Pindahkan barang ini ke Tempat Sampah?')">Hapus</button>
                                        </form>
                                    <?php else: ?>
                                        <!--RECYCLE BIN-->
                                        <!-- Form Restore -->
                                        <form method="POST" action="<?= e(baseUrl('admin/items.php?view=trash')) ?>">
                                            <input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">
                                            <input type="hidden" name="action" value="restore">
                                            <input type="hidden" name="item_id" value="<?= e($idStr) ?>">
                                            <button type="submit" class="btn btn-ok btn-sm">Pulihkan</button>
                                        </form>

                                        <!-- Form Permanent Delete -->
                                        <form method="POST" action="<?= e(baseUrl('admin/items.php?view=trash')) ?>">
                                            <input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">
                                            <input type="hidden" name="action" value="force_delete">
                                            <input type="hidden" name="item_id" value="<?= e($idStr) ?>">
                                            <button type="submit" class="btn btn-danger-outline btn-sm" onclick="return confirm('PERINGATAN: Barang ini akan dihapus PERMANEN dari database MongoDB! Lanjutkan?')">Hapus Permanen</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!--FORM POP-UP INPUT & EDIT-->
<div id="itemModal" style="display:<?= ($editItem || $error !== '') ? 'flex' : 'none' ?>; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:9999; align-items:center; justify-content:center;">
    <div style="background:#fff; border-radius:12px; padding:1.5rem; max-width:650px; width:92%; max-height:90vh; overflow-y:auto; box-shadow:0 10px 25px rgba(0,0,0,0.2);">
        <h2 style="margin-top:0; font-size:1.2rem; color:#1e293b;">
            <?= $editItem ? 'Edit Barang: ' . e($editItem['nama'] ?? '') : 'Tambah Barang Baru' ?>
        </h2>

        <form method="POST" action="<?= e(baseUrl('admin/items.php')) ?>" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">
            <input type="hidden" name="action" value="<?= $editItem ? 'update' : 'create' ?>">
            <?php if ($editItem): ?>
                <input type="hidden" name="item_id" value="<?= e((string) $editItem['_id']) ?>">
            <?php endif; ?>

            <div class="grid-3">
                <div class="form-group">
                    <label class="form-label" for="kode_barang">Kode Barang</label>
                    <input class="form-control" type="text" id="kode_barang" name="kode_barang"
                           value="<?= e($editItem['kode_barang'] ?? '') ?>" placeholder="ELK-005" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="nama">Nama Barang</label>
                    <input class="form-control" type="text" id="nama" name="nama"
                           value="<?= e($editItem['nama'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="kategori">Kategori</label>
                    <select class="form-control" id="kategori" name="kategori">
                        <?php foreach (getCategories() as $cat): ?>
                            <option value="<?= e($cat) ?>" <?= ($editItem['kategori'] ?? '') === $cat ? 'selected' : '' ?>>
                                <?= e($cat) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid-2" style="margin-top:0.5rem;">
                <div class="form-group">
                    <label class="form-label" for="harga">Harga Unit Barang (Rp)</label>
                    <input class="form-control" type="number" id="harga" name="harga" min="0"
                           value="<?= e($editItem['harga'] ?? 0) ?>" placeholder="Contoh: 1500000" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="gambar">Foto Barang (JPG / PNG / WebP)</label>
                    <input class="form-control" type="file" id="gambar" name="gambar" accept="image/*">
                    <?php if (!empty($editItem['gambar'])): ?>
                        <small style="color:var(--muted-blue); display:block; margin-top:0.2rem;">Foto saat ini: <?= e($editItem['gambar']) ?></small>
                    <?php endif; ?>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="deskripsi">Deskripsi Singkat</label>
                <input class="form-control" type="text" id="deskripsi" name="deskripsi"
                       value="<?= e($editItem['deskripsi'] ?? '') ?>" placeholder="Spesifikasi atau keterangan kondisi barang">
            </div>

            <div class="grid-4">
                <div class="form-group">
                    <label class="form-label" for="stok_total">Stok Total</label>
                    <input class="form-control" type="number" id="stok_total" name="stok_total" min="0"
                           value="<?= e($editItem['stok_total'] ?? 1) ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="stok_tersedia">Tersedia</label>
                    <input class="form-control" type="number" id="stok_tersedia" name="stok_tersedia" min="0"
                           value="<?= e($editItem['stok_tersedia'] ?? 1) ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="stok_rusak">Rusak</label>
                    <input class="form-control" type="number" id="stok_rusak" name="stok_rusak" min="0"
                           value="<?= e($editItem['stok_rusak'] ?? 0) ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="stok_perbaikan">Dalam Perbaikan</label>
                    <input class="form-control" type="number" id="stok_perbaikan" name="stok_perbaikan" min="0"
                           value="<?= e($editItem['stok_perbaikan'] ?? 0) ?>" required>
                </div>
            </div>

            <div class="form-group">
                <label class="checkbox-card" style="max-width:100%;">
                    <input type="checkbox" name="is_elektronik" value="1" <?= !empty($editItem['is_elektronik']) ? 'checked' : '' ?>>
                    <span>Tandai sebagai <strong>Barang Elektronik</strong> (kolom durasi hari tidak berlaku pada form peminjam).</span>
                </label>
            </div>

            <div class="inline-actions" style="justify-content:flex-end; gap:0.5rem; margin-top:1rem;">
                <button type="button" onclick="closeItemModal()" class="btn btn-secondary">Batal</button>
                <button type="submit" class="btn btn-primary">
                    <?= $editItem ? 'Simpan Perubahan' : 'Tambahkan Barang' ?>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openItemModal() {
    document.getElementById('itemModal').style.display = 'flex';
}

function closeItemModal() {
    document.getElementById('itemModal').style.display = 'none';
    <?php if ($editItem): ?>
        window.location.href = '<?= e(baseUrl('admin/items.php?view=' . $viewMode)) ?>';
    <?php endif; ?>
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>