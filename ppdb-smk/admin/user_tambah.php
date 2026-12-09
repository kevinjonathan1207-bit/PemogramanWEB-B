<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';

require_role(['admin']);

$admin  = current_user();
$errors = [];
$form   = ['nama' => '', 'email' => '', 'role' => 'siswa'];

if (is_post()) {
    verify_csrf_or_fail('admin/user_tambah.php');

    $form = [
        'nama'  => post_str('nama'),
        'email' => mb_strtolower(post_str('email')),
        'role'  => post_str('role'),
    ];
    $password = (string) ($_POST['password'] ?? '');
    $konfirm  = (string) ($_POST['password_confirmation'] ?? '');

    // Validasi nama
    if (mb_strlen($form['nama']) < 3 || mb_strlen($form['nama']) > 100) {
        $errors['nama'] = 'Nama wajib diisi (3–100 karakter).';
    } elseif (!preg_match("/^[\p{L} .'-]+$/u", $form['nama'])) {
        $errors['nama'] = 'Nama hanya boleh berisi huruf, spasi, titik, apostrof, dan tanda hubung.';
    }

    // Validasi email (valid & unik)
    if ($form['email'] === '' || !filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Masukkan alamat email yang valid.';
    } elseif (mb_strlen($form['email']) > 150) {
        $errors['email'] = 'Email maksimal 150 karakter.';
    } else {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
        $stmt->execute([$form['email']]);
        if ((int) $stmt->fetchColumn() > 0) {
            $errors['email'] = 'Email sudah digunakan oleh pengguna lain.';
        }
    }

    // Validasi role
    if (!array_key_exists($form['role'], ROLES)) {
        $errors['role'] = 'Pilih role yang valid.';
    }

    // Validasi password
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
            $stmt = $pdo->prepare(
                'INSERT INTO users (nama, email, password, role, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())'
            );
            $stmt->execute([$form['nama'], $form['email'], password_hash($password, PASSWORD_DEFAULT), $form['role']]);
            $newId = (int) $pdo->lastInsertId();

            catat_log(
                $pdo,
                (int) $admin['id'],
                'Tambah Pengguna',
                'Menambahkan pengguna #' . $newId . ' ' . $form['nama'] . ' (' . $form['email'] . ') dengan role ' . $form['role'] . '.'
            );

            set_flash('success', 'Pengguna ' . $form['nama'] . ' berhasil ditambahkan sebagai ' . role_label($form['role']) . '.');
            redirect('admin/users.php');
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                $errors['email'] = 'Email sudah digunakan oleh pengguna lain.';
            } else {
                $errors['umum'] = 'Gagal menyimpan pengguna baru. Silakan coba lagi.';
            }
        }
    }
}

$deskripsiRole = [
    'admin'       => 'Mengelola seluruh sistem, jurusan, seleksi, dan akun pengguna.',
    'panitia'     => 'Memantau data pendaftar dan laporan (hanya baca).',
    'verifikator' => 'Memeriksa berkas dan mengubah status verifikasi pendaftar.',
    'siswa'       => 'Calon siswa: mengisi biodata, pas foto, pendaftaran, dan berkas sendiri.',
];

$pageTitle = 'Tambah Pengguna';
require_once __DIR__ . '/../includes/header.php';

$invalid  = static fn (string $f): string => isset($errors[$f]) ? 'is-invalid' : '';
$feedback = static fn (string $f): string => isset($errors[$f]) ? '<div class="invalid-feedback">' . e($errors[$f]) . '</div>' : '';
?>

<div class="container py-4">
    <div class="page-header mb-4">
        <div>
            <h3 class="fw-bold mb-1"><i class="bi bi-person-plus me-2 text-primary"></i>Tambah Pengguna</h3>
            <p class="text-muted mb-0">Buat akun baru untuk staf sekolah atau calon siswa.</p>
        </div>
        <a href="<?= e(url('admin/users.php')) ?>" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
    </div>

    <div class="row justify-content-center">
        <div class="col-lg-8">
            <?php if (isset($errors['umum'])): ?>
                <div class="alert alert-danger"><?= e($errors['umum']) ?></div>
            <?php endif; ?>

            <div class="card card-soft">
                <div class="card-body p-4">
                    <form method="post" action="<?= e(url('admin/user_tambah.php')) ?>" novalidate>
                        <?= csrf_field() ?>

                        <h6 class="form-section-title">Data Akun</h6>
                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label for="nama" class="form-label">Nama <span class="text-danger">*</span></label>
                                <input type="text" id="nama" name="nama" maxlength="100" required autofocus
                                       class="form-control <?= $invalid('nama') ?>" value="<?= e($form['nama']) ?>">
                                <?= $feedback('nama') ?>
                            </div>
                            <div class="col-md-6">
                                <label for="email" class="form-label">Email <span class="text-danger">*</span></label>
                                <input type="email" id="email" name="email" maxlength="150" required
                                       class="form-control <?= $invalid('email') ?>" value="<?= e($form['email']) ?>" placeholder="nama@email.com">
                                <?= $feedback('email') ?>
                            </div>
                        </div>

                        <h6 class="form-section-title">Role / Hak Akses</h6>
                        <div class="row g-2 mb-4">
                            <?php foreach (ROLES as $roleKey => $roleName): ?>
                                <div class="col-md-6">
                                    <input type="radio" class="btn-check" name="role" id="role_<?= e($roleKey) ?>" value="<?= e($roleKey) ?>"
                                           <?= $form['role'] === $roleKey ? 'checked' : '' ?>>
                                    <label class="role-option w-100" for="role_<?= e($roleKey) ?>">
                                        <span class="d-flex justify-content-between align-items-center mb-1">
                                            <?= role_badge($roleKey) ?>
                                            <i class="bi bi-check-circle-fill check-mark"></i>
                                        </span>
                                        <small class="text-muted d-block"><?= e($deskripsiRole[$roleKey]) ?></small>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                            <?php if (isset($errors['role'])): ?><div class="text-danger small"><?= e($errors['role']) ?></div><?php endif; ?>
                        </div>

                        <h6 class="form-section-title">Password</h6>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="password" class="form-label">Password <span class="text-danger">*</span></label>
                                <div class="input-group has-validation">
                                    <input type="password" id="password" name="password" minlength="8" maxlength="72" required
                                           class="form-control <?= $invalid('password') ?>" placeholder="Minimal 8 karakter" autocomplete="new-password">
                                    <button class="btn btn-outline-secondary" type="button" data-toggle-password="#password" aria-label="Tampilkan password"><i class="bi bi-eye"></i></button>
                                    <?= $feedback('password') ?>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label for="password_confirmation" class="form-label">Konfirmasi Password <span class="text-danger">*</span></label>
                                <input type="password" id="password_confirmation" name="password_confirmation" minlength="8" maxlength="72" required
                                       class="form-control <?= $invalid('password_confirmation') ?>" placeholder="Ulangi password" autocomplete="new-password">
                                <?= $feedback('password_confirmation') ?>
                            </div>
                        </div>

                        <div class="d-flex justify-content-end gap-2 mt-4">
                            <a href="<?= e(url('admin/users.php')) ?>" class="btn btn-light">Batal</a>
                            <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save me-1"></i>Simpan Pengguna</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
