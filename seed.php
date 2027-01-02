<?php
declare(strict_types=1);

/**
- Script Seeding Developer untuk InvenTrack (MongoDB)
- Jalankan sekali lewat CLI:  php seed.php
- Atau via browser lokal lalu hapus/amankan file ini di produksi.
 */

require_once __DIR__ . '/config/db.php';

use MongoDB\BSON\UTCDateTime;

$db = getDB();
$users = $db->selectCollection('users');
$items = $db->selectCollection('items');

// 1. Index unik untuk mencegah duplikasi akun & kode barang
$users->createIndex(['username' => 1], ['unique' => true]);
$users->createIndex(['email' => 1], ['unique' => true]);
$items->createIndex(['kode_barang' => 1], ['unique' => true]);

// 2. Suntik akun ADMIN resmi dari developer
$adminUsername = 'admin';
$adminEmail = 'admin@itcentre.local';
$adminPasswordPlain = 'AdminITCentre2026!';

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

// 3. Kosongkan barang lama agar ter-reset sempurna 🧹
$items->deleteMany([]);

// 4. Seed contoh aset/barang IT Centre (lengkap dengan HARGA) 💰
$sampleItems = [
    [
        'kode_barang' => 'ELK-001',
        'nama' => 'Tablet Huawei MatePad Pro Max',
        'gambar' => 'tablet.png',
        'harga' => 15999000,
        'kategori' => 'Elektronik',
        'deskripsi' => 'Laptop operasional kegiatan workshop, seminar, dan presentasi IT Centre.',
        'stok_total' => 8,
        'stok_tersedia' => 6,
        'stok_rusak' => 1,
        'stok_perbaikan' => 1,
        'is_elektronik' => true,
    ],
    [
        'kode_barang' => 'ELK-002',
        'nama' => 'VR Headset Meta Quest 2',
        'gambar' => 'vr.jpg',
        'harga' => 4500000,
        'kategori' => 'Elektronik',
        'deskripsi' => 'Perangkat Virtual Reality lengkap dengan sepasang controller untuk demo & riset.',
        'stok_total' => 4,
        'stok_tersedia' => 3,
        'stok_rusak' => 0,
        'stok_perbaikan' => 1,
        'is_elektronik' => true,
    ],
    [
        'kode_barang' => 'ELK-003',
        'nama' => 'INKAC Ilano Cooling Pad Laptop',
        'gambar' => 'cooling_pad_laptop.png',
        'harga' => 1224000,
        'kategori' => 'Elektronik',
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
        'gambar' => 'proyektor_epson.png',
        'harga' => 5799000,
        'kategori' => 'Elektronik',
        'deskripsi' => 'Proyektor HDMI untuk kebutuhan presentasi ruang seminar dan kelas praktikum.',
        'stok_total' => 4,
        'stok_tersedia' => 4,
        'stok_rusak' => 0,
        'stok_perbaikan' => 0,
        'is_elektronik' => true,
    ],
    [
        'kode_barang' => 'ELK-005',
        'nama' => 'Laptop MSI Crosshair 16 HX E14WGK-089ID',
        'gambar' => 'laptop_naga.jpg',
        'harga' => 36999000,
        'kategori' => 'Elektronik',
        'deskripsi' => 'Laptop operasional kegiatan workshop, seminar, dan presentasi IT Centre.',
        'stok_total' => 8,
        'stok_tersedia' => 6,
        'stok_rusak' => 1,
        'stok_perbaikan' => 1,
        'is_elektronik' => true,
    ],
    [
        'kode_barang' => 'ELK-006',
        'nama' => 'Laptop HP Victus 15-fb3888AX',
        'gambar' => 'victus.jpg',
        'harga' => 19999000,
        'kategori' => 'Elektronik',
        'deskripsi' => 'Laptop operasional kegiatan workshop, seminar, dan presentasi IT Centre.',
        'stok_total' => 8,
        'stok_tersedia' => 6,
        'stok_rusak' => 1,
        'stok_perbaikan' => 1,
        'is_elektronik' => true,
    ],
    [
        'kode_barang' => 'PRG-001',
        'nama' => 'Piring Saji Keramik Putih',
        'gambar' => 'piring.jpg',
        'harga' => 30000,
        'kategori' => 'Piring-piringan',
        'deskripsi' => 'Paket piring saji ukuran sedang untuk konsumsi acara resmi & jamuan tamu IT Centre.',
        'stok_total' => 30,
        'stok_tersedia' => 28,
        'stok_rusak' => 2,
        'stok_perbaikan' => 0,
        'is_elektronik' => false,
    ],
    [
        'kode_barang' => 'PRG-002',
        'nama' => 'Wine Glass',
        'gambar' => 'wine_glass.png',
        'harga' => 30000,
        'kategori' => 'Piring-piringan',
        'deskripsi' => 'Piring snack ringan tahan pecah untuk kegiatan seminar dan rapat organisasi.',
        'stok_total' => 40,
        'stok_tersedia' => 40,
        'stok_rusak' => 0,
        'stok_perbaikan' => 0,
        'is_elektronik' => false,
    ],
    [
        'kode_barang' => 'PHO-001',
        'nama' => 'Kamera Canon EOS R8 Mark II',
        'gambar' => 'kamera_canon.jpg',
        'harga' =>  29999000,
        'kategori' => 'Photography',
        'deskripsi' => 'Unit kamera dokumentasi lengkap dengan lensa kit dan tas pelindung.',
        'stok_total' => 3,
        'stok_tersedia' => 2,
        'stok_rusak' => 0,
        'stok_perbaikan' => 1,
        'is_elektronik' => true,
    ],
    [
        'kode_barang' => 'PHO-002',
        'nama' => 'UGREEN Tripod Kamera Monopod Portable Full Aluminium Alloy',
        'gambar' => 'tripod_kamera.png',
        'harga' => 339000,
        'kategori' => 'Photography',
        'deskripsi' => 'Tripod stabil tinggi hingga 170 cm untuk kamera maupun smartphone.',
        'stok_total' => 6,
        'stok_tersedia' => 6,
        'stok_rusak' => 0,
        'stok_perbaikan' => 0,
        'is_elektronik' => false,
    ],
    [
        'kode_barang' => 'PHO-003',
        'nama' => 'Studio GODOX MS200V',
        'gambar' => 'godox_studio_lighting_kit.png',
        'harga' => 5099000,
        'kategori' => 'Photography',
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
        'gambar' => 'bookcase.png',
        'harga' => 750000,
        'kategori' => 'Rak Pajangan',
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
        'gambar' => 'tablet_stand.png',
        'harga' => 200000,
        'kategori' => 'Rak Pajangan',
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
        'gambar' => 'tiang_stainless_steel.png',
        'harga' => 350000,
        'kategori' => 'Tiang Bendera',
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
    $item['created_at'] = $now;
    $item['updated_at'] = $now;
    $items->insertOne($item);
    $insertedCount++;
}

echo "[OK] Seed selesai. {$insertedCount} barang baru (lengkap dengan harga) berhasil dimasukkan ke MongoDB.\n";