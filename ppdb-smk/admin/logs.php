<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';

require_role(['admin']);

// ------------------------------------------------------------
// Filter: kata kunci, jenis aksi, tanggal
// ------------------------------------------------------------
$q          = get_str('q');
$filterAksi = get_str('aksi');
$tanggal    = get_str('tanggal');

$daftarAksi = $pdo->query('SELECT DISTINCT aksi FROM activity_logs ORDER BY aksi')->fetchAll(PDO::FETCH_COLUMN);
if (!in_array($filterAksi, $daftarAksi, true)) {
    $filterAksi = '';
}
$tglValid = DateTime::createFromFormat('!Y-m-d', $tanggal);
if (!$tglValid || $tglValid->format('Y-m-d') !== $tanggal) {
    $tanggal = '';
}

$where  = ['1 = 1'];
$params = [];
if ($q !== '') {
    $where[] = '(u.nama LIKE :q1 OR u.email LIKE :q2 OR l.aksi LIKE :q3 OR l.keterangan LIKE :q4 OR l.ip_address LIKE :q5)';
    for ($i = 1; $i <= 5; $i++) {
        $params[':q' . $i] = '%' . $q . '%';
    }
}
if ($filterAksi !== '') {
    $where[]         = 'l.aksi = :aksi';
    $params[':aksi'] = $filterAksi;
}
if ($tanggal !== '') {
    // Rentang waktu satu hari (memakai index created_at)
    $where[]          = 'l.created_at >= :mulai AND l.created_at < :sampai';
    $params[':mulai']  = $tanggal . ' 00:00:00';
    $params[':sampai'] = (clone $tglValid)->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
}
$whereSql = implode(' AND ', $where);

$stmt = $pdo->prepare("SELECT COUNT(*) FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id WHERE {$whereSql}");
$stmt->execute($params);
$pg = paginate((int) $stmt->fetchColumn(), 15);

$stmt = $pdo->prepare(
    "SELECT l.id, l.user_id, l.aksi, l.keterangan, l.ip_address, l.created_at,
            u.nama, u.email, u.role
     FROM activity_logs l
     LEFT JOIN users u ON u.id = l.user_id
     WHERE {$whereSql}
     ORDER BY l.created_at DESC, l.id DESC
     LIMIT " . (int) $pg['per_page'] . ' OFFSET ' . (int) $pg['offset']
);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$totalHariIni = (int) $pdo->query('SELECT COUNT(*) FROM activity_logs WHERE created_at >= CURRENT_DATE')->fetchColumn();
$totalSemua   = (int) $pdo->query('SELECT COUNT(*) FROM activity_logs')->fetchColumn();

/** Warna badge berdasarkan jenis aksi. */
function aksi_badge(string $aksi): string
{
    $class = 'text-bg-secondary';
    if (str_starts_with($aksi, 'Hapus') || $aksi === 'Login Gagal') {
        $class = 'text-bg-danger';
    } elseif (str_starts_with($aksi, 'Tambah') || $aksi === 'Registrasi Akun' || $aksi === 'Login') {
        $class = 'text-bg-success';
    } elseif (str_starts_with($aksi, 'Ubah') || str_starts_with($aksi, 'Isi')) {
        $class = 'text-bg-warning';
    } elseif ($aksi === 'Penetapan Seleksi' || $aksi === 'Pendaftaran Jurusan') {
        $class = 'text-bg-primary';
    } elseif ($aksi === 'Upload Berkas' || $aksi === 'Ekspor CSV') {
        $class = 'text-bg-info';
    }
    return '<span class="badge ' . $class . '">' . e($aksi) . '</span>';
}

$filterParams = ['q' => $q, 'aksi' => $filterAksi, 'tanggal' => $tanggal];

$pageTitle = 'Log Aktivitas';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-xl py-4">
    <div class="page-header mb-4">
        <div>
            <h3 class="fw-bold mb-1"><i class="bi bi-journal-text me-2 text-primary"></i>Log Aktivitas</h3>
            <p class="text-muted mb-0">Riwayat aktivitas penting seluruh pengguna: login, pengelolaan akun, verifikasi, seleksi, dan lainnya.</p>
        </div>
        <div class="d-flex gap-3 small">
            <div class="mini-stat"><span class="text-muted d-block">Hari ini</span><span class="fs-5 fw-bold"><?= $totalHariIni ?></span></div>
            <div class="mini-stat"><span class="text-muted d-block">Total log</span><span class="fs-5 fw-bold"><?= $totalSemua ?></span></div>
        </div>
    </div>

    <div class="card card-soft mb-4">
        <div class="card-body p-3 p-md-4">
            <form method="get" action="<?= e(url('admin/logs.php')) ?>" class="row g-2 align-items-end">
                <div class="col-md-5">
                    <label for="q" class="form-label small mb-1">Cari</label>
                    <input type="search" id="q" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Nama, email, aksi, keterangan, atau IP">
                </div>
                <div class="col-6 col-md-3">
                    <label for="aksi" class="form-label small mb-1">Jenis Aksi</label>
                    <select id="aksi" name="aksi" class="form-select">
                        <option value="">Semua Aksi</option>
                        <?php foreach ($daftarAksi as $a): ?>
                            <option value="<?= e($a) ?>" <?= $filterAksi === $a ? 'selected' : '' ?>><?= e($a) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label for="tanggal" class="form-label small mb-1">Tanggal</label>
                    <input type="date" id="tanggal" name="tanggal" class="form-control" value="<?= e($tanggal) ?>">
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1"><i class="bi bi-funnel"></i> Filter</button>
                    <a href="<?= e(url('admin/logs.php')) ?>" class="btn btn-light" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
                </div>
            </form>
        </div>
    </div>

    <div class="card card-soft">
        <div class="card-header bg-transparent border-0 pt-4 px-4 d-flex flex-wrap justify-content-between gap-2">
            <h6 class="fw-bold mb-0">Riwayat Aktivitas</h6>
            <small class="text-muted"><?= e(pagination_info($pg)) ?></small>
        </div>
        <div class="card-body px-4 pb-4">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr><th style="width: 160px">Waktu</th><th style="width: 230px">Pengguna</th><th>Aksi</th><th>Keterangan</th><th>IP Address</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td class="small text-nowrap"><?= e(format_tanggal($log['created_at'], true)) ?></td>
                                <td>
                                    <?php if ($log['user_id'] !== null && $log['nama'] !== null): ?>
                                        <div class="fw-semibold small"><?= e($log['nama']) ?> <?= role_badge($log['role']) ?></div>
                                        <small class="text-muted"><?= e($log['email']) ?></small>
                                    <?php else: ?>
                                        <span class="fst-italic text-muted"><i class="bi bi-person-x me-1"></i>Akun Dihapus</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-nowrap"><?= aksi_badge((string) $log['aksi']) ?></td>
                                <td class="small"><?= e($log['keterangan']) ?></td>
                                <td class="font-monospace small text-nowrap"><?= e($log['ip_address']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($logs)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">Belum ada log aktivitas yang sesuai filter.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="d-flex justify-content-end mt-3">
                <?= pagination_html($pg, 'admin/logs.php', $filterParams) ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
