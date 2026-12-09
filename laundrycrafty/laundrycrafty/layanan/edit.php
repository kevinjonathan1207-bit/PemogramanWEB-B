<?php
/**
 * LaundryCrafty - Ubah Layanan & Harga (KHUSUS ADMIN)
 */

require_once __DIR__ . '/../config/app.php';
require_role('admin');

$id = (int) (is_post() ? post('id') : query('id'));

$layanan = db_one('SELECT id_layanan, nama_layanan, harga_per_kg FROM layanan WHERE id_layanan = :id', ['id' => $id]);

if (!$layanan) {
    set_flash('danger', 'Data layanan tidak ditemukan.');
    redirect('layanan/index.php');
}

$errors = [];
$old    = [
    'nama_layanan' => $layanan['nama_layanan'],
    'harga_per_kg' => rtrim(rtrim(number_format((float) $layanan['harga_per_kg'], 2, '.', ''), '0'), '.'),
];

if (is_post()) {
    require_csrf('layanan/edit.php?id=' . $id);

    $old = [
        'nama_layanan' => preg_replace('/\s+/', ' ', post('nama_layanan')),
        'harga_per_kg' => post('harga_per_kg'),
    ];
    $errors = validate_layanan($old, $id);

    if (!$errors) {
        db_execute(
            'UPDATE layanan SET nama_layanan = :nama, harga_per_kg = :harga WHERE id_layanan = :id',
            [
                'nama'  => $old['nama_layanan'],
                'harga' => number_format(parse_decimal($old['harga_per_kg']), 2, '.', ''),
                'id'    => $id,
            ]
        );
        set_flash('success', 'Layanan "' . $old['nama_layanan'] . '" berhasil diperbarui.');
        redirect('layanan/index.php');
    }
}

$pageTitle  = 'Ubah Layanan';
$activeMenu = 'layanan';
require __DIR__ . '/../includes/header.php';
?>

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb mb-0">
        <li class="breadcrumb-item"><a href="<?= e(url('layanan/index.php')) ?>">Layanan</a></li>
        <li class="breadcrumb-item active" aria-current="page">Ubah</li>
    </ol>
</nav>

<div class="row justify-content-center">
    <div class="col-lg-6 col-xl-5">
        <div class="card">
            <div class="card-header">
                <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-pencil-square me-1 text-primary"></i> Ubah Layanan &amp; Harga</h2>
            </div>
            <div class="card-body">
                <form method="post" action="<?= e(url('layanan/edit.php?id=' . $id)) ?>" class="needs-validation" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= $id ?>">

                    <div class="mb-3">
                        <label for="nama_layanan" class="form-label">Nama Layanan <span class="text-danger">*</span></label>
                        <input type="text" class="form-control<?= invalid_class($errors, 'nama_layanan') ?>" id="nama_layanan" name="nama_layanan"
                               value="<?= e($old['nama_layanan']) ?>" minlength="3" maxlength="100" required>
                        <div class="invalid-feedback">Nama layanan wajib diisi (3–100 karakter).</div>
                        <?= field_error($errors, 'nama_layanan') ?>
                    </div>

                    <div class="mb-4">
                        <label for="harga_per_kg" class="form-label">Harga per Kg <span class="text-danger">*</span></label>
                        <div class="input-group has-validation">
                            <span class="input-group-text">Rp</span>
                            <input type="number" class="form-control<?= invalid_class($errors, 'harga_per_kg') ?>" id="harga_per_kg" name="harga_per_kg"
                                   value="<?= e($old['harga_per_kg']) ?>" min="1" max="99999999.99" step="0.01" required>
                            <span class="input-group-text">/kg</span>
                            <div class="invalid-feedback">Harga wajib diisi dan lebih dari 0.</div>
                        </div>
                        <?= field_error($errors, 'harga_per_kg') ?>
                        <div class="form-text">Harga saat ini: <?= e(rupiah($layanan['harga_per_kg'])) ?>/kg. Perubahan tidak memengaruhi transaksi lama.</div>
                    </div>

                    <div class="d-flex gap-2 justify-content-end">
                        <a href="<?= e(url('layanan/index.php')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Kembali</a>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i> Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
