<?php
/**
 * LaundryCrafty - Halaman Login
 * - Verifikasi password dengan password_verify()
 * - Pembatasan percobaan gagal (per alamat IP, disimpan di folder temp)
 */

require_once __DIR__ . '/../config/app.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

/* ---------- Pembatasan percobaan login ---------- */
function login_throttle_file(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

    return rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'laundrycrafty_login_' . sha1($ip) . '.json';
}

function login_throttle_read(): array
{
    $default = ['attempts' => 0, 'locked_until' => 0];
    $file    = login_throttle_file();

    if (!is_file($file)) {
        return $default;
    }

    $data = json_decode((string) @file_get_contents($file), true);

    return is_array($data) ? array_merge($default, $data) : $default;
}

function login_throttle_write(array $data): void
{
    @file_put_contents(login_throttle_file(), json_encode($data), LOCK_EX);
}

function login_throttle_reset(): void
{
    $file = login_throttle_file();
    if (is_file($file)) {
        @unlink($file);
    }
}

$throttle = login_throttle_read();

// Penguncian sudah lewat -> reset
if ($throttle['locked_until'] > 0 && $throttle['locked_until'] <= time()) {
    login_throttle_reset();
    $throttle = ['attempts' => 0, 'locked_until' => 0];
}

$error    = '';
$username = '';
$lockedRemaining = max(0, (int) $throttle['locked_until'] - time());

if (is_post()) {
    $username = post('username');
    $password = $_POST['password'] ?? '';
    $password = is_string($password) ? $password : '';

    if (!verify_csrf()) {
        $error = 'Token keamanan tidak valid. Muat ulang halaman lalu coba lagi.';
    } elseif ($lockedRemaining > 0) {
        $error = 'Terlalu banyak percobaan gagal. Coba lagi dalam ' . ceil($lockedRemaining / 60) . ' menit.';
    } elseif ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } elseif (mb_strlen($username) > 50 || strlen($password) > 255) {
        $error = 'Username atau password salah.';
    } else {
        $user = db_one('SELECT id_user, username, password, role FROM `user` WHERE username = :username LIMIT 1', ['username' => $username]);

        // Hash dummy agar waktu respons sama meskipun username tidak ditemukan
        $hash  = $user['password'] ?? '$2y$10$KdLgbFxKiodSCJ4g1uEqregd96wLwyRDMgFjkbykYtqqtX20/strG';
        $valid = password_verify($password, $hash) && $user !== null && in_array($user['role'], ROLE_LIST, true);

        if ($valid) {
            login_throttle_reset();

            if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                db_execute('UPDATE `user` SET password = :password WHERE id_user = :id', [
                    'password' => password_hash($password, PASSWORD_DEFAULT),
                    'id'       => (int) $user['id_user'],
                ]);
            }

            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id_user'  => (int) $user['id_user'],
                'username' => $user['username'],
                'role'     => $user['role'],
            ];
            $_SESSION['last_activity'] = time();
            $_SESSION['csrf_token']    = bin2hex(random_bytes(32));

            set_flash('success', 'Selamat datang, ' . $user['username'] . '! Anda login sebagai ' . $user['role'] . '.');
            redirect('dashboard.php');
        }

        $throttle['attempts']++;
        if ($throttle['attempts'] >= LOGIN_MAX_ATTEMPTS) {
            $throttle['locked_until'] = time() + LOGIN_LOCK_SECONDS;
            $lockedRemaining          = LOGIN_LOCK_SECONDS;
            $error = 'Terlalu banyak percobaan gagal. Login dikunci selama ' . (LOGIN_LOCK_SECONDS / 60) . ' menit.';
        } else {
            $sisa  = LOGIN_MAX_ATTEMPTS - $throttle['attempts'];
            $error = 'Username atau password salah. Sisa percobaan: ' . $sisa . '.';
        }
        login_throttle_write($throttle);
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login | <?= e(APP_NAME) ?></title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3E%3Ccircle cx='8' cy='8' r='8' fill='%230d6efd'/%3E%3Ccircle cx='8' cy='8.5' r='4' fill='%23fff'/%3E%3C/svg%3E">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
</head>
<body class="login-body">
<main class="login-wrapper">
    <div class="card login-card border-0 shadow-lg">
        <div class="row g-0">
            <div class="col-md-5 login-side d-none d-md-flex">
                <div>
                    <span class="brand-icon brand-icon-lg mb-3"><i class="bi bi-droplet-half"></i></span>
                    <h2 class="h4 fw-bold mb-2"><?= e(APP_NAME) ?></h2>
                    <p class="mb-4 text-white text-opacity-75"><?= e(APP_TAGLINE) ?></p>
                    <ul class="list-unstyled small mb-0 login-features">
                        <li><i class="bi bi-check2-circle"></i> Data pelanggan &amp; layanan</li>
                        <li><i class="bi bi-check2-circle"></i> Transaksi &amp; cetak nota</li>
                        <li><i class="bi bi-check2-circle"></i> Laporan keuangan</li>
                    </ul>
                </div>
            </div>
            <div class="col-md-7">
                <div class="card-body p-4 p-lg-5">
                    <div class="d-md-none text-center mb-3">
                        <span class="brand-icon brand-icon-lg"><i class="bi bi-droplet-half"></i></span>
                        <h2 class="h5 fw-bold mt-2 mb-0"><?= e(APP_NAME) ?></h2>
                    </div>
                    <h1 class="h4 fw-bold mb-1">Masuk</h1>
                    <p class="text-secondary mb-4">Silakan login untuk melanjutkan.</p>

                    <?= render_flashes() ?>

                    <?php if ($error !== ''): ?>
                        <div class="alert alert-danger d-flex align-items-center gap-2" role="alert">
                            <i class="bi bi-exclamation-octagon-fill"></i>
                            <div><?= e($error) ?></div>
                        </div>
                    <?php endif; ?>

                    <form method="post" action="<?= e(url('auth/login.php')) ?>" class="needs-validation" novalidate autocomplete="off">
                        <?= csrf_field() ?>
                        <div class="mb-3">
                            <label for="username" class="form-label">Username</label>
                            <div class="input-group has-validation">
                                <span class="input-group-text"><i class="bi bi-person"></i></span>
                                <input type="text" class="form-control" id="username" name="username" value="<?= e($username) ?>" maxlength="50" required autofocus <?= $lockedRemaining > 0 ? 'disabled' : '' ?>>
                                <div class="invalid-feedback">Username wajib diisi.</div>
                            </div>
                        </div>
                        <div class="mb-4">
                            <label for="password" class="form-label">Password</label>
                            <div class="input-group has-validation">
                                <span class="input-group-text"><i class="bi bi-lock"></i></span>
                                <input type="password" class="form-control" id="password" name="password" maxlength="255" required <?= $lockedRemaining > 0 ? 'disabled' : '' ?>>
                                <button class="btn btn-outline-secondary" type="button" data-toggle-password="#password" aria-label="Tampilkan password"><i class="bi bi-eye"></i></button>
                                <div class="invalid-feedback">Password wajib diisi.</div>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary w-100 py-2" <?= $lockedRemaining > 0 ? 'disabled' : '' ?>>
                            <i class="bi bi-box-arrow-in-right me-1"></i> Login
                        </button>
                    </form>

                    <div class="alert alert-light border small mt-4 mb-0">
                        <div class="fw-semibold mb-1"><i class="bi bi-info-circle me-1"></i>Akun uji coba</div>
                        <div>Admin: <code>admin</code> / <code>password123</code></div>
                        <div>Kasir: <code>kasir</code> / <code>password123</code></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
