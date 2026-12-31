<?php
declare(strict_types=1);

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Database;

function e(string|int|float|null $val): string
{
    return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8');
}

function parseObjectId(?string $id): ?ObjectId
{
    if ($id === null || !preg_match('/^[a-f0-9]{24}$/i', $id)) {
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
