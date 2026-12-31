<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $isHttps,
    ]);
    session_start();
}

function getCsrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(?string $token): bool
{
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

function isLoggedIn(): bool
{
    return isset($_SESSION['user']) && is_array($_SESSION['user']);
}

function currentUser(): ?array
{
    return isLoggedIn() ? $_SESSION['user'] : null;
}

function isAdmin(): bool
{
    return isLoggedIn() && (($_SESSION['user']['role'] ?? '') === 'admin');
}

function isBorrower(): bool
{
    return isLoggedIn() && (($_SESSION['user']['role'] ?? '') === 'peminjam');
}

function requireBorrowerLogin(): void
{
    if (!isLoggedIn()) {
        $target = $_SERVER['REQUEST_URI'] ?? baseUrl('items.php');
        setFlash('warning', 'Silakan masuk (login) terlebih dahulu untuk mengakses halaman ini.');
        header('Location: ' . baseUrl('login.php?redirect=' . urlencode($target)));
        exit;
    }
    if (isAdmin()) {
        header('Location: ' . baseUrl('admin/dashboard.php'));
        exit;
    }
}

function requireAdminLogin(): void
{
    if (!isLoggedIn()) {
        setFlash('warning', 'Silakan login menggunakan akun Admin terlebih dahulu.');
        header('Location: ' . baseUrl('login.php'));
        exit;
    }
    if (!isAdmin()) {
        http_response_code(403);
        setFlash('danger', 'Akses ditolak. Halaman ini khusus Administrator IT Centre.');
        header('Location: ' . baseUrl('index.php'));
        exit;
    }
}

function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message,
    ];
}

function getFlash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function safeRedirectPath(?string $raw, string $fallback): string
{
    if (!$raw) {
        return $fallback;
    }
    // Izinkan hanya path internal relatif (cegah open redirect)
    if (str_starts_with($raw, '/') && !str_starts_with($raw, '//')) {
        return $raw;
    }
    return $fallback;
}
