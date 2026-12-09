<?php
/**
 * LaundryCrafty - Cetak Nota / Struk Transaksi (Admin & Kasir)
 */

require_once __DIR__ . '/../config/app.php';
require_login();

$id  = (int) query('id');
$trx = db_one(
    'SELECT t.id_transaksi, t.tanggal_masuk, t.tanggal_selesai, t.berat, t.total_harga, t.status, t.created_at,
            p.nama, p.alamat, p.no_hp,
            l.nama_layanan, l.harga_per_kg
     FROM transaksi t
     INNER JOIN pelanggan p ON p.id_pelanggan = t.id_pelanggan
     INNER JOIN layanan l ON l.id_layanan = t.id_layanan
     WHERE t.id_transaksi = :id',
    ['id' => $id]
);

if (!$trx) {
    set_flash('danger', 'Transaksi tidak ditemukan.');
    redirect('transaksi/index.php');
}

$kode = kode_transaksi($trx['id_transaksi'], $trx['tanggal_masuk']);

// Harga per kg saat transaksi dibuat = total / berat (aman meskipun harga layanan sudah diubah)
$hargaPerKg = (float) $trx['berat'] > 0 ? (float) $trx['total_harga'] / (float) $trx['berat'] : (float) $trx['harga_per_kg'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Nota <?= e($kode) ?> | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
</head>
<body class="nota-body">

<div class="nota-toolbar d-print-none">
    <a href="<?= e(url('transaksi/index.php')) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i> Kembali</a>
    <button type="button" class="btn btn-primary btn-sm" data-action="print"><i class="bi bi-printer me-1"></i> Cetak Nota</button>
</div>

<div class="nota" id="nota">
    <div class="nota-header">
        <div class="nota-brand"><?= e(APP_NAME) ?></div>
        <div class="nota-sub"><?= e(APP_TAGLINE) ?></div>
        <div class="nota-sub"><?= e(APP_ADDRESS) ?></div>
        <div class="nota-sub">Telp. <?= e(APP_PHONE) ?></div>
    </div>

    <div class="nota-divider"></div>

    <table class="nota-table">
        <tr><td>No. Nota</td><td>:</td><td class="fw-bold"><?= e($kode) ?></td></tr>
        <tr><td>Tgl. Masuk</td><td>:</td><td><?= e(tgl_indo($trx['tanggal_masuk'])) ?></td></tr>
        <tr><td>Tgl. Selesai</td><td>:</td><td><?= e(tgl_indo($trx['tanggal_selesai'])) ?></td></tr>
        <tr><td>Status</td><td>:</td><td class="fw-bold"><?= e($trx['status']) ?></td></tr>
    </table>

    <div class="nota-divider"></div>

    <table class="nota-table">
        <tr><td>Pelanggan</td><td>:</td><td class="fw-bold"><?= e($trx['nama']) ?></td></tr>
        <tr><td>No. HP</td><td>:</td><td><?= e($trx['no_hp']) ?></td></tr>
        <tr><td>Alamat</td><td>:</td><td><?= e($trx['alamat']) ?></td></tr>
    </table>

    <div class="nota-divider"></div>

    <table class="nota-items">
        <thead>
        <tr>
            <th>Layanan</th>
            <th class="text-end">Berat</th>
            <th class="text-end">Harga/kg</th>
        </tr>
        </thead>
        <tbody>
        <tr>
            <td><?= e($trx['nama_layanan']) ?></td>
            <td class="text-end"><?= e(format_berat($trx['berat'])) ?></td>
            <td class="text-end"><?= e(rupiah($hargaPerKg)) ?></td>
        </tr>
        </tbody>
    </table>

    <div class="nota-divider"></div>

    <div class="nota-total">
        <span>TOTAL BIAYA</span>
        <span><?= e(rupiah($trx['total_harga'])) ?></span>
    </div>
    <div class="nota-calc"><?= e(number_format((float) $trx['berat'], 2, ',', '.')) ?> kg &times; <?= e(rupiah($hargaPerKg)) ?></div>

    <div class="nota-divider"></div>

    <div class="nota-footer">
        <p class="mb-1">Terima kasih telah menggunakan jasa kami.</p>
        <p class="mb-1">Simpan nota ini sebagai bukti pengambilan cucian.</p>
        <p class="mb-0 nota-small">Dicetak: <?= e(tgl_indo(date('Y-m-d'))) ?> <?= date('H:i') ?> &bull; Petugas: <?= e(current_user()['username']) ?></p>
    </div>
</div>

<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
