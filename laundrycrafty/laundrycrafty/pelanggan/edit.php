<?php
/**
 * LaundryCrafty - Ubah Data Pelanggan (Admin & Kasir)
 */

require_once __DIR__ . '/../config/app.php';
require_login();

$id = (int) (is_post() ? post('id') : query('id'));

$pelanggan = db_one(
    'SELECT id_pelanggan, nama, alamat, no_hp, created_at FROM pelanggan WHERE id_pelanggan = :id',
    ['id' => $id]
);

if (!$pelanggan) {
    set_flash('danger', 'Data pelanggan tidak ditemukan.');
    redirect('pelanggan/index.php');
}

$errors = [];
$old    = [
    'nama'   => $pelanggan['nama'],
    'alamat' => $pelanggan['alamat'],
    'no_hp'  => $pelanggan['no_hp'],
];

if (is_post()) {
    require_csrf('pelanggan/edit.php?id=' . $id);

    $old = [
        'nama'   => post('nama'),
        'alamat' => post('alamat'),
        'no_hp'  => preg_replace('/[\s\-]/', '', post('no_hp')),
    ];
    $errors = validate_pelanggan($old);

    if (!$errors) {
        db_execute(
            'UPDATE pelanggan SET nama = :nama, alamat = :alamat, no_hp = :no_hp WHERE id_pelanggan = :id',
            $old + ['id' => $id]
        );
        set_flash('success', 'Data pelanggan "' . $old['nama'] . '" berhasil diperbarui.');
        redirect('pelanggan/index.php');
    }
}

$jumlahTrx = (int) db_value('SELECT COUNT(*) FROM transaksi WHERE id_pelanggan = :id', ['id' => $id]);

$pageTitle  = 'Ubah Pelanggan';
$activeMenu = 'pelanggan';
require __DIR__ . '/../includes/header.php';
?>

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb mb-0">
        <li class="breadcrumb-item"><a href="<?= e(url('pelanggan/index.php')) ?>">Pelanggan</a></li>
        <li class="breadcrumb-item active" aria-current="page">Ubah</li>
    </ol>
</nav>

<div class="row justify-content-center">
    <div class="col-lg-7 col-xl-6">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-pencil-square me-1 text-primary"></i> Ubah Data Pelanggan</h2>
                <span class="badge text-bg-light border"><?= $jumlahTrx ?> transaksi</span>
            </div>
            <div class="card-body">
                <form method="post" action="<?= e(url('pelanggan/edit.php?id=' . $id)) ?>" class="needs-validation" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= $id ?>">

                    <div class="mb-3">
                        <label for="nama" class="form-label">Nama Pelanggan <span class="text-danger">*</span></label>
                        <input type="text" class="form-control<?= invalid_class($errors, 'nama') ?>" id="nama" name="nama"
                               value="<?= e($old['nama']) ?>" minlength="2" maxlength="100" required>
                        <div class="invalid-feedback">Nama wajib diisi (2–100 karakter).</div>
                        <?= field_error($errors, 'nama') ?>
                    </div>

                    <div class="mb-3">
                        <label for="no_hp" class="form-label">No. HP <span class="text-danger">*</span></label>
                        <input type="tel" class="form-control<?= invalid_class($errors, 'no_hp') ?>" id="no_hp" name="no_hp"
                               value="<?= e($old['no_hp']) ?>" pattern="\+?[0-9]{8,15}" maxlength="16" required inputmode="tel">
                        <div class="invalid-feedback">Nomor HP hanya angka (boleh diawali +), 8–15 digit.</div>
                        <?= field_error($errors, 'no_hp') ?>
                    </div>

                    <div class="mb-4">
                        <label for="alamat" class="form-label">Alamat <span class="text-danger">*</span></label>
                        <textarea class="form-control<?= invalid_class($errors, 'alamat') ?>" id="alamat" name="alamat" rows="3"
                                  maxlength="500" required><?= e($old['alamat']) ?></textarea>
                        <div class="invalid-feedback">Alamat wajib diisi.</div>
                        <?= field_error($errors, 'alamat') ?>
                    </div>

                    <div class="d-flex gap-2 justify-content-end">
                        <a href="<?= e(url('pelanggan/index.php')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Kembali</a>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i> Simpan Perubahan</button>
                    </div>
                </form>
            </div>
            <div class="card-footer small text-secondary">
                Terdaftar sejak <?= e(tgl_indo($pelanggan['created_at'], true)) ?>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
