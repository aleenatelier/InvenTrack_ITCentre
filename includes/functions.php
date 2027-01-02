<?php
declare(strict_types=1);

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Database;
use MongoDB\Collection;
use MongoDB\Driver\Session;

function e(string|int|float|null $val): string
{
    return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8');
}

function parseObjectId(mixed $id): ?ObjectId
{
    if ($id instanceof ObjectId) {
        return $id;
    }
    if (!is_string($id) || !preg_match('/^[a-f0-9]{24}$/i', $id)) {
        return null;
    }
    try {
        return new ObjectId($id);
    } catch (Throwable) {
        return null;
    }
}

function formatDateId(?UTCDateTime $dt, bool $withTime = false): string
{
    if (!$dt) {
        return '-';
    }
    $tz = new DateTimeZone('Asia/Jakarta');
    $date = $dt->toDateTime()->setTimezone($tz);
    $bulan = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];
    $m = $bulan[(int) $date->format('n')] ?? $date->format('M');
    $formatted = $date->format('d') . ' ' . $m . ' ' . $date->format('Y');
    if ($withTime) {
        $formatted .= ', ' . $date->format('H:i') . ' WIB';
    }
    return $formatted;
}

function getCategories(): array
{
    return [
        'Elektronik',
        'Piring-piringan',
        'Photography',
        'Rak Pajangan',
        'Tiang Bendera',
        'Lainnya',
    ];
}

function getElectronicsKeywords(): array
{
    return ['laptop', 'vr', 'tablet', 'ipad', 'proyektor', 'kamera', 'drone', 'mic', 'speaker'];
}

function isElectronicItem(array|object $item): bool
{
    $arr = is_object($item) ? (array) $item : $item;
    if (!empty($arr['is_elektronik'])) {
        return true;
    }
    if (($arr['kategori'] ?? '') === 'Elektronik') {
        return true;
    }
    $nama = strtolower((string) ($arr['nama'] ?? ''));
    foreach (getElectronicsKeywords() as $kw) {
        if (str_contains($nama, $kw)) {
            return true;
        }
    }
    return false;
}

//Validasi aturan pengajuan minimal H-2 (zona waktu Asia/Jakarta)
function getJakartaToday(): DateTimeImmutable
{
    return new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta'));
}

function getMinimumLoanDate(): DateTimeImmutable
{
    return getJakartaToday()->modify('+2 days');
}

function validateMinimumLeadTime(string $tanggalButuhYmd): array
{
    $tz = new DateTimeZone('Asia/Jakarta');
    $minDate = getMinimumLoanDate();
    $trimmed = trim($tanggalButuhYmd);
    $target = DateTimeImmutable::createFromFormat('Y-m-d', $trimmed, $tz);

    if (!$target || $target->format('Y-m-d') !== $trimmed) {
        return [
            'ok' => false,
            'min_date' => $minDate,
            'target_date' => null,
            'message' => 'Format tanggal kebutuhan tidak valid.',
        ];
    }

    if ($target < $minDate) {
        return [
            'ok' => false,
            'min_date' => $minDate,
            'target_date' => $target,
            'message' => 'Pengajuan peminjaman wajib minimal H-2. Tanggal paling awal: ' . $minDate->format('d-m-Y') . '.',
        ];
    }

    return [
        'ok' => true,
        'min_date' => $minDate,
        'target_date' => $target,
        'message' => 'OK',
    ];
}

function statusBadgeLabel(string $status): array
{
    return match ($status) {
        'pending'  => ['label' => 'Menunggu Konfirmasi', 'class' => 'badge-pending'],
        'approved' => ['label' => 'Disetujui / Dipinjam', 'class' => 'badge-approved'],
        'rejected' => ['label' => 'Ditolak', 'class' => 'badge-rejected'],
        'returned' => ['label' => 'Dikembalikan', 'class' => 'badge-returned'],
        default    => ['label' => ucfirst($status), 'class' => 'badge-neutral'],
    };
}

function isLoanOverdue(array|object $loan): bool
{
    $arr = is_object($loan) ? (array) $loan : $loan;
    if (($arr['status'] ?? '') !== 'approved') {
        return false;
    }
    if (!isset($arr['tenggat_waktu']) || !($arr['tenggat_waktu'] instanceof UTCDateTime)) {
        return false;
    }
    $nowMs = (int) (microtime(true) * 1000);
    return $arr['tenggat_waktu']->toDateTime()->getTimestamp() * 1000 < $nowMs;
}

function getOverdueLoans(Database $db, ?ObjectId $userId = null): array
{
    $filter = [
        'status' => 'approved',
        'tenggat_waktu' => ['$lt' => new UTCDateTime()],
    ];
    if ($userId !== null) {
        $filter['user_id'] = $userId;
    }
    return $db->selectCollection('loans')->find(
        $filter,
        ['sort' => ['tenggat_waktu' => 1]]
    )->toArray();
}

function getCartCount(): int
{
    $total = 0;
    foreach ($_SESSION['cart'] ?? [] as $qty) {
        $total += (int) $qty;
    }
    return $total;
}

function createNotification(
    Database $db,
    string $targetRole,
    ?ObjectId $userId,
    ObjectId $loanId,
    string $tipe,
    string $judul,
    string $pesan
): void {
    $db->selectCollection('notifications')->insertOne([
        'target_role' => $targetRole,
        'user_id' => $userId,
        'loan_id' => $loanId,
        'tipe' => $tipe,
        'judul' => $judul,
        'pesan' => $pesan,
        'is_read' => false,
        'created_at' => new UTCDateTime(),
    ]);
}

/**
 * Mengambil koleksi utama barang sesuai kontrak folder admin (`items`).
 */
function itemsCollection(Database $db): Collection
{
    return $db->selectCollection('items');
}

function runInTransaction(callable $callback): mixed
{
    $session = startMongoSession();
    try {
        return $session->withTransaction(
            static fn(Session $activeSession) => $callback(getDB(), $activeSession)
        );
    } finally {
        $session->endSession();
    }
}

/**
 * Approve peminjaman secara atomik menggunakan koleksi `items` & `item_id`.
 */
function approveLoanTransaction(string $loanIdHex, string $adminNote = ''): array
{
    $loanOid = parseObjectId($loanIdHex);
    if (!$loanOid) {
        return ['ok' => false, 'message' => 'ID peminjaman tidak valid.'];
    }

    try {
        return runInTransaction(static function (Database $db, Session $session) use ($loanOid, $adminNote): array {
            $loans = $db->selectCollection('loans');
            $itemsCol = itemsCollection($db);

            $loan = $loans->findOne(['_id' => $loanOid], ['session' => $session]);
            if (!$loan) {
                throw new RuntimeException('Data peminjaman tidak ditemukan.');
            }
            if (($loan['status'] ?? '') !== 'pending') {
                throw new RuntimeException('Hanya pengajuan berstatus pending yang dapat disetujui.');
            }

            $loanItems = $loan['items'] ?? [];
            if (empty($loanItems)) {
                throw new RuntimeException('Daftar barang pada peminjaman kosong.');
            }

            foreach ($loanItems as $li) {
                $qty = (int) ($li['jumlah'] ?? 0);
                if ($qty < 1) {
                    throw new RuntimeException('Jumlah barang tidak valid.');
                }

                $itemOid = parseObjectId($li['item_id'] ?? null);
                $filter = $itemOid
                    ? ['_id' => $itemOid, 'stok_tersedia' => ['$gte' => $qty]]
                    : ['nama' => (string) ($li['nama'] ?? ''), 'stok_tersedia' => ['$gte' => $qty]];

                $updatedItem = $itemsCol->findOneAndUpdate(
                    $filter,
                    [
                        '$inc' => ['stok_tersedia' => -$qty],
                        '$set' => ['updated_at' => new UTCDateTime()],
                    ],
                    [
                        'session' => $session,
                        'returnDocument' => \MongoDB\Operation\FindOneAndUpdate::RETURN_AFTER,
                    ]
                );

                if (!$updatedItem) {
                    throw new RuntimeException('Stok tidak mencukupi untuk "' . (string) ($li['nama'] ?? 'barang') . '".');
                }
            }

            $updateLoan = $loans->updateOne(
                ['_id' => $loanOid, 'status' => 'pending'],
                [
                    '$set' => [
                        'status' => 'approved',
                        'catatan_admin' => trim($adminNote),
                        'approved_at' => new UTCDateTime(),
                        'updated_at' => new UTCDateTime(),
                    ],
                ],
                ['session' => $session]
            );

            if ($updateLoan->getModifiedCount() !== 1) {
                throw new RuntimeException('Gagal memperbarui status peminjaman.');
            }

            return ['ok' => true, 'message' => 'Peminjaman berhasil disetujui dan stok diperbarui.'];
        });
    } catch (Throwable $e) {
        return ['ok' => false, 'message' => $e->getMessage()];
    }
}

/**
 * Return peminjaman secara atomik dengan aturan denda & stok final:
 * - Baik: 0% denda, +stok_tersedia
 * - Lecet: 80% harga asli, +stok_tersedia
 * - Rusak: 50% harga asli, tidak +stok_tersedia (masuk stok_rusak)
 * - Hilang: 100% harga asli, mengurangi stok_total (tidak +stok_tersedia)
 */
function returnLoanTransaction(
    string $loanIdHex,
    array $conditionByItem = [],
    string $adminNote = ''
): array {
    $loanOid = parseObjectId($loanIdHex);
    if (!$loanOid) {
        return ['ok' => false, 'message' => 'ID peminjaman tidak valid.'];
    }

    try {
        return runInTransaction(static function (Database $db, Session $session) use (
            $loanOid,
            $conditionByItem,
            $adminNote
        ): array {
            $loans = $db->selectCollection('loans');
            $itemsCol = itemsCollection($db);

            $loan = $loans->findOne(['_id' => $loanOid], ['session' => $session]);
            if (!$loan) {
                throw new RuntimeException('Data peminjaman tidak ditemukan.');
            }
            if (($loan['status'] ?? '') !== 'approved') {
                throw new RuntimeException('Hanya peminjaman berstatus approved yang dapat dikembalikan.');
            }

            $isOverdue = isLoanOverdue($loan);
            $gantiRugiTotal = 0.0;
            $adaLecet = false;
            $adaRusak = false;
            $adaHilang = false;

            foreach ($loan['items'] ?? [] as $index => $li) {
                $qty = (int) ($li['jumlah'] ?? 0);
                $itemOid = parseObjectId($li['item_id'] ?? null);
                $key = $itemOid ? (string) $itemOid : (string) $index;

                $cond = $conditionByItem[$key] ?? ($conditionByItem[(string) $index] ?? []);
                $qtyBaik = max(0, (int) ($cond['baik'] ?? 0));
                $qtyLecet = max(0, (int) ($cond['lecet'] ?? 0));
                $qtyRusak = max(0, (int) ($cond['rusak'] ?? 0));
                $qtyHilang = max(0, (int) ($cond['hilang'] ?? 0));

                if ($qtyBaik + $qtyLecet + $qtyRusak + $qtyHilang !== $qty) {
                    throw new RuntimeException(
                        'Total kondisi (baik + lecet + rusak + hilang) harus sama dengan jumlah dipinjam untuk "'
                        . (string) ($li['nama'] ?? 'barang') . '".'
                    );
                }

                $hargaBarang = 0;
                if ($itemOid) {
                    $itemDb = $itemsCol->findOne(['_id' => $itemOid], ['session' => $session]);
                    $hargaBarang = (int) ($itemDb['harga'] ?? 0);
                }

                if ($qtyLecet > 0) {
                    $adaLecet = true;
                    $gantiRugiTotal += (0.80 * $hargaBarang * $qtyLecet);
                }
                if ($qtyRusak > 0) {
                    $adaRusak = true;
                    $gantiRugiTotal += (0.50 * $hargaBarang * $qtyRusak);
                }
                if ($qtyHilang > 0) {
                    $adaHilang = true;
                    $gantiRugiTotal += (1.00 * $hargaBarang * $qtyHilang);
                }

                if ($itemOid) {
                    $incFields = [];
                    $stokTersediaKembali = $qtyBaik + $qtyLecet;

                    if ($stokTersediaKembali > 0) {
                        $incFields['stok_tersedia'] = $stokTersediaKembali;
                    }
                    if ($qtyRusak > 0) {
                        $incFields['stok_rusak'] = $qtyRusak;
                    }
                    if ($qtyHilang > 0) {
                        $incFields['stok_total'] = -$qtyHilang;
                    }

                    if (!empty($incFields)) {
                        $itemsCol->updateOne(
                            ['_id' => $itemOid],
                            [
                                '$inc' => $incFields,
                                '$set' => ['updated_at' => new UTCDateTime()],
                            ],
                            ['session' => $session]
                        );
                    }
                }
            }

            $adaMasalah = $isOverdue || $adaLecet || $adaRusak || $adaHilang;
            $dendaJaminan = $adaMasalah ? 50000 : 0;
            $dendaKeterlambatan = $isOverdue ? 50000 : 0;

            $dendaKeteledoran = 0;
            if ($adaRusak || $adaHilang) {
                $dendaKeteledoran = 50000;
            } elseif ($adaLecet) {
                $dendaKeteledoran = 45000;
            }

            $totalDenda = (int) round($gantiRugiTotal + $dendaJaminan + $dendaKeterlambatan + $dendaKeteledoran);

            $loans->updateOne(
                ['_id' => $loanOid, 'status' => 'approved'],
                [
                    '$set' => [
                        'status' => 'returned',
                        'returned_at' => new UTCDateTime(),
                        'total_denda' => $totalDenda,
                        'terlambat' => $isOverdue,
                        'catatan_admin' => $adminNote !== '' ? $adminNote : ($loan['catatan_admin'] ?? ''),
                        'updated_at' => new UTCDateTime(),
                    ],
                ],
                ['session' => $session]
            );

            return [
                'ok' => true,
                'message' => 'Pengembalian berhasil diproses.',
                'total_denda' => $totalDenda,
                'terlambat' => $isOverdue,
            ];
        });
    } catch (Throwable $e) {
        return ['ok' => false, 'message' => $e->getMessage()];
    }
}