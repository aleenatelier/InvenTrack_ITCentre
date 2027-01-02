<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (function_exists('isLoggedIn') && isLoggedIn()) {
    header('Location: ' . baseUrl('index.php'), true, 303);
    exit;
}

$errorMsg = '';
$form = [
    'nama' => '',
    'username' => '',
    'email' => '',
    'nim' => '',
    'no_hp' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (function_exists('verifyCsrfToken') && !verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errorMsg = 'Sesi keamanan tidak valid. Silakan muat ulang halaman.';
    } else {
        $form['nama']     = trim((string) ($_POST['nama'] ?? $_POST['name'] ?? ''));
        $form['username'] = strtolower(trim((string) ($_POST['username'] ?? '')));
        $form['email']    = strtolower(trim((string) ($_POST['email'] ?? '')));
        $form['nim']      = trim((string) ($_POST['nim'] ?? ''));
        $form['no_hp']    = trim((string) ($_POST['no_hp'] ?? $_POST['phone'] ?? ''));
        $password         = (string) ($_POST['password'] ?? '');
        $confirmPassword  = (string) ($_POST['confirm_password'] ?? $_POST['password_confirm'] ?? '');

        if ($form['nama'] === '' || $form['username'] === '' || $form['email'] === '' || $password === '') {
            $errorMsg = 'Nama, username, email, dan password wajib diisi.';
        } elseif (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
            $errorMsg = 'Format email tidak valid.';
        } elseif (strlen($password) < 6) {
            $errorMsg = 'Password minimal 6 karakter.';
        } elseif ($confirmPassword !== '' && $password !== $confirmPassword) {
            $errorMsg = 'Konfirmasi password tidak sama.';
        } else {
            $registered = false;

            // 1) Coba fungsi register bawaan jika memang ada & mengembalikan array/bool valid
            foreach (['registerUser', 'attemptSignup', 'createUser'] as $fn) {
                if (function_exists($fn)) {
                    try {
                        $res = $fn([
                            'nama' => $form['nama'],
                            'username' => $form['username'],
                            'email' => $form['email'],
                            'nim' => $form['nim'],
                            'no_hp' => $form['no_hp'],
                            'password' => $password,
                        ]);
                        if ($res === true || (is_array($res) && !empty($res['ok']))) {
                            $registered = true;
                            break;
                        }
                        if (is_array($res) && !empty($res['error'])) {
                            $errorMsg = (string) $res['error'];
                        }
                    } catch (Throwable) {
                        // Lanjut ke fallback MongoDB
                    }
                }
            }

            // 2) Fallback langsung ke MongoDB users (konsisten dengan login.php)
            if (!$registered && $errorMsg === '') {
                try {
                    $db = getDB();
                    $usersCol = $db->selectCollection('users');

                    $existing = $usersCol->findOne([
                        '$or' => [
                            ['username' => $form['username']],
                            ['email' => $form['email']],
                        ],
                    ]);

                    if ($existing !== null) {
                        $errorMsg = 'Username atau email sudah terdaftar. Silakan login.';
                    } else {
                        $doc = [
                            'nama' => $form['nama'],
                            'username' => $form['username'],
                            'email' => $form['email'],
                            'nim' => $form['nim'],
                            'no_hp' => $form['no_hp'],
                            'password' => password_hash($password, PASSWORD_DEFAULT),
                            'role' => 'borrower',
                            'created_at' => class_exists(MongoDB\BSON\UTCDateTime::class)
                                ? new MongoDB\BSON\UTCDateTime()
                                : date('c'),
                        ];

                        $insertRes = $usersCol->insertOne($doc);
                        $uid = (string) $insertRes->getInsertedId();

                        session_regenerate_id(true);
                        $_SESSION['user'] = [
                            'id' => $uid,
                            'nama' => $form['nama'],
                            'username' => $form['username'],
                            'email' => $form['email'],
                            'role' => 'borrower',
                        ];
                        $_SESSION['user_id'] = $uid;
                        $_SESSION['role'] = 'borrower';
                        $registered = true;
                    }
                } catch (Throwable $e) {
                    $errorMsg = 'Gagal menyimpan akun ke database: ' . $e->getMessage();
                }
            }

            if ($registered) {
                header('Location: ' . baseUrl('index.php'), true, 303);
                exit;
            }
        }
    }
}

$flashes = function_exists('getFlashes') ? getFlashes() : [];
if (!is_array($flashes)) {
    $flashes = [];
}

$pageTitle = 'Sign Up InvenTrack';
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
            max-width: 450px;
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
        .form-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .form-group { margin-bottom: 14px; }
        .form-label { display: block; margin-bottom: 6px; font-size: 0.82rem; font-weight: 700; color: #1e293b; }
        .form-control {
            width: 100%; height: 42px; padding: 0 13px; font-size: 0.9rem; color: #0f172a;
            background: #f1f5f9; border: 1px solid #cbd5e1; border-radius: 10px; outline: none;
        }
        .form-control:focus { background: #ffffff; border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15); }
        .btn-submit {
            width: 100%; height: 46px; margin-top: 6px; border: none; border-radius: 12px;
            background: linear-gradient(135deg, #334e70, #47648a); color: #ffffff;
            font-size: 0.96rem; font-weight: 700; cursor: pointer;
            box-shadow: 0 8px 20px rgba(30, 41, 59, 0.25);
        }
        .auth-foot { margin: 18px 0 0; text-align: center; font-size: 0.85rem; color: #475569; }
        .auth-foot a { color: #2563eb; font-weight: 700; text-decoration: none; }
        @media (max-width: 520px) { .form-grid-2 { grid-template-columns: 1fr; } }
    </style>
</head>
<body class="auth-body">
    <main class="auth-card">
        <div class="auth-top">
            <span class="pill-portal">IT CENTRE PORTAL</span>
            <span class="pill-version">V2.7</span>
        </div>

        <h1>Sign Up InvenTrack</h1>
        <p class="auth-sub">Buat akun peminjam baru untuk mengakses katalog &amp; riwayat IT Centre.</p>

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

        <form method="POST" action="<?= e(baseUrl('signup.php')) ?>">
            <?php if (function_exists('getCsrfToken')): ?>
                <input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">
            <?php endif; ?>

            <div class="form-group">
                <label class="form-label" for="nama">Nama Lengkap</label>
                <input class="form-control" type="text" id="nama" name="nama"
                       value="<?= e($form['nama']) ?>" placeholder="Hanif Pratama" required>
            </div>

            <div class="form-grid-2">
                <div class="form-group">
                    <label class="form-label" for="username">Username</label>
                    <input class="form-control" type="text" id="username" name="username"
                           value="<?= e($form['username']) ?>" placeholder="hanif" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="nim">NIM / ID</label>
                    <input class="form-control" type="text" id="nim" name="nim"
                           value="<?= e($form['nim']) ?>" placeholder="24051204019">
                </div>
            </div>

            <div class="form-grid-2">
                <div class="form-group">
                    <label class="form-label" for="email">Email</label>
                    <input class="form-control" type="email" id="email" name="email"
                           value="<?= e($form['email']) ?>" placeholder="hanif@itcentre.ac.id" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="no_hp">No. HP / WA</label>
                    <input class="form-control" type="text" id="no_hp" name="no_hp"
                           value="<?= e($form['no_hp']) ?>" placeholder="081234567890">
                </div>
            </div>

            <div class="form-grid-2">
                <div class="form-group">
                    <label class="form-label" for="password">Password</label>
                    <input class="form-control" type="password" id="password" name="password"
                           placeholder="Minimal 6 karakter" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="confirm_password">Konfirmasi Password</label>
                    <input class="form-control" type="password" id="confirm_password" name="confirm_password"
                           placeholder="Ulangi password" required>
                </div>
            </div>

            <button type="submit" class="btn-submit">Daftar Akun</button>
        </form>

        <p class="auth-foot">
            Sudah punya akun? <a href="<?= e(baseUrl('login.php')) ?>">Login di sini</a>
        </p>
    </main>
</body>
</html>