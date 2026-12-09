<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';

require_guest();

$errors = [];
$old    = ['nama' => '', 'email' => ''];

if (is_post()) {
    verify_csrf_or_fail('auth/register.php');

    $nama     = post_str('nama');
    $email    = mb_strtolower(post_str('email'));
    $password = (string) ($_POST['password'] ?? '');
    $konfirm  = (string) ($_POST['password_confirmation'] ?? '');
    $old      = ['nama' => $nama, 'email' => $email];

    if ($nama === '' || mb_strlen($nama) < 3) {
        $errors['nama'] = 'Nama wajib diisi minimal 3 karakter.';
    } elseif (mb_strlen($nama) > 100) {
        $errors['nama'] = 'Nama maksimal 100 karakter.';
    } elseif (!preg_match("/^[\p{L} .'-]+$/u", $nama)) {
        $errors['nama'] = 'Nama hanya boleh berisi huruf, spasi, titik, apostrof, dan tanda hubung.';
    }

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Masukkan alamat email yang valid.';
    } elseif (mb_strlen($email) > 150) {
        $errors['email'] = 'Email maksimal 150 karakter.';
    } else {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
        $stmt->execute([$email]);
        if ((int) $stmt->fetchColumn() > 0) {
            $errors['email'] = 'Email sudah terdaftar. Silakan gunakan email lain atau login.';
        }
    }

    if (strlen($password) < 8) {
        $errors['password'] = 'Password minimal 8 karakter.';
    } elseif (strlen($password) > 72) {
        $errors['password'] = 'Password maksimal 72 karakter.';
    }

    if ($password !== $konfirm) {
        $errors['password_confirmation'] = 'Konfirmasi password tidak sama.';
    }

    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare("INSERT INTO users (nama, email, password, role, created_at) VALUES (?, ?, ?, 'siswa', NOW())");
            $stmt->execute([$nama, $email, password_hash($password, PASSWORD_DEFAULT)]);
            catat_log($pdo, (int) $pdo->lastInsertId(), 'Registrasi Akun', 'Registrasi akun calon siswa ' . $email . '.');
            set_flash('success', 'Registrasi berhasil! Silakan login menggunakan email dan password Anda.');
            redirect('auth/login.php');
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                $errors['email'] = 'Email sudah terdaftar. Silakan gunakan email lain atau login.';
            } else {
                $errors['umum'] = 'Terjadi kesalahan saat menyimpan data. Silakan coba lagi.';
            }
        }
    }
}

$pageTitle = 'Registrasi Akun';
$bodyClass = 'auth-page';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6 col-xl-5">
            <div class="card auth-card border-0">
                <div class="card-body p-4 p-md-5">
                    <div class="text-center mb-4">
                        <div class="auth-icon mx-auto mb-3"><i class="bi bi-person-plus"></i></div>
                        <h3 class="fw-bold mb-1">Buat Akun Calon Siswa</h3>
                        <p class="text-muted small mb-0">Daftarkan akun untuk memulai proses PPDB <?= e(SCHOOL_NAME) ?>.</p>
                    </div>

                    <?php if (isset($errors['umum'])): ?>
                        <div class="alert alert-danger"><?= e($errors['umum']) ?></div>
                    <?php endif; ?>

                    <form method="post" action="<?= e(url('auth/register.php')) ?>" novalidate>
                        <?= csrf_field() ?>

                        <div class="mb-3">
                            <label for="nama" class="form-label">Nama Lengkap</label>
                            <div class="input-group has-validation">
                                <span class="input-group-text"><i class="bi bi-person"></i></span>
                                <input type="text" id="nama" name="nama" maxlength="100" required autofocus
                                       class="form-control <?= isset($errors['nama']) ? 'is-invalid' : '' ?>"
                                       value="<?= e($old['nama']) ?>" placeholder="Nama sesuai akta kelahiran">
                                <?php if (isset($errors['nama'])): ?><div class="invalid-feedback"><?= e($errors['nama']) ?></div><?php endif; ?>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="email" class="form-label">Email</label>
                            <div class="input-group has-validation">
                                <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                                <input type="email" id="email" name="email" maxlength="150" required
                                       class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                                       value="<?= e($old['email']) ?>" placeholder="nama@email.com">
                                <?php if (isset($errors['email'])): ?><div class="invalid-feedback"><?= e($errors['email']) ?></div><?php endif; ?>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="password" class="form-label">Password</label>
                            <div class="input-group has-validation">
                                <span class="input-group-text"><i class="bi bi-lock"></i></span>
                                <input type="password" id="password" name="password" minlength="8" maxlength="72" required
                                       class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>"
                                       placeholder="Minimal 8 karakter" autocomplete="new-password">
                                <button class="btn btn-outline-secondary" type="button" data-toggle-password="#password" aria-label="Tampilkan password"><i class="bi bi-eye"></i></button>
                                <?php if (isset($errors['password'])): ?><div class="invalid-feedback"><?= e($errors['password']) ?></div><?php endif; ?>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label for="password_confirmation" class="form-label">Konfirmasi Password</label>
                            <div class="input-group has-validation">
                                <span class="input-group-text"><i class="bi bi-shield-lock"></i></span>
                                <input type="password" id="password_confirmation" name="password_confirmation" minlength="8" maxlength="72" required
                                       class="form-control <?= isset($errors['password_confirmation']) ? 'is-invalid' : '' ?>"
                                       placeholder="Ulangi password" autocomplete="new-password">
                                <?php if (isset($errors['password_confirmation'])): ?><div class="invalid-feedback"><?= e($errors['password_confirmation']) ?></div><?php endif; ?>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                            <i class="bi bi-person-check me-1"></i>Daftar Akun
                        </button>
                    </form>

                    <p class="text-center small text-muted mt-4 mb-0">
                        Sudah punya akun? <a href="<?= e(url('auth/login.php')) ?>" class="fw-semibold">Login di sini</a>
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
