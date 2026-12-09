<?php
/**
 * Laporan PDF Rekapitulasi Jurusan (A4 Portrait) menggunakan FPDF.
 * Data diambil dengan LEFT JOIN jurusan -> pendaftaran dan agregasi COUNT,
 * sehingga jurusan tanpa pendaftar tetap muncul dengan angka 0.
 * Parameter GET opsional: mode = I (tampil di browser, default) | D (unduh file)
 */
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';

require_role(['admin', 'panitia']);

require_once __DIR__ . '/../includes/laporan_pdf.php';

$user = current_user();

// ------------------------------------------------------------
// Ambil data rekapitulasi (LEFT JOIN + COUNT)
// ------------------------------------------------------------
$rows = $pdo->query(
    "SELECT j.id, j.kode, j.nama_jurusan, j.kuota, j.is_active,
            COUNT(p.id) AS total_pendaftar,
            COUNT(CASE WHEN p.status_verifikasi = 'Menunggu' THEN 1 END) AS total_menunggu,
            COUNT(CASE WHEN p.status_verifikasi = 'Diverifikasi' THEN 1 END) AS total_terverifikasi,
            COUNT(CASE WHEN p.hasil_seleksi = 'Diterima' THEN 1 END) AS total_lulus
     FROM jurusan j
     LEFT JOIN pendaftaran p ON p.jurusan_id = j.id
     GROUP BY j.id, j.kode, j.nama_jurusan, j.kuota, j.is_active
     ORDER BY j.kode ASC"
)->fetchAll();

$total = ['kuota' => 0, 'pendaftar' => 0, 'terverifikasi' => 0, 'lulus' => 0, 'sisa' => 0, 'menunggu' => 0];
foreach ($rows as &$r) {
    $r['sisa_kuota'] = max(0, (int) $r['kuota'] - (int) $r['total_lulus']);
    $total['kuota']         += (int) $r['kuota'];
    $total['pendaftar']     += (int) $r['total_pendaftar'];
    $total['terverifikasi'] += (int) $r['total_terverifikasi'];
    $total['lulus']         += (int) $r['total_lulus'];
    $total['sisa']          += (int) $r['sisa_kuota'];
    $total['menunggu']      += (int) $r['total_menunggu'];
}
unset($r);

catat_log(
    $pdo,
    (int) $user['id'],
    'Cetak PDF',
    'Mencetak Laporan PDF Rekapitulasi Jurusan (' . count($rows) . ' jurusan, ' . $total['pendaftar'] . ' pendaftar).'
);

// ------------------------------------------------------------
// Susun dokumen PDF (A4 Portrait)
// ------------------------------------------------------------
$pdf = new LaporanPDF('P', 'mm', 'A4');
$pdf->judulLaporan = 'Rekapitulasi Jurusan';
$pdf->dicetakOleh  = $user['nama'] . ' (' . role_label($user['role']) . ')';
$pdf->SetTitle('Laporan Rekapitulasi Jurusan PPDB ' . SCHOOL_NAME, true);
$pdf->SetSubject('Rekapitulasi kuota dan pendaftar per jurusan TA ' . TAHUN_AJARAN, true);
$pdf->AddPage();

$pdf->KopSurat();
$pdf->JudulLaporan('Laporan Rekapitulasi Jurusan', 'Penerimaan Peserta Didik Baru Tahun Ajaran ' . TAHUN_AJARAN);

$keterisian = $total['kuota'] > 0 ? round($total['lulus'] / $total['kuota'] * 100, 1) : 0;
$pdf->KotakKeterangan([
    'Jumlah Jurusan'  => count($rows) . ' program keahlian',
    'Total Kuota'     => $total['kuota'] . ' kursi',
    'Total Pendaftar' => $total['pendaftar'] . ' pendaftar',
    'Menunggu Verif.' => $total['menunggu'] . ' pendaftar',
    'Lulus Seleksi'   => $total['lulus'] . ' siswa',
    'Keterisian'      => number_format($keterisian, 1, ',', '.') . '% dari total kuota',
]);

// Lebar total = 210 - 20 (margin) = 190 mm
$pdf->MulaiTabel([
    [9,  'No',            'C'],
    [18, 'Kode Jurusan',  'C'],
    [55, 'Nama Jurusan',  'L'],
    [18, 'Kuota',         'C'],
    [22, 'Total Pendaftar', 'C'],
    [24, 'Terverifikasi', 'C'],
    [22, 'Lulus Seleksi', 'C'],
    [22, 'Sisa Kuota',    'C'],
]);

if (empty($rows)) {
    $pdf->SetFont('Helvetica', 'I', 9);
    $pdf->Cell(190, 10, $pdf->txt('Belum ada data jurusan.'), 1, 1, 'C');
} else {
    foreach ($rows as $i => $r) {
        $pdf->BarisTabel([
            $i + 1,
            $r['kode'],
            $r['nama_jurusan'] . ((int) $r['is_active'] === 1 ? '' : ' (nonaktif)'),
            (int) $r['kuota'],
            (int) $r['total_pendaftar'],
            (int) $r['total_terverifikasi'],
            (int) $r['total_lulus'],
            (int) $r['sisa_kuota'],
        ], [
            'warna' => [
                6 => [4, 120, 87],
                7 => (int) $r['sisa_kuota'] === 0 ? [185, 28, 28] : [30, 58, 138],
            ],
        ]);
    }

    // Baris total keseluruhan
    $pdf->BarisTabel([
        '',
        '',
        'TOTAL KESELURUHAN',
        $total['kuota'],
        $total['pendaftar'],
        $total['terverifikasi'],
        $total['lulus'],
        $total['sisa'],
    ], [
        'bold' => true,
        'fill' => [219, 234, 254],
    ]);
}

$pdf->Ln(4);
$pdf->SetFont('Helvetica', 'I', 8);
$pdf->SetTextColor(...LaporanPDF::ABU);
$pdf->MultiCell(190, 4.5, $pdf->txt(
    'Keterangan: "Terverifikasi" adalah pendaftar yang berkasnya telah dinyatakan valid oleh verifikator. '
    . '"Lulus Seleksi" adalah pendaftar yang ditetapkan Diterima. Sisa Kuota = Kuota - Lulus Seleksi.'
), 0, 'L');
$pdf->SetTextColor(0, 0, 0);

// Tanda tangan Kepala Sekolah & Ketua Panitia PPDB
$pdf->TandaTangan(
    [
        [
            'atas'    => 'Mengetahui,',
            'jabatan' => 'Kepala SMK Nusantara',
            'nama'    => '',
            'nip'     => 'NIP. ..............................',
        ],
        [
            'atas'    => 'Panitia PPDB ' . SCHOOL_NAME . ',',
            'jabatan' => 'Ketua Panitia PPDB',
            'nama'    => '',
            'nip'     => 'NIP. ..............................',
        ],
    ],
    'Indonesia, ' . format_tanggal(date('Y-m-d'))
);

$namaFile = 'Rekap-Jurusan-PPDB-' . date('Ymd-His') . '.pdf';
$pdf->Output(pdf_mode_output(), $namaFile);
exit;
