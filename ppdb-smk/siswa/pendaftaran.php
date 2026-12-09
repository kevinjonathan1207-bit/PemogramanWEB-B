<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';

require_role(['siswa']);

$user  = current_user();
$siswa = get_siswa_by_user($pdo, (int) $user['id']);

if ($siswa === null) {
    set_flash('warning', 'Lengkapi biodata terlebih dahulu sebelum memilih jurusan.');
    redirect('siswa/biodata.php');
}

$pendaftaran = get_pendaftaran_by_siswa($pdo, (int) $siswa['id']);

if (is_post()) {
    verify_csrf_or_fail('siswa/pendaftaran.php');

    if ($pendaftaran !== null) {
        set_flash('info', 'Anda sudah terdaftar dengan nomor ' . $pendaftaran['no_pendaftaran'] . '.');
        redirect('siswa/pendaftaran.php');
    }

    $jurusanId = filter_var($_POST['jurusan_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($jurusanId === false) {
        set_flash('danger', 'Silakan pilih jurusan yang valid.');
        redirect('siswa/pendaftaran.php');
    }

    try {
        $pdo->beginTransaction();

        // Kunci baris jurusan agar pengecekan kuota konsisten
        $stmt = $pdo->prepare('SELECT * FROM jurusan WHERE id = ? AND is_active = 1 FOR UPDATE');
        $stmt->execute([$jurusanId]);
        $jurusan = $stmt->fetch();

        if (!$jurusan) {
            $pdo->rollBack();
            set_flash('danger', 'Jurusan tidak ditemukan atau sudah tidak aktif.');
            redirect('siswa/pendaftaran.php');
        }

        if (count_diterima($pdo, (int) $jurusan['id']) >= (int) $jurusan['kuota']) {
            $pdo->rollBack();
            set_flash('danger', 'Maaf, kuota jurusan ' . $jurusan['nama_jurusan'] . ' sudah penuh. Silakan pilih jurusan lain.');
            redirect('siswa/pendaftaran.php');
        }

        $noPendaftaran = generate_no_pendaftaran($pdo);

        $stmt = $pdo->prepare(
            "INSERT INTO pendaftaran (no_pendaftaran, siswa_id, jurusan_id, status_verifikasi, hasil_seleksi, tanggal_daftar)
             VALUES (?, ?, ?, 'Menunggu', 'Belum Ditentukan', NOW())"
        );
        $stmt->execute([$noPendaftaran, (int) $siswa['id'], (int) $jurusan['id']]);
        $pendaftaranId = (int) $pdo->lastInsertId();

        add_riwayat(
            $pdo,
            $pendaftaranId,
            'Pendaftaran Dibuat',
            'Pendaftaran dikirim untuk jurusan ' . $jurusan['nama_jurusan'] . ' (' . $jurusan['kode'] . ').',
            (string) $user['nama']
        );

        catat_log($pdo, (int) $user['id'], 'Pendaftaran Jurusan', 'Mendaftar dengan nomor ' . $noPendaftaran . ' ke jurusan '
            . $jurusan['nama_jurusan'] . ' (' . $jurusan['kode'] . ').');

        $pdo->commit();

        set_flash('success', 'Pendaftaran berhasil! Nomor pendaftaran Anda: ' . $noPendaftaran . '. Silakan unggah berkas persyaratan.');
        redirect('siswa/upload_berkas.php');
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($ex->getCode() === '23000') {
            set_flash('danger', 'Pendaftaran gagal karena data bentrok (Anda mungkin sudah terdaftar). Silakan muat ulang halaman.');
        } else {
            set_flash('danger', 'Terjadi kesalahan saat menyimpan pendaftaran. Silakan coba lagi.');
        }
        redirect('siswa/pendaftaran.php');
    }
}

$jurusanList = get_jurusan_stats($pdo, true);

$pageTitle = 'Pendaftaran Jurusan';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-4">
    <div class="page-header mb-4">
        <div>
            <h3 class="fw-bold mb-1"><i class="bi bi-pencil-square me-2 text-primary"></i>Pendaftaran Jurusan</h3>
            <p class="text-muted mb-0">Pilih satu program keahlian. Pilihan tidak dapat diubah setelah dikirim.</p>
        </div>
    </div>

    <?php if ($pendaftaran !== null): ?>
        <div class="card card-soft registered-card">
            <div class="card-body p-4 p-md-5 text-center">
                <div class="success-icon mx-auto mb-3"><i class="bi bi-check2-circle"></i></div>
                <h4 class="fw-bold">Anda Sudah Terdaftar</h4>
                <p class="text-muted">Simpan nomor pendaftaran berikut untuk keperluan verifikasi dan daftar ulang.</p>
                <div class="no-daftar-big font-monospace my-3"><?= e($pendaftaran['no_pendaftaran']) ?></div>
                <div class="row justify-content-center">
                    <div class="col-md-8 col-lg-6">
                        <table class="table table-sm text-start detail-table">
                            <tr><th>Nama</th><td><?= e($siswa['nama_lengkap']) ?></td></tr>
                            <tr><th>NISN</th><td class="font-monospace"><?= e($siswa['nisn']) ?></td></tr>
                            <tr><th>Jurusan</th><td><?= e($pendaftaran['nama_jurusan']) ?> (<?= e($pendaftaran['kode_jurusan']) ?>)</td></tr>
                            <tr><th>Tanggal Daftar</th><td><?= e(format_tanggal($pendaftaran['tanggal_daftar'], true)) ?></td></tr>
                            <tr><th>Status Verifikasi</th><td><?= status_badge($pendaftaran['status_verifikasi']) ?></td></tr>
                        </table>
                    </div>
                </div>
                <div class="d-flex flex-wrap justify-content-center gap-2 mt-2">
                    <a href="<?= e(url('siswa/upload_berkas.php')) ?>" class="btn btn-primary"><i class="bi bi-cloud-arrow-up me-1"></i>Unggah Berkas</a>
                    <a href="<?= e(url('siswa/status.php')) ?>" class="btn btn-outline-primary"><i class="bi bi-megaphone me-1"></i>Lihat Status</a>
                    <button type="button" class="btn btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak Bukti</button>
                </div>
            </div>
        </div>
    <?php elseif (empty($jurusanList)): ?>
        <div class="alert alert-warning">Saat ini belum ada jurusan yang dibuka. Silakan cek kembali nanti.</div>
    <?php else: ?>
        <form method="post" action="<?= e(url('siswa/pendaftaran.php')) ?>"
              data-confirm="Kirim pendaftaran ke jurusan yang dipilih? Pilihan jurusan tidak dapat diubah setelah dikirim.">
            <?= csrf_field() ?>
            <div class="row g-4">
                <?php foreach ($jurusanList as $j): ?>
                    <?php $penuh = (int) $j['sisa_kuota'] <= 0; ?>
                    <div class="col-md-6 col-lg-4">
                        <input type="radio" class="btn-check" name="jurusan_id" id="jurusan_<?= (int) $j['id'] ?>"
                               value="<?= (int) $j['id'] ?>" <?= $penuh ? 'disabled' : '' ?> required>
                        <label class="jurusan-option card h-100 <?= $penuh ? 'disabled' : '' ?>" for="jurusan_<?= (int) $j['id'] ?>">
                            <div class="card-body p-4">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <span class="badge bg-primary-subtle text-primary fs-6"><?= e($j['kode']) ?></span>
                                    <span class="check-mark"><i class="bi bi-check-circle-fill"></i></span>
                                </div>
                                <h5 class="fw-bold"><?= e($j['nama_jurusan']) ?></h5>
                                <p class="small text-muted"><?= e($j['deskripsi'] ?: '-') ?></p>
                                <div class="d-flex justify-content-between small">
                                    <span>Kuota: <strong><?= (int) $j['kuota'] ?></strong></span>
                                    <span>Pendaftar: <strong><?= (int) $j['total_pendaftar'] ?></strong></span>
                                    <span>Sisa: <strong class="<?= $penuh ? 'text-danger' : 'text-success' ?>"><?= (int) $j['sisa_kuota'] ?></strong></span>
                                </div>
                                <?php if ($penuh): ?>
                                    <span class="badge text-bg-danger mt-2">Kuota Penuh</span>
                                <?php endif; ?>
                            </div>
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="d-flex justify-content-end mt-4">
                <button type="submit" class="btn btn-primary btn-lg px-4"><i class="bi bi-send me-1"></i>Kirim Pendaftaran</button>
            </div>
        </form>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
