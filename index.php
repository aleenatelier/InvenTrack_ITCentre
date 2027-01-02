<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/icons.php';

if (!function_exists('parseObjectId')) {
    function parseObjectId(mixed $id): mixed
    {
        if ($id instanceof MongoDB\BSON\ObjectId) {
            return $id;
        }
        if (is_string($id) && preg_match('/^[a-f0-9]{24}$/i', $id) && class_exists(MongoDB\BSON\ObjectId::class)) {
            try {
                return new MongoDB\BSON\ObjectId($id);
            } catch (Throwable) {
                return $id;
            }
        }
        return $id;
    }
}

if (!function_exists('getOverdueLoans')) {
    function getOverdueLoans(object $db, mixed $uid): array
    {
        try {
            $now = class_exists(MongoDB\BSON\UTCDateTime::class)
                ? new MongoDB\BSON\UTCDateTime()
                : null;
            $query = [
                'user_id' => $uid,
                'status' => ['$in' => ['approved', 'borrowed', 'disetujui', 'dipinjam']],
            ];
            if ($now !== null) {
                $query['due_date'] = ['$lt' => $now];
            }
            return $db->selectCollection('loans')->find($query)->toArray();
        } catch (Throwable) {
            return [];
        }
    }
}

if (!function_exists('isElectronicItem')) {
    function isElectronicItem(array|object $item): bool
    {
        if (function_exists('isElectronic')) {
            return isElectronic($item);
        }
        $doc = is_object($item) && method_exists($item, 'getArrayCopy')
            ? $item->getArrayCopy()
            : (array) $item;
        if (!empty($doc['is_electronic'])) {
            return true;
        }
        $kat = strtolower(trim((string) ($doc['kategori'] ?? $doc['category'] ?? '')));
        return str_contains($kat, 'elektronik') || str_contains($kat, 'electronic');
    }
}

$photoCatalogByCode = [
    'ELK-001' => ['file' => 'tablet.png', 'nama' => 'Tablet Registrasi', 'kategori' => 'Elektronik', 'deskripsi' => 'Tablet layar besar untuk registrasi tamu digital atau kontrol acara.'],
    'ELK-002' => ['file' => 'vr.jpg', 'nama' => 'Headset VR', 'kategori' => 'Elektronik', 'deskripsi' => 'Perangkat virtual reality untuk demo interaktif dan pameran.'],
    'ELK-003' => ['file' => 'cooling_pad_laptop.png', 'nama' => 'Cooling Pad Laptop', 'kategori' => 'Elektronik', 'deskripsi' => 'Pendingin laptop untuk menjaga suhu perangkat saat operasional.'],
    'ELK-004' => ['file' => 'proyektor_epson.png', 'nama' => 'Proyektor Portable Full HD', 'kategori' => 'Elektronik', 'deskripsi' => 'Proyektor HDMI untuk kebutuhan presentasi ruang seminar dan kelas.'],
    'ELK-005' => ['file' => 'laptop_naga.jpg', 'nama' => 'Laptop MSI Crosshair', 'kategori' => 'Elektronik', 'deskripsi' => 'Laptop operasional kegiatan workshop, seminar, dan presentasi IT Centre.'],
    'ELK-006' => ['file' => 'victus.jpg', 'nama' => 'Laptop HP Victus', 'kategori' => 'Elektronik', 'deskripsi' => 'Laptop operasional kegiatan workshop, seminar, dan presentasi IT Centre.'],
    'PRG-001' => ['file' => 'piring.jpg', 'nama' => 'Set Piring Saji', 'kategori' => 'Piring-piringan', 'deskripsi' => 'Perlengkapan piring saji untuk jamuan dan konsumsi kegiatan.'],
    'PRG-002' => ['file' => 'wine_glass.png', 'nama' => 'Gelas Jamuan', 'kategori' => 'Piring-piringan', 'deskripsi' => 'Perlengkapan gelas acara untuk kebutuhan jamuan resmi.'],
    'PHO-001' => ['file' => 'kamera_canon.jpg', 'nama' => 'Kamera DSLR Canon', 'kategori' => 'Photography', 'deskripsi' => 'Kamera dokumentasi untuk liputan kegiatan dan acara kampus.'],
    'PHO-002' => ['file' => 'tripod_kamera.png', 'nama' => 'Tripod Kamera', 'kategori' => 'Photography', 'deskripsi' => 'Penyangga kamera stabil untuk foto dan perekaman video.'],
    'PHO-003' => ['file' => 'godox_studio_lighting_kit.png', 'nama' => 'Godox Studio Lighting Kit', 'kategori' => 'Photography', 'deskripsi' => 'Set lampu studio untuk sesi foto produk dan dokumentasi.'],
    'RAK-001' => ['file' => 'bookcase.png', 'nama' => 'Rak Pajangan Buku & Aset', 'kategori' => 'Rak Pajangan', 'deskripsi' => 'Rak display untuk menata materi pameran dan perlengkapan.'],
    'RAK-002' => ['file' => 'tablet_stand.png', 'nama' => 'Stand Tablet / Display', 'kategori' => 'Rak Pajangan', 'deskripsi' => 'Dudukan meja untuk tablet informasi atau katalog tamu.'],
    'TBD-001' => ['file' => 'tiang_stainless_steel.png', 'nama' => 'Tiang Stainless Steel', 'kategori' => 'Tiang Bendera', 'deskripsi' => 'Tiang pembatas dan bendera untuk keperluan seremonial.'],
];

$resolveDashboardItemImage = static function (mixed $rawGambar, string $kodeBarang = '') use ($photoCatalogByCode): ?string {
    $clean = trim((string) $rawGambar);
    $clean = str_replace('\\', '/', $clean);
    $clean = preg_replace('#^(?:\./|assets/images/)+#', '', $clean) ?? $clean;
    $clean = ltrim($clean, '/');

    $candidates = [];
    if ($clean !== '' && !str_contains($clean, '..')) {
        $candidates[] = $clean;
    }
    $codeKey = strtoupper(trim($kodeBarang));
    if ($codeKey !== '' && isset($photoCatalogByCode[$codeKey])) {
        $candidates[] = $photoCatalogByCode[$codeKey]['file'];
    }

    foreach ($candidates as $file) {
        $diskPath = __DIR__ . '/assets/images/' . $file;
        if (is_file($diskPath)) {
            $ver = (string) @filemtime($diskPath);
            $url = baseUrl('assets/images/' . $file);
            return $url . (str_contains($url, '?') ? '&' : '?') . 'v=' . rawurlencode($ver);
        }
    }

    return null;
};

$db = getDB();
$itemsCol = $db->selectCollection('items');
$loansCol = $db->selectCollection('loans');

$user = currentUser();
$isBorrowerLogged = isBorrower();

$railItems = [];
$totalUnitsAvailable = 0;

try {
    $cursor = $itemsCol->find(
        ['deleted_at' => null],
        ['sort' => ['kategori' => 1, 'nama' => 1]]
    );
    foreach ($cursor as $doc) {
        $arr = is_object($doc) && method_exists($doc, 'getArrayCopy') ? $doc->getArrayCopy() : (array) $doc;
        $kode = strtoupper(trim((string) ($arr['kode_barang'] ?? '')));
        $imgUrl = $resolveDashboardItemImage($arr['gambar'] ?? '', $kode);
        if ($imgUrl === null) {
            continue; // Hanya sertakan barang yang punya foto
        }
        $arr['_resolved_img'] = $imgUrl;
        $railItems[] = $arr;
        $totalUnitsAvailable += (int) ($arr['stok_tersedia'] ?? 0);
    }
} catch (Throwable) {
    $railItems = [];
}

// Fallback ke daftar barang berfoto jika DB kosong / belum terisi
if (empty($railItems)) {
    foreach ($photoCatalogByCode as $kode => $meta) {
        $imgUrl = $resolveDashboardItemImage($meta['file'], $kode);
        if ($imgUrl === null) {
            continue;
        }
        $railItems[] = [
            'kode_barang' => $kode,
            'nama' => $meta['nama'],
            'kategori' => $meta['kategori'],
            'deskripsi' => $meta['deskripsi'],
            'stok_tersedia' => 1,
            'stok_total' => 1,
            '_resolved_img' => $imgUrl,
        ];
        $totalUnitsAvailable += 1;
    }
}

$categoryCount = count(array_filter(
    function_exists('getCategories') ? getCategories($db) : [],
    static fn($c) => strcasecmp(trim((string) $c), 'Lainnya') !== 0
));

$submittedNotifs = [];
$overdueLoans = [];
if ($isBorrowerLogged) {
    $uid = parseObjectId($user['id'] ?? null);
    if ($uid) {
        $submittedNotifs = $loansCol->find(
            ['user_id' => $uid],
            ['sort' => ['created_at' => -1], 'limit' => 5]
        )->toArray();
        $overdueLoans = getOverdueLoans($db, $uid);
    }
}

$pageTitle = 'InvenTrack — Dashboard Peminjaman Barang IT Centre';
$activeNav = 'dashboard';
require_once __DIR__ . '/includes/header.php';
?>

<link rel="stylesheet" href="<?= e(baseUrl('assets/css/rail-genz.css')) ?>?v=20270102-1">

<style>
#barang-ditawarkan .nf-poster {
  position: relative;
  height: 185px;
  overflow: hidden;
  border-radius: 12px 12px 0 0;
  background: rgba(6, 14, 26, 0.9);
}
#barang-ditawarkan img.nf-photo {
  position: relative !important;
  z-index: 2 !important;
  width: 100% !important;
  height: 100% !important;
  object-fit: cover !important;
  display: block !important;
}
#barang-ditawarkan .nf-rank,
#barang-ditawarkan .nf-badges,
#barang-ditawarkan .nf-code,
#barang-ditawarkan .nf-icon-fallback {
  z-index: 4;
}
</style>

<section class="hero">
    <div class="container hero-inner">
        <div>
            <span class="hero-eyebrow">Sistem Inventaris Resmi IT Centre</span>
            <h1>Kelola &amp; Pinjam Perlengkapan IT Centre Lebih Tertib bersama InvenTrack</h1>
            <p>
                Akses katalog perangkat elektronik, perlengkapan fotografi, rak pajangan, piring saji, hingga
                tiang bendera dalam satu platform yang bersih, transparan, dan terpantau.
            </p>
            <div class="hero-actions">
                <a href="<?= e(baseUrl('items.php')) ?>" class="btn btn-hero-light">Lihat Barang Ditawarkan</a>
                <?php if (!$user): ?>
                    <a href="<?= e(baseUrl('signup.php')) ?>" class="btn btn-hero-outline">Daftar Akun Peminjam</a>
                <?php elseif (isAdmin()): ?>
                    <a href="<?= e(baseUrl('admin/dashboard.php')) ?>" class="btn btn-hero-outline">Buka Panel Admin</a>
                <?php else: ?>
                    <a href="<?= e(baseUrl('notifications.php')) ?>" class="btn btn-hero-outline">Cek Status Peminjaman</a>
                <?php endif; ?>
            </div>
        </div>
        <aside class="hero-panel" aria-label="Ringkasan ketersediaan">
            <h3>Ringkasan Inventaris</h3>
            <div class="hero-stat-list">
                <div class="hero-stat">
                    <strong><?= count($railItems) ?></strong>
                    <span>Jenis Barang</span>
                </div>
                <div class="hero-stat">
                    <strong><?= $totalUnitsAvailable ?></strong>
                    <span>Unit Tersedia</span>
                </div>
                <div class="hero-stat">
                    <strong><?= $categoryCount ?></strong>
                    <span>Kategori Aset</span>
                </div>
                <div class="hero-stat">
                    <strong>24/7</strong>
                    <span>Pantau Status</span>
                </div>
            </div>
        </aside>
    </div>
</section>

<section id="tentang-kami" class="section">
    <div class="container">
        <div class="section-head">
            <h2>Mengenal InvenTrack &amp; Layanan IT Centre</h2>
            <p>
                InvenTrack dikembangkan untuk menggantikan pencatatan peminjaman manual di IT Centre menjadi sistem digital yang terstruktur, cepat, dan mudah diaudit.
            </p>
        </div>
        <div class="grid-2">
            <div class="card">
                <h3>Satu Pintu untuk Seluruh Inventaris</h3>
                <p style="margin-bottom:0; color: var(--muted-blue);">
                    Dari perangkat elektronik seperti laptop, tablet, dan headset VR hingga kebutuhan pameran serta jamuan acara
                    seperti rak pajangan, stand HP/tablet, tiang bendera, dan set piring saji — seluruh ketersediaan stok dapat dicek secara akurat sebelum kegiatan berlangsung.
                </p>
            </div>
            <div class="card">
                <h3>Terintegrasi Admin &amp; Peminjam</h3>
                <p style="margin-bottom:0; color: var(--muted-blue);">
                    Setiap pengajuan dari peminjam otomatis diteruskan ke antarmuka Administrator untuk diverifikasi.
                    Stok berkurang secara otomatis saat peminjaman disetujui dan langsung bertambah kembali saat aset dinyatakan telah dikembalikan.
                </p>
            </div>
        </div>
    </div>
</section>

<section id="kenapa-kami" class="section section-alt">
    <div class="container">
        <div class="section-head">
            <h2>Alasan Menggunakan Platform InvenTrack</h2>
            <p>Dirancang agar proses pinjam-meminjam terasa ringkas bagi pengguna sekaligus aman bagi pengelola aset.</p>
        </div>
        <div class="grid-4">
            <div class="why-card">
                <span class="why-num">01</span>
                <h3>Stok Selalu Akurat</h3>
                <p style="margin:0; font-size:0.88rem; color:var(--muted-blue);">Ketersediaan unit langsung menyesuaikan status peminjaman dan pengembalian yang diverifikasi admin.</p>
            </div>
            <div class="why-card">
                <span class="why-num">02</span>
                <h3>Proses Ringkas</h3>
                <p style="margin:0; font-size:0.88rem; color:var(--muted-blue);">Kumpulkan beberapa barang sekaligus ke baki peminjaman, atur jumlah, lalu ajukan dalam satu formulir.</p>
            </div>
            <div class="why-card">
                <span class="why-num">03</span>
                <h3>Notifikasi Transparan</h3>
                <p style="margin:0; font-size:0.88rem; color:var(--muted-blue);">Pantau status diajukan, disetujui, ditolak, maupun pengingat tenggat waktu langsung dari dashboard.</p>
            </div>
            <div class="why-card">
                <span class="why-num">04</span>
                <h3>Aman &amp; Bertanggung Jawab</h3>
                <p style="margin:0; font-size:0.88rem; color:var(--muted-blue);">Dilengkapi autentikasi akun terdaftar, password ter-hash, serta jaminan KTM dan deposit resmi.</p>
            </div>
        </div>
    </div>
</section>

<section id="barang-ditawarkan" class="section nf-section">
    <div class="container">
        <div class="nf-head">
            <div>
                <span class="nf-tag"><span class="nf-dot"></span> Live Stock Rail</span>
                <h2>Koleksi Aset Siap Dipinjam</h2>
                <p>Geser rail ala Netflix ke kiri/kanan atau drag langsung untuk intip stok aset IT Centre.</p>
            </div>
            <div class="nf-actions">
                <div class="nf-controls" aria-label="Kontrol geser katalog">
                    <button type="button" class="nf-arrow" data-rail-prev="#assetRail" aria-label="Geser kiri">&lsaquo;</button>
                    <button type="button" class="nf-arrow" data-rail-next="#assetRail" aria-label="Geser kanan">&rsaquo;</button>
                </div>
                <a href="<?= e(baseUrl('items.php')) ?>" class="btn btn-primary nf-cta">Buka Katalog Lengkap</a>
            </div>
        </div>

        <div class="nf-rail-shell">
            <div class="nf-track" id="assetRail" tabindex="0">
                <?php foreach ($railItems as $idx => $doc):
                    $tersedia = (int) ($doc['stok_tersedia'] ?? 0);
                    $total = (int) ($doc['stok_total'] ?? 0);
                    $kategori = (string) ($doc['kategori'] ?? 'Elektronik');
                    $kode = (string) ($doc['kode_barang'] ?? '-');
                    $isElec = isElectronicItem($doc);
                    $imgUrl = (string) ($doc['_resolved_img'] ?? '');
                ?>
                    <article class="nf-card" style="--idx:<?= (int) $idx ?>;">
                        <div class="nf-poster">
                            <span class="nf-rank">#<?= (int) ($idx + 1) ?></span>
                            <div class="nf-badges">
                                <span class="nf-chip"><?= e($kategori) ?></span>
                                <?php if ($isElec): ?>
                                    <span class="nf-chip nf-chip-elec">Elektronik</span>
                                <?php endif; ?>
                            </div>

                            <img class="nf-photo"
                                 src="<?= e($imgUrl) ?>"
                                 alt="<?= e($doc['nama'] ?? 'Barang') ?>"
                                 loading="eager"
                                 onerror="this.style.display='none'; if (this.nextElementSibling) this.nextElementSibling.style.display='grid';">
                            <div class="nf-icon nf-icon-fallback" style="display:none;">
                                <?= function_exists('svgCategoryIcon') ? svgCategoryIcon($kategori) : '' ?>
                            </div>

                            <span class="nf-code"><?= e($kode) ?></span>
                        </div>

                        <div class="nf-body">
                            <h3><?= e($doc['nama'] ?? '-') ?></h3>
                            <p><?= e($doc['deskripsi'] ?? '') ?></p>
                            <div class="nf-meta">
                                <?php if ($tersedia > 0): ?>
                                    <span class="nf-stock nf-ok">Tersedia <strong><?= $tersedia ?></strong>/<?= $total ?></span>
                                <?php else: ?>
                                    <span class="nf-stock nf-empty">Stok Habis</span>
                                <?php endif; ?>
                                <a href="<?= e(baseUrl('items.php?q=' . urlencode($kode))) ?>" class="nf-link">Detail &rarr;</a>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</section>

<section id="regulasi" class="section section-contrast-light">
    <div class="container">
        <div class="section-head">
            <h2>Aturan &amp; Ketentuan Peminjaman IT Centre</h2>
            <p>Harap baca dengan saksama seluruh regulasi berikut sebelum mengajukan peminjaman melalui InvenTrack.</p>
        </div>
        <ol class="rules-list">
            <li class="rule-card">
                <span class="rule-num">1</span>
                <div>
                    <h4>Akun Terdaftar Wajib</h4>
                    <p>Pengunjung hanya dapat melihat Dashboard. Untuk meminjam barang dan melihat notifikasi, peminjam wajib melakukan Sign Up terlebih dahulu lalu Login.</p>
                </div>
            </li>
            <li class="rule-card">
                <span class="rule-num">2</span>
                <div>
                    <h4>Jaminan Uang Rp 50.000 &amp; KTM</h4>
                    <p>Saat serah terima barang di IT Centre, peminjam wajib menyerahkan uang jaminan Rp 50.000 serta Kartu Tanda Mahasiswa (KTM) asli yang masih berlaku.</p>
                </div>
            </li>
            <li class="rule-card">
                <span class="rule-num">3</span>
                <div>
                    <h4>Kebijakan Khusus Barang Elektronik</h4>
                    <p>Untuk barang elektronik (laptop, VR, tablet, kamera, proyektor), kolom lama hari peminjaman tidak berlaku dan pengembalian mengikuti batas jadwal harian IT Centre.</p>
                </div>
            </li>
            <li class="rule-card">
                <span class="rule-num">4</span>
                <div>
                    <h4>Batas Jumlah Sesuai Stok</h4>
                    <p>Jumlah unit yang dipinjam tidak boleh melebihi ketersediaan stok aktual. Persetujuan akhir sepenuhnya berada di tangan Admin IT Centre.</p>
                </div>
            </li>
            <li class="rule-card">
                <span class="rule-num">5</span>
                <div>
                    <h4>Ketepatan Waktu Pengembalian</h4>
                    <p>Barang wajib dikembalikan tepat waktu sesuai tenggat yang disetujui. Keterlambatan akan muncul pada notifikasi peringatan di dashboard pengguna maupun admin.</p>
                </div>
            </li>
            <li class="rule-card">
                <span class="rule-num">6</span>
                <div>
                    <h4>Tanggung Jawab Kondisi Aset</h4>
                    <p>Peminjam bertanggung jawab penuh atas kebersihan dan keutuhan barang selama masa peminjaman. Kerusakan atau kehilangan wajib segera dilaporkan ke petugas IT Centre.</p>
                </div>
            </li>
        </ol>
    </div>
</section>

<script>
(function () {
    document.querySelectorAll('[data-rail-prev], [data-rail-next]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var targetSelector = btn.getAttribute('data-rail-prev') || btn.getAttribute('data-rail-next');
            var track = document.querySelector(targetSelector);
            if (!track) return;
            var dir = btn.hasAttribute('data-rail-prev') ? -1 : 1;
            var step = Math.max(320, Math.round(track.clientWidth * 0.78));
            track.scrollBy({ left: dir * step, behavior: 'smooth' });
        });
    });

    var rail = document.getElementById('assetRail');
    if (!rail) return;
    var isDown = false, startX = 0, scrollLeft = 0, moved = false;

    rail.addEventListener('mousedown', function (e) {
        if (e.target.closest('a, button')) return;
        isDown = true;
        moved = false;
        rail.classList.add('is-dragging');
        startX = e.pageX - rail.offsetLeft;
        scrollLeft = rail.scrollLeft;
    });

    window.addEventListener('mouseup', function () {
        if (!isDown) return;
        isDown = false;
        rail.classList.remove('is-dragging');
    });

    rail.addEventListener('mousemove', function (e) {
        if (!isDown) return;
        e.preventDefault();
        var x = e.pageX - rail.offsetLeft;
        var walk = (x - startX) * 1.45;
        if (Math.abs(walk) > 4) moved = true;
        rail.scrollLeft = scrollLeft - walk;
    });

    rail.addEventListener('click', function (e) {
        if (moved && e.target.closest('a')) {
            e.preventDefault();
            moved = false;
        }
    }, true);
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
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
