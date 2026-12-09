<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';

require_role(['siswa']);

$user        = current_user();
$siswa       = get_siswa_by_user($pdo, (int) $user['id']);
$pendaftaran = $siswa ? get_pendaftaran_by_siswa($pdo, (int) $siswa['id']) : null;

// Biodata dikunci jika pendaftaran sudah diverifikasi / sudah ada hasil seleksi
$locked = $pendaftaran !== null
    && ($pendaftaran['status_verifikasi'] === 'Diverifikasi' || $pendaftaran['hasil_seleksi'] !== 'Belum Ditentukan');

$fotoLama = $siswa['foto'] ?? null;

$data = [
    'nisn'          => $siswa['nisn'] ?? '',
    'nama_lengkap'  => $siswa['nama_lengkap'] ?? $user['nama'],
    'jenis_kelamin' => $siswa['jenis_kelamin'] ?? '',
    'tempat_lahir'  => $siswa['tempat_lahir'] ?? '',
    'tanggal_lahir' => $siswa['tanggal_lahir'] ?? '',
    'alamat'        => $siswa['alamat'] ?? '',
    'asal_sekolah'  => $siswa['asal_sekolah'] ?? '',
    'nilai_rata_rata' => isset($siswa['nilai_rata_rata']) && $siswa['nilai_rata_rata'] !== null ? (string) $siswa['nilai_rata_rata'] : '',
    'no_hp'         => $siswa['no_hp'] ?? '',
];
$errors = [];

/**
 * Validasi file pas foto dari $_FILES['foto'].
 * Mengembalikan ['skip' => true] jika tidak ada file baru dipilih,
 * ['error' => pesan] jika tidak valid, atau ['ext' => .., 'width' => .., 'height' => ..] jika valid.
 */
function validate_foto_upload(?array $file): array
{
    if ($file === null || !isset($file['error']) || is_array($file['error'])) {
        return ['skip' => true];
    }

    switch ($file['error']) {
        case UPLOAD_ERR_OK:
            break;
        case UPLOAD_ERR_NO_FILE:
            return ['skip' => true];
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return ['error' => 'Ukuran pas foto melebihi batas maksimal 2 MB.'];
        case UPLOAD_ERR_PARTIAL:
            return ['error' => 'Pas foto hanya terunggah sebagian. Silakan coba lagi.'];
        default:
            return ['error' => 'Terjadi kesalahan server saat mengunggah pas foto (kode ' . (int) $file['error'] . ').'];
    }

    if (!is_uploaded_file((string) $file['tmp_name'])) {
        return ['error' => 'File pas foto tidak valid.'];
    }

    $size = (int) $file['size'];
    if ($size <= 0) {
        return ['error' => 'File pas foto kosong.'];
    }
    if ($size > MAX_FOTO_SIZE) {
        return ['error' => 'Ukuran pas foto ' . format_bytes($size) . ' melebihi batas maksimal 2 MB.'];
    }

    $extAsli = file_ext((string) $file['name']);
    if (!in_array($extAsli, ['jpg', 'jpeg', 'png'], true)) {
        return ['error' => 'Format pas foto harus JPG, JPEG, atau PNG.'];
    }

    $mime = detect_file_mime((string) $file['tmp_name']);
    if (!array_key_exists($mime, ALLOWED_FOTO)) {
        return ['error' => 'Isi file bukan gambar JPG/PNG yang valid (terdeteksi: ' . ($mime ?: 'tidak diketahui') . ').'];
    }

    // Ekstensi asli harus cocok dengan isi file (mis. PNG yang diganti nama menjadi .jpg ditolak)
    $extIsi = ALLOWED_FOTO[$mime];
    if (($extIsi === 'jpg' && !in_array($extAsli, ['jpg', 'jpeg'], true)) || ($extIsi === 'png' && $extAsli !== 'png')) {
        return ['error' => 'Ekstensi file tidak sesuai dengan isi gambarnya.'];
    }

    $info = @getimagesize((string) $file['tmp_name']);
    if ($info === false || $info[0] < 1 || $info[1] < 1) {
        return ['error' => 'File gambar rusak atau tidak dapat dibaca.'];
    }
    if ($info[0] < 90 || $info[1] < 120) {
        return ['error' => 'Resolusi pas foto terlalu kecil (minimal 90x120 piksel).'];
    }

    return ['ext' => $extIsi, 'width' => (int) $info[0], 'height' => (int) $info[1]];
}

if (is_post()) {
    // Jika ukuran request melebihi post_max_size, PHP mengosongkan $_POST & $_FILES
    if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        set_flash('danger', 'Ukuran file pas foto terlalu besar. Maksimal 2 MB.');
        redirect('siswa/biodata.php');
    }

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

    // Nilai rata-rata rapor (opsional, 0-100, maksimal 2 angka desimal; koma diterima sebagai desimal)
    $data['nilai_rata_rata'] = str_replace(',', '.', $data['nilai_rata_rata']);
    $nilaiSimpan = null;
    if ($data['nilai_rata_rata'] !== '') {
        if (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $data['nilai_rata_rata']) || (float) $data['nilai_rata_rata'] > 100) {
            $errors['nilai_rata_rata'] = 'Nilai rata-rata harus berupa angka 0–100 (maksimal 2 angka desimal), contoh: 87.40.';
        } else {
            $nilaiSimpan = number_format((float) $data['nilai_rata_rata'], 2, '.', '');
        }
    }

    if (!preg_match('/^(\+62|62|0)8\d{8,12}$/', $data['no_hp'])) {
        $errors['no_hp'] = 'Nomor HP tidak valid. Contoh: 081234567890.';
    }

    // Validasi pas foto (opsional: jika tidak memilih file baru, foto lama dipertahankan)
    $fotoFile   = isset($_FILES['foto']) && is_array($_FILES['foto']) ? $_FILES['foto'] : null;
    $fotoResult = validate_foto_upload($fotoFile);
    if (isset($fotoResult['error'])) {
        $errors['foto'] = $fotoResult['error'];
    }

    if (empty($errors)) {
        $fotoBaru     = null; // nama file foto baru (jika ada)
        $fotoBaruPath = null;

        // Simpan file foto baru ke folder images/ hanya setelah semua isian valid
        if (isset($fotoResult['ext'])) {
            if (!is_dir(FOTO_DIR) && !mkdir(FOTO_DIR, 0777, true) && !is_dir(FOTO_DIR)) {
                $errors['foto'] = 'Folder images/ tidak dapat dibuat. Periksa izin folder proyek.';
            } else {
                $timestamp = time();
                do {
                    $fotoBaru     = sprintf('foto_%s_%d.%s', $data['nisn'], $timestamp, $fotoResult['ext']);
                    $fotoBaruPath = FOTO_DIR . DIRECTORY_SEPARATOR . $fotoBaru;
                    $timestamp++;
                } while (is_file($fotoBaruPath));

                if (move_uploaded_file((string) $fotoFile['tmp_name'], $fotoBaruPath)) {
                    @chmod($fotoBaruPath, 0644);
                } else {
                    $errors['foto'] = 'Gagal menyimpan pas foto ke server. Silakan coba lagi.';
                    $fotoBaru     = null;
                    $fotoBaruPath = null;
                }
            }
        }
    }

    if (empty($errors)) {
        $fotoSimpan = $fotoBaru ?? $fotoLama; // pertahankan foto lama jika tidak ada foto baru

        try {
            if ($siswa) {
                $stmt = $pdo->prepare(
                    'UPDATE siswa SET nisn = ?, nama_lengkap = ?, jenis_kelamin = ?, tempat_lahir = ?, tanggal_lahir = ?,
                            alamat = ?, asal_sekolah = ?, nilai_rata_rata = ?, no_hp = ?, foto = ?, updated_at = NOW()
                     WHERE user_id = ?'
                );
                $stmt->execute([
                    $data['nisn'], $data['nama_lengkap'], $data['jenis_kelamin'], $data['tempat_lahir'],
                    $data['tanggal_lahir'], $data['alamat'], $data['asal_sekolah'], $nilaiSimpan, $data['no_hp'],
                    $fotoSimpan, (int) $user['id'],
                ]);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO siswa (user_id, nisn, nama_lengkap, jenis_kelamin, tempat_lahir, tanggal_lahir, alamat, asal_sekolah, nilai_rata_rata, no_hp, foto, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
                );
                $stmt->execute([
                    (int) $user['id'], $data['nisn'], $data['nama_lengkap'], $data['jenis_kelamin'], $data['tempat_lahir'],
                    $data['tanggal_lahir'], $data['alamat'], $data['asal_sekolah'], $nilaiSimpan, $data['no_hp'], $fotoSimpan,
                ]);
            }

            catat_log($pdo, (int) $user['id'], $siswa ? 'Ubah Biodata' : 'Isi Biodata',
                ($siswa ? 'Memperbarui' : 'Mengisi') . ' biodata NISN ' . $data['nisn'] . ($fotoBaru !== null ? ' beserta pas foto baru.' : '.'));

            // Hapus file foto lama setelah data baru tersimpan (file contoh bawaan tidak dihapus)
            if ($fotoBaru !== null && foto_basename($fotoLama) !== ''
                && foto_basename($fotoLama) !== $fotoBaru
                && !str_starts_with(foto_basename($fotoLama), 'contoh_')
                && foto_exists($fotoLama)) {
                @unlink(foto_full_path($fotoLama));
            }

            // Saran rasio 3x4 (tidak memblokir penyimpanan)
            if ($fotoBaru !== null) {
                $rasio = $fotoResult['width'] / $fotoResult['height'];
                if (abs($rasio - 0.75) > 0.1) {
                    set_flash('info', 'Pas foto tersimpan, tetapi ukurannya ' . $fotoResult['width'] . 'x' . $fotoResult['height']
                        . ' piksel (bukan rasio 3x4). Sebaiknya gunakan foto potret berukuran 3x4.');
                }
            }

            if ($siswa) {
                set_flash('success', 'Biodata' . ($fotoBaru !== null ? ' dan pas foto' : '') . ' berhasil diperbarui.');
                redirect('siswa/biodata.php');
            }
            set_flash('success', 'Biodata berhasil disimpan. Langkah berikutnya: pilih jurusan.');
            redirect('siswa/pendaftaran.php');
        } catch (PDOException $ex) {
            // Data gagal disimpan: hapus file foto baru agar tidak menjadi file yatim
            if ($fotoBaruPath !== null && is_file($fotoBaruPath)) {
                @unlink($fotoBaruPath);
            }
            if ($ex->getCode() === '23000') {
                $errors['nisn'] = 'NISN sudah digunakan oleh pendaftar lain.';
            } elseif ($ex->getCode() === '42S22') {
                $errors['umum'] = 'Struktur tabel siswa belum diperbarui. Jalankan file migrasi (migration_p12_foto.sql dan database/laporan_pdf.sql) di phpMyAdmin terlebih dahulu.';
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
$adaFoto  = foto_exists($fotoLama);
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
            <form method="post" action="<?= e(url('siswa/biodata.php')) ?>" enctype="multipart/form-data" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="MAX_FILE_SIZE" value="<?= MAX_FOTO_SIZE ?>">
                <fieldset <?= $disabled ?>>
                    <h6 class="form-section-title">Pas Foto</h6>
                    <div class="row g-4 align-items-center mb-4">
                        <div class="col-auto">
                            <div class="foto-preview-wrap" id="fotoPreviewWrap">
                                <?= foto_html($fotoLama, $data['nama_lengkap'], 150, 200, 'foto-preview') ?>
                            </div>
                        </div>
                        <div class="col">
                            <?php if ($adaFoto): ?>
                                <p class="small text-success mb-2"><i class="bi bi-check-circle-fill me-1"></i>Pas foto sudah diunggah. Pilih file baru hanya jika ingin menggantinya.</p>
                            <?php else: ?>
                                <p class="small text-muted mb-2"><i class="bi bi-info-circle me-1"></i>Anda belum mengunggah pas foto.</p>
                            <?php endif; ?>

                            <?php if (!$locked): ?>
                                <label for="foto" class="form-label">Unggah Pas Foto <?= $adaFoto ? 'Baru' : '' ?></label>
                                <input type="file" id="foto" name="foto" accept="image/jpeg,image/png"
                                       class="form-control <?= $invalid('foto') ?>" style="max-width: 420px"
                                       data-max-size="<?= MAX_FOTO_SIZE ?>" data-allowed-ext="jpg,jpeg,png"
                                       data-foto-preview="#fotoPreviewWrap">
                                <?= $feedback('foto') ?>
                                <div class="invalid-feedback d-block file-error"></div>
                                <div class="form-text">Pas Foto ukuran 3x4 (JPG/PNG, maks 2 MB). Gunakan foto berwarna terbaru dengan latar merah atau biru.</div>
                            <?php endif; ?>
                        </div>
                    </div>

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
                        <div class="col-md-5">
                            <label for="asal_sekolah" class="form-label">Asal Sekolah (SMP/MTs) <span class="text-danger">*</span></label>
                            <input type="text" id="asal_sekolah" name="asal_sekolah" maxlength="150" required
                                   class="form-control <?= $invalid('asal_sekolah') ?>" value="<?= e($data['asal_sekolah']) ?>" placeholder="Contoh: SMP Negeri 1 Bandung">
                            <?= $feedback('asal_sekolah') ?>
                        </div>
                        <div class="col-md-3">
                            <label for="nilai_rata_rata" class="form-label">Nilai Rata-rata Rapor</label>
                            <input type="text" id="nilai_rata_rata" name="nilai_rata_rata" inputmode="decimal" maxlength="6"
                                   class="form-control <?= $invalid('nilai_rata_rata') ?>" value="<?= e($data['nilai_rata_rata']) ?>" placeholder="Contoh: 87.40">
                            <?= $feedback('nilai_rata_rata') ?>
                            <div class="form-text">Rata-rata nilai rapor semester 1–5 (0–100).</div>
                        </div>
                        <div class="col-md-4">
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
