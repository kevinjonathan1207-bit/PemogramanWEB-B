<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';

require_role(['admin']);

$admin = current_user();

// ------------------------------------------------------------
// Proses penetapan hasil seleksi
// ------------------------------------------------------------
if (is_post()) {
    $backQuery = post_str('back_query');
    $backUrl   = 'admin/seleksi.php' . ($backQuery !== '' && preg_match('/^[\w=&%+.\-]*$/', $backQuery) ? '?' . $backQuery : '');

    verify_csrf_or_fail($backUrl);

    $pendaftaranId = (int) ($_POST['pendaftaran_id'] ?? 0);
    $hasilBaru     = post_str('hasil_seleksi');
    $catatan       = post_str('catatan');

    if (!in_array($hasilBaru, HASIL_SELEKSI, true)) {
        set_flash('danger', 'Hasil seleksi tidak valid.');
        redirect($backUrl);
    }
    if (mb_strlen($catatan) > 1000) {
        set_flash('danger', 'Catatan maksimal 1000 karakter.');
        redirect($backUrl);
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            'SELECT p.*, s.nama_lengkap FROM pendaftaran p JOIN siswa s ON s.id = p.siswa_id WHERE p.id = ? FOR UPDATE'
        );
        $stmt->execute([$pendaftaranId]);
        $p = $stmt->fetch();

        if (!$p) {
            $pdo->rollBack();
            set_flash('danger', 'Data pendaftaran tidak ditemukan.');
            redirect($backUrl);
        }

        if ($p['status_verifikasi'] !== 'Diverifikasi') {
            $pdo->rollBack();
            set_flash('warning', 'Hasil seleksi hanya dapat ditetapkan untuk pendaftar yang sudah Diverifikasi.');
            redirect($backUrl);
        }

        if ($p['hasil_seleksi'] === $hasilBaru) {
            $pdo->rollBack();
            set_flash('info', $p['nama_lengkap'] . ' sudah berstatus ' . $hasilBaru . '.');
            redirect($backUrl);
        }

        // Kunci baris jurusan lalu cek sisa kuota sebelum menyetujui "Diterima"
        $stmt = $pdo->prepare('SELECT * FROM jurusan WHERE id = ? FOR UPDATE');
        $stmt->execute([(int) $p['jurusan_id']]);
        $jurusan = $stmt->fetch();

        if ($hasilBaru === 'Diterima') {
            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM pendaftaran WHERE jurusan_id = ? AND hasil_seleksi = 'Diterima' AND id <> ?"
            );
            $stmt->execute([(int) $p['jurusan_id'], $pendaftaranId]);
            $diterima = (int) $stmt->fetchColumn();

            if ($diterima >= (int) $jurusan['kuota']) {
                $pdo->rollBack();
                set_flash('danger', 'Kuota jurusan ' . $jurusan['nama_jurusan'] . ' sudah penuh (' . $diterima . '/' . (int) $jurusan['kuota'] . '). '
                    . $p['nama_lengkap'] . ' tidak dapat diterima. Tambah kuota di menu Jurusan bila diperlukan.');
                redirect($backUrl);
            }
        }

        $catatanSimpan = $catatan !== '' ? $catatan : $p['catatan_admin'];
        $stmt = $pdo->prepare('UPDATE pendaftaran SET hasil_seleksi = ?, catatan_admin = ? WHERE id = ?');
        $stmt->execute([$hasilBaru, $catatanSimpan, $pendaftaranId]);

        $keterangan = $catatan !== ''
            ? $catatan
            : 'Hasil seleksi diubah dari ' . $p['hasil_seleksi'] . ' menjadi ' . $hasilBaru . ' (jurusan ' . $jurusan['nama_jurusan'] . ').';
        add_riwayat($pdo, $pendaftaranId, 'Seleksi: ' . $hasilBaru, $keterangan, (string) $admin['nama']);
        catat_log(
            $pdo,
            (int) $admin['id'],
            'Penetapan Seleksi',
            $p['no_pendaftaran'] . ' (' . $p['nama_lengkap'] . '): ' . $p['hasil_seleksi'] . ' → ' . $hasilBaru
                . ' pada jurusan ' . $jurusan['nama_jurusan'] . '.' . ($catatan !== '' ? ' Catatan: ' . $catatan : '')
        );

        $pdo->commit();
        set_flash('success', 'Hasil seleksi ' . $p['nama_lengkap'] . ' (' . $p['no_pendaftaran'] . ') ditetapkan: ' . $hasilBaru . '.');
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('danger', 'Gagal menyimpan hasil seleksi.');
    }

    redirect($backUrl);
}

// ------------------------------------------------------------
// Data tampilan
// ------------------------------------------------------------
$filterJurusan = (int) ($_GET['jurusan'] ?? 0);
$filterHasil   = get_str('hasil');

$where  = ["p.status_verifikasi = 'Diverifikasi'"];
$params = [];
if ($filterJurusan > 0) {
    $where[]            = 'p.jurusan_id = :jurusan';
    $params[':jurusan'] = $filterJurusan;
}
if (in_array($filterHasil, HASIL_SELEKSI, true)) {
    $where[]          = 'p.hasil_seleksi = :hasil';
    $params[':hasil'] = $filterHasil;
}

$stmt = $pdo->prepare(
    "SELECT p.id, p.no_pendaftaran, p.tanggal_daftar, p.hasil_seleksi, p.catatan_admin, p.jurusan_id,
            s.nama_lengkap, s.nisn, s.asal_sekolah, s.jenis_kelamin, j.kode AS kode_jurusan, j.nama_jurusan
     FROM pendaftaran p
     JOIN siswa s ON s.id = p.siswa_id
     JOIN jurusan j ON j.id = p.jurusan_id
     WHERE " . implode(' AND ', $where) . "
     ORDER BY FIELD(p.hasil_seleksi, 'Belum Ditentukan', 'Diterima', 'Ditolak'), j.kode, p.tanggal_daftar ASC"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$jurusanStats = get_jurusan_stats($pdo);
$kuotaMap     = [];
foreach ($jurusanStats as $j) {
    $kuotaMap[(int) $j['id']] = $j;
}

$backQuery = http_build_query(array_filter(['jurusan' => $filterJurusan ?: null, 'hasil' => $filterHasil ?: null]));

$pageTitle = 'Seleksi Akhir';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-xl py-4">
    <div class="page-header mb-4">
        <div>
            <h3 class="fw-bold mb-1"><i class="bi bi-trophy me-2 text-primary"></i>Seleksi Akhir</h3>
            <p class="text-muted mb-0">Tetapkan hasil <strong>Diterima</strong> / <strong>Ditolak</strong> untuk pendaftar yang sudah diverifikasi. Sisa kuota dicek otomatis.</p>
        </div>
    </div>

    <!-- Ringkasan kuota -->
    <div class="row g-3 mb-4">
        <?php foreach ($jurusanStats as $j): ?>
            <?php $persen = (int) $j['kuota'] > 0 ? min(100, (int) round((int) $j['total_diterima'] / (int) $j['kuota'] * 100)) : 0; ?>
            <div class="col-6 col-md-4 col-xl">
                <a href="<?= e(url('admin/seleksi.php?jurusan=' . (int) $j['id'])) ?>" class="text-decoration-none">
                    <div class="kuota-card <?= $filterJurusan === (int) $j['id'] ? 'active' : '' ?>">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="fw-bold"><?= e($j['kode']) ?></span>
                            <small class="<?= (int) $j['sisa_kuota'] === 0 ? 'text-danger fw-semibold' : 'text-muted' ?>">Sisa <?= (int) $j['sisa_kuota'] ?></small>
                        </div>
                        <div class="small text-muted mb-2"><?= (int) $j['total_diterima'] ?> / <?= (int) $j['kuota'] ?> diterima</div>
                        <div class="progress" style="height: 6px"><div class="progress-bar <?= $persen >= 100 ? 'bg-danger' : 'bg-success' ?>" style="width: <?= $persen ?>%"></div></div>
                    </div>
                </a>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="card card-soft mb-4">
        <div class="card-body p-3 p-md-4">
            <form method="get" action="<?= e(url('admin/seleksi.php')) ?>" class="row g-2 align-items-end">
                <div class="col-md-5">
                    <label for="jurusan" class="form-label small mb-1">Jurusan</label>
                    <select id="jurusan" name="jurusan" class="form-select">
                        <option value="0">Semua Jurusan</option>
                        <?php foreach ($jurusanStats as $jo): ?>
                            <option value="<?= (int) $jo['id'] ?>" <?= $filterJurusan === (int) $jo['id'] ? 'selected' : '' ?>><?= e($jo['kode'] . ' - ' . $jo['nama_jurusan']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label for="hasil" class="form-label small mb-1">Hasil Seleksi</label>
                    <select id="hasil" name="hasil" class="form-select">
                        <option value="">Semua</option>
                        <?php foreach (HASIL_SELEKSI as $h): ?>
                            <option value="<?= e($h) ?>" <?= $filterHasil === $h ? 'selected' : '' ?>><?= e($h) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1"><i class="bi bi-funnel"></i> Filter</button>
                    <a href="<?= e(url('admin/seleksi.php')) ?>" class="btn btn-light" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
                </div>
            </form>
        </div>
    </div>

    <div class="card card-soft">
        <div class="card-header bg-transparent border-0 pt-4 px-4"><h6 class="fw-bold mb-0">Pendaftar Terverifikasi (<?= count($rows) ?>)</h6></div>
        <div class="card-body px-4 pb-4">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr><th>No. Pendaftaran</th><th>Nama</th><th>Asal Sekolah</th><th>Jurusan</th><th class="text-center">Sisa Kuota</th><th>Hasil Saat Ini</th><th style="min-width: 360px">Tetapkan Hasil</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <?php
                            $jStat    = $kuotaMap[(int) $r['jurusan_id']] ?? null;
                            $sisa     = $jStat ? (int) $jStat['sisa_kuota'] : 0;
                            $bisaTerima = $sisa > 0 || $r['hasil_seleksi'] === 'Diterima';
                            ?>
                            <tr>
                                <td class="font-monospace small"><?= e($r['no_pendaftaran']) ?></td>
                                <td>
                                    <div class="fw-semibold"><?= e($r['nama_lengkap']) ?></div>
                                    <small class="text-muted">NISN <?= e($r['nisn']) ?></small>
                                </td>
                                <td class="small"><?= e($r['asal_sekolah']) ?></td>
                                <td><span class="badge bg-primary-subtle text-primary" title="<?= e($r['nama_jurusan']) ?>"><?= e($r['kode_jurusan']) ?></span></td>
                                <td class="text-center fw-semibold <?= $sisa === 0 ? 'text-danger' : 'text-success' ?>"><?= $sisa ?></td>
                                <td><?= status_badge($r['hasil_seleksi']) ?></td>
                                <td>
                                    <form method="post" action="<?= e(url('admin/seleksi.php')) ?>" class="d-flex flex-wrap gap-2 seleksi-form"
                                          data-confirm="Tetapkan hasil seleksi untuk <?= e($r['nama_lengkap']) ?>?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="pendaftaran_id" value="<?= (int) $r['id'] ?>">
                                        <input type="hidden" name="back_query" value="<?= e($backQuery) ?>">
                                        <select name="hasil_seleksi" class="form-select form-select-sm" style="max-width: 170px" required>
                                            <?php foreach (HASIL_SELEKSI as $h): ?>
                                                <option value="<?= e($h) ?>" <?= $r['hasil_seleksi'] === $h ? 'selected' : '' ?>
                                                    <?= $h === 'Diterima' && !$bisaTerima ? 'disabled' : '' ?>>
                                                    <?= e($h) ?><?= $h === 'Diterima' && !$bisaTerima ? ' (kuota penuh)' : '' ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <input type="text" name="catatan" maxlength="1000" class="form-control form-control-sm flex-grow-1" style="min-width: 120px" placeholder="Catatan (opsional)">
                                        <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-check2"></i> Simpan</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($rows)): ?>
                            <tr><td colspan="7" class="text-center text-muted py-4">Belum ada pendaftar terverifikasi yang sesuai filter. Verifikasi pendaftar terlebih dahulu di menu <a href="<?= e(url('admin/verifikasi.php')) ?>">Verifikasi</a>.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
