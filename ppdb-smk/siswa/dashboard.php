<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';

require_role(['siswa']);

$user        = current_user();
$siswa       = get_siswa_by_user($pdo, (int) $user['id']);
$pendaftaran = $siswa ? get_pendaftaran_by_siswa($pdo, (int) $siswa['id']) : null;
$berkasMap   = $pendaftaran ? get_berkas_map($pdo, (int) $pendaftaran['id']) : [];
$riwayat     = $pendaftaran ? array_slice(get_riwayat($pdo, (int) $pendaftaran['id']), 0, 3) : [];

$jumlahBerkas = count($berkasMap);
$totalBerkas  = count(JENIS_BERKAS);
$berkasLengkap = $jumlahBerkas >= $totalBerkas;

// Langkah-langkah progres pendaftaran
$steps = [
    ['Isi Biodata', $siswa !== null, 'siswa/biodata.php'],
    ['Pilih Jurusan', $pendaftaran !== null, 'siswa/pendaftaran.php'],
    ['Unggah Berkas', $berkasLengkap, 'siswa/upload_berkas.php'],
    ['Verifikasi', $pendaftaran !== null && $pendaftaran['status_verifikasi'] === 'Diverifikasi', 'siswa/status.php'],
    ['Hasil Seleksi', $pendaftaran !== null && $pendaftaran['hasil_seleksi'] !== 'Belum Ditentukan', 'siswa/status.php'],
];
$selesai = count(array_filter($steps, static fn ($s) => $s[1]));
$progres = (int) round($selesai / count($steps) * 100);

// Langkah berikutnya yang disarankan
$nextAction = null;
if ($siswa === null) {
    $nextAction = ['Lengkapi biodata Anda terlebih dahulu.', 'siswa/biodata.php', 'Isi Biodata'];
} elseif ($pendaftaran === null) {
    $nextAction = ['Biodata sudah lengkap. Silakan pilih jurusan untuk mendapatkan nomor pendaftaran.', 'siswa/pendaftaran.php', 'Pilih Jurusan'];
} elseif (!$berkasLengkap) {
    $nextAction = ['Unggah ' . ($totalBerkas - $jumlahBerkas) . ' berkas persyaratan yang masih kurang.', 'siswa/upload_berkas.php', 'Unggah Berkas'];
} elseif ($pendaftaran['status_verifikasi'] === 'Ditolak') {
    $nextAction = ['Verifikasi berkas Anda ditolak. Periksa catatan panitia dan perbaiki berkas.', 'siswa/status.php', 'Lihat Catatan'];
} elseif ($pendaftaran['status_verifikasi'] === 'Menunggu') {
    $nextAction = ['Data Anda sedang menunggu verifikasi panitia. Pantau status secara berkala.', 'siswa/status.php', 'Lihat Status'];
}

$pageTitle = 'Dashboard Siswa';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-4">
    <div class="page-header mb-4">
        <div>
            <h3 class="fw-bold mb-1">Halo, <?= e($user['nama']) ?> 👋</h3>
            <p class="text-muted mb-0">Pantau seluruh proses PPDB Anda dari halaman ini.</p>
        </div>
        <?php if ($pendaftaran): ?>
            <div class="no-daftar-box">
                <small class="text-muted d-block">Nomor Pendaftaran</small>
                <span class="fw-bold fs-5 font-monospace"><?= e($pendaftaran['no_pendaftaran']) ?></span>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($nextAction): ?>
        <div class="alert alert-primary d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 shadow-sm">
            <div><i class="bi bi-lightbulb me-2"></i><?= e($nextAction[0]) ?></div>
            <a href="<?= e(url($nextAction[1])) ?>" class="btn btn-primary btn-sm px-3"><?= e($nextAction[2]) ?> <i class="bi bi-arrow-right"></i></a>
        </div>
    <?php endif; ?>

    <!-- Kartu profil dengan pas foto 3x4 -->
    <div class="card card-soft profil-card mb-4">
        <div class="card-body p-4">
            <div class="d-flex flex-column flex-sm-row align-items-center align-items-sm-start gap-4">
                <div class="profil-foto text-center">
                    <?php if ($siswa && foto_exists($siswa['foto'] ?? null)): ?>
                        <a href="#" data-preview="<?= e(foto_url($siswa['foto'])) ?>" data-preview-type="image"
                           data-preview-title="<?= e('Pas Foto - ' . $siswa['nama_lengkap']) ?>" title="Perbesar foto">
                            <?= foto_html($siswa['foto'], (string) $siswa['nama_lengkap'], 105, 140) ?>
                        </a>
                    <?php else: ?>
                        <?= foto_html(null, (string) $user['nama'], 105, 140) ?>
                    <?php endif; ?>
                </div>
                <div class="flex-grow-1 w-100">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                        <div>
                            <h5 class="fw-bold mb-0"><?= e($siswa['nama_lengkap'] ?? $user['nama']) ?></h5>
                            <small class="text-muted"><?= e($user['email']) ?></small>
                        </div>
                        <a href="<?= e(url('siswa/biodata.php')) ?>" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-pencil me-1"></i><?= $siswa ? 'Edit Biodata & Foto' : 'Isi Biodata' ?>
                        </a>
                    </div>
                    <?php if ($siswa): ?>
                        <div class="row g-2 small">
                            <div class="col-sm-6"><span class="text-muted">NISN:</span> <span class="font-monospace fw-semibold"><?= e($siswa['nisn']) ?></span></div>
                            <div class="col-sm-6"><span class="text-muted">Jenis Kelamin:</span> <span class="fw-semibold"><?= e($siswa['jenis_kelamin']) ?></span></div>
                            <div class="col-sm-6"><span class="text-muted">TTL:</span> <span class="fw-semibold"><?= e($siswa['tempat_lahir']) ?>, <?= e(format_tanggal($siswa['tanggal_lahir'])) ?></span></div>
                            <div class="col-sm-6"><span class="text-muted">Asal Sekolah:</span> <span class="fw-semibold"><?= e($siswa['asal_sekolah']) ?></span></div>
                            <div class="col-sm-6"><span class="text-muted">No. HP:</span> <span class="fw-semibold"><?= e($siswa['no_hp']) ?></span></div>
                            <div class="col-sm-6"><span class="text-muted">Jurusan:</span> <span class="fw-semibold"><?= $pendaftaran ? e($pendaftaran['nama_jurusan']) : '-' ?></span></div>
                        </div>
                        <?php if (!foto_exists($siswa['foto'] ?? null)): ?>
                            <div class="alert alert-warning small py-2 mt-3 mb-0">
                                <i class="bi bi-camera me-1"></i>Anda belum mengunggah pas foto 3x4.
                                <a href="<?= e(url('siswa/biodata.php')) ?>" class="alert-link">Unggah sekarang</a>.
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <p class="text-muted small mb-0">Biodata belum diisi. Lengkapi biodata dan unggah pas foto 3x4 Anda.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Progres -->
    <div class="card card-soft mb-4">
        <div class="card-body p-4">
            <div class="d-flex justify-content-between mb-2">
                <h6 class="fw-bold mb-0">Progres Pendaftaran</h6>
                <span class="fw-semibold text-primary"><?= $progres ?>%</span>
            </div>
            <div class="progress mb-4" style="height: 10px">
                <div class="progress-bar progress-bar-striped" style="width: <?= $progres ?>%"></div>
            </div>
            <div class="row g-2 text-center progress-steps">
                <?php foreach ($steps as $i => [$label, $done, $link]): ?>
                    <div class="col">
                        <a href="<?= e(url($link)) ?>" class="text-decoration-none">
                            <div class="step-dot <?= $done ? 'done' : '' ?>">
                                <?php if ($done): ?><i class="bi bi-check-lg"></i><?php else: ?><?= $i + 1 ?><?php endif; ?>
                            </div>
                            <small class="d-block mt-2 <?= $done ? 'text-success fw-semibold' : 'text-muted' ?>"><?= e($label) ?></small>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Ringkasan -->
    <div class="row g-4 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="stat-card h-100">
                <div class="stat-icon bg-primary-subtle text-primary"><i class="bi bi-person-vcard"></i></div>
                <div>
                    <div class="stat-label">Biodata</div>
                    <div class="stat-value-sm"><?= $siswa ? '<span class="text-success">Lengkap</span>' : '<span class="text-danger">Belum Diisi</span>' ?></div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="stat-card h-100">
                <div class="stat-icon bg-info-subtle text-info-emphasis"><i class="bi bi-diagram-3"></i></div>
                <div>
                    <div class="stat-label">Jurusan Pilihan</div>
                    <div class="stat-value-sm"><?= $pendaftaran ? e($pendaftaran['kode_jurusan']) : '<span class="text-muted">-</span>' ?></div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="stat-card h-100">
                <div class="stat-icon bg-success-subtle text-success"><i class="bi bi-folder-check"></i></div>
                <div>
                    <div class="stat-label">Kelengkapan Berkas</div>
                    <div class="stat-value-sm"><?= $jumlahBerkas ?> / <?= $totalBerkas ?></div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="stat-card h-100">
                <div class="stat-icon bg-warning-subtle text-warning-emphasis"><i class="bi bi-megaphone"></i></div>
                <div>
                    <div class="stat-label">Hasil Seleksi</div>
                    <div class="stat-value-sm"><?= $pendaftaran ? status_badge($pendaftaran['hasil_seleksi']) : '<span class="text-muted">-</span>' ?></div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card card-soft h-100">
                <div class="card-header bg-transparent border-0 pt-4 px-4">
                    <h6 class="fw-bold mb-0"><i class="bi bi-clipboard-data me-2 text-primary"></i>Status Pendaftaran Terkini</h6>
                </div>
                <div class="card-body px-4 pb-4">
                    <?php if (!$pendaftaran): ?>
                        <p class="text-muted mb-0">Anda belum melakukan pendaftaran jurusan.</p>
                    <?php else: ?>
                        <table class="table table-borderless table-sm mb-0 detail-table">
                            <tr><th>No. Pendaftaran</th><td class="font-monospace"><?= e($pendaftaran['no_pendaftaran']) ?></td></tr>
                            <tr><th>Jurusan</th><td><?= e($pendaftaran['nama_jurusan']) ?> (<?= e($pendaftaran['kode_jurusan']) ?>)</td></tr>
                            <tr><th>Tanggal Daftar</th><td><?= e(format_tanggal($pendaftaran['tanggal_daftar'], true)) ?></td></tr>
                            <tr><th>Status Verifikasi</th><td><?= status_badge($pendaftaran['status_verifikasi']) ?></td></tr>
                            <tr><th>Hasil Seleksi</th><td><?= status_badge($pendaftaran['hasil_seleksi']) ?></td></tr>
                            <?php if (!empty($pendaftaran['catatan_admin'])): ?>
                                <tr><th>Catatan Panitia</th><td><?= nl2br(e($pendaftaran['catatan_admin'])) ?></td></tr>
                            <?php endif; ?>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card card-soft h-100">
                <div class="card-header bg-transparent border-0 pt-4 px-4 d-flex justify-content-between align-items-center">
                    <h6 class="fw-bold mb-0"><i class="bi bi-clock-history me-2 text-primary"></i>Aktivitas Terakhir</h6>
                    <?php if ($pendaftaran): ?><a href="<?= e(url('siswa/status.php')) ?>" class="small">Lihat semua</a><?php endif; ?>
                </div>
                <div class="card-body px-4 pb-4">
                    <?php if (empty($riwayat)): ?>
                        <p class="text-muted mb-0">Belum ada aktivitas.</p>
                    <?php else: ?>
                        <ul class="timeline mb-0">
                            <?php foreach ($riwayat as $r): ?>
                                <li>
                                    <div class="fw-semibold"><?= e($r['status']) ?></div>
                                    <small class="text-muted d-block"><?= e(format_tanggal($r['created_at'], true)) ?> &middot; <?= e($r['dibuat_oleh']) ?></small>
                                    <?php if (!empty($r['keterangan'])): ?><small><?= e($r['keterangan']) ?></small><?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
