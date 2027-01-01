<?php
declare(strict_types=1);

/**
 * Script Seeding Developer untuk InvenTrack (MongoDB)
 * Jalankan lewat CLI: php seed.php
 */

require_once __DIR__ . '/config/db.php';

use MongoDB\BSON\UTCDateTime;

$db = getDB();
$users = $db->selectCollection('users');
$items = $db->selectCollection('items');
$loans = $db->selectCollection('loans');
$notifications = $db->selectCollection('notifications');

// 1. Pastikan koleksi utama & indeks tersedia (idempotent)
$existingNames = [];
foreach ($db->listCollections() as $colInfo) {
    $existingNames[] = $colInfo->getName();
}
foreach (['users', 'items', 'loans', 'notifications'] as $colName) {
    if (!in_array($colName, $existingNames, true)) {
        $db->createCollection($colName);
    }
}

$users->createIndex(['username' => 1], ['unique' => true, 'name' => 'uniq_username']);
$users->createIndex(['email' => 1], ['unique' => true, 'name' => 'uniq_email']);
$items->createIndex(['kode_barang' => 1], ['unique' => true, 'name' => 'uniq_kode_barang']);
$items->createIndex(['kategori' => 1, 'nama' => 1], ['name' => 'idx_items_kategori_nama']);
$loans->createIndex(['status' => 1, 'created_at' => -1], ['name' => 'idx_loans_status_created']);
$loans->createIndex(['user_id' => 1, 'created_at' => -1], ['name' => 'idx_loans_user_created']);
$notifications->createIndex(['target_role' => 1, 'is_read' => 1, 'created_at' => -1], ['name' => 'idx_notif_role_read']);

// 2. Suntik akun ADMIN resmi (bisa ditimpa lewat env SEED_ADMIN_PASS)
$adminUsername = getenv('SEED_ADMIN_USER') ?: 'admin';
$adminEmail = getenv('SEED_ADMIN_EMAIL') ?: 'admin@itcentre.local';
$adminPasswordPlain = getenv('SEED_ADMIN_PASS') ?: 'AdminITCentre2026!';

$existingAdmin = $users->findOne(['username' => $adminUsername]);
if (!$existingAdmin) {
    $users->insertOne([
        'nama_lengkap' => 'Administrator IT Centre',
        'nim' => null,
        'username' => $adminUsername,
        'email' => $adminEmail,
        'password_hash' => password_hash($adminPasswordPlain, PASSWORD_BCRYPT),
        'role' => 'admin',
        'created_at' => new UTCDateTime(),
    ]);
    echo "[OK] Akun Admin berhasil dibuat (username: {$adminUsername} | password: {$adminPasswordPlain})\n";
} else {
    echo "[SKIP] Akun Admin sudah ada.\n";
}

// 3. Seed contoh aset/barang IT Centre (lengkap dengan `harga` untuk kalkulasi denda)
$sampleItems = [
    [
        'kode_barang' => 'ELK-001',
        'nama' => 'Laptop Dell Latitude 5440',
        'kategori' => 'Elektronik',
        'harga' => 14500000,
        'deskripsi' => 'Laptop operasional kegiatan workshop, seminar, dan presentasi IT Centre.',
        'stok_total' => 8,
        'stok_tersedia' => 6,
        'stok_rusak' => 1,
        'stok_perbaikan' => 1,
        'is_elektronik' => true,
    ],
    [
        'kode_barang' => 'ELK-002',
        'nama' => 'VR Headset Meta Quest 3',
        'kategori' => 'Elektronik',
        'harga' => 9500000,
        'deskripsi' => 'Perangkat Virtual Reality lengkap dengan sepasang controller untuk demo & riset.',
        'stok_total' => 4,
        'stok_tersedia' => 3,
        'stok_rusak' => 0,
        'stok_perbaikan' => 1,
        'is_elektronik' => true,
    ],
    [
        'kode_barang' => 'ELK-003',
        'nama' => 'Tablet iPad Air 11 Inch',
        'kategori' => 'Elektronik',
        'harga' => 11000000,
        'deskripsi' => 'Tablet layar besar untuk registrasi tamu digital, desain cepat, atau kontrol pameran.',
        'stok_total' => 5,
        'stok_tersedia' => 5,
        'stok_rusak' => 0,
        'stok_perbaikan' => 0,
        'is_elektronik' => true,
    ],
    [
        'kode_barang' => 'ELK-004',
        'nama' => 'Proyektor Portable Full HD',
        'kategori' => 'Elektronik',
        'harga' => 5500000,
        'deskripsi' => 'Proyektor HDMI untuk kebutuhan presentasi ruang seminar dan kelas praktikum.',
        'stok_total' => 4,
        'stok_tersedia' => 4,
        'stok_rusak' => 0,
        'stok_perbaikan' => 0,
        'is_elektronik' => true,
    ],
    [
        'kode_barang' => 'PRG-001',
        'nama' => 'Set Piring Saji Keramik Putih',
        'kategori' => 'Piring-piringan',
        'harga' => 180000,
        'deskripsi' => 'Paket piring saji ukuran sedang untuk konsumsi acara resmi & jamuan tamu IT Centre.',
        'stok_total' => 30,
        'stok_tersedia' => 28,
        'stok_rusak' => 2,
        'stok_perbaikan' => 0,
        'is_elektronik' => false,
    ],
    [
        'kode_barang' => 'PRG-002',
        'nama' => 'Piring Snack Melamin Navy',
        'kategori' => 'Piring-piringan',
        'harga' => 35000,
        'deskripsi' => 'Piring snack ringan tahan pecah untuk kegiatan seminar dan rapat organisasi.',
        'stok_total' => 40,
        'stok_tersedia' => 40,
        'stok_rusak' => 0,
        'stok_perbaikan' => 0,
        'is_elektronik' => false,
    ],
    [
        'kode_barang' => 'PHO-001',
        'nama' => 'Kamera Mirrorless Sony Alpha',
        'kategori' => 'Photography',
        'harga' => 12500000,
        'deskripsi' => 'Unit kamera dokumentasi lengkap dengan lensa kit dan tas pelindung.',
        'stok_total' => 3,
        'stok_tersedia' => 2,
        'stok_rusak' => 0,
        'stok_perbaikan' => 1,
        'is_elektronik' => true,
    ],
    [
        'kode_barang' => 'PHO-002',
        'nama' => 'Tripod Aluminium Heavy Duty',
        'kategori' => 'Photography',
        'harga' => 850000,
        'deskripsi' => 'Tripod stabil tinggi hingga 170 cm untuk kamera maupun smartphone.',
        'stok_total' => 6,
        'stok_tersedia' => 6,
        'stok_rusak' => 0,
        'stok_perbaikan' => 0,
        'is_elektronik' => false,
    ],
    [
        'kode_barang' => 'PHO-003',
        'nama' => 'Softbox Lighting Kit',
        'kategori' => 'Photography',
        'harga' => 1400000,
        'deskripsi' => 'Lampu studio LED dengan diffuser softbox untuk foto produk & dokumentasi.',
        'stok_total' => 4,
        'stok_tersedia' => 3,
        'stok_rusak' => 1,
        'stok_perbaikan' => 0,
        'is_elektronik' => false,
    ],
    [
        'kode_barang' => 'RAK-001',
        'nama' => 'Rak Pajangan Display 4 Tingkat',
        'kategori' => 'Rak Pajangan',
        'harga' => 950000,
        'deskripsi' => 'Rak besi minimalis bongkar-pasang untuk booth pameran dan display produk.',
        'stok_total' => 5,
        'stok_tersedia' => 5,
        'stok_rusak' => 0,
        'stok_perbaikan' => 0,
        'is_elektronik' => false,
    ],
    [
        'kode_barang' => 'RAK-002',
        'nama' => 'Stand Pemajang HP & Tablet Akrilik',
        'kategori' => 'Rak Pajangan',
        'harga' => 120000,
        'deskripsi' => 'Holder akrilik bening elegan untuk memajang perangkat smartphone dan tablet di meja pameran.',
        'stok_total' => 20,
        'stok_tersedia' => 20,
        'stok_rusak' => 0,
        'stok_perbaikan' => 0,
        'is_elektronik' => false,
    ],
    [
        'kode_barang' => 'TBD-001',
        'nama' => 'Tiang Bendera Stainless Portable',
        'kategori' => 'Tiang Bendera',
        'harga' => 450000,
        'deskripsi' => 'Tiang bendera upacara dalam ruangan dengan dudukan pemberat kokoh.',
        'stok_total' => 6,
        'stok_tersedia' => 6,
        'stok_rusak' => 0,
        'stok_perbaikan' => 0,
        'is_elektronik' => false,
    ],
];

$now = new UTCDateTime();
$insertedCount = 0;
foreach ($sampleItems as $item) {
    $exists = $items->findOne(['kode_barang' => $item['kode_barang']]);
    if (!$exists) {
        $item['created_at'] = $now;
        $item['updated_at'] = $now;
        $items->insertOne($item);
        $insertedCount++;
    }
}

echo "[OK] Seed selesai. {$insertedCount} barang baru ditambahkan ke MongoDB.\n";
echo "Penting: Segera ubah password admin atau hapus/batasi akses seed.php pada server produksi.\n";