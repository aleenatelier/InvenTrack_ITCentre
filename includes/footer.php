</main>
<footer class="site-footer">
    <div class="container footer-grid">
        <div class="footer-brand-col">
            <div class="brand footer-brand">
                <span class="brand-mark brand-mark-light">IT</span>
                <span class="brand-text">
                    <strong>InvenTrack</strong>
                    <small>IT Centre Asset Lending</small>
                </span>
            </div>
            <p class="footer-desc">
                Platform peminjaman inventaris dan perlengkapan kegiatan resmi milik IT Centre.
                Transparan, tertib administrasi, dan terpantau secara real-time.
            </p>
        </div>

        <div class="footer-col">
            <h4>Navigasi</h4>
            <ul>
                <?php if (!empty($isAdminArea)): ?>
                        <!--Untuk ADMIN-->
                        <li><a href="<?= e(baseUrl('admin/dashboard.php')) ?>">Dashboard</a></li>
                        <li><a href="<?= e(baseUrl('admin/items.php')) ?>">Kelola Barang (CRUD)</a></li>
                        <li><a href="<?= e(baseUrl('admin/loans.php')) ?>">Persetujuan &amp; Riwayat</a></li>
                    <?php else: ?>
                        <!--UntukPEMINJAM-->
                        <li><a href="<?= e(baseUrl('index.php')) ?>">Dashboard</a></li>
                        <li><a href="<?= e(baseUrl('items.php')) ?>">Barang Ditawarkan</a></li>
                        <li><a href="<?= e(baseUrl('notifications.php')) ?>">Notifikasi &amp; Riwayat</a></li>
                    <?php endif; ?>
            </ul>
        </div>

        <div class="footer-col">
            <h4>Ketentuan Singkat</h4>
            <ul>
                <li>Jaminan: KTM Asli &amp; Rp 50.000</li>
                <li>Wajib konfirmasi Admin IT Centre</li>
                <li>Elektronik mengikuti batas pengembalian khusus</li>
            </ul>
        </div>

        <div class="footer-col">
            <h4>Layanan IT Centre</h4>
            <ul>
                <li>Senin &ndash; Jumat: 08.00 &ndash; 16.30 WIB</li>
                <li>Gedung Pusat Teknologi Informasi</li>
                <li>Layanan Peminjaman Terpadu</li>
            </ul>
        </div>
    </div>
    <div class="footer-bottom">
        <div class="container footer-bottom-inner">
            <span>&copy; <?= date('Y') ?> InvenTrack &mdash; IT Centre. All rights reserved.</span>
        </div>
    </div>
</footer>
</body>
</html>
