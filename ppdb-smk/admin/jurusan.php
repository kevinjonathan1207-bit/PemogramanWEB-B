<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';

require_role(['admin']);

$errors = [];
$form   = ['id' => 0, 'kode' => '', 'nama_jurusan' => '', 'deskripsi' => '', 'kuota' => '', 'is_active' => 1];

if (is_post()) {
    verify_csrf_or_fail('admin/jurusan.php');

    $action = post_str('action');
    $id     = (int) ($_POST['id'] ?? 0);

    // ---------------- Hapus ----------------
    if ($action === 'delete') {
        $stmt = $pdo->prepare('SELECT * FROM jurusan WHERE id = ?');
        $stmt->execute([$id]);
        $jurusan = $stmt->fetch();

        if (!$jurusan) {
            set_flash('danger', 'Jurusan tidak ditemukan.');
            redirect('admin/jurusan.php');
        }

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM pendaftaran WHERE jurusan_id = ?');
        $stmt->execute([$id]);
        if ((int) $stmt->fetchColumn() > 0) {
            set_flash('warning', 'Jurusan ' . $jurusan['nama_jurusan'] . ' tidak dapat dihapus karena sudah memiliki pendaftar. Nonaktifkan jurusan sebagai gantinya.');
            redirect('admin/jurusan.php');
        }

        $stmt = $pdo->prepare('DELETE FROM jurusan WHERE id = ?');
        $stmt->execute([$id]);
        catat_log($pdo, current_user_id(), 'Hapus Jurusan', 'Menghapus jurusan ' . $jurusan['kode'] . ' - ' . $jurusan['nama_jurusan'] . '.');
        set_flash('success', 'Jurusan ' . $jurusan['nama_jurusan'] . ' berhasil dihapus.');
        redirect('admin/jurusan.php');
    }

    // ---------------- Aktif/Nonaktif ----------------
    if ($action === 'toggle') {
        $stmt = $pdo->prepare('UPDATE jurusan SET is_active = 1 - is_active WHERE id = ?');
        $stmt->execute([$id]);
        if ($stmt->rowCount() > 0) {
            $stmt = $pdo->prepare('SELECT kode, nama_jurusan, is_active FROM jurusan WHERE id = ?');
            $stmt->execute([$id]);
            $j = $stmt->fetch();
            if ($j) {
                catat_log($pdo, current_user_id(), 'Ubah Status Jurusan', 'Jurusan ' . $j['kode'] . ' - ' . $j['nama_jurusan']
                    . ' diubah menjadi ' . ((int) $j['is_active'] === 1 ? 'Aktif' : 'Nonaktif') . '.');
            }
            set_flash('success', 'Status jurusan berhasil diubah.');
        } else {
            set_flash('danger', 'Jurusan tidak ditemukan.');
        }
        redirect('admin/jurusan.php');
    }

    // ---------------- Tambah / Ubah ----------------
    if ($action === 'create' || $action === 'update') {
        $form = [
            'id'           => $id,
            'kode'         => strtoupper(post_str('kode')),
            'nama_jurusan' => post_str('nama_jurusan'),
            'deskripsi'    => post_str('deskripsi'),
            'kuota'        => post_str('kuota'),
            'is_active'    => isset($_POST['is_active']) ? 1 : 0,
        ];

        if (!preg_match('/^[A-Z0-9]{2,10}$/', $form['kode'])) {
            $errors['kode'] = 'Kode wajib 2–10 karakter huruf kapital/angka tanpa spasi.';
        } else {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM jurusan WHERE kode = ? AND id <> ?');
            $stmt->execute([$form['kode'], $form['id']]);
            if ((int) $stmt->fetchColumn() > 0) {
                $errors['kode'] = 'Kode jurusan sudah digunakan.';
            }
        }

        if (mb_strlen($form['nama_jurusan']) < 3 || mb_strlen($form['nama_jurusan']) > 100) {
            $errors['nama_jurusan'] = 'Nama jurusan wajib diisi (3–100 karakter).';
        }

        if (mb_strlen($form['deskripsi']) > 1000) {
            $errors['deskripsi'] = 'Deskripsi maksimal 1000 karakter.';
        }

        $kuota = filter_var($form['kuota'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
        if ($kuota === false) {
            $errors['kuota'] = 'Kuota harus berupa angka 1–1000.';
        } elseif ($action === 'update') {
            $diterima = count_diterima($pdo, $form['id']);
            if ($kuota < $diterima) {
                $errors['kuota'] = 'Kuota tidak boleh lebih kecil dari jumlah siswa yang sudah diterima (' . $diterima . ').';
            }
        }

        if (empty($errors)) {
            try {
                if ($action === 'create') {
                    $stmt = $pdo->prepare('INSERT INTO jurusan (kode, nama_jurusan, deskripsi, kuota, is_active) VALUES (?, ?, ?, ?, ?)');
                    $stmt->execute([$form['kode'], $form['nama_jurusan'], $form['deskripsi'] ?: null, $kuota, $form['is_active']]);
                    catat_log($pdo, current_user_id(), 'Tambah Jurusan', 'Menambahkan jurusan ' . $form['kode'] . ' - ' . $form['nama_jurusan'] . ' (kuota ' . $kuota . ').');
                    set_flash('success', 'Jurusan ' . $form['nama_jurusan'] . ' berhasil ditambahkan.');
                } else {
                    $stmt = $pdo->prepare('SELECT COUNT(*) FROM jurusan WHERE id = ?');
                    $stmt->execute([$form['id']]);
                    if ((int) $stmt->fetchColumn() === 0) {
                        set_flash('danger', 'Jurusan tidak ditemukan.');
                        redirect('admin/jurusan.php');
                    }
                    $stmt = $pdo->prepare('UPDATE jurusan SET kode = ?, nama_jurusan = ?, deskripsi = ?, kuota = ?, is_active = ? WHERE id = ?');
                    $stmt->execute([$form['kode'], $form['nama_jurusan'], $form['deskripsi'] ?: null, $kuota, $form['is_active'], $form['id']]);
                    catat_log($pdo, current_user_id(), 'Ubah Jurusan', 'Memperbarui jurusan #' . $form['id'] . ' menjadi ' . $form['kode'] . ' - ' . $form['nama_jurusan']
                        . ' (kuota ' . $kuota . ', ' . ($form['is_active'] ? 'aktif' : 'nonaktif') . ').');
                    set_flash('success', 'Jurusan ' . $form['nama_jurusan'] . ' berhasil diperbarui.');
                }
                redirect('admin/jurusan.php');
            } catch (PDOException $ex) {
                if ($ex->getCode() === '23000') {
                    $errors['kode'] = 'Kode jurusan sudah digunakan.';
                } else {
                    $errors['umum'] = 'Gagal menyimpan data jurusan.';
                }
            }
        }
    }
}

// Mode edit melalui ?edit=ID
$editId = (int) ($_GET['edit'] ?? 0);
if (!is_post() && $editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM jurusan WHERE id = ?');
    $stmt->execute([$editId]);
    $row = $stmt->fetch();
    if ($row) {
        $form = [
            'id'           => (int) $row['id'],
            'kode'         => $row['kode'],
            'nama_jurusan' => $row['nama_jurusan'],
            'deskripsi'    => (string) $row['deskripsi'],
            'kuota'        => (string) $row['kuota'],
            'is_active'    => (int) $row['is_active'],
        ];
    } else {
        set_flash('danger', 'Jurusan tidak ditemukan.');
        redirect('admin/jurusan.php');
    }
}

$isEdit      = (int) $form['id'] > 0;
$jurusanList = get_jurusan_stats($pdo);

$pageTitle = 'Manajemen Jurusan';
require_once __DIR__ . '/../includes/header.php';

$invalid  = static fn (string $f): string => isset($errors[$f]) ? 'is-invalid' : '';
$feedback = static fn (string $f): string => isset($errors[$f]) ? '<div class="invalid-feedback">' . e($errors[$f]) . '</div>' : '';
?>

<div class="container-xl py-4">
    <div class="page-header mb-4">
        <div>
            <h3 class="fw-bold mb-1"><i class="bi bi-diagram-3 me-2 text-primary"></i>Manajemen Jurusan</h3>
            <p class="text-muted mb-0">Kelola program keahlian, kuota penerimaan, dan status pembukaan jurusan.</p>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card card-soft sticky-lg-top" style="top: 90px">
                <div class="card-header bg-transparent border-0 pt-4 px-4">
                    <h6 class="fw-bold mb-0"><?= $isEdit ? '<i class="bi bi-pencil me-2 text-warning"></i>Edit Jurusan' : '<i class="bi bi-plus-circle me-2 text-primary"></i>Tambah Jurusan' ?></h6>
                </div>
                <div class="card-body px-4 pb-4">
                    <?php if (isset($errors['umum'])): ?><div class="alert alert-danger"><?= e($errors['umum']) ?></div><?php endif; ?>
                    <form method="post" action="<?= e(url('admin/jurusan.php')) ?>" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="<?= $isEdit ? 'update' : 'create' ?>">
                        <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">

                        <div class="mb-3">
                            <label for="kode" class="form-label">Kode Jurusan</label>
                            <input type="text" id="kode" name="kode" maxlength="10" required class="form-control text-uppercase <?= $invalid('kode') ?>"
                                   value="<?= e($form['kode']) ?>" placeholder="Contoh: RPL">
                            <?= $feedback('kode') ?>
                        </div>
                        <div class="mb-3">
                            <label for="nama_jurusan" class="form-label">Nama Jurusan</label>
                            <input type="text" id="nama_jurusan" name="nama_jurusan" maxlength="100" required class="form-control <?= $invalid('nama_jurusan') ?>"
                                   value="<?= e($form['nama_jurusan']) ?>" placeholder="Contoh: Rekayasa Perangkat Lunak">
                            <?= $feedback('nama_jurusan') ?>
                        </div>
                        <div class="mb-3">
                            <label for="deskripsi" class="form-label">Deskripsi <small class="text-muted">(opsional)</small></label>
                            <textarea id="deskripsi" name="deskripsi" rows="3" maxlength="1000" class="form-control <?= $invalid('deskripsi') ?>"><?= e($form['deskripsi']) ?></textarea>
                            <?= $feedback('deskripsi') ?>
                        </div>
                        <div class="mb-3">
                            <label for="kuota" class="form-label">Kuota</label>
                            <input type="number" id="kuota" name="kuota" min="1" max="1000" required class="form-control <?= $invalid('kuota') ?>"
                                   value="<?= e($form['kuota']) ?>">
                            <?= $feedback('kuota') ?>
                        </div>
                        <div class="form-check form-switch mb-4">
                            <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" <?= (int) $form['is_active'] === 1 ? 'checked' : '' ?>>
                            <label class="form-check-label" for="is_active">Jurusan aktif (dibuka untuk pendaftaran)</label>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary flex-grow-1"><i class="bi bi-save me-1"></i><?= $isEdit ? 'Simpan Perubahan' : 'Tambah Jurusan' ?></button>
                            <?php if ($isEdit): ?>
                                <a href="<?= e(url('admin/jurusan.php')) ?>" class="btn btn-light">Batal</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card card-soft">
                <div class="card-header bg-transparent border-0 pt-4 px-4">
                    <h6 class="fw-bold mb-0"><i class="bi bi-list-ul me-2 text-primary"></i>Daftar Jurusan (<?= count($jurusanList) ?>)</h6>
                </div>
                <div class="card-body px-4 pb-4">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Kode</th>
                                    <th>Nama Jurusan</th>
                                    <th class="text-center">Kuota</th>
                                    <th class="text-center">Pendaftar</th>
                                    <th class="text-center">Diterima</th>
                                    <th class="text-center">Status</th>
                                    <th class="text-end">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($jurusanList as $j): ?>
                                    <tr class="<?= (int) $j['id'] === (int) $form['id'] ? 'table-warning' : '' ?>">
                                        <td><span class="badge bg-primary-subtle text-primary"><?= e($j['kode']) ?></span></td>
                                        <td>
                                            <div class="fw-semibold"><?= e($j['nama_jurusan']) ?></div>
                                            <small class="text-muted d-block text-truncate" style="max-width: 280px"><?= e($j['deskripsi'] ?: '-') ?></small>
                                        </td>
                                        <td class="text-center"><?= (int) $j['kuota'] ?></td>
                                        <td class="text-center"><?= (int) $j['total_pendaftar'] ?></td>
                                        <td class="text-center"><?= (int) $j['total_diterima'] ?></td>
                                        <td class="text-center">
                                            <form method="post" action="<?= e(url('admin/jurusan.php')) ?>" class="d-inline"
                                                  data-confirm="<?= (int) $j['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?> jurusan <?= e($j['nama_jurusan']) ?>?">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="toggle">
                                                <input type="hidden" name="id" value="<?= (int) $j['id'] ?>">
                                                <button type="submit" class="badge border-0 <?= (int) $j['is_active'] === 1 ? 'text-bg-success' : 'text-bg-secondary' ?>" title="Klik untuk mengubah status">
                                                    <?= (int) $j['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?>
                                                </button>
                                            </form>
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <a href="<?= e(url('admin/jurusan.php?edit=' . (int) $j['id'])) ?>" class="btn btn-sm btn-outline-warning" title="Edit"><i class="bi bi-pencil"></i></a>
                                            <form method="post" action="<?= e(url('admin/jurusan.php')) ?>" class="d-inline"
                                                  data-confirm="Hapus jurusan <?= e($j['nama_jurusan']) ?>? Tindakan ini tidak dapat dibatalkan.">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= (int) $j['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus" <?= (int) $j['total_pendaftar'] > 0 ? 'disabled' : '' ?>><i class="bi bi-trash"></i></button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (empty($jurusanList)): ?>
                                    <tr><td colspan="7" class="text-center text-muted py-4">Belum ada data jurusan.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <small class="text-muted d-block mt-3"><i class="bi bi-info-circle me-1"></i>Jurusan yang sudah memiliki pendaftar tidak dapat dihapus; gunakan status Nonaktif untuk menutup pendaftaran.</small>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
