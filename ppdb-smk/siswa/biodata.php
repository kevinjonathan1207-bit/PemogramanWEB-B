<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';

require_role('siswa');

$user        = current_user();
$siswa       = get_siswa_by_user($pdo, (int) $user['id']);
$pendaftaran = $siswa ? get_pendaftaran_by_siswa($pdo, (int) $siswa['id']) : null;

// Biodata dikunci jika pendaftaran sudah diverifikasi / sudah ada hasil seleksi
$locked = $pendaftaran !== null
    && ($pendaftaran['status_verifikasi'] === 'Diverifikasi' || $pendaftaran['hasil_seleksi'] !== 'Belum Ditentukan');

$data = [
    'nisn'          => $siswa['nisn'] ?? '',
    'nama_lengkap'  => $siswa['nama_lengkap'] ?? $user['nama'],
    'jenis_kelamin' => $siswa['jenis_kelamin'] ?? '',
    'tempat_lahir'  => $siswa['tempat_lahir'] ?? '',
    'tanggal_lahir' => $siswa['tanggal_lahir'] ?? '',
    'alamat'        => $siswa['alamat'] ?? '',
    'asal_sekolah'  => $siswa['asal_sekolah'] ?? '',
    'no_hp'         => $siswa['no_hp'] ?? '',
];
$errors = [];

if (is_post()) {
    verify_csrf_or_fail('siswa/biodata.php');

    if ($locked) {
        set_flash('warning', 'Biodata tidak dapat diubah karena pendaftaran Anda sudah diverifikasi panitia.');
        redirect('siswa/biodata.php');
    }

    foreach (array_keys($data) as $field) {
        $data[$field] = post_str($field);
    }
    $data['no_hp'] = preg_replace('/[\s\-]/', '', $data['no_hp']) ?? '';

    // Validasi
    if (!preg_match('/^\d{10}$/', $data['nisn'])) {
        $errors['nisn'] = 'NISN harus terdiri dari 10 digit angka.';
    } else {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM siswa WHERE nisn = ? AND user_id <> ?');
        $stmt->execute([$data['nisn'], (int) $user['id']]);
        if ((int) $stmt->fetchColumn() > 0) {
            $errors['nisn'] = 'NISN sudah digunakan oleh pendaftar lain.';
        }
    }

    if (mb_strlen($data['nama_lengkap']) < 3 || mb_strlen($data['nama_lengkap']) > 150) {
        $errors['nama_lengkap'] = 'Nama lengkap wajib diisi (3–150 karakter).';
    } elseif (!preg_match("/^[\p{L} .'-]+$/u", $data['nama_lengkap'])) {
        $errors['nama_lengkap'] = 'Nama hanya boleh berisi huruf, spasi, titik, apostrof, dan tanda hubung.';
    }

    if (!in_array($data['jenis_kelamin'], ['Laki-laki', 'Perempuan'], true)) {
        $errors['jenis_kelamin'] = 'Pilih jenis kelamin.';
    }

    if ($data['tempat_lahir'] === '' || mb_strlen($data['tempat_lahir']) > 100) {
        $errors['tempat_lahir'] = 'Tempat lahir wajib diisi (maks. 100 karakter).';
    }

    $tgl = DateTime::createFromFormat('!Y-m-d', $data['tanggal_lahir']);
    if (!$tgl || $tgl->format('Y-m-d') !== $data['tanggal_lahir']) {
        $errors['tanggal_lahir'] = 'Tanggal lahir tidak valid.';
    } else {
        $umur = $tgl->diff(new DateTime('today'))->y;
        if ($tgl > new DateTime('today')) {
            $errors['tanggal_lahir'] = 'Tanggal lahir tidak boleh di masa depan.';
        } elseif ($umur < 12 || $umur > 21) {
            $errors['tanggal_lahir'] = 'Usia calon siswa harus antara 12 sampai 21 tahun.';
        }
    }

    if (mb_strlen($data['alamat']) < 10) {
        $errors['alamat'] = 'Alamat wajib diisi lengkap (minimal 10 karakter).';
    } elseif (mb_strlen($data['alamat']) > 500) {
        $errors['alamat'] = 'Alamat maksimal 500 karakter.';
    }

    if ($data['asal_sekolah'] === '' || mb_strlen($data['asal_sekolah']) > 150) {
        $errors['asal_sekolah'] = 'Asal sekolah wajib diisi (maks. 150 karakter).';
    }

    if (!preg_match('/^(\+62|62|0)8\d{8,12}$/', $data['no_hp'])) {
        $errors['no_hp'] = 'Nomor HP tidak valid. Contoh: 081234567890.';
    }

    if (empty($errors)) {
        try {
            if ($siswa) {
                $stmt = $pdo->prepare(
                    'UPDATE siswa SET nisn = ?, nama_lengkap = ?, jenis_kelamin = ?, tempat_lahir = ?, tanggal_lahir = ?,
                            alamat = ?, asal_sekolah = ?, no_hp = ?, updated_at = NOW()
                     WHERE user_id = ?'
                );
                $stmt->execute([
                    $data['nisn'], $data['nama_lengkap'], $data['jenis_kelamin'], $data['tempat_lahir'],
                    $data['tanggal_lahir'], $data['alamat'], $data['asal_sekolah'], $data['no_hp'], (int) $user['id'],
                ]);
                set_flash('success', 'Biodata berhasil diperbarui.');
                redirect('siswa/biodata.php');
            }

            $stmt = $pdo->prepare(
                'INSERT INTO siswa (user_id, nisn, nama_lengkap, jenis_kelamin, tempat_lahir, tanggal_lahir, alamat, asal_sekolah, no_hp, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
            );
            $stmt->execute([
                (int) $user['id'], $data['nisn'], $data['nama_lengkap'], $data['jenis_kelamin'], $data['tempat_lahir'],
                $data['tanggal_lahir'], $data['alamat'], $data['asal_sekolah'], $data['no_hp'],
            ]);
            set_flash('success', 'Biodata berhasil disimpan. Langkah berikutnya: pilih jurusan.');
            redirect('siswa/pendaftaran.php');
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                $errors['nisn'] = 'NISN sudah digunakan oleh pendaftar lain.';
            } else {
                $errors['umum'] = 'Terjadi kesalahan saat menyimpan biodata. Silakan coba lagi.';
            }
        }
    }
}

$pageTitle = 'Biodata Siswa';
require_once __DIR__ . '/../includes/header.php';

/** Helper kecil untuk kelas & pesan error field. */
$invalid  = static fn (string $f): string => isset($errors[$f]) ? 'is-invalid' : '';
$feedback = static fn (string $f): string => isset($errors[$f]) ? '<div class="invalid-feedback">' . e($errors[$f]) . '</div>' : '';
$disabled = $locked ? 'disabled' : '';
?>

<div class="container py-4">
    <div class="page-header mb-4">
        <div>
            <h3 class="fw-bold mb-1"><i class="bi bi-person-vcard me-2 text-primary"></i>Biodata Calon Siswa</h3>
            <p class="text-muted mb-0"><?= $siswa ? 'Perbarui data diri Anda bila ada perubahan.' : 'Lengkapi data diri Anda sesuai dokumen resmi.' ?></p>
        </div>
        <?php if ($siswa): ?>
            <small class="text-muted">Terakhir diperbarui: <?= e(format_tanggal($siswa['updated_at'], true)) ?></small>
        <?php endif; ?>
    </div>

    <?php if ($locked): ?>
        <div class="alert alert-info d-flex gap-2"><i class="bi bi-lock-fill"></i>
            <div>Biodata dikunci karena pendaftaran Anda sudah diverifikasi panitia. Hubungi panitia PPDB jika terdapat kesalahan data.</div>
        </div>
    <?php endif; ?>

    <?php if (isset($errors['umum'])): ?>
        <div class="alert alert-danger"><?= e($errors['umum']) ?></div>
    <?php elseif (!empty($errors)): ?>
        <div class="alert alert-danger"><i class="bi bi-exclamation-triangle me-2"></i>Periksa kembali isian yang ditandai merah.</div>
    <?php endif; ?>

    <div class="card card-soft">
        <div class="card-body p-4">
            <form method="post" action="<?= e(url('siswa/biodata.php')) ?>" novalidate>
                <?= csrf_field() ?>
                <fieldset <?= $disabled ?>>
                    <h6 class="form-section-title">Identitas</h6>
                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <label for="nisn" class="form-label">NISN <span class="text-danger">*</span></label>
                            <input type="text" id="nisn" name="nisn" inputmode="numeric" maxlength="10" pattern="\d{10}" required
                                   class="form-control font-monospace <?= $invalid('nisn') ?>" value="<?= e($data['nisn']) ?>" placeholder="10 digit">
                            <?= $feedback('nisn') ?>
                        </div>
                        <div class="col-md-8">
                            <label for="nama_lengkap" class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
                            <input type="text" id="nama_lengkap" name="nama_lengkap" maxlength="150" required
                                   class="form-control <?= $invalid('nama_lengkap') ?>" value="<?= e($data['nama_lengkap']) ?>">
                            <?= $feedback('nama_lengkap') ?>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label d-block">Jenis Kelamin <span class="text-danger">*</span></label>
                            <div class="btn-group w-100 <?= isset($errors['jenis_kelamin']) ? 'is-invalid' : '' ?>" role="group">
                                <input type="radio" class="btn-check" name="jenis_kelamin" id="jk_l" value="Laki-laki" <?= $data['jenis_kelamin'] === 'Laki-laki' ? 'checked' : '' ?>>
                                <label class="btn btn-outline-primary" for="jk_l"><i class="bi bi-gender-male me-1"></i>Laki-laki</label>
                                <input type="radio" class="btn-check" name="jenis_kelamin" id="jk_p" value="Perempuan" <?= $data['jenis_kelamin'] === 'Perempuan' ? 'checked' : '' ?>>
                                <label class="btn btn-outline-primary" for="jk_p"><i class="bi bi-gender-female me-1"></i>Perempuan</label>
                            </div>
                            <?php if (isset($errors['jenis_kelamin'])): ?><div class="text-danger small mt-1"><?= e($errors['jenis_kelamin']) ?></div><?php endif; ?>
                        </div>
                        <div class="col-md-4">
                            <label for="tempat_lahir" class="form-label">Tempat Lahir <span class="text-danger">*</span></label>
                            <input type="text" id="tempat_lahir" name="tempat_lahir" maxlength="100" required
                                   class="form-control <?= $invalid('tempat_lahir') ?>" value="<?= e($data['tempat_lahir']) ?>">
                            <?= $feedback('tempat_lahir') ?>
                        </div>
                        <div class="col-md-4">
                            <label for="tanggal_lahir" class="form-label">Tanggal Lahir <span class="text-danger">*</span></label>
                            <input type="date" id="tanggal_lahir" name="tanggal_lahir" required max="<?= date('Y-m-d') ?>"
                                   class="form-control <?= $invalid('tanggal_lahir') ?>" value="<?= e($data['tanggal_lahir']) ?>">
                            <?= $feedback('tanggal_lahir') ?>
                        </div>
                    </div>

                    <h6 class="form-section-title">Kontak & Sekolah Asal</h6>
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="alamat" class="form-label">Alamat Lengkap <span class="text-danger">*</span></label>
                            <textarea id="alamat" name="alamat" rows="3" maxlength="500" required
                                      class="form-control <?= $invalid('alamat') ?>" placeholder="Nama jalan, RT/RW, kelurahan, kecamatan, kota/kabupaten"><?= e($data['alamat']) ?></textarea>
                            <?= $feedback('alamat') ?>
                        </div>
                        <div class="col-md-7">
                            <label for="asal_sekolah" class="form-label">Asal Sekolah (SMP/MTs) <span class="text-danger">*</span></label>
                            <input type="text" id="asal_sekolah" name="asal_sekolah" maxlength="150" required
                                   class="form-control <?= $invalid('asal_sekolah') ?>" value="<?= e($data['asal_sekolah']) ?>" placeholder="Contoh: SMP Negeri 1 Bandung">
                            <?= $feedback('asal_sekolah') ?>
                        </div>
                        <div class="col-md-5">
                            <label for="no_hp" class="form-label">No. HP / WhatsApp <span class="text-danger">*</span></label>
                            <input type="tel" id="no_hp" name="no_hp" maxlength="20" required
                                   class="form-control <?= $invalid('no_hp') ?>" value="<?= e($data['no_hp']) ?>" placeholder="081234567890">
                            <?= $feedback('no_hp') ?>
                        </div>
                    </div>

                    <?php if (!$locked): ?>
                        <div class="d-flex justify-content-end gap-2 mt-4">
                            <a href="<?= e(url('siswa/dashboard.php')) ?>" class="btn btn-light">Batal</a>
                            <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save me-1"></i>Simpan Biodata</button>
                        </div>
                    <?php endif; ?>
                </fieldset>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
