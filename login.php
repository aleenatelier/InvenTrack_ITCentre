<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

if (function_exists('isLoggedIn') && isLoggedIn()) {
    header('Location: ' . baseUrl('index.php'), true, 303);
    exit;
}

$errorMsg = '';
$identifier = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (function_exists('verifyCsrfToken') && !verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errorMsg = 'Sesi keamanan tidak valid. Silakan muat ulang halaman.';
    } else {
        $identifier = trim((string) ($_POST['identifier'] ?? $_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($identifier === '' || $password === '') {
            $errorMsg = 'Username/email dan password wajib diisi.';
        } else {
            $loggedIn = false;

            // 1) Pakai fungsi auth bawaan jika tersedia
            foreach (['attemptLogin', 'loginUser', 'authLogin'] as $fn) {
                if (function_exists($fn)) {
                    try {
                        $res = $fn($identifier, $password);
                        if ($res === true || (is_array($res) && !empty($res['ok']))) {
                            $loggedIn = true;
                            break;
                        }
                    } catch (Throwable) {
                        // Lanjut ke fallback MongoDB
                    }
                }
            }

            // 2) Fallback langsung ke MongoDB users (username, email, atau nama)
            if (!$loggedIn) {
                try {
                    $db = getDB();
                    $usersCol = $db->selectCollection('users');
                    $userDoc = $usersCol->findOne([
                        '$or' => [
                            ['username' => $identifier],
                            ['email' => strtolower($identifier)],
                            ['email' => $identifier],
                            ['nama' => $identifier],
                        ],
                    ]);

                    if ($userDoc !== null) {
                        $u = is_object($userDoc) && method_exists($userDoc, 'getArrayCopy')
                            ? $userDoc->getArrayCopy()
                            : (array) $userDoc;

                        $storedHash = (string) ($u['password'] ?? $u['password_hash'] ?? '');
                        $passOk = false;

                        if ($storedHash !== '' && password_verify($password, $storedHash)) {
                            $passOk = true;
                        } elseif ($storedHash !== '' && hash_equals($storedHash, $password)) {
                            // Fallback akun lama plaintext (jika ada)
                            $passOk = true;
                        }

                        if ($passOk) {
                            if (session_status() !== PHP_SESSION_ACTIVE) {
                                session_start();
                            }
                            session_regenerate_id(true);
                            $uid = (string) ($u['_id'] ?? '');
                            $role = (string) ($u['role'] ?? 'borrower');
                            $_SESSION['user'] = [
                                'id' => $uid,
                                'nama' => (string) ($u['nama'] ?? $u['username'] ?? $identifier),
                                'username' => (string) ($u['username'] ?? $identifier),
                                'email' => (string) ($u['email'] ?? ''),
                                'role' => $role,
                            ];
                            $_SESSION['user_id'] = $uid;
                            $_SESSION['role'] = $role;
                            $loggedIn = true;
                        }
                    }
                } catch (Throwable $e) {
                    $errorMsg = 'Gagal terhubung ke database saat login: ' . $e->getMessage();
                }
            }

            if ($loggedIn) {
                $target = (function_exists('isAdmin') && isAdmin())
                    ? baseUrl('admin/dashboard.php')
                    : baseUrl('index.php');
                header('Location: ' . $target, true, 303);
                exit;
            }

            if ($errorMsg === '') {
                $errorMsg = 'Username/email atau password salah.';
            }
        }
    }
}

$flashes = function_exists('getFlashes') ? getFlashes() : [];
if (!is_array($flashes)) {
    $flashes = [];
}

$pageTitle = 'Login InvenTrack';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?></title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body.auth-body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px 16px;
            font-family: system-ui, -apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            background-color: #06101f;
            background-image:
                radial-gradient(circle at 20% 20%, rgba(37, 99, 235, 0.22), transparent 45%),
                radial-gradient(circle at 80% 80%, rgba(14, 165, 233, 0.14), transparent 45%),
                linear-gradient(rgba(148, 163, 184, 0.07) 1px, transparent 1px),
                linear-gradient(90deg, rgba(148, 163, 184, 0.07) 1px, transparent 1px);
            background-size: 100% 100%, 100% 100%, 36px 36px, 36px 36px;
            color: #0f172a;
        }
        .auth-card {
            width: 100%;
            max-width: 430px;
            background: #ffffff;
            border-radius: 20px;
            padding: 28px 30px 30px;
            box-shadow: 0 24px 60px rgba(2, 6, 23, 0.55);
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.8);
        }
        .auth-card::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0;
            height: 5px;
            background: linear-gradient(90deg, #1d4ed8, #3b82f6, #0ea5e9);
        }
        .auth-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 18px;
        }
        .pill-portal {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            background: #e8f0fe;
            color: #1e3a8a;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            padding: 6px 12px;
            border-radius: 999px;
        }
        .pill-portal::before {
            content: '';
            width: 7px; height: 7px;
            border-radius: 50%;
            background: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.22);
        }
        .pill-version {
            background: #0f172a;
            color: #ffffff;
            font-size: 0.72rem;
            font-weight: 700;
            padding: 5px 11px;
            border-radius: 999px;
        }
        .auth-card h1 {
            margin: 0 0 8px;
            text-align: center;
            font-size: 1.55rem;
            font-weight: 800;
            color: #0f172a;
            letter-spacing: -0.02em;
        }
        .auth-sub {
            margin: 0 0 22px;
            text-align: center;
            font-size: 0.88rem;
            line-height: 1.45;
            color: #475569;
        }
        .alert {
            padding: 10px 13px;
            border-radius: 10px;
            font-size: 0.85rem;
            margin-bottom: 16px;
            line-height: 1.4;
        }
        .alert-danger, .alert-error { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
        .alert-success { background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; }
        .alert-info, .alert-warning { background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; }
        .form-group { margin-bottom: 16px; }
        .form-label { display: block; margin-bottom: 6px; font-size: 0.82rem; font-weight: 700; color: #1e293b; }
        .form-control {
            width: 100%; height: 44px; padding: 0 14px; font-size: 0.92rem; color: #0f172a;
            background: #f1f5f9; border: 1px solid #cbd5e1; border-radius: 10px; outline: none;
        }
        .form-control:focus { background: #ffffff; border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15); }
        .pwd-wrap { position: relative; display: flex; align-items: center; }
        .pwd-wrap .form-control { padding-right: 92px; }
        .btn-toggle-pwd {
            position: absolute; right: 8px; background: #e2e8f0; color: #334155;
            border: none; border-radius: 7px; padding: 5px 10px; font-size: 0.75rem; font-weight: 700; cursor: pointer;
        }
        .btn-login {
            width: 100%; height: 46px; margin-top: 6px; border: none; border-radius: 12px;
            background: linear-gradient(135deg, #334e70, #47648a); color: #ffffff;
            font-size: 0.96rem; font-weight: 700; cursor: pointer;
            box-shadow: 0 8px 20px rgba(30, 41, 59, 0.25);
        }
        .auth-foot { margin: 18px 0 0; text-align: center; font-size: 0.85rem; color: #475569; }
        .auth-foot a { color: #2563eb; font-weight: 700; text-decoration: none; }
    </style>
</head>
<body class="auth-body">
    <main class="auth-card">
        <div class="auth-top">
            <span class="pill-portal">IT CENTRE PORTAL</span>
            <span class="pill-version">V2.7</span>
        </div>

        <h1>Login InvenTrack</h1>
        <p class="auth-sub">Silahkan Masukkan Identitas Anda untuk akses peminjaman.</p>

        <?php if ($errorMsg !== ''): ?>
            <div class="alert alert-danger"><?= e($errorMsg) ?></div>
        <?php endif; ?>

        <?php foreach ($flashes as $flash): ?>
            <?php if (is_array($flash)): ?>
                <div class="alert alert-<?= e((string) ($flash['type'] ?? 'info')) ?>">
                    <?= e((string) ($flash['message'] ?? '')) ?>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>

        <form method="POST" action="<?= e(baseUrl('login.php')) ?>">
            <?php if (function_exists('getCsrfToken')): ?>
                <input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">
            <?php endif; ?>

            <div class="form-group">
                <label class="form-label" for="identifier">Username atau Email</label>
                <input class="form-control" type="text" id="identifier" name="identifier"
                       value="<?= e($identifier) ?>" placeholder="Username atau Email" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="password">Password</label>
                <div class="pwd-wrap">
                    <input class="form-control" type="password" id="password" name="password"
                           placeholder="Password" required>
                    <button type="button" class="btn-toggle-pwd" id="togglePwd">Lihat</button>
                </div>
            </div>

            <button type="submit" class="btn-login">Login</button>
        </form>

        <p class="auth-foot">
            Belum punya akun? <a href="<?= e(baseUrl('signup.php')) ?>">Sign Up di sini</a>
        </p>
    </main>

    <script>
    (function () {
        var btn = document.getElementById('togglePwd');
        var inp = document.getElementById('password');
        if (!btn || !inp) return;
        btn.addEventListener('click', function () {
            var isPwd = inp.type === 'password';
            inp.type = isPwd ? 'text' : 'password';
            btn.textContent = isPwd ? 'Sembunyikan' : 'Lihat';
        });
    })();
    </script>
</body>
</html>