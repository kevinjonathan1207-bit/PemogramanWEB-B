<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';

require_role(['siswa']);

$user  = current_user();
$siswa = get_siswa_by_user($pdo, (int) $user['id']);

if ($siswa === null) {
    set_flash('warning', 'Lengkapi biodata terlebih dahulu.');
    redirect('siswa/biodata.php');
}

$pendaftaran = get_pendaftaran_by_siswa($pdo, (int) $siswa['id']);

if ($pendaftaran === null) {
    set_flash('warning', 'Pilih jurusan terlebih dahulu untuk mendapatkan nomor pendaftaran sebelum mengunggah berkas.');
    redirect('siswa/pendaftaran.php');
}

// Berkas dikunci bila sudah diverifikasi atau sudah ada hasil seleksi
$locked = $pendaftaran['status_verifikasi'] === 'Diverifikasi' || $pendaftaran['hasil_seleksi'] !== 'Belum Ditentukan';

/**
 * Deteksi MIME type file berdasarkan isi file (bukan dari browser).
 */
function detect_mime(string $tmpPath): string
{
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->file($tmpPath);
        return is_string($mime) ? $mime : '';
    }
    if (function_exists('mime_content_type')) {
        $mime = mime_content_type($tmpPath);
        return is_string($mime) ? $mime : '';
    }
    return '';
}

/**
 * Validasi file upload. Mengembalikan [pesanError|null, ekstensi].
 */
function validate_upload(?array $file): array
{
    if ($file === null || !isset($file['error']) || is_array($file['error'])) {
        return ['Tidak ada file yang dipilih.', ''];
    }

    switch ($file['error']) {
        case UPLOAD_ERR_OK:
            break;
        case UPLOAD_ERR_NO_FILE:
            return ['Silakan pilih file terlebih dahulu.', ''];
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return ['Ukuran file melebihi batas maksimal 2 MB.', ''];
        case UPLOAD_ERR_PARTIAL:
            return ['File hanya terunggah sebagian. Silakan coba lagi.', ''];
        default:
            return ['Terjadi kesalahan server saat mengunggah file (kode ' . (int) $file['error'] . ').', ''];
    }

    if (!is_uploaded_file($file['tmp_name'])) {
        return ['File upload tidak valid.', ''];
    }

    $size = (int) $file['size'];
    if ($size <= 0) {
        return ['File kosong tidak dapat diunggah.', ''];
    }
    if ($size > MAX_UPLOAD_SIZE) {
        return ['Ukuran file ' . format_bytes($size) . ' melebihi batas maksimal 2 MB.', ''];
    }

    $ext = file_ext((string) $file['name']);
    if (!array_key_exists($ext, ALLOWED_UPLOAD)) {
        return ['Ekstensi file tidak diizinkan. Gunakan JPG, JPEG, PNG, atau PDF.', ''];
    }

    $mime = detect_mime($file['tmp_name']);
    if (!in_array($mime, ALLOWED_UPLOAD[$ext], true)) {
        return ['Isi file tidak sesuai dengan ekstensinya (terdeteksi: ' . ($mime ?: 'tidak diketahui') . ').', ''];
    }

    if ($ext !== 'pdf' && @getimagesize($file['tmp_name']) === false) {
        return ['File gambar rusak atau tidak valid.', ''];
    }

    return [null, $ext];
}

if (is_post()) {
    // Jika ukuran request melebihi post_max_size, PHP mengosongkan $_POST & $_FILES
    if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        set_flash('danger', 'Ukuran file terlalu besar. Maksimal 2 MB per berkas.');
        redirect('siswa/upload_berkas.php');
    }

    verify_csrf_or_fail('siswa/upload_berkas.php');

    if ($locked) {
        set_flash('warning', 'Berkas tidak dapat diubah karena pendaftaran sudah diverifikasi panitia.');
        redirect('siswa/upload_berkas.php');
    }

    $jenis = post_str('jenis_berkas');
    if (!in_array($jenis, JENIS_BERKAS, true)) {
        set_flash('danger', 'Jenis berkas tidak valid.');
        redirect('siswa/upload_berkas.php');
    }

    $file = isset($_FILES['berkas']) && is_array($_FILES['berkas']) ? $_FILES['berkas'] : null;
    [$uploadError, $ext] = validate_upload($file);

    if ($uploadError !== null) {
        set_flash('danger', $jenis . ': ' . $uploadError);
        redirect('siswa/upload_berkas.php');
    }

    // Pastikan folder penyimpanan tersedia
    if (!is_dir(STORAGE_DIR) && !mkdir(STORAGE_DIR, 0777, true) && !is_dir(STORAGE_DIR)) {
        set_flash('danger', 'Folder penyimpanan berkas tidak dapat dibuat. Periksa izin folder storage/.');
        redirect('siswa/upload_berkas.php');
    }

    $slug     = strtolower(str_replace(' ', '-', $jenis));
    $newName  = sprintf('%s_%d_%s.%s', $slug, (int) $pendaftaran['id'], bin2hex(random_bytes(8)), $ext);
    $destPath = STORAGE_DIR . DIRECTORY_SEPARATOR . $newName;
    $relPath  = STORAGE_REL . '/' . $newName;

    // Nama asli file disanitasi hanya untuk ditampilkan
    $originalName = preg_replace('/[^\p{L}\p{N}._ -]/u', '_', basename((string) $file['name'])) ?? 'berkas.' . $ext;
    $originalName = mb_substr($originalName, 0, 200);

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        set_flash('danger', 'Gagal menyimpan file ke server. Silakan coba lagi.');
        redirect('siswa/upload_berkas.php');
    }
    @chmod($destPath, 0644);

    try {
        $stmt = $pdo->prepare('SELECT * FROM berkas WHERE pendaftaran_id = ? AND jenis_berkas = ? LIMIT 1');
        $stmt->execute([(int) $pendaftaran['id'], $jenis]);
        $existing = $stmt->fetch();

        if ($existing) {
            $stmt = $pdo->prepare(
                'UPDATE berkas SET nama_file = ?, path_file = ?, ukuran_file = ?, uploaded_at = NOW() WHERE id = ?'
            );
            $stmt->execute([$originalName, $relPath, (int) $file['size'], (int) $existing['id']]);

            // Hapus file fisik lama setelah data berhasil diperbarui
            $oldFull = berkas_full_path((string) $existing['path_file']);
            if ($existing['path_file'] !== $relPath && is_file($oldFull)) {
                @unlink($oldFull);
            }
            set_flash('success', 'Berkas ' . $jenis . ' berhasil diperbarui.');
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO berkas (pendaftaran_id, jenis_berkas, nama_file, path_file, ukuran_file, uploaded_at)
                 VALUES (?, ?, ?, ?, ?, NOW())'
            );
            $stmt->execute([(int) $pendaftaran['id'], $jenis, $originalName, $relPath, (int) $file['size']]);
            set_flash('success', 'Berkas ' . $jenis . ' berhasil diunggah.');
        }

        catat_log($pdo, (int) $user['id'], 'Upload Berkas', ($existing ? 'Mengganti' : 'Mengunggah') . ' berkas ' . $jenis
            . ' untuk ' . $pendaftaran['no_pendaftaran'] . ' (' . format_bytes((int) $file['size']) . ').');

        // Jika sebelumnya ditolak, kembalikan ke antrean verifikasi saat siswa memperbaiki berkas
        if ($pendaftaran['status_verifikasi'] === 'Ditolak') {
            $stmt = $pdo->prepare("UPDATE pendaftaran SET status_verifikasi = 'Menunggu' WHERE id = ?");
            $stmt->execute([(int) $pendaftaran['id']]);
            add_riwayat(
                $pdo,
                (int) $pendaftaran['id'],
                'Verifikasi: Menunggu',
                'Siswa memperbarui berkas ' . $jenis . '. Pendaftaran masuk kembali ke antrean verifikasi.',
                (string) $user['nama']
            );
        }
    } catch (PDOException $ex) {
        @unlink($destPath);
        set_flash('danger', 'Gagal menyimpan data berkas. Silakan coba lagi.');
    }

    redirect('siswa/upload_berkas.php');
}

$berkasMap = get_berkas_map($pdo, (int) $pendaftaran['id']);
$jumlah    = count($berkasMap);

$keteranganBerkas = [
    'Kartu Keluarga' => 'Scan/foto Kartu Keluarga terbaru yang memuat nama calon siswa.',
    'Akta Kelahiran' => 'Scan/foto Akta Kelahiran asli yang terbaca jelas.',
    'Rapor'          => 'Scan rapor SMP/MTs semester 1–5 (gabungkan dalam satu PDF).',
    'Pas Foto'       => 'Pas foto berwarna terbaru ukuran 3x4, latar merah atau biru.',
];
$ikonBerkas = [
    'Kartu Keluarga' => 'bi-people',
    'Akta Kelahiran' => 'bi-file-earmark-person',
    'Rapor'          => 'bi-journal-bookmark',
    'Pas Foto'       => 'bi-person-bounding-box',
];

$pageTitle = 'Upload Berkas';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-4">
    <div class="page-header mb-4">
        <div>
            <h3 class="fw-bold mb-1"><i class="bi bi-cloud-arrow-up me-2 text-primary"></i>Upload Berkas Persyaratan</h3>
            <p class="text-muted mb-0">No. Pendaftaran <span class="font-monospace fw-semibold"><?= e($pendaftaran['no_pendaftaran']) ?></span> &middot; Format JPG, JPEG, PNG, atau PDF, maksimal 2 MB per berkas.</p>
        </div>
        <div class="text-end">
            <div class="small text-muted">Kelengkapan</div>
            <div class="fs-4 fw-bold <?= $jumlah >= count(JENIS_BERKAS) ? 'text-success' : 'text-warning' ?>"><?= $jumlah ?> / <?= count(JENIS_BERKAS) ?></div>
        </div>
    </div>

    <?php if ($locked): ?>
        <div class="alert alert-info d-flex gap-2"><i class="bi bi-lock-fill"></i>
            <div>Berkas sudah dikunci karena pendaftaran Anda telah diverifikasi panitia. Anda tetap dapat melihat berkas yang diunggah.</div>
        </div>
    <?php elseif ($pendaftaran['status_verifikasi'] === 'Ditolak'): ?>
        <div class="alert alert-danger d-flex gap-2"><i class="bi bi-exclamation-octagon-fill"></i>
            <div>
                <strong>Verifikasi ditolak.</strong> Perbaiki berkas sesuai catatan panitia, lalu unggah ulang.
                <?php if (!empty($pendaftaran['catatan_admin'])): ?><br><em>Catatan: <?= e($pendaftaran['catatan_admin']) ?></em><?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <?php foreach (JENIS_BERKAS as $jenis): ?>
            <?php $b = $berkasMap[$jenis] ?? null; ?>
            <div class="col-md-6">
                <div class="card card-soft berkas-card h-100 <?= $b ? 'uploaded' : '' ?>">
                    <div class="card-body p-4">
                        <div class="d-flex align-items-start gap-3 mb-3">
                            <div class="icon-box <?= $b ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' ?>">
                                <i class="bi <?= e($ikonBerkas[$jenis]) ?>"></i>
                            </div>
                            <div class="flex-grow-1">
                                <div class="d-flex justify-content-between align-items-center">
                                    <h6 class="fw-bold mb-0"><?= e($jenis) ?></h6>
                                    <?php if ($b): ?>
                                        <span class="badge text-bg-success"><i class="bi bi-check-lg"></i> Terunggah</span>
                                    <?php else: ?>
                                        <span class="badge text-bg-secondary">Belum ada</span>
                                    <?php endif; ?>
                                </div>
                                <small class="text-muted"><?= e($keteranganBerkas[$jenis]) ?></small>
                            </div>
                        </div>

                        <?php if ($b): ?>
                            <div class="file-info d-flex align-items-center gap-3 mb-3">
                                <?php if (preview_type($b['path_file']) === 'image' && berkas_exists($b['path_file'])): ?>
                                    <img src="<?= e(berkas_url($b['path_file'])) ?>" alt="<?= e($jenis) ?>" class="file-thumb">
                                <?php else: ?>
                                    <div class="file-thumb file-thumb-pdf"><i class="bi bi-file-earmark-pdf"></i></div>
                                <?php endif; ?>
                                <div class="small flex-grow-1 text-break">
                                    <div class="fw-semibold"><?= e($b['nama_file']) ?></div>
                                    <div class="text-muted"><?= e(format_bytes((int) $b['ukuran_file'])) ?> &middot; <?= e(format_tanggal($b['uploaded_at'], true)) ?></div>
                                </div>
                                <?php if (berkas_exists($b['path_file'])): ?>
                                    <button type="button" class="btn btn-sm btn-outline-primary"
                                            data-preview="<?= e(berkas_url($b['path_file'])) ?>"
                                            data-preview-type="<?= e(preview_type($b['path_file'])) ?>"
                                            data-preview-title="<?= e($jenis) ?>">
                                        <i class="bi bi-eye"></i> Lihat
                                    </button>
                                <?php else: ?>
                                    <span class="badge text-bg-warning">File hilang</span>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <?php if (!$locked): ?>
                            <form method="post" action="<?= e(url('siswa/upload_berkas.php')) ?>" enctype="multipart/form-data" class="upload-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="jenis_berkas" value="<?= e($jenis) ?>">
                                <input type="hidden" name="MAX_FILE_SIZE" value="<?= MAX_UPLOAD_SIZE ?>">
                                <div class="input-group">
                                    <input type="file" name="berkas" class="form-control" required
                                           accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"
                                           data-max-size="<?= MAX_UPLOAD_SIZE ?>" data-allowed-ext="jpg,jpeg,png,pdf">
                                    <button type="submit" class="btn <?= $b ? 'btn-outline-primary' : 'btn-primary' ?>">
                                        <i class="bi bi-upload me-1"></i><?= $b ? 'Ganti' : 'Unggah' ?>
                                    </button>
                                </div>
                                <div class="invalid-feedback d-block file-error"></div>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($jumlah >= count(JENIS_BERKAS) && !$locked): ?>
        <div class="alert alert-success mt-4 d-flex gap-2"><i class="bi bi-check-circle-fill"></i>
            <div>Semua berkas sudah lengkap. Panitia akan memverifikasi data Anda. Pantau perkembangannya di halaman <a href="<?= e(url('siswa/status.php')) ?>" class="alert-link">Status</a>.</div>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
