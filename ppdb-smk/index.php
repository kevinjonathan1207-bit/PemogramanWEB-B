<?php
declare(strict_types=1);
require_once __DIR__ . '/config/app.php';

$jurusanList = get_jurusan_stats($pdo, true);

$totalKuota     = array_sum(array_map(static fn ($j) => (int) $j['kuota'], $jurusanList));
$totalPendaftar = (int) $pdo->query('SELECT COUNT(*) FROM pendaftaran')->fetchColumn();
$totalJurusan   = count($jurusanList);

$pageTitle = 'Beranda';
require_once __DIR__ . '/includes/header.php';
?>

<!-- HERO -->
<section class="hero-section">
    <div class="container py-5">
        <div class="row align-items-center g-5">
            <div class="col-lg-7">
                <span class="badge hero-badge mb-3"><i class="bi bi-calendar-check me-1"></i>Tahun Ajaran <?= e(TAHUN_AJARAN) ?></span>
                <h1 class="display-5 fw-bold text-white mb-3">Penerimaan Peserta Didik Baru <span class="text-warning">Online</span> <?= e(SCHOOL_NAME) ?></h1>
                <p class="lead text-white-75 mb-4">Daftar dari rumah, unggah berkas secara digital, dan pantau hasil seleksi secara real-time. Cepat, transparan, dan tanpa antre.</p>
                <div class="d-flex flex-wrap gap-2">
                    <?php if (is_logged_in()): ?>
                        <a href="<?= e(url(dashboard_path((string) current_user()['role']))) ?>" class="btn btn-warning btn-lg fw-semibold px-4">
                            <i class="bi bi-speedometer2 me-1"></i>Buka Dashboard
                        </a>
                    <?php else: ?>
                        <a href="<?= e(url('auth/register.php')) ?>" class="btn btn-warning btn-lg fw-semibold px-4">
                            <i class="bi bi-person-plus me-1"></i>Daftar Sekarang
                        </a>
                        <a href="<?= e(url('auth/login.php')) ?>" class="btn btn-outline-light btn-lg px-4">
                            <i class="bi bi-box-arrow-in-right me-1"></i>Login
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="hero-card p-4">
                    <h5 class="fw-bold mb-3"><i class="bi bi-bar-chart-line me-2 text-primary"></i>PPDB dalam Angka</h5>
                    <div class="row g-3 text-center">
                        <div class="col-4">
                            <div class="hero-stat">
                                <div class="hero-stat-value"><?= $totalJurusan ?></div>
                                <div class="hero-stat-label">Jurusan</div>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="hero-stat">
                                <div class="hero-stat-value"><?= $totalKuota ?></div>
                                <div class="hero-stat-label">Total Kuota</div>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="hero-stat">
                                <div class="hero-stat-value"><?= $totalPendaftar ?></div>
                                <div class="hero-stat-label">Pendaftar</div>
                            </div>
                        </div>
                    </div>
                    <hr>
                    <ul class="list-unstyled small mb-0">
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Pendaftaran gratis, tanpa biaya formulir</li>
                        <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i>Unggah berkas JPG, PNG, atau PDF (maks. 2 MB)</li>
                        <li><i class="bi bi-check-circle-fill text-success me-2"></i>Pengumuman hasil seleksi langsung di akun Anda</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- INFORMASI -->
<section id="info" class="py-5">
    <div class="container">
        <div class="text-center mb-5">
            <h2 class="section-title">Informasi PPDB</h2>
            <p class="text-muted">Ketentuan dan jadwal penting yang perlu diperhatikan calon peserta didik.</p>
        </div>
        <div class="row g-4">
            <div class="col-md-6 col-lg-4">
                <div class="card card-soft h-100">
                    <div class="card-body p-4">
                        <div class="icon-box bg-primary-subtle text-primary mb-3"><i class="bi bi-person-check"></i></div>
                        <h5 class="fw-bold">Persyaratan Umum</h5>
                        <ul class="text-muted small ps-3 mb-0">
                            <li>Lulusan SMP/MTs atau sederajat</li>
                            <li>Memiliki NISN yang valid (10 digit)</li>
                            <li>Usia maksimal 21 tahun pada awal tahun ajaran</li>
                            <li>Sehat jasmani dan rohani</li>
                        </ul>
                    </div>
                </div>
            </div>
            <div class="col-md-6 col-lg-4">
                <div class="card card-soft h-100">
                    <div class="card-body p-4">
                        <div class="icon-box bg-success-subtle text-success mb-3"><i class="bi bi-folder-check"></i></div>
                        <h5 class="fw-bold">Berkas Wajib</h5>
                        <ul class="text-muted small ps-3 mb-0">
                            <?php foreach (JENIS_BERKAS as $jenis): ?>
                                <li><?= e($jenis) ?></li>
                            <?php endforeach; ?>
                            <li class="list-unstyled ms-n3 mt-2"><em>Format JPG/JPEG/PNG/PDF, maks. 2 MB per berkas.</em></li>
                        </ul>
                    </div>
                </div>
            </div>
            <div class="col-md-12 col-lg-4">
                <div class="card card-soft h-100">
                    <div class="card-body p-4">
                        <div class="icon-box bg-warning-subtle text-warning-emphasis mb-3"><i class="bi bi-calendar-event"></i></div>
                        <h5 class="fw-bold">Jadwal Penting</h5>
                        <ul class="list-unstyled small text-muted mb-0">
                            <li class="d-flex justify-content-between border-bottom py-1"><span>Pendaftaran Online</span><strong>Nov 2026 &ndash; Mar 2027</strong></li>
                            <li class="d-flex justify-content-between border-bottom py-1"><span>Verifikasi Berkas</span><strong>Berkelanjutan</strong></li>
                            <li class="d-flex justify-content-between border-bottom py-1"><span>Pengumuman Seleksi</span><strong>April 2027</strong></li>
                            <li class="d-flex justify-content-between py-1"><span>Daftar Ulang</span><strong>Mei 2027</strong></li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- JURUSAN -->
<section id="jurusan" class="py-5 bg-body-tertiary">
    <div class="container">
        <div class="text-center mb-5">
            <h2 class="section-title">Program Keahlian & Kuota</h2>
            <p class="text-muted">Pilih jurusan sesuai minat dan bakatmu. Kuota akan berkurang sesuai jumlah siswa yang diterima.</p>
        </div>
        <?php if (empty($jurusanList)): ?>
            <div class="alert alert-info text-center">Belum ada jurusan yang dibuka.</div>
        <?php else: ?>
            <div class="row g-4">
                <?php foreach ($jurusanList as $j): ?>
                    <?php
                    $persen = (int) $j['kuota'] > 0 ? min(100, (int) round(((int) $j['total_diterima'] / (int) $j['kuota']) * 100)) : 100;
                    ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="card card-soft jurusan-card h-100">
                            <div class="card-body p-4 d-flex flex-column">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <span class="badge bg-primary-subtle text-primary fs-6"><?= e($j['kode']) ?></span>
                                    <?php if ((int) $j['sisa_kuota'] > 0): ?>
                                        <span class="badge text-bg-success">Dibuka</span>
                                    <?php else: ?>
                                        <span class="badge text-bg-danger">Kuota Penuh</span>
                                    <?php endif; ?>
                                </div>
                                <h5 class="fw-bold"><?= e($j['nama_jurusan']) ?></h5>
                                <p class="text-muted small flex-grow-1"><?= e($j['deskripsi'] ?: 'Belum ada deskripsi.') ?></p>
                                <div class="d-flex justify-content-between small mb-1">
                                    <span>Kuota: <strong><?= (int) $j['kuota'] ?></strong></span>
                                    <span>Sisa: <strong><?= (int) $j['sisa_kuota'] ?></strong></span>
                                </div>
                                <div class="progress" role="progressbar" aria-label="Kuota terisi" aria-valuenow="<?= $persen ?>" aria-valuemin="0" aria-valuemax="100" style="height: 8px">
                                    <div class="progress-bar" style="width: <?= $persen ?>%"></div>
                                </div>
                                <small class="text-muted mt-2"><i class="bi bi-people me-1"></i><?= (int) $j['total_pendaftar'] ?> pendaftar</small>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- ALUR -->
<section id="alur" class="py-5">
    <div class="container">
        <div class="text-center mb-5">
            <h2 class="section-title">Alur Pendaftaran</h2>
            <p class="text-muted">Ikuti enam langkah mudah berikut untuk menyelesaikan pendaftaran.</p>
        </div>
        <?php
        $alur = [
            ['bi-person-plus', 'Buat Akun', 'Registrasi menggunakan nama, email aktif, dan password.'],
            ['bi-person-vcard', 'Isi Biodata', 'Lengkapi NISN, data diri, alamat, dan asal sekolah.'],
            ['bi-pencil-square', 'Pilih Jurusan', 'Pilih program keahlian dan dapatkan nomor pendaftaran.'],
            ['bi-cloud-arrow-up', 'Unggah Berkas', 'Unggah KK, Akta Kelahiran, Rapor, dan Pas Foto.'],
            ['bi-patch-check', 'Verifikasi', 'Panitia memeriksa kelengkapan dan keabsahan berkas.'],
            ['bi-megaphone', 'Pengumuman', 'Lihat hasil seleksi akhir di halaman status akun Anda.'],
        ];
        ?>
        <div class="row g-4">
            <?php foreach ($alur as $i => [$icon, $judul, $desc]): ?>
                <div class="col-sm-6 col-lg-4 col-xl-2">
                    <div class="step-card text-center h-100">
                        <div class="step-number"><?= $i + 1 ?></div>
                        <div class="step-icon"><i class="bi <?= e($icon) ?>"></i></div>
                        <h6 class="fw-bold mt-3"><?= e($judul) ?></h6>
                        <p class="small text-muted mb-0"><?= e($desc) ?></p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if (!is_logged_in()): ?>
            <div class="cta-box mt-5 p-4 p-md-5 text-center">
                <h3 class="fw-bold text-white">Siap bergabung bersama <?= e(SCHOOL_NAME) ?>?</h3>
                <p class="text-white-75 mb-4">Buat akun sekarang dan mulai proses pendaftaranmu hanya dalam beberapa menit.</p>
                <a href="<?= e(url('auth/register.php')) ?>" class="btn btn-warning btn-lg fw-semibold px-4 me-2">Daftar Akun</a>
                <a href="<?= e(url('auth/login.php')) ?>" class="btn btn-outline-light btn-lg px-4">Saya Sudah Punya Akun</a>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
