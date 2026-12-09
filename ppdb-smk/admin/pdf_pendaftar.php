<?php
/**
 * Laporan PDF Data Pendaftar (A4 Landscape) menggunakan FPDF.
 * Filter GET:
 *   jurusan_id : 0 / kosong = semua jurusan, atau ID jurusan tertentu
 *   status     : semua | Menunggu | Diverifikasi | Ditolak | Lulus | Tidak Lulus
 *   mode       : I (tampil di browser, default) | D (unduh file)
 */
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';

require_role(['admin', 'panitia']);

require_once __DIR__ . '/../includes/laporan_pdf.php';

$user = current_user();

// ------------------------------------------------------------
// Pilihan status: label => [kolom, nilai]
// ------------------------------------------------------------
$opsiStatus = [
    'Menunggu'     => ['p.status_verifikasi', 'Menunggu'],
    'Diverifikasi' => ['p.status_verifikasi', 'Diverifikasi'],
    'Ditolak'      => ['p.status_verifikasi', 'Ditolak'],
    'Lulus'        => ['p.hasil_seleksi', 'Diterima'],
    'Tidak Lulus'  => ['p.hasil_seleksi', 'Ditolak'],
];

$jurusanId = (int) get_str('jurusan_id');
$status    = get_str('status');
if (!array_key_exists($status, $opsiStatus)) {
    $status = 'semua';
}

$where  = ['1 = 1'];
$params = [];
$namaJurusan = 'Semua Jurusan';

if ($jurusanId > 0) {
    $stmt = $pdo->prepare('SELECT kode, nama_jurusan FROM jurusan WHERE id = ?');
    $stmt->execute([$jurusanId]);
    $jurusan = $stmt->fetch();
    if (!$jurusan) {
        set_flash('danger', 'Jurusan yang dipilih tidak ditemukan.');
        redirect('admin/laporan_pdf.php');
    }
    $namaJurusan        = $jurusan['kode'] . ' - ' . $jurusan['nama_jurusan'];
    $where[]            = 'p.jurusan_id = :jurusan';
    $params[':jurusan'] = $jurusanId;
}
if ($status !== 'semua') {
    [$kolomStatus, $nilaiStatus] = $opsiStatus[$status];
    $where[]           = $kolomStatus . ' = :status';
    $params[':status'] = $nilaiStatus;
}

// ------------------------------------------------------------
// Ambil data: JOIN pendaftaran, siswa, users, jurusan
// ------------------------------------------------------------
$stmt = $pdo->prepare(
    'SELECT p.no_pendaftaran, p.tanggal_daftar, p.status_verifikasi, p.hasil_seleksi,
            s.nisn, s.nama_lengkap, s.asal_sekolah, s.nilai_rata_rata,
            u.email,
            j.kode AS kode_jurusan, j.nama_jurusan
     FROM pendaftaran p
     JOIN siswa s   ON s.id = p.siswa_id
     JOIN users u   ON u.id = s.user_id
     JOIN jurusan j ON j.id = p.jurusan_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY j.kode ASC, p.no_pendaftaran ASC'
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Ringkasan
$jumlahLulus = 0;
$jumlahTerverifikasi = 0;
$nilaiTotal = 0.0;
$nilaiCount = 0;
foreach ($rows as $r) {
    if ($r['hasil_seleksi'] === 'Diterima') {
        $jumlahLulus++;
    }
    if ($r['status_verifikasi'] === 'Diverifikasi') {
        $jumlahTerverifikasi++;
    }
    if ($r['nilai_rata_rata'] !== null) {
        $nilaiTotal += (float) $r['nilai_rata_rata'];
        $nilaiCount++;
    }
}

/** Label status seleksi untuk laporan. */
$labelSeleksi = static fn (string $hasil): string => match ($hasil) {
    'Diterima' => 'Lulus',
    'Ditolak'  => 'Tidak Lulus',
    default    => 'Belum Ditentukan',
};

// ------------------------------------------------------------
// Catat aktivitas
// ------------------------------------------------------------
catat_log(
    $pdo,
    (int) $user['id'],
    'Cetak PDF',
    'Mencetak Laporan PDF Data Pendaftar (jurusan: ' . $namaJurusan . ', status: '
        . ($status === 'semua' ? 'Semua Status' : $status) . ', ' . count($rows) . ' data).'
);

// ------------------------------------------------------------
// Susun dokumen PDF (A4 Landscape)
// ------------------------------------------------------------
$pdf = new LaporanPDF('L', 'mm', 'A4');
$pdf->judulLaporan = 'Laporan Data Pendaftar';
$pdf->dicetakOleh  = $user['nama'] . ' (' . role_label($user['role']) . ')';
$pdf->SetTitle('Laporan Data Pendaftar PPDB ' . SCHOOL_NAME, true);
$pdf->SetSubject('Laporan Data Pendaftar PPDB Tahun Ajaran ' . TAHUN_AJARAN, true);
$pdf->AddPage();

$pdf->KopSurat();
$pdf->JudulLaporan('Laporan Data Pendaftar', 'Penerimaan Peserta Didik Baru Tahun Ajaran ' . TAHUN_AJARAN);

$pdf->KotakKeterangan([
    'Jurusan'          => $namaJurusan,
    'Status'           => $status === 'semua' ? 'Semua Status' : $status,
    'Jumlah Data'      => count($rows) . ' pendaftar',
    'Terverifikasi'    => $jumlahTerverifikasi . ' pendaftar',
    'Lulus Seleksi'    => $jumlahLulus . ' pendaftar',
    'Rata-rata Nilai'  => $nilaiCount > 0 ? number_format($nilaiTotal / $nilaiCount, 2, ',', '.') : '-',
]);

// Lebar total = 297 - 20 (margin) = 277 mm
$pdf->MulaiTabel([
    [9,  'No',                 'C'],
    [30, 'No. Pendaftaran',    'C'],
    [24, 'NISN',               'C'],
    [50, 'Nama Lengkap',       'L'],
    [48, 'Asal Sekolah',       'L'],
    [46, 'Pilihan Jurusan',    'L'],
    [18, 'Nilai Rata-rata',    'C'],
    [26, 'Status Verifikasi',  'C'],
    [26, 'Status Seleksi',     'C'],
]);

$warnaStatus = static fn (string $s): array => match ($s) {
    'Diverifikasi', 'Lulus'   => [4, 120, 87],
    'Ditolak', 'Tidak Lulus'  => [185, 28, 28],
    'Menunggu'                => [180, 83, 9],
    default                   => [71, 85, 105],
};

if (empty($rows)) {
    $pdf->SetFont('Helvetica', 'I', 9);
    $pdf->SetTextColor(...LaporanPDF::ABU);
    $pdf->Cell(277, 10, $pdf->txt('Tidak ada data pendaftar yang sesuai dengan filter yang dipilih.'), 1, 1, 'C');
    $pdf->SetTextColor(0, 0, 0);
} else {
    foreach ($rows as $i => $r) {
        $seleksi = $labelSeleksi((string) $r['hasil_seleksi']);
        $pdf->BarisTabel([
            $i + 1,
            $r['no_pendaftaran'],
            $r['nisn'],
            $r['nama_lengkap'],
            $r['asal_sekolah'],
            $r['kode_jurusan'] . ' - ' . $r['nama_jurusan'],
            $r['nilai_rata_rata'] !== null ? number_format((float) $r['nilai_rata_rata'], 2, ',', '.') : '-',
            $r['status_verifikasi'],
            $seleksi,
        ], [
            'warna' => [
                7 => $warnaStatus((string) $r['status_verifikasi']),
                8 => $warnaStatus($seleksi),
            ],
        ]);
    }
}

// Tanda tangan Panitia PPDB + tanggal cetak (kanan bawah)
$pdf->TandaTangan(
    [[
        'atas'    => 'Panitia PPDB ' . SCHOOL_NAME . ',',
        'jabatan' => 'Ketua Panitia PPDB',
        'nama'    => '',
        'nip'     => 'NIP. ..............................',
    ]],
    'Indonesia, ' . format_tanggal(date('Y-m-d'))
);

$namaFile = 'Laporan-Pendaftar-PPDB-' . date('Ymd-His') . '.pdf';
$pdf->Output(pdf_mode_output(), $namaFile);
exit;
