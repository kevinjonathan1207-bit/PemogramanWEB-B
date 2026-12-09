<?php
/**
 * LaundryCrafty - Transaksi (Admin & Kasir)
 * - Input transaksi baru (total_harga dihitung ulang di server)
 * - Ubah status cepat: Proses / Selesai / Sudah Diambil
 * - Cetak nota, hapus transaksi (khusus admin)
 */

require_once __DIR__ . '/../config/app.php';
require_login();

$errors = [];
$old    = [
    'id_pelanggan'    => (string) (int) query('pelanggan'),
    'id_layanan'      => '',
    'tanggal_masuk'   => date('Y-m-d'),
    'tanggal_selesai' => date('Y-m-d', strtotime('+2 days')),
    'berat'           => '',
];

/* ---------- Proses aksi POST ---------- */
if (is_post()) {
    require_csrf('transaksi/index.php');
    $action = post('action');

    if ($action === 'create') {
        $old = [
            'id_pelanggan'    => post('id_pelanggan'),
            'id_layanan'      => post('id_layanan'),
            'tanggal_masuk'   => post('tanggal_masuk'),
            'tanggal_selesai' => post('tanggal_selesai'),
            'berat'           => post('berat'),
        ];

        // Pelanggan
        $pelanggan = null;
        if (!ctype_digit($old['id_pelanggan'])) {
            $errors['id_pelanggan'] = 'Pilih pelanggan.';
        } else {
            $pelanggan = db_one('SELECT id_pelanggan, nama FROM pelanggan WHERE id_pelanggan = :id', ['id' => (int) $old['id_pelanggan']]);
            if (!$pelanggan) {
                $errors['id_pelanggan'] = 'Pelanggan tidak ditemukan.';
            }
        }

        // Layanan (harga diambil dari database, bukan dari input klien)
        $layanan = null;
        if (!ctype_digit($old['id_layanan'])) {
            $errors['id_layanan'] = 'Pilih jenis layanan.';
        } else {
            $layanan = db_one('SELECT id_layanan, nama_layanan, harga_per_kg FROM layanan WHERE id_layanan = :id', ['id' => (int) $old['id_layanan']]);
            if (!$layanan) {
                $errors['id_layanan'] = 'Layanan tidak ditemukan.';
            }
        }

        // Tanggal
        if (!valid_date($old['tanggal_masuk'])) {
            $errors['tanggal_masuk'] = 'Tanggal masuk tidak valid.';
        }
        if (!valid_date($old['tanggal_selesai'])) {
            $errors['tanggal_selesai'] = 'Tanggal selesai tidak valid.';
        } elseif (!isset($errors['tanggal_masuk']) && $old['tanggal_selesai'] < $old['tanggal_masuk']) {
            $errors['tanggal_selesai'] = 'Tanggal selesai tidak boleh sebelum tanggal masuk.';
        }

        // Berat
        $berat = parse_decimal($old['berat']);
        if ($old['berat'] === '') {
            $errors['berat'] = 'Berat cucian wajib diisi.';
        } elseif ($berat === null || $berat < 0.1) {
            $errors['berat'] = 'Berat minimal 0,1 kg (maks. 2 angka desimal).';
        } elseif ($berat > 9999.99) {
            $errors['berat'] = 'Berat maksimal 9.999,99 kg.';
        }

        // Hitung total di server: total_harga = berat * harga_per_kg
        $totalHarga = 0.0;
        if (!$errors) {
            $totalHarga = round($berat * (float) $layanan['harga_per_kg'], 2);
            if ($totalHarga > 9999999999.99) {
                $errors['berat'] = 'Total harga melebihi batas maksimum.';
            }
        }

        if (!$errors) {
            db_execute(
                'INSERT INTO transaksi (id_pelanggan, id_layanan, tanggal_masuk, tanggal_selesai, berat, total_harga, status)
                 VALUES (:id_pelanggan, :id_layanan, :tanggal_masuk, :tanggal_selesai, :berat, :total_harga, :status)',
                [
                    'id_pelanggan'    => (int) $pelanggan['id_pelanggan'],
                    'id_layanan'      => (int) $layanan['id_layanan'],
                    'tanggal_masuk'   => $old['tanggal_masuk'],
                    'tanggal_selesai' => $old['tanggal_selesai'],
                    'berat'           => number_format($berat, 2, '.', ''),
                    'total_harga'     => number_format($totalHarga, 2, '.', ''),
                    'status'          => 'Proses',
                ]
            );
            $newId = (int) db()->lastInsertId();
            $kode  = kode_transaksi($newId, $old['tanggal_masuk']);

            set_flash(
                'success',
                'Transaksi ' . $kode . ' untuk ' . $pelanggan['nama'] . ' berhasil disimpan. Total: ' . rupiah($totalHarga) . '.',
                url('transaksi/nota.php?id=' . $newId),
                'Cetak nota'
            );
            redirect('transaksi/index.php');
        }
    } elseif ($action === 'status') {
        $id     = (int) post('id');
        $status = post('status');

        if (!in_array($status, STATUS_LIST, true)) {
            set_flash('danger', 'Status tidak valid.');
        } else {
            $trx = db_one('SELECT id_transaksi, tanggal_masuk, status FROM transaksi WHERE id_transaksi = :id', ['id' => $id]);
            if (!$trx) {
                set_flash('danger', 'Transaksi tidak ditemukan.');
            } elseif ($trx['status'] === $status) {
                set_flash('info', 'Status transaksi ' . kode_transaksi($trx['id_transaksi'], $trx['tanggal_masuk']) . ' sudah "' . $status . '".');
            } else {
                db_execute('UPDATE transaksi SET status = :status WHERE id_transaksi = :id', ['status' => $status, 'id' => $id]);
                set_flash('success', 'Status transaksi ' . kode_transaksi($trx['id_transaksi'], $trx['tanggal_masuk']) . ' diubah menjadi "' . $status . '".');
            }
        }
        // Kembali ke halaman/filter sebelumnya (hanya parameter yang diizinkan)
        parse_str(post('return'), $returnParams);
        $returnParams = array_filter(
            array_intersect_key($returnParams, array_flip(['q', 'tanggal', 'status', 'page'])),
            static fn ($v) => is_string($v) && $v !== ''
        );
        redirect('transaksi/index.php' . ($returnParams ? '?' . http_build_query($returnParams) : ''));
    } elseif ($action === 'delete') {
        if (!is_admin()) {
            set_flash('danger', 'Hanya admin yang dapat menghapus transaksi.');
            redirect('transaksi/index.php');
        }

        $id  = (int) post('id');
        $trx = db_one('SELECT id_transaksi, tanggal_masuk FROM transaksi WHERE id_transaksi = :id', ['id' => $id]);
        if (!$trx) {
            set_flash('danger', 'Transaksi tidak ditemukan.');
        } else {
            db_execute('DELETE FROM transaksi WHERE id_transaksi = :id', ['id' => $id]);
            set_flash('success', 'Transaksi ' . kode_transaksi($trx['id_transaksi'], $trx['tanggal_masuk']) . ' berhasil dihapus.');
        }
        redirect('transaksi/index.php');
    } else {
        set_flash('danger', 'Aksi tidak dikenali.');
        redirect('transaksi/index.php');
    }
}

/* ---------- Data untuk form ---------- */
$pelangganOptions = db_all('SELECT id_pelanggan, nama, no_hp FROM pelanggan ORDER BY nama ASC');
$layananOptions   = db_all('SELECT id_layanan, nama_layanan, harga_per_kg FROM layanan ORDER BY harga_per_kg ASC, nama_layanan ASC');

/* ---------- Filter & daftar transaksi ---------- */
$q            = mb_substr(query('q'), 0, 100);
$tanggal      = query('tanggal');
$statusFilter = query('status');

$conditions = [];
$params     = [];

if ($q !== '') {
    $qCondition = 'p.nama LIKE :q1 OR p.no_hp LIKE :q2';
    $params['q1'] = '%' . $q . '%';
    $params['q2'] = '%' . $q . '%';

    // Mendukung pencarian kode transaksi, contoh: TRX-20261209-0001
    if (preg_match('/^TRX-?\d{0,8}-?0*(\d+)$/i', $q, $match)) {
        $qCondition .= ' OR t.id_transaksi = :qid';
        $params['qid'] = (int) $match[1];
    }
    $conditions[] = '(' . $qCondition . ')';
}

if ($tanggal !== '') {
    if (valid_date($tanggal)) {
        $conditions[]       = 't.tanggal_masuk = :tanggal';
        $params['tanggal'] = $tanggal;
    } else {
        $tanggal = '';
    }
}

if ($statusFilter !== '') {
    if (in_array($statusFilter, STATUS_LIST, true)) {
        $conditions[]      = 't.status = :status';
        $params['status'] = $statusFilter;
    } else {
        $statusFilter = '';
    }
}

$where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
$from  = 'FROM transaksi t
          INNER JOIN pelanggan p ON p.id_pelanggan = t.id_pelanggan
          INNER JOIN layanan l ON l.id_layanan = t.id_layanan';

$totalRows = (int) db_value("SELECT COUNT(*) {$from} {$where}", $params);
$pager     = paginate($totalRows);

$transaksiList = db_all(
    "SELECT t.id_transaksi, t.tanggal_masuk, t.tanggal_selesai, t.berat, t.total_harga, t.status,
            p.nama, p.no_hp, l.nama_layanan, l.harga_per_kg
     {$from}
     {$where}
     ORDER BY t.tanggal_masuk DESC, t.id_transaksi DESC
     LIMIT :limit OFFSET :offset",
    $params + ['limit' => $pager['limit'], 'offset' => $pager['offset']]
);

$filterParams = array_filter(['q' => $q, 'tanggal' => $tanggal, 'status' => $statusFilter], 'strlen');
if ($pager['page'] > 1) {
    $filterParams['page'] = $pager['page'];
}
$returnQuery = http_build_query($filterParams);
unset($filterParams['page']);

$pageTitle  = 'Transaksi';
$activeMenu = 'transaksi';
require __DIR__ . '/../includes/header.php';
?>

<!-- Form transaksi baru -->
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-cart-plus me-1 text-primary"></i> Input Transaksi Baru</h2>
        <a href="<?= e(url('pelanggan/index.php')) ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-person-plus me-1"></i> Pelanggan Baru</a>
    </div>
    <div class="card-body">
        <?php if (!$pelangganOptions || !$layananOptions): ?>
            <div class="alert alert-warning mb-0">
                <i class="bi bi-exclamation-triangle me-1"></i>
                Data <?= !$pelangganOptions ? '<strong>pelanggan</strong>' : '' ?><?= (!$pelangganOptions && !$layananOptions) ? ' dan ' : '' ?><?= !$layananOptions ? '<strong>layanan</strong>' : '' ?>
                belum tersedia. Tambahkan terlebih dahulu sebelum membuat transaksi.
            </div>
        <?php else: ?>
            <form method="post" action="<?= e(url('transaksi/index.php')) ?>" class="needs-validation" id="formTransaksi" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create">

                <div class="row g-3">
                    <div class="col-md-6 col-xl-3">
                        <label for="id_pelanggan" class="form-label">Pelanggan <span class="text-danger">*</span></label>
                        <select class="form-select<?= invalid_class($errors, 'id_pelanggan') ?>" id="id_pelanggan" name="id_pelanggan" required>
                            <option value="">-- Pilih pelanggan --</option>
                            <?php foreach ($pelangganOptions as $pel): ?>
                                <option value="<?= (int) $pel['id_pelanggan'] ?>" <?= (string) $pel['id_pelanggan'] === $old['id_pelanggan'] ? 'selected' : '' ?>>
                                    <?= e($pel['nama']) ?> (<?= e($pel['no_hp']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback">Pilih pelanggan.</div>
                        <?= field_error($errors, 'id_pelanggan') ?>
                    </div>

                    <div class="col-md-6 col-xl-3">
                        <label for="id_layanan" class="form-label">Jenis Layanan <span class="text-danger">*</span></label>
                        <select class="form-select<?= invalid_class($errors, 'id_layanan') ?>" id="id_layanan" name="id_layanan" required>
                            <option value="" data-harga="0">-- Pilih layanan --</option>
                            <?php foreach ($layananOptions as $lay): ?>
                                <option value="<?= (int) $lay['id_layanan'] ?>" data-harga="<?= e((float) $lay['harga_per_kg']) ?>"
                                    <?= (string) $lay['id_layanan'] === $old['id_layanan'] ? 'selected' : '' ?>>
                                    <?= e($lay['nama_layanan']) ?> &mdash; <?= e(rupiah($lay['harga_per_kg'])) ?>/kg
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback">Pilih jenis layanan.</div>
                        <?= field_error($errors, 'id_layanan') ?>
                    </div>

                    <div class="col-sm-6 col-xl-3">
                        <label for="tanggal_masuk" class="form-label">Tanggal Masuk <span class="text-danger">*</span></label>
                        <input type="date" class="form-control<?= invalid_class($errors, 'tanggal_masuk') ?>" id="tanggal_masuk" name="tanggal_masuk"
                               value="<?= e($old['tanggal_masuk']) ?>" required>
                        <div class="invalid-feedback">Tanggal masuk wajib diisi.</div>
                        <?= field_error($errors, 'tanggal_masuk') ?>
                    </div>

                    <div class="col-sm-6 col-xl-3">
                        <label for="tanggal_selesai" class="form-label">Tanggal Selesai <span class="text-danger">*</span></label>
                        <input type="date" class="form-control<?= invalid_class($errors, 'tanggal_selesai') ?>" id="tanggal_selesai" name="tanggal_selesai"
                               value="<?= e($old['tanggal_selesai']) ?>" min="<?= e(valid_date($old['tanggal_masuk']) ? $old['tanggal_masuk'] : '') ?>"
                               data-min-from="tanggal_masuk" required>
                        <div class="invalid-feedback">Tanggal selesai wajib diisi dan tidak boleh sebelum tanggal masuk.</div>
                        <?= field_error($errors, 'tanggal_selesai') ?>
                    </div>

                    <div class="col-sm-6 col-xl-3">
                        <label for="berat" class="form-label">Berat Cucian <span class="text-danger">*</span></label>
                        <div class="input-group has-validation">
                            <input type="number" class="form-control<?= invalid_class($errors, 'berat') ?>" id="berat" name="berat"
                                   value="<?= e($old['berat']) ?>" min="0.1" max="9999.99" step="0.01" required placeholder="0,00" inputmode="decimal">
                            <span class="input-group-text">kg</span>
                            <div class="invalid-feedback">Berat minimal 0,1 kg dan maksimal 9.999,99 kg.</div>
                        </div>
                        <?= field_error($errors, 'berat') ?>
                    </div>

                    <div class="col-sm-6 col-xl-3">
                        <label class="form-label">Harga per Kg</label>
                        <div class="form-control bg-body-tertiary" id="harga_per_kg_display">Rp 0</div>
                    </div>

                    <div class="col-md-6 col-xl-3">
                        <label class="form-label">Total Harga</label>
                        <div class="total-box" id="total_harga_display" aria-live="polite">Rp 0</div>
                        <div class="form-text">Total = berat &times; harga/kg (dihitung otomatis)</div>
                    </div>

                    <div class="col-md-6 col-xl-3 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary w-100 py-2"><i class="bi bi-save me-1"></i> Simpan Transaksi</button>
                    </div>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<!-- Daftar transaksi -->
<div class="card">
    <div class="card-header">
        <div class="d-flex flex-column flex-xl-row justify-content-between align-items-xl-center gap-2">
            <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-list-ul me-1 text-primary"></i> Daftar Transaksi
                <span class="badge text-bg-light border ms-1"><?= $totalRows ?></span></h2>
            <form method="get" action="<?= e(url('transaksi/index.php')) ?>" class="row g-2 align-items-center filter-form" role="search">
                <div class="col-12 col-sm-auto">
                    <input type="search" name="q" class="form-control form-control-sm" value="<?= e($q) ?>" maxlength="100" placeholder="Cari nama / no. HP / kode">
                </div>
                <div class="col-6 col-sm-auto">
                    <input type="date" name="tanggal" class="form-control form-control-sm" value="<?= e($tanggal) ?>" title="Tanggal masuk">
                </div>
                <div class="col-6 col-sm-auto">
                    <select name="status" class="form-select form-select-sm" title="Status">
                        <option value="">Semua status</option>
                        <?php foreach (STATUS_LIST as $st): ?>
                            <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-auto">
                    <button class="btn btn-sm btn-primary" type="submit"><i class="bi bi-funnel me-1"></i>Filter</button>
                    <?php if ($filterParams): ?>
                        <a href="<?= e(url('transaksi/index.php')) ?>" class="btn btn-sm btn-outline-secondary" title="Reset filter"><i class="bi bi-x-lg"></i></a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
    <div class="card-body p-0">
        <?php if (!$transaksiList): ?>
            <div class="empty-state">
                <i class="bi bi-inbox"></i>
                <p class="mb-0"><?= $filterParams ? 'Tidak ada transaksi yang cocok dengan filter.' : 'Belum ada transaksi.' ?></p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 table-transaksi">
                    <thead>
                    <tr>
                        <th>Kode</th>
                        <th>Pelanggan</th>
                        <th>Layanan</th>
                        <th class="text-end">Berat</th>
                        <th class="text-end">Total</th>
                        <th>Masuk / Selesai</th>
                        <th>Status</th>
                        <th class="text-center">Ubah Status</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($transaksiList as $trx): ?>
                        <?php $kode = kode_transaksi($trx['id_transaksi'], $trx['tanggal_masuk']); ?>
                        <tr>
                            <td class="text-nowrap"><span class="fw-semibold font-monospace small"><?= e($kode) ?></span></td>
                            <td>
                                <div class="fw-semibold"><?= e($trx['nama']) ?></div>
                                <small class="text-secondary"><?= e($trx['no_hp']) ?></small>
                            </td>
                            <td><?= e($trx['nama_layanan']) ?></td>
                            <td class="text-end text-nowrap"><?= e(format_berat($trx['berat'])) ?></td>
                            <td class="text-end text-nowrap fw-semibold"><?= e(rupiah($trx['total_harga'])) ?></td>
                            <td class="text-nowrap small">
                                <div><i class="bi bi-box-arrow-in-down text-secondary me-1"></i><?= e(tgl_indo($trx['tanggal_masuk'])) ?></div>
                                <div><i class="bi bi-flag text-secondary me-1"></i><?= e(tgl_indo($trx['tanggal_selesai'])) ?></div>
                            </td>
                            <td class="text-nowrap"><?= status_badge($trx['status']) ?></td>
                            <td class="text-center">
                                <form method="post" action="<?= e(url('transaksi/index.php')) ?>" class="btn-group btn-group-sm status-group" role="group" aria-label="Ubah status">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="status">
                                    <input type="hidden" name="id" value="<?= (int) $trx['id_transaksi'] ?>">
                                    <input type="hidden" name="return" value="<?= e($returnQuery) ?>">
                                    <?php
                                    $statusButtons = [
                                        'Proses'        => ['btn-outline-warning', 'bi-arrow-repeat', 'Proses'],
                                        'Selesai'       => ['btn-outline-info', 'bi-check2-circle', 'Selesai'],
                                        'Sudah Diambil' => ['btn-outline-success', 'bi-bag-check', 'Diambil'],
                                    ];
                                    ?>
                                    <?php foreach ($statusButtons as $value => [$btnClass, $icon, $label]): ?>
                                        <?php $isCurrent = $trx['status'] === $value; ?>
                                        <button type="submit" name="status" value="<?= e($value) ?>"
                                                class="btn <?= $btnClass ?><?= $isCurrent ? ' active' : '' ?>"
                                                title="Tandai: <?= e($value) ?>"
                                                <?= $isCurrent ? 'disabled aria-pressed="true"' : 'data-confirm="Ubah status ' . e($kode) . ' menjadi &quot;' . e($value) . '&quot;?"' ?>>
                                            <i class="bi <?= $icon ?>"></i><span class="d-none d-xxl-inline ms-1"><?= e($label) ?></span>
                                        </button>
                                    <?php endforeach; ?>
                                </form>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="<?= e(url('transaksi/nota.php?id=' . (int) $trx['id_transaksi'])) ?>" target="_blank" rel="noopener"
                                   class="btn btn-sm btn-outline-secondary" title="Cetak Nota">
                                    <i class="bi bi-printer"></i> Nota
                                </a>
                                <?php if (is_admin()): ?>
                                    <form method="post" action="<?= e(url('transaksi/index.php')) ?>" class="d-inline"
                                          data-confirm="Hapus transaksi <?= e($kode) ?> milik <?= e($trx['nama']) ?>? Tindakan ini tidak dapat dibatalkan.">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $trx['id_transaksi'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus"><i class="bi bi-trash"></i></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <?php if ($pager['pages'] > 1): ?>
        <div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2">
            <small class="text-secondary">Halaman <?= $pager['page'] ?> dari <?= $pager['pages'] ?></small>
            <?= render_pagination($pager, $filterParams) ?>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
