<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';

require_role(['admin']);

$admin = current_user();
$id    = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));

$stmt = $pdo->prepare('SELECT id, nama, email, role, created_at, updated_at FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$target = $stmt->fetch();

if (!$target) {
    set_flash('danger', 'Pengguna tidak ditemukan.');
    redirect('admin/users.php');
}

$isSelf      = (int) $target['id'] === (int) $admin['id'];
$jumlahAdmin = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
$isLastAdmin = $target['role'] === 'admin' && $jumlahAdmin <= 1;
// Role dikunci jika mengedit akun sendiri (admin) atau target adalah admin terakhir
$roleDikunci = ($isSelf && $target['role'] === 'admin') || $isLastAdmin;

$errors = [];
$form   = ['nama' => $target['nama'], 'email' => $target['email'], 'role' => $target['role']];

if (is_post()) {
    verify_csrf_or_fail('admin/user_edit.php?id=' . $id);

    $form = [
        'nama'  => post_str('nama'),
        'email' => mb_strtolower(post_str('email')),
        'role'  => post_str('role'),
    ];
    $password = (string) ($_POST['password'] ?? '');
    $konfirm  = (string) ($_POST['password_confirmation'] ?? '');

    if (mb_strlen($form['nama']) < 3 || mb_strlen($form['nama']) > 100) {
        $errors['nama'] = 'Nama wajib diisi (3–100 karakter).';
    } elseif (!preg_match("/^[\p{L} .'-]+$/u", $form['nama'])) {
        $errors['nama'] = 'Nama hanya boleh berisi huruf, spasi, titik, apostrof, dan tanda hubung.';
    }

    if ($form['email'] === '' || !filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Masukkan alamat email yang valid.';
    } elseif (mb_strlen($form['email']) > 150) {
        $errors['email'] = 'Email maksimal 150 karakter.';
    } else {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?');
        $stmt->execute([$form['email'], $id]);
        if ((int) $stmt->fetchColumn() > 0) {
            $errors['email'] = 'Email sudah digunakan oleh pengguna lain.';
        }
    }

    if (!array_key_exists($form['role'], ROLES)) {
        $errors['role'] = 'Pilih role yang valid.';
    } elseif ($isSelf && $target['role'] === 'admin' && $form['role'] !== 'admin') {
        // Aturan 1: admin tidak boleh menurunkan role akunnya sendiri
        $errors['role'] = 'Anda tidak dapat menurunkan role akun Anda sendiri. Minta admin lain untuk melakukannya.';
    }

    // Password opsional: kosong = pertahankan hash lama
    if ($password !== '' || $konfirm !== '') {
        if (strlen($password) < 8) {
            $errors['password'] = 'Password baru minimal 8 karakter.';
        } elseif (strlen($password) > 72) {
            $errors['password'] = 'Password maksimal 72 karakter.';
        }
        if ($password !== $konfirm) {
            $errors['password_confirmation'] = 'Konfirmasi password tidak sama.';
        }
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // Kunci data target agar pengecekan konsisten saat ada admin lain yang mengubah bersamaan
            $stmt = $pdo->prepare('SELECT id, nama, email, role FROM users WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $lama = $stmt->fetch();

            if (!$lama) {
                $pdo->rollBack();
                set_flash('danger', 'Pengguna tidak ditemukan (mungkin sudah dihapus).');
                redirect('admin/users.php');
            }

            // Aturan 2: admin terakhir tidak boleh diturunkan rolenya
            if ($lama['role'] === 'admin' && $form['role'] !== 'admin') {
                $stmt = $pdo->query("SELECT id FROM users WHERE role = 'admin' FOR UPDATE");
                if (count($stmt->fetchAll()) <= 1) {
                    $pdo->rollBack();
                    $errors['role'] = 'Role tidak dapat diubah karena ini adalah satu-satunya akun admin. Tambahkan admin lain terlebih dahulu.';
                }
            }

            if (empty($errors)) {
                $perubahan = [];
                if ($lama['nama'] !== $form['nama']) {
                    $perubahan[] = 'nama "' . $lama['nama'] . '" → "' . $form['nama'] . '"';
                }
                if ($lama['email'] !== $form['email']) {
                    $perubahan[] = 'email ' . $lama['email'] . ' → ' . $form['email'];
                }
                if ($lama['role'] !== $form['role']) {
                    $perubahan[] = 'role ' . $lama['role'] . ' → ' . $form['role'];
                }

                if ($password !== '') {
                    $stmt = $pdo->prepare('UPDATE users SET nama = ?, email = ?, role = ?, password = ?, updated_at = NOW() WHERE id = ?');
                    $stmt->execute([$form['nama'], $form['email'], $form['role'], password_hash($password, PASSWORD_DEFAULT), $id]);
                    $perubahan[] = 'password diganti';
                } else {
                    $stmt = $pdo->prepare('UPDATE users SET nama = ?, email = ?, role = ?, updated_at = NOW() WHERE id = ?');
                    $stmt->execute([$form['nama'], $form['email'], $form['role'], $id]);
                }

                if (empty($perubahan)) {
                    $pdo->rollBack();
                    set_flash('info', 'Tidak ada perubahan pada data pengguna ' . $lama['nama'] . '.');
                    redirect('admin/user_edit.php?id=' . $id);
                }

                catat_log(
                    $pdo,
                    (int) $admin['id'],
                    'Ubah Pengguna',
                    'Mengubah pengguna #' . $id . ' (' . $lama['email'] . '): ' . implode('; ', $perubahan) . '.'
                );

                $pdo->commit();

                $pesan = 'Data pengguna ' . $form['nama'] . ' berhasil diperbarui.';
                if ($lama['role'] !== $form['role']) {
                    $pesan .= ' Role baru (' . role_label($form['role']) . ') langsung berlaku tanpa perlu logout.';
                }
                set_flash('success', $pesan);
                redirect('admin/users.php');
            }
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($ex->getCode() === '23000') {
                $errors['email'] = 'Email sudah digunakan oleh pengguna lain.';
            } else {
                $errors['umum'] = 'Gagal menyimpan perubahan pengguna. Silakan coba lagi.';
            }
        }
    }
}

// Info tambahan untuk akun siswa
$infoSiswa = null;
if ($target['role'] === 'siswa') {
    $stmt = $pdo->prepare(
        'SELECT s.nisn, s.foto, p.no_pendaftaran, p.status_verifikasi
         FROM siswa s LEFT JOIN pendaftaran p ON p.siswa_id = s.id
         WHERE s.user_id = ? LIMIT 1'
    );
    $stmt->execute([$id]);
    $infoSiswa = $stmt->fetch() ?: null;
}

$pageTitle = 'Edit Pengguna';
require_once __DIR__ . '/../includes/header.php';

$invalid  = static fn (string $f): string => isset($errors[$f]) ? 'is-invalid' : '';
$feedback = static fn (string $f): string => isset($errors[$f]) ? '<div class="invalid-feedback">' . e($errors[$f]) . '</div>' : '';
?>

<div class="container py-4">
    <div class="page-header mb-4">
        <div>
            <h3 class="fw-bold mb-1"><i class="bi bi-pencil-square me-2 text-primary"></i>Edit Pengguna #<?= (int) $target['id'] ?></h3>
            <p class="text-muted mb-0"><?= e($target['nama']) ?> &middot; <?= e($target['email']) ?> &middot; <?= role_badge($target['role']) ?></p>
        </div>
        <a href="<?= e(url('admin/users.php')) ?>" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
    </div>

    <div class="row g-4">
        <div class="col-lg-8">
            <?php if (isset($errors['umum'])): ?>
                <div class="alert alert-danger"><?= e($errors['umum']) ?></div>
            <?php endif; ?>

            <div class="card card-soft">
                <div class="card-body p-4">
                    <form method="post" action="<?= e(url('admin/user_edit.php?id=' . (int) $target['id'])) ?>" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int) $target['id'] ?>">

                        <h6 class="form-section-title">Data Akun</h6>
                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label for="nama" class="form-label">Nama <span class="text-danger">*</span></label>
                                <input type="text" id="nama" name="nama" maxlength="100" required
                                       class="form-control <?= $invalid('nama') ?>" value="<?= e($form['nama']) ?>">
                                <?= $feedback('nama') ?>
                            </div>
                            <div class="col-md-6">
                                <label for="email" class="form-label">Email <span class="text-danger">*</span></label>
                                <input type="email" id="email" name="email" maxlength="150" required
                                       class="form-control <?= $invalid('email') ?>" value="<?= e($form['email']) ?>">
                                <?= $feedback('email') ?>
                            </div>
                            <div class="col-md-6">
                                <label for="role" class="form-label">Role <span class="text-danger">*</span></label>
                                <?php if ($roleDikunci): ?>
                                    <select id="role" class="form-select <?= $invalid('role') ?>" disabled>
                                        <option><?= e(role_label($target['role'])) ?></option>
                                    </select>
                                    <input type="hidden" name="role" value="<?= e($target['role']) ?>">
                                    <div class="form-text text-warning-emphasis">
                                        <i class="bi bi-lock-fill me-1"></i>
                                        <?= $isSelf ? 'Anda tidak dapat menurunkan role akun Anda sendiri.' : 'Ini satu-satunya admin, role tidak dapat diturunkan.' ?>
                                    </div>
                                <?php else: ?>
                                    <select id="role" name="role" class="form-select <?= $invalid('role') ?>" required>
                                        <?php foreach (ROLES as $roleKey => $roleName): ?>
                                            <option value="<?= e($roleKey) ?>" <?= $form['role'] === $roleKey ? 'selected' : '' ?>><?= e($roleName) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php endif; ?>
                                <?= $feedback('role') ?>
                            </div>
                        </div>

                        <h6 class="form-section-title">Ganti Password <small class="text-muted text-lowercase fw-normal">(opsional)</small></h6>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="password" class="form-label">Password Baru</label>
                                <div class="input-group has-validation">
                                    <input type="password" id="password" name="password" maxlength="72"
                                           class="form-control <?= $invalid('password') ?>" placeholder="Kosongkan jika tidak diganti" autocomplete="new-password">
                                    <button class="btn btn-outline-secondary" type="button" data-toggle-password="#password" aria-label="Tampilkan password"><i class="bi bi-eye"></i></button>
                                    <?= $feedback('password') ?>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label for="password_confirmation" class="form-label">Konfirmasi Password Baru</label>
                                <input type="password" id="password_confirmation" name="password_confirmation" maxlength="72"
                                       class="form-control <?= $invalid('password_confirmation') ?>" placeholder="Ulangi password baru" autocomplete="new-password">
                                <?= $feedback('password_confirmation') ?>
                            </div>
                        </div>
                        <small class="text-muted d-block mt-2"><i class="bi bi-info-circle me-1"></i>Jika kolom password dikosongkan, password lama tetap digunakan.</small>

                        <div class="d-flex justify-content-end gap-2 mt-4">
                            <a href="<?= e(url('admin/users.php')) ?>" class="btn btn-light">Batal</a>
                            <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save me-1"></i>Simpan Perubahan</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card card-soft mb-4">
                <div class="card-header bg-transparent border-0 pt-4 px-4"><h6 class="fw-bold mb-0"><i class="bi bi-info-circle me-2 text-primary"></i>Informasi Akun</h6></div>
                <div class="card-body px-4 pb-4">
                    <table class="table table-sm table-borderless detail-table mb-0">
                        <tr><th>ID</th><td class="font-monospace">#<?= (int) $target['id'] ?></td></tr>
                        <tr><th>Role</th><td><?= role_badge($target['role']) ?></td></tr>
                        <tr><th>Dibuat</th><td><?= e(format_tanggal($target['created_at'], true)) ?></td></tr>
                        <tr><th>Diperbarui</th><td><?= e(format_tanggal($target['updated_at'], true)) ?></td></tr>
                    </table>
                </div>
            </div>

            <?php if ($target['role'] === 'siswa'): ?>
                <div class="card card-soft">
                    <div class="card-header bg-transparent border-0 pt-4 px-4"><h6 class="fw-bold mb-0"><i class="bi bi-mortarboard me-2 text-primary"></i>Data Calon Siswa</h6></div>
                    <div class="card-body px-4 pb-4">
                        <?php if ($infoSiswa === null): ?>
                            <p class="text-muted small mb-0">Biodata belum diisi.</p>
                        <?php else: ?>
                            <div class="d-flex gap-3 align-items-start">
                                <?= foto_html($infoSiswa['foto'], (string) $target['nama'], 60, 80) ?>
                                <div class="small">
                                    <div>NISN: <span class="font-monospace"><?= e($infoSiswa['nisn']) ?></span></div>
                                    <div>No. Daftar: <span class="font-monospace"><?= e($infoSiswa['no_pendaftaran'] ?? '-') ?></span></div>
                                    <?php if ($infoSiswa['status_verifikasi']): ?><div class="mt-1"><?= status_badge($infoSiswa['status_verifikasi']) ?></div><?php endif; ?>
                                </div>
                            </div>
                            <a href="<?= e(url('admin/siswa.php?id=' . (int) $target['id'])) ?>" class="btn btn-sm btn-outline-primary mt-3">Lihat Detail Siswa</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
