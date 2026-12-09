<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';

require_role(['admin']);

$admin = current_user();

// ------------------------------------------------------------
// Filter: pencarian (nama/email/ID) & role
// ------------------------------------------------------------
$q          = get_str('q');
$filterRole = get_str('role');
if (!array_key_exists($filterRole, ROLES)) {
    $filterRole = '';
}

$where  = ['1 = 1'];
$params = [];
if ($q !== '') {
    $qId = ltrim($q, '#');
    if (ctype_digit($qId)) {
        $where[]       = '(u.id = :id OR u.nama LIKE :q1 OR u.email LIKE :q2)';
        $params[':id'] = (int) $qId;
    } else {
        $where[] = '(u.nama LIKE :q1 OR u.email LIKE :q2)';
    }
    $params[':q1'] = '%' . $q . '%';
    $params[':q2'] = '%' . $q . '%';
}
if ($filterRole !== '') {
    $where[]         = 'u.role = :role';
    $params[':role'] = $filterRole;
}
$whereSql = implode(' AND ', $where);

// ------------------------------------------------------------
// Ekspor CSV (mengikuti pencarian & filter aktif, tanpa pagination)
// ------------------------------------------------------------
if (get_str('export') === 'csv') {
    $stmt = $pdo->prepare(
        "SELECT u.id, u.nama, u.email, u.role, u.created_at, u.updated_at
         FROM users u WHERE {$whereSql} ORDER BY u.id ASC"
    );
    $stmt->execute($params);
    $exportRows = $stmt->fetchAll();

    catat_log($pdo, (int) $admin['id'], 'Ekspor CSV', 'Mengekspor data pengguna (' . count($exportRows) . ' data'
        . ($q !== '' ? ', kata kunci "' . $q . '"' : '') . ($filterRole !== '' ? ', role ' . $filterRole : '') . ').');

    $filename = 'data-pengguna-' . date('Ymd-His') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8 untuk Excel
    $delimiter = ';';
    fputcsv($out, ['ID', 'Nama', 'Email', 'Role', 'Dibuat', 'Diperbarui'], $delimiter, '"', '\\');
    foreach ($exportRows as $r) {
        fputcsv($out, [
            (int) $r['id'],
            csv_safe($r['nama']),
            csv_safe($r['email']),
            role_label($r['role']),
            $r['created_at'] ? date('d/m/Y H:i', (int) strtotime((string) $r['created_at'])) : '',
            $r['updated_at'] ? date('d/m/Y H:i', (int) strtotime((string) $r['updated_at'])) : '',
        ], $delimiter, '"', '\\');
    }
    fclose($out);
    exit;
}

// ------------------------------------------------------------
// Data tabel dengan pagination 10 data per halaman
// ------------------------------------------------------------
$stmt = $pdo->prepare("SELECT COUNT(*) FROM users u WHERE {$whereSql}");
$stmt->execute($params);
$pg = paginate((int) $stmt->fetchColumn(), 10);

$stmt = $pdo->prepare(
    "SELECT u.id, u.nama, u.email, u.role, u.created_at, u.updated_at,
            (SELECT COUNT(*) FROM siswa s JOIN pendaftaran p ON p.siswa_id = s.id WHERE s.user_id = u.id) AS jumlah_pendaftaran
     FROM users u
     WHERE {$whereSql}
     ORDER BY u.id ASC
     LIMIT " . (int) $pg['per_page'] . ' OFFSET ' . (int) $pg['offset']
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Jumlah akun per role (untuk kartu ringkasan)
$roleCounts = array_fill_keys(array_keys(ROLES), 0);
foreach ($pdo->query('SELECT role, COUNT(*) AS jumlah FROM users GROUP BY role')->fetchAll() as $rc) {
    $roleCounts[$rc['role']] = (int) $rc['jumlah'];
}
$jumlahAdmin = $roleCounts['admin'];

$filterParams = ['q' => $q, 'role' => $filterRole];
$exportQuery  = http_build_query(array_filter($filterParams + ['export' => 'csv'], static fn ($v) => $v !== ''));
$backQuery    = http_build_query(array_filter($filterParams + ['page' => $pg['page'] > 1 ? (string) $pg['page'] : ''], static fn ($v) => $v !== ''));

$pageTitle = 'Manajemen Pengguna';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-xl py-4">
    <div class="page-header mb-4">
        <div>
            <h3 class="fw-bold mb-1"><i class="bi bi-person-gear me-2 text-primary"></i>Manajemen Pengguna</h3>
            <p class="text-muted mb-0">Kelola akun admin, panitia, verifikator, dan calon siswa beserta hak aksesnya.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(url('admin/user_tambah.php')) ?>" class="btn btn-primary"><i class="bi bi-person-plus me-1"></i>Tambah Pengguna</a>
            <a href="<?= e(url('admin/users.php?' . $exportQuery)) ?>" class="btn btn-success"><i class="bi bi-filetype-csv me-1"></i>Ekspor CSV</a>
        </div>
    </div>

    <!-- Ringkasan per role (klik untuk memfilter) -->
    <div class="row g-3 mb-4 row-cols-2 row-cols-md-4">
        <?php foreach (ROLES as $roleKey => $roleName): ?>
            <div class="col">
                <a href="<?= e(url('admin/users.php?role=' . $roleKey)) ?>" class="text-decoration-none">
                    <div class="kuota-card <?= $filterRole === $roleKey ? 'active' : '' ?>">
                        <div class="d-flex justify-content-between align-items-center">
                            <?= role_badge($roleKey) ?>
                            <span class="fs-4 fw-bold"><?= $roleCounts[$roleKey] ?></span>
                        </div>
                        <small class="text-muted">akun <?= e(strtolower($roleName)) ?></small>
                    </div>
                </a>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="card card-soft mb-4">
        <div class="card-body p-3 p-md-4">
            <form method="get" action="<?= e(url('admin/users.php')) ?>" class="row g-2 align-items-end">
                <div class="col-md-6">
                    <label for="q" class="form-label small mb-1">Cari</label>
                    <input type="search" id="q" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Nama, email, atau ID (contoh: 5)">
                </div>
                <div class="col-md-3">
                    <label for="role" class="form-label small mb-1">Role</label>
                    <select id="role" name="role" class="form-select">
                        <option value="">Semua Role</option>
                        <?php foreach (ROLES as $roleKey => $roleName): ?>
                            <option value="<?= e($roleKey) ?>" <?= $filterRole === $roleKey ? 'selected' : '' ?>><?= e($roleName) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1"><i class="bi bi-search"></i> Cari</button>
                    <a href="<?= e(url('admin/users.php')) ?>" class="btn btn-light" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
                </div>
            </form>
        </div>
    </div>

    <div class="card card-soft">
        <div class="card-header bg-transparent border-0 pt-4 px-4 d-flex flex-wrap justify-content-between gap-2">
            <h6 class="fw-bold mb-0">Daftar Pengguna</h6>
            <small class="text-muted"><?= e(pagination_info($pg)) ?></small>
        </div>
        <div class="card-body px-4 pb-4">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>ID</th><th>Nama</th><th>Email</th><th>Role</th><th>Dibuat</th><th>Diperbarui</th><th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <?php
                            $isSelf       = (int) $r['id'] === (int) $admin['id'];
                            $isLastAdmin  = $r['role'] === 'admin' && $jumlahAdmin <= 1;
                            $punyaDaftar  = (int) $r['jumlah_pendaftaran'] > 0;
                            $alasanKunci  = $isSelf ? 'Anda tidak dapat menghapus akun sendiri'
                                : ($isLastAdmin ? 'Admin terakhir tidak boleh dihapus'
                                : ($punyaDaftar ? 'Siswa sudah memiliki riwayat pendaftaran' : ''));
                            ?>
                            <tr class="<?= $isSelf ? 'table-primary' : '' ?>">
                                <td class="font-monospace small">#<?= (int) $r['id'] ?></td>
                                <td>
                                    <span class="fw-semibold"><?= e($r['nama']) ?></span>
                                    <?php if ($isSelf): ?><span class="badge text-bg-dark ms-1">Anda</span><?php endif; ?>
                                </td>
                                <td class="small"><?= e($r['email']) ?></td>
                                <td><?= role_badge($r['role']) ?></td>
                                <td class="small text-nowrap"><?= e(format_tanggal($r['created_at'], true)) ?></td>
                                <td class="small text-nowrap"><?= e(format_tanggal($r['updated_at'], true)) ?></td>
                                <td class="text-end text-nowrap">
                                    <a href="<?= e(url('admin/user_edit.php?id=' . (int) $r['id'])) ?>" class="btn btn-sm btn-outline-warning" title="Edit"><i class="bi bi-pencil"></i></a>
                                    <?php if ($alasanKunci !== ''): ?>
                                        <span class="d-inline-block" tabindex="0" title="<?= e($alasanKunci) ?>">
                                            <button type="button" class="btn btn-sm btn-outline-secondary" disabled><i class="bi bi-trash"></i></button>
                                        </span>
                                    <?php else: ?>
                                        <form method="post" action="<?= e(url('admin/user_hapus.php')) ?>" class="d-inline"
                                              data-confirm="Hapus pengguna <?= e($r['nama']) ?> (<?= e($r['email']) ?>)? Tindakan ini tidak dapat dibatalkan.">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                            <input type="hidden" name="back" value="<?= e($backQuery) ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus"><i class="bi bi-trash"></i></button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($rows)): ?>
                            <tr><td colspan="7" class="text-center text-muted py-4">Tidak ada pengguna yang sesuai pencarian/filter.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
                <small class="text-muted"><i class="bi bi-info-circle me-1"></i>Tombol hapus nonaktif untuk akun Anda sendiri, admin terakhir, dan siswa yang sudah mendaftar.</small>
                <?= pagination_html($pg, 'admin/users.php', $filterParams) ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
