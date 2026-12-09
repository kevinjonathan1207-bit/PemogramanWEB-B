<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';

require_guest();

$error    = '';
$oldEmail = '';

if (is_post()) {
    verify_csrf_or_fail('auth/login.php');

    $email    = mb_strtolower(post_str('email'));
    $password = (string) ($_POST['password'] ?? '');
    $oldEmail = $email;

    // Pembatasan percobaan login sederhana (per sesi)
    $attempts  = (int) ($_SESSION['login_attempts'] ?? 0);
    $lockUntil = (int) ($_SESSION['login_lock_until'] ?? 0);

    if ($lockUntil > time()) {
        $error = 'Terlalu banyak percobaan login gagal. Coba lagi dalam ' . ($lockUntil - time()) . ' detik.';
    } elseif ($email === '' || $password === '') {
        $error = 'Email dan password wajib diisi.';
    } else {
        $stmt = $pdo->prepare('SELECT id, nama, email, password, role FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            // Perbarui hash jika algoritma default PHP berubah
            if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                $upd = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
                $upd->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
            }

            session_regenerate_id(true);
            unset($_SESSION['login_attempts'], $_SESSION['login_lock_until'], $_SESSION['user']);
            // Session hanya menyimpan user_id; nama & role selalu dibaca ulang dari database (lihat current_user())
            $_SESSION['user_id']    = (int) $user['id'];
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            catat_log($pdo, (int) $user['id'], 'Login', 'Login berhasil sebagai ' . role_label($user['role']) . '.');

            set_flash('success', 'Selamat datang, ' . $user['nama'] . '!');
            redirect(halaman_awal($user['role']));
        }

        // Catat login gagal hanya untuk akun yang terdaftar (email tak dikenal tidak dicatat)
        if ($user) {
            catat_log($pdo, (int) $user['id'], 'Login Gagal', 'Percobaan login dengan password salah.');
        }

        $attempts++;
        $_SESSION['login_attempts'] = $attempts;
        if ($attempts >= 5) {
            $_SESSION['login_lock_until'] = time() + 60;
            $_SESSION['login_attempts']   = 0;
            $error = 'Terlalu banyak percobaan login gagal. Silakan tunggu 60 detik.';
        } else {
            $error = 'Email atau password salah.';
        }
    }
}

$pageTitle = 'Login';
$bodyClass = 'auth-page';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6 col-xl-5">
            <div class="card auth-card border-0">
                <div class="card-body p-4 p-md-5">
                    <div class="text-center mb-4">
                        <div class="auth-icon mx-auto mb-3"><i class="bi bi-box-arrow-in-right"></i></div>
                        <h3 class="fw-bold mb-1">Login PPDB</h3>
                        <p class="text-muted small mb-0">Masuk untuk melanjutkan pendaftaran atau mengelola PPDB.</p>
                    </div>

                    <?php if ($error !== ''): ?>
                        <div class="alert alert-danger d-flex gap-2"><i class="bi bi-x-octagon-fill"></i><div><?= e($error) ?></div></div>
                    <?php endif; ?>

                    <form method="post" action="<?= e(url('auth/login.php')) ?>" novalidate>
                        <?= csrf_field() ?>
                        <div class="mb-3">
                            <label for="email" class="form-label">Email</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                                <input type="email" id="email" name="email" class="form-control" required autofocus
                                       value="<?= e($oldEmail) ?>" placeholder="nama@email.com" autocomplete="username">
                            </div>
                        </div>
                        <div class="mb-4">
                            <label for="password" class="form-label">Password</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-lock"></i></span>
                                <input type="password" id="password" name="password" class="form-control" required
                                       placeholder="Password Anda" autocomplete="current-password">
                                <button class="btn btn-outline-secondary" type="button" data-toggle-password="#password" aria-label="Tampilkan password"><i class="bi bi-eye"></i></button>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                            <i class="bi bi-box-arrow-in-right me-1"></i>Login
                        </button>
                    </form>

                    <p class="text-center small text-muted mt-4 mb-3">
                        Belum punya akun? <a href="<?= e(url('auth/register.php')) ?>" class="fw-semibold">Daftar sekarang</a>
                    </p>

                    <div class="demo-box small">
                        <div class="fw-semibold mb-1"><i class="bi bi-info-circle me-1"></i>Akun demo (password: <code>password123</code>)</div>
                        <div>Admin: <code>admin@smknusantara.sch.id</code></div>
                        <div>Panitia: <code>panitia@smknusantara.sch.id</code></div>
                        <div>Verifikator: <code>verifikator@smknusantara.sch.id</code></div>
                        <div>Siswa: <code>budi@siswa.com</code> / <code>siti@siswa.com</code></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
