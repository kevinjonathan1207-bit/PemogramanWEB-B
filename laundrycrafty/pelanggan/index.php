<?php
/**
 * LaundryCrafty - Data Pelanggan (Admin & Kasir)
 * Tambah, cari, dan hapus pelanggan.
 */

require_once __DIR__ . '/../config/app.php';
require_login();

$errors = [];
$old    = ['nama' => '', 'alamat' => '', 'no_hp' => ''];

/* ---------- Proses aksi POST ---------- */
if (is_post()) {
    require_csrf('pelanggan/index.php');
    $action = post('action');

    if ($action === 'create') {
        $old = [
            'nama'   => post('nama'),
            'alamat' => post('alamat'),
            'no_hp'  => preg_replace('/[\s\-]/', '', post('no_hp')),
        ];
        $errors = validate_pelanggan($old);

        if (!$errors) {
            db_execute(
                'INSERT INTO pelanggan (nama, alamat, no_hp) VALUES (:nama, :alamat, :no_hp)',
                $old
            );
            set_flash('success', 'Pelanggan "' . $old['nama'] . '" berhasil ditambahkan.');
            redirect('pelanggan/index.php');
        }
    } elseif ($action === 'delete') {
        $id        = (int) post('id');
        $pelanggan = db_one('SELECT id_pelanggan, nama FROM pelanggan WHERE id_pelanggan = :id', ['id' => $id]);

        if (!$pelanggan) {
            set_flash('danger', 'Data pelanggan tidak ditemukan.');
        } else {
            $jumlahTrx = (int) db_value('SELECT COUNT(*) FROM transaksi WHERE id_pelanggan = :id', ['id' => $id]);
            if ($jumlahTrx > 0) {
                set_flash('warning', 'Pelanggan "' . $pelanggan['nama'] . '" tidak dapat dihapus karena memiliki ' . $jumlahTrx . ' riwayat transaksi.');
            } else {
                try {
                    db_execute('DELETE FROM pelanggan WHERE id_pelanggan = :id', ['id' => $id]);
                    set_flash('success', 'Pelanggan "' . $pelanggan['nama'] . '" berhasil dihapus.');
                } catch (PDOException $ex) {
                    set_flash('danger', 'Pelanggan gagal dihapus karena masih terhubung dengan data transaksi.');
                }
            }
        }
        redirect('pelanggan/index.php');
    } else {
        set_flash('danger', 'Aksi tidak dikenali.');
        redirect('pelanggan/index.php');
    }
}

/* ---------- Pencarian & daftar ---------- */
$q      = mb_substr(query('q'), 0, 100);
$where  = '';
$params = [];

if ($q !== '') {
    $where  = 'WHERE p.nama LIKE :q1 OR p.no_hp LIKE :q2';
    $params = ['q1' => '%' . $q . '%', 'q2' => '%' . $q . '%'];
}

$totalRows = (int) db_value("SELECT COUNT(*) FROM pelanggan p {$where}", $params);
$pager     = paginate($totalRows);

$pelangganList = db_all(
    "SELECT p.id_pelanggan, p.nama, p.alamat, p.no_hp, p.created_at,
            (SELECT COUNT(*) FROM transaksi t WHERE t.id_pelanggan = p.id_pelanggan) AS jumlah_transaksi
     FROM pelanggan p
     {$where}
     ORDER BY p.nama ASC, p.id_pelanggan ASC
     LIMIT :limit OFFSET :offset",
    $params + ['limit' => $pager['limit'], 'offset' => $pager['offset']]
);

$pageTitle  = 'Data Pelanggan';
$activeMenu = 'pelanggan';
require __DIR__ . '/../includes/header.php';
?>

<div class="row g-3">
    <!-- Form tambah pelanggan -->
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">
                <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-person-plus me-1 text-primary"></i> Tambah Pelanggan Baru</h2>
            </div>
            <div class="card-body">
                <form method="post" action="<?= e(url('pelanggan/index.php')) ?>" class="needs-validation" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="create">

                    <div class="mb-3">
                        <label for="nama" class="form-label">Nama Pelanggan <span class="text-danger">*</span></label>
                        <input type="text" class="form-control<?= invalid_class($errors, 'nama') ?>" id="nama" name="nama"
                               value="<?= e($old['nama']) ?>" minlength="2" maxlength="100" required placeholder="Contoh: Budi Santoso">
                        <div class="invalid-feedback">Nama wajib diisi (2–100 karakter).</div>
                        <?= field_error($errors, 'nama') ?>
                    </div>

                    <div class="mb-3">
                        <label for="no_hp" class="form-label">No. HP <span class="text-danger">*</span></label>
                        <input type="tel" class="form-control<?= invalid_class($errors, 'no_hp') ?>" id="no_hp" name="no_hp"
                               value="<?= e($old['no_hp']) ?>" pattern="\+?[0-9]{8,15}" maxlength="16" required placeholder="08xxxxxxxxxx" inputmode="tel">
                        <div class="invalid-feedback">Nomor HP hanya angka (boleh diawali +), 8–15 digit.</div>
                        <?= field_error($errors, 'no_hp') ?>
                    </div>

                    <div class="mb-3">
                        <label for="alamat" class="form-label">Alamat <span class="text-danger">*</span></label>
                        <textarea class="form-control<?= invalid_class($errors, 'alamat') ?>" id="alamat" name="alamat" rows="3"
                                  maxlength="500" required placeholder="Alamat lengkap pelanggan"><?= e($old['alamat']) ?></textarea>
                        <div class="invalid-feedback">Alamat wajib diisi.</div>
                        <?= field_error($errors, 'alamat') ?>
                    </div>

                    <button type="submit" class="btn btn-primary w-100"><i class="bi bi-save me-1"></i> Simpan Pelanggan</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Daftar pelanggan -->
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header">
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
                    <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-people me-1 text-primary"></i> Daftar Pelanggan
                        <span class="badge text-bg-light border ms-1"><?= $totalRows ?></span></h2>
                    <form method="get" action="<?= e(url('pelanggan/index.php')) ?>" class="d-flex gap-2" role="search">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                            <input type="search" name="q" class="form-control" value="<?= e($q) ?>" maxlength="100" placeholder="Cari nama / no. HP">
                        </div>
                        <button class="btn btn-sm btn-primary" type="submit">Cari</button>
                        <?php if ($q !== ''): ?>
                            <a href="<?= e(url('pelanggan/index.php')) ?>" class="btn btn-sm btn-outline-secondary" title="Reset"><i class="bi bi-x-lg"></i></a>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
            <div class="card-body p-0">
                <?php if (!$pelangganList): ?>
                    <div class="empty-state">
                        <i class="bi bi-person-x"></i>
                        <p class="mb-0"><?= $q !== '' ? 'Pelanggan dengan kata kunci "' . e($q) . '" tidak ditemukan.' : 'Belum ada data pelanggan.' ?></p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                            <tr>
                                <th class="text-center" style="width:50px">No</th>
                                <th>Nama</th>
                                <th>No. HP</th>
                                <th>Alamat</th>
                                <th class="text-center">Transaksi</th>
                                <th class="text-end" style="width:150px">Aksi</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($pelangganList as $i => $pel): ?>
                                <tr>
                                    <td class="text-center text-secondary"><?= $pager['offset'] + $i + 1 ?></td>
                                    <td>
                                        <div class="fw-semibold"><?= e($pel['nama']) ?></div>
                                        <small class="text-secondary">Sejak <?= e(tgl_indo($pel['created_at'])) ?></small>
                                    </td>
                                    <td class="text-nowrap"><?= e($pel['no_hp']) ?></td>
                                    <td class="text-truncate-2"><?= e($pel['alamat']) ?></td>
                                    <td class="text-center"><span class="badge text-bg-light border"><?= (int) $pel['jumlah_transaksi'] ?></span></td>
                                    <td class="text-end text-nowrap">
                                        <a href="<?= e(url('pelanggan/edit.php?id=' . (int) $pel['id_pelanggan'])) ?>" class="btn btn-sm btn-outline-primary" title="Edit">
                                            <i class="bi bi-pencil-square"></i> Edit
                                        </a>
                                        <form method="post" action="<?= e(url('pelanggan/index.php')) ?>" class="d-inline"
                                              data-confirm="Hapus pelanggan &quot;<?= e($pel['nama']) ?>&quot;? Data yang dihapus tidak dapat dikembalikan.">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int) $pel['id_pelanggan'] ?>">
                                            <?php if ((int) $pel['jumlah_transaksi'] > 0): ?>
                                                <span class="d-inline-block" title="Tidak dapat dihapus: memiliki riwayat transaksi">
                                                    <button type="button" class="btn btn-sm btn-outline-danger" disabled><i class="bi bi-trash"></i></button>
                                                </span>
                                            <?php else: ?>
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus"><i class="bi bi-trash"></i></button>
                                            <?php endif; ?>
                                        </form>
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
                    <?= render_pagination($pager, array_filter(['q' => $q], 'strlen')) ?>
                </div>
            <?php endif; ?>
        </div>
        <p class="small text-secondary mt-2 mb-0"><i class="bi bi-info-circle me-1"></i>Pelanggan yang sudah memiliki transaksi tidak dapat dihapus agar histori transaksi tetap aman.</p>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
