<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';

require_role(['siswa']);

$user        = current_user();
$siswa       = get_siswa_by_user($pdo, (int) $user['id']);
$pendaftaran = $siswa ? get_pendaftaran_by_siswa($pdo, (int) $siswa['id']) : null;
$riwayat     = $pendaftaran ? get_riwayat($pdo, (int) $pendaftaran['id']) : [];
$berkasMap   = $pendaftaran ? get_berkas_map($pdo, (int) $pendaftaran['id']) : [];

// Tentukan tampilan pengumuman
$announce = null;
if ($pendaftaran) {
    if ($pendaftaran['hasil_seleksi'] === 'Diterima') {
        $announce = ['success', 'bi-trophy-fill', 'SELAMAT! Anda DITERIMA',
            'Anda dinyatakan diterima sebagai peserta didik baru ' . SCHOOL_NAME . ' pada jurusan ' . $pendaftaran['nama_jurusan']
            . '. Silakan lakukan daftar ulang sesuai jadwal dengan membawa dokumen asli.'];
    } elseif ($pendaftaran['hasil_seleksi'] === 'Ditolak') {
        $announce = ['danger', 'bi-emoji-frown', 'Mohon Maaf, Anda Belum Diterima',
            'Terima kasih telah mendaftar di ' . SCHOOL_NAME . '. Tetap semangat dan jangan berhenti meraih cita-cita.'];
    } elseif ($pendaftaran['status_verifikasi'] === 'Ditolak') {
        $announce = ['danger', 'bi-x-octagon-fill', 'Verifikasi Berkas Ditolak',
            'Berkas Anda belum memenuhi syarat. Silakan perbaiki berkas sesuai catatan panitia di bawah ini.'];
    } elseif ($pendaftaran['status_verifikasi'] === 'Diverifikasi') {
        $announce = ['info', 'bi-hourglass-split', 'Berkas Terverifikasi — Menunggu Hasil Seleksi',
            'Data dan berkas Anda telah diverifikasi. Hasil seleksi akan diumumkan di halaman ini.'];
    } else {
        $announce = ['warning', 'bi-clock-history', 'Menunggu Verifikasi Panitia',
            'Pendaftaran Anda sudah diterima sistem dan sedang menunggu pemeriksaan berkas oleh panitia.'];
    }
}

$pageTitle = 'Status Pendaftaran';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-4">
    <div class="page-header mb-4">
        <div>
            <h3 class="fw-bold mb-1"><i class="bi bi-megaphone me-2 text-primary"></i>Status & Pengumuman</h3>
            <p class="text-muted mb-0">Informasi status verifikasi, hasil seleksi akhir, dan riwayat pendaftaran Anda.</p>
        </div>
    </div>

    <?php if (!$pendaftaran): ?>
        <div class="card card-soft">
            <div class="card-body p-5 text-center">
                <div class="empty-icon mx-auto mb-3"><i class="bi bi-inbox"></i></div>
                <h5 class="fw-bold">Belum Ada Pendaftaran</h5>
                <p class="text-muted">Anda belum menyelesaikan pendaftaran. Lengkapi biodata lalu pilih jurusan.</p>
                <a href="<?= e(url($siswa ? 'siswa/pendaftaran.php' : 'siswa/biodata.php')) ?>" class="btn btn-primary">
                    <?= $siswa ? 'Pilih Jurusan' : 'Isi Biodata' ?> <i class="bi bi-arrow-right"></i>
                </a>
            </div>
        </div>
    <?php else: ?>
        <div class="announce-card announce-<?= e($announce[0]) ?> mb-4">
            <div class="announce-icon"><i class="bi <?= e($announce[1]) ?>"></i></div>
            <div>
                <h4 class="fw-bold mb-1"><?= e($announce[2]) ?></h4>
                <p class="mb-0"><?= e($announce[3]) ?></p>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-lg-5">
                <div class="card card-soft mb-4">
                    <div class="card-header bg-transparent border-0 pt-4 px-4">
                        <h6 class="fw-bold mb-0"><i class="bi bi-card-checklist me-2 text-primary"></i>Detail Pendaftaran</h6>
                    </div>
                    <div class="card-body px-4 pb-4">
                        <table class="table table-sm table-borderless detail-table mb-0">
                            <tr><th>No. Pendaftaran</th><td class="font-monospace fw-semibold"><?= e($pendaftaran['no_pendaftaran']) ?></td></tr>
                            <tr><th>Nama</th><td><?= e($siswa['nama_lengkap']) ?></td></tr>
                            <tr><th>NISN</th><td class="font-monospace"><?= e($siswa['nisn']) ?></td></tr>
                            <tr><th>Jurusan</th><td><?= e($pendaftaran['nama_jurusan']) ?> (<?= e($pendaftaran['kode_jurusan']) ?>)</td></tr>
                            <tr><th>Tanggal Daftar</th><td><?= e(format_tanggal($pendaftaran['tanggal_daftar'], true)) ?></td></tr>
                            <tr><th>Berkas</th><td><?= count($berkasMap) ?> / <?= count(JENIS_BERKAS) ?> terunggah</td></tr>
                            <tr><th>Status Verifikasi</th><td><?= status_badge($pendaftaran['status_verifikasi']) ?></td></tr>
                            <tr><th>Hasil Seleksi</th><td><?= status_badge($pendaftaran['hasil_seleksi']) ?></td></tr>
                        </table>
                    </div>
                </div>

                <div class="card card-soft">
                    <div class="card-header bg-transparent border-0 pt-4 px-4">
                        <h6 class="fw-bold mb-0"><i class="bi bi-chat-left-text me-2 text-primary"></i>Catatan Panitia</h6>
                    </div>
                    <div class="card-body px-4 pb-4">
                        <?php if (!empty($pendaftaran['catatan_admin'])): ?>
                            <div class="note-box"><?= nl2br(e($pendaftaran['catatan_admin'])) ?></div>
                        <?php else: ?>
                            <p class="text-muted mb-0">Belum ada catatan dari panitia.</p>
                        <?php endif; ?>
                        <?php if ($pendaftaran['status_verifikasi'] === 'Ditolak' && $pendaftaran['hasil_seleksi'] === 'Belum Ditentukan'): ?>
                            <a href="<?= e(url('siswa/upload_berkas.php')) ?>" class="btn btn-danger btn-sm mt-3"><i class="bi bi-arrow-repeat me-1"></i>Perbaiki Berkas</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="card card-soft h-100">
                    <div class="card-header bg-transparent border-0 pt-4 px-4">
                        <h6 class="fw-bold mb-0"><i class="bi bi-clock-history me-2 text-primary"></i>Timeline Riwayat Status</h6>
                    </div>
                    <div class="card-body px-4 pb-4">
                        <?php if (empty($riwayat)): ?>
                            <p class="text-muted mb-0">Belum ada riwayat status.</p>
                        <?php else: ?>
                            <ul class="timeline timeline-lg mb-4">
                                <?php foreach ($riwayat as $r): ?>
                                    <li>
                                        <div class="d-flex flex-wrap justify-content-between gap-2">
                                            <span class="fw-semibold"><?= e($r['status']) ?></span>
                                            <small class="text-muted"><?= e(format_tanggal($r['created_at'], true)) ?></small>
                                        </div>
                                        <?php if (!empty($r['keterangan'])): ?><div class="small"><?= e($r['keterangan']) ?></div><?php endif; ?>
                                        <small class="text-muted"><i class="bi bi-person me-1"></i><?= e($r['dibuat_oleh']) ?></small>
                                    </li>
                                <?php endforeach; ?>
                            </ul>

                            <div class="table-responsive">
                                <table class="table table-sm table-hover align-middle mb-0">
                                    <thead class="table-light">
                                        <tr><th>#</th><th>Waktu</th><th>Status</th><th>Keterangan</th><th>Oleh</th></tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach (array_reverse($riwayat) as $i => $r): ?>
                                            <tr>
                                                <td><?= $i + 1 ?></td>
                                                <td class="text-nowrap small"><?= e(format_tanggal($r['created_at'], true)) ?></td>
                                                <td class="small fw-semibold"><?= e($r['status']) ?></td>
                                                <td class="small"><?= e($r['keterangan'] ?: '-') ?></td>
                                                <td class="small"><?= e($r['dibuat_oleh']) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
