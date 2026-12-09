<?php
/**
 * LaundryCrafty - Layanan & Harga (KHUSUS ADMIN)
 */

require_once __DIR__ . '/../config/app.php';
require_role('admin');

$errors = [];
$old    = ['nama_layanan' => '', 'harga_per_kg' => ''];

/* ---------- Proses aksi POST ---------- */
if (is_post()) {
    require_csrf('layanan/index.php');
    $action = post('action');

    if ($action === 'create') {
        $old = [
            'nama_layanan' => preg_replace('/\s+/', ' ', post('nama_layanan')),
            'harga_per_kg' => post('harga_per_kg'),
        ];
        $errors = validate_layanan($old);

        if (!$errors) {
            db_execute(
                'INSERT INTO layanan (nama_layanan, harga_per_kg) VALUES (:nama, :harga)',
                ['nama' => $old['nama_layanan'], 'harga' => number_format(parse_decimal($old['harga_per_kg']), 2, '.', '')]
            );
            set_flash('success', 'Layanan "' . $old['nama_layanan'] . '" berhasil ditambahkan.');
            redirect('layanan/index.php');
        }
    } elseif ($action === 'delete') {
        $id      = (int) post('id');
        $layanan = db_one('SELECT id_layanan, nama_layanan FROM layanan WHERE id_layanan = :id', ['id' => $id]);

        if (!$layanan) {
            set_flash('danger', 'Data layanan tidak ditemukan.');
        } else {
            $dipakai = (int) db_value('SELECT COUNT(*) FROM transaksi WHERE id_layanan = :id', ['id' => $id]);
            if ($dipakai > 0) {
                set_flash('warning', 'Layanan "' . $layanan['nama_layanan'] . '" tidak dapat dihapus karena dipakai pada ' . $dipakai . ' transaksi.');
            } else {
                try {
                    db_execute('DELETE FROM layanan WHERE id_layanan = :id', ['id' => $id]);
                    set_flash('success', 'Layanan "' . $layanan['nama_layanan'] . '" berhasil dihapus.');
                } catch (PDOException $ex) {
                    set_flash('danger', 'Layanan gagal dihapus karena masih terhubung dengan data transaksi.');
                }
            }
        }
        redirect('layanan/index.php');
    } else {
        set_flash('danger', 'Aksi tidak dikenali.');
        redirect('layanan/index.php');
    }
}

/* ---------- Daftar layanan ---------- */
$layananList = db_all(
    'SELECT l.id_layanan, l.nama_layanan, l.harga_per_kg,
            (SELECT COUNT(*) FROM transaksi t WHERE t.id_layanan = l.id_layanan) AS jumlah_transaksi,
            (SELECT COALESCE(SUM(t.total_harga), 0) FROM transaksi t WHERE t.id_layanan = l.id_layanan) AS total_pendapatan
     FROM layanan l
     ORDER BY l.harga_per_kg ASC, l.nama_layanan ASC'
);

$pageTitle  = 'Layanan & Harga';
$activeMenu = 'layanan';
require __DIR__ . '/../includes/header.php';
?>

<div class="row g-3">
    <!-- Form tambah layanan -->
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">
                <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-plus-square me-1 text-primary"></i> Tambah Layanan Baru</h2>
            </div>
            <div class="card-body">
                <form method="post" action="<?= e(url('layanan/index.php')) ?>" class="needs-validation" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="create">

                    <div class="mb-3">
                        <label for="nama_layanan" class="form-label">Nama Layanan <span class="text-danger">*</span></label>
                        <input type="text" class="form-control<?= invalid_class($errors, 'nama_layanan') ?>" id="nama_layanan" name="nama_layanan"
                               value="<?= e($old['nama_layanan']) ?>" minlength="3" maxlength="100" required placeholder="Contoh: Cuci Setrika">
                        <div class="invalid-feedback">Nama layanan wajib diisi (3–100 karakter).</div>
                        <?= field_error($errors, 'nama_layanan') ?>
                    </div>

                    <div class="mb-3">
                        <label for="harga_per_kg" class="form-label">Harga per Kg <span class="text-danger">*</span></label>
                        <div class="input-group has-validation">
                            <span class="input-group-text">Rp</span>
                            <input type="number" class="form-control<?= invalid_class($errors, 'harga_per_kg') ?>" id="harga_per_kg" name="harga_per_kg"
                                   value="<?= e($old['harga_per_kg']) ?>" min="1" max="99999999.99" step="0.01" required placeholder="8000">
                            <span class="input-group-text">/kg</span>
                            <div class="invalid-feedback">Harga wajib diisi dan lebih dari 0.</div>
                        </div>
                        <?= field_error($errors, 'harga_per_kg') ?>
                    </div>

                    <button type="submit" class="btn btn-primary w-100"><i class="bi bi-save me-1"></i> Simpan Layanan</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Daftar layanan -->
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-tags me-1 text-primary"></i> Daftar Layanan
                    <span class="badge text-bg-light border ms-1"><?= count($layananList) ?></span></h2>
            </div>
            <div class="card-body p-0">
                <?php if (!$layananList): ?>
                    <div class="empty-state">
                        <i class="bi bi-tag"></i>
                        <p class="mb-0">Belum ada layanan. Tambahkan layanan pertama Anda.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                            <tr>
                                <th class="text-center" style="width:50px">No</th>
                                <th>Nama Layanan</th>
                                <th class="text-end">Harga / Kg</th>
                                <th class="text-center">Dipakai</th>
                                <th class="text-end">Pendapatan</th>
                                <th class="text-end" style="width:150px">Aksi</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($layananList as $i => $lay): ?>
                                <tr>
                                    <td class="text-center text-secondary"><?= $i + 1 ?></td>
                                    <td class="fw-semibold"><?= e($lay['nama_layanan']) ?></td>
                                    <td class="text-end text-nowrap"><?= e(rupiah($lay['harga_per_kg'])) ?></td>
                                    <td class="text-center"><span class="badge text-bg-light border"><?= (int) $lay['jumlah_transaksi'] ?> trx</span></td>
                                    <td class="text-end text-nowrap"><?= e(rupiah($lay['total_pendapatan'])) ?></td>
                                    <td class="text-end text-nowrap">
                                        <a href="<?= e(url('layanan/edit.php?id=' . (int) $lay['id_layanan'])) ?>" class="btn btn-sm btn-outline-primary" title="Edit">
                                            <i class="bi bi-pencil-square"></i> Edit
                                        </a>
                                        <?php if ((int) $lay['jumlah_transaksi'] > 0): ?>
                                            <span class="d-inline-block" title="Tidak dapat dihapus: dipakai pada transaksi">
                                                <button type="button" class="btn btn-sm btn-outline-danger" disabled><i class="bi bi-trash"></i></button>
                                            </span>
                                        <?php else: ?>
                                            <form method="post" action="<?= e(url('layanan/index.php')) ?>" class="d-inline"
                                                  data-confirm="Hapus layanan &quot;<?= e($lay['nama_layanan']) ?>&quot;?">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= (int) $lay['id_layanan'] ?>">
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
        </div>
        <p class="small text-secondary mt-2 mb-0"><i class="bi bi-info-circle me-1"></i>Perubahan harga hanya berlaku untuk transaksi baru. Total harga transaksi lama tidak berubah.</p>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
