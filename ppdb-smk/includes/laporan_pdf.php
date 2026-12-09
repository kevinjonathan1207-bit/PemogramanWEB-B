<?php
/**
 * Template dokumen PDF laporan PPDB (turunan kelas FPDF).
 * Dipakai oleh admin/pdf_pendaftar.php dan admin/pdf_jurusan.php.
 *
 * Fitur:
 *  - Kop surat resmi SMK NUSANTARA (logo vektor, nama sekolah, alamat, garis ganda)
 *  - Header ringkas + nomor halaman pada halaman berikutnya
 *  - Tabel dengan header berwarna yang diulang otomatis saat pindah halaman,
 *    baris belang (zebra) dan teks panjang yang otomatis dibungkus (word wrap)
 *  - Blok tanda tangan
 *  - Konversi teks UTF-8 ke cp1252 (encoding font standar FPDF)
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/libs/fpdf/fpdf.php';

class LaporanPDF extends FPDF
{
    /** Judul laporan (ditampilkan di header halaman lanjutan & metadata). */
    public string $judulLaporan = 'Laporan PPDB';

    /** Info pencetak untuk footer. */
    public string $dicetakOleh = '';

    /** Kolom tabel aktif: [ [lebar, judul, align], ... ] */
    protected array $kolom = [];

    /** Baris ke-n (untuk warna belang). */
    protected int $barisKe = 0;

    /** Warna tema (RGB). */
    public const BIRU      = [29, 78, 216];
    public const BIRU_TUA  = [30, 58, 138];
    public const BIRU_MUDA = [239, 246, 255];
    public const KUNING    = [245, 158, 11];
    public const ABU       = [100, 116, 139];

    public function __construct(string $orientation = 'P', string $unit = 'mm', string $size = 'A4')
    {
        parent::__construct($orientation, $unit, $size);
        $this->SetMargins(10, 10, 10);
        $this->SetAutoPageBreak(true, 18);
        $this->AliasNbPages();
        $this->SetCreator(APP_NAME, true);
        $this->SetAuthor(SCHOOL_NAME, true);
    }

    /** Konversi teks UTF-8 ke cp1252 agar huruf seperti "é" atau "–" tampil benar di font standar. */
    public function txt(mixed $teks): string
    {
        $teks = (string) ($teks ?? '');
        // Normalisasi beberapa karakter yang sering muncul
        $teks = strtr($teks, ['→' => '->', '←' => '<-', '…' => '...', "\t" => ' ']);
        if (function_exists('mb_convert_encoding')) {
            $hasil = @mb_convert_encoding($teks, 'Windows-1252', 'UTF-8');
            if (is_string($hasil)) {
                return $hasil;
            }
        }
        if (function_exists('iconv')) {
            $hasil = @iconv('UTF-8', 'windows-1252//TRANSLIT', $teks);
            if (is_string($hasil)) {
                return $hasil;
            }
        }
        return preg_replace('/[^\x20-\x7E]/', '?', $teks) ?? '';
    }

    /** Gambar lingkaran (untuk logo vektor), style: D (garis), F (isi), DF (keduanya). */
    public function Lingkaran(float $x, float $y, float $r, string $style = 'D'): void
    {
        $op = $style === 'F' ? 'f' : (($style === 'FD' || $style === 'DF') ? 'B' : 'S');
        $k  = $this->k;
        $hp = $this->h;
        $m  = 0.5523 * $r; // konstanta kurva Bezier untuk lingkaran
        $this->_out(sprintf('%.2F %.2F m', ($x + $r) * $k, ($hp - $y) * $k));
        $this->_out(sprintf('%.2F %.2F %.2F %.2F %.2F %.2F c', ($x + $r) * $k, ($hp - ($y - $m)) * $k, ($x + $m) * $k, ($hp - ($y - $r)) * $k, $x * $k, ($hp - ($y - $r)) * $k));
        $this->_out(sprintf('%.2F %.2F %.2F %.2F %.2F %.2F c', ($x - $m) * $k, ($hp - ($y - $r)) * $k, ($x - $r) * $k, ($hp - ($y - $m)) * $k, ($x - $r) * $k, ($hp - $y) * $k));
        $this->_out(sprintf('%.2F %.2F %.2F %.2F %.2F %.2F c', ($x - $r) * $k, ($hp - ($y + $m)) * $k, ($x - $m) * $k, ($hp - ($y + $r)) * $k, $x * $k, ($hp - ($y + $r)) * $k));
        $this->_out(sprintf('%.2F %.2F %.2F %.2F %.2F %.2F c %s', ($x + $m) * $k, ($hp - ($y + $r)) * $k, ($x + $r) * $k, ($hp - ($y + $m)) * $k, ($x + $r) * $k, ($hp - $y) * $k, $op));
    }

    /** Kop surat resmi (dipanggil di halaman pertama). */
    public function KopSurat(): void
    {
        $lebar = $this->GetPageWidth() - $this->lMargin - $this->rMargin;
        $yAwal = $this->GetY();

        // Logo vektor: lingkaran biru dengan cincin kuning dan tulisan SMK
        $cx = $this->lMargin + 13;
        $cy = $yAwal + 13;
        $this->SetFillColor(...self::KUNING);
        $this->Lingkaran($cx, $cy, 12.5, 'F');
        $this->SetFillColor(...self::BIRU_TUA);
        $this->Lingkaran($cx, $cy, 10.8, 'F');
        $this->SetTextColor(255, 255, 255);
        $this->SetFont('Helvetica', 'B', 11);
        $this->SetXY($cx - 10, $cy - 4.5);
        $this->Cell(20, 5, 'SMK', 0, 0, 'C');
        $this->SetFont('Helvetica', 'B', 5.5);
        $this->SetXY($cx - 10, $cy + 0.5);
        $this->Cell(20, 3.5, 'NUSANTARA', 0, 0, 'C');

        // Teks kop (di tengah halaman)
        $this->SetTextColor(...self::BIRU_TUA);
        $this->SetXY($this->lMargin, $yAwal + 1);
        $this->SetFont('Helvetica', 'B', 11);
        $this->Cell($lebar, 5.5, $this->txt('YAYASAN PENDIDIKAN NUSANTARA'), 0, 2, 'C');
        $this->SetFont('Helvetica', 'B', 18);
        $this->Cell($lebar, 8.5, $this->txt('SMK NUSANTARA'), 0, 2, 'C');
        $this->SetTextColor(40, 40, 40);
        $this->SetFont('Helvetica', '', 9);
        $this->Cell($lebar, 4.5, $this->txt('Panitia Penerimaan Peserta Didik Baru (PPDB) Tahun Ajaran ' . TAHUN_AJARAN), 0, 2, 'C');
        $this->SetFont('Helvetica', '', 8.5);
        $this->Cell($lebar, 4.5, $this->txt('Jl. Pendidikan No. 45, Indonesia  -  Telp. (021) 555-0123  -  Email: ppdb@smknusantara.sch.id'), 0, 2, 'C');

        // Garis ganda (tebal & tipis)
        $yGaris = max($this->GetY(), $yAwal + 26) + 2;
        $this->SetDrawColor(...self::BIRU_TUA);
        $this->SetLineWidth(0.9);
        $this->Line($this->lMargin, $yGaris, $this->GetPageWidth() - $this->rMargin, $yGaris);
        $this->SetLineWidth(0.25);
        $this->Line($this->lMargin, $yGaris + 1.3, $this->GetPageWidth() - $this->rMargin, $yGaris + 1.3);

        // Kembalikan pengaturan
        $this->SetDrawColor(0, 0, 0);
        $this->SetTextColor(0, 0, 0);
        $this->SetLineWidth(0.2);
        $this->SetXY($this->lMargin, $yGaris + 5);
    }

    /** Judul laporan di bawah kop. */
    public function JudulLaporan(string $judul, string $subjudul = ''): void
    {
        $lebar = $this->GetPageWidth() - $this->lMargin - $this->rMargin;
        $this->SetFont('Helvetica', 'B', 13);
        $this->SetTextColor(0, 0, 0);
        $this->Cell($lebar, 7, $this->txt(mb_strtoupper($judul)), 0, 1, 'C');
        if ($subjudul !== '') {
            $this->SetFont('Helvetica', '', 9.5);
            $this->SetTextColor(...self::ABU);
            $this->Cell($lebar, 5, $this->txt($subjudul), 0, 1, 'C');
            $this->SetTextColor(0, 0, 0);
        }
        $this->Ln(3);
    }

    /** Kotak keterangan (pasangan label => nilai) dalam dua kolom. */
    public function KotakKeterangan(array $pasangan): void
    {
        $lebar   = $this->GetPageWidth() - $this->lMargin - $this->rMargin;
        $kolomW  = $lebar / 2;
        $labelW  = 32;
        $tinggi  = 5.5;
        $baris   = (int) ceil(count($pasangan) / 2);
        $yAwal   = $this->GetY();

        $this->SetFillColor(...self::BIRU_MUDA);
        $this->SetDrawColor(191, 219, 254);
        $this->Rect($this->lMargin, $yAwal, $lebar, $baris * $tinggi + 3, 'DF');

        $i = 0;
        foreach ($pasangan as $label => $nilai) {
            $kol = $i % 2;
            $brs = intdiv($i, 2);
            $this->SetXY($this->lMargin + 2 + $kol * $kolomW, $yAwal + 1.5 + $brs * $tinggi);
            $this->SetFont('Helvetica', 'B', 8.5);
            $this->Cell($labelW, $tinggi, $this->txt($label), 0, 0, 'L');
            $this->SetFont('Helvetica', '', 8.5);
            $this->Cell($kolomW - $labelW - 4, $tinggi, $this->txt(': ' . $nilai), 0, 0, 'L');
            $i++;
        }
        $this->SetDrawColor(0, 0, 0);
        $this->SetXY($this->lMargin, $yAwal + $baris * $tinggi + 7);
    }

    /** Tentukan kolom tabel: [ [lebar, judul, align], ... ] lalu cetak header. */
    public function MulaiTabel(array $kolom): void
    {
        $this->kolom   = $kolom;
        $this->barisKe = 0;
        $this->HeaderTabel();
    }

    /** Header tabel berwarna. */
    public function HeaderTabel(): void
    {
        $this->SetFillColor(...self::BIRU);
        $this->SetTextColor(255, 255, 255);
        $this->SetDrawColor(30, 64, 175);
        $this->SetLineWidth(0.2);
        $this->SetFont('Helvetica', 'B', 8.5);

        // Tinggi header mengikuti judul kolom terpanjang
        $maxBaris = 1;
        foreach ($this->kolom as [$w, $judul]) {
            $maxBaris = max($maxBaris, $this->JumlahBaris($w, $this->txt($judul)));
        }
        $h = 5 * $maxBaris + 2;

        $x = $this->lMargin;
        $y = $this->GetY();
        foreach ($this->kolom as [$w, $judul]) {
            $this->Rect($x, $y, $w, $h, 'DF');
            $nb = $this->JumlahBaris($w, $this->txt($judul));
            $this->SetXY($x, $y + ($h - 5 * $nb) / 2);
            $this->MultiCell($w, 5, $this->txt($judul), 0, 'C');
            $x += $w;
        }
        $this->SetXY($this->lMargin, $y + $h);
        $this->SetTextColor(0, 0, 0);
        $this->SetDrawColor(203, 213, 225);
        $this->SetFont('Helvetica', '', 8.5);
    }

    /**
     * Cetak satu baris tabel. Teks panjang otomatis dibungkus; tinggi baris menyesuaikan.
     * $gaya opsional: ['bold' => true, 'fill' => [r,g,b], 'warna' => [indeksKolom => [r,g,b]]]
     */
    public function BarisTabel(array $data, array $gaya = []): void
    {
        $tinggiBaris = 5;
        $this->SetFont('Helvetica', !empty($gaya['bold']) ? 'B' : '', 8.5);

        $teks     = [];
        $maxBaris = 1;
        foreach ($this->kolom as $i => [$w]) {
            $teks[$i] = $this->txt($data[$i] ?? '');
            $maxBaris = max($maxBaris, $this->JumlahBaris($w, $teks[$i]));
        }
        $h = $tinggiBaris * $maxBaris + 2;

        // Pindah halaman bila baris tidak muat, lalu ulangi header tabel
        if ($this->GetY() + $h > $this->PageBreakTrigger) {
            $this->AddPage($this->CurOrientation);
            $this->HeaderTabel();
            $this->SetFont('Helvetica', !empty($gaya['bold']) ? 'B' : '', 8.5);
        }

        if (isset($gaya['fill'])) {
            $this->SetFillColor(...$gaya['fill']);
        } elseif ($this->barisKe % 2 === 1) {
            $this->SetFillColor(248, 250, 252);
        } else {
            $this->SetFillColor(255, 255, 255);
        }

        $x = $this->lMargin;
        $y = $this->GetY();
        foreach ($this->kolom as $i => [$w, , $align]) {
            $this->Rect($x, $y, $w, $h, 'DF');
            if (isset($gaya['warna'][$i])) {
                $this->SetTextColor(...$gaya['warna'][$i]);
            }
            $nb = $this->JumlahBaris($w, $teks[$i]);
            $this->SetXY($x, $y + ($h - $tinggiBaris * $nb) / 2);
            $this->MultiCell($w, $tinggiBaris, $teks[$i], 0, $align ?: 'L');
            $this->SetTextColor(0, 0, 0);
            $x += $w;
        }
        $this->SetXY($this->lMargin, $y + $h);
        $this->barisKe++;
    }

    /** Hitung jumlah baris yang dibutuhkan MultiCell selebar $w untuk teks $txt. */
    public function JumlahBaris(float $w, string $txt): int
    {
        $cw   = $this->CurrentFont['cw'];
        $wmax = ($w - 2 * $this->cMargin) * 1000 / $this->FontSize;
        $s    = str_replace("\r", '', $txt);
        $nb   = strlen($s);
        if ($nb > 0 && $s[$nb - 1] === "\n") {
            $nb--;
        }
        $sep = -1;
        $i   = 0;
        $j   = 0;
        $l   = 0;
        $nl  = 1;
        while ($i < $nb) {
            $c = $s[$i];
            if ($c === "\n") {
                $i++;
                $sep = -1;
                $j   = $i;
                $l   = 0;
                $nl++;
                continue;
            }
            if ($c === ' ') {
                $sep = $i;
            }
            $l += $cw[$c] ?? 0;
            if ($l > $wmax) {
                if ($sep === -1) {
                    if ($i === $j) {
                        $i++;
                    }
                } else {
                    $i = $sep + 1;
                }
                $sep = -1;
                $j   = $i;
                $l   = 0;
                $nl++;
            } else {
                $i++;
            }
        }
        return $nl;
    }

    /**
     * Blok tanda tangan. $blok = [ ['atas' => 'Mengetahui,', 'jabatan' => 'Kepala Sekolah', 'nama' => '...', 'nip' => '...'], ... ]
     * Blok dirata kanan; bila lebih dari satu, dibagi rata selebar halaman.
     */
    public function TandaTangan(array $blok, string $tempatTanggal): void
    {
        $tinggiBlok = 42;
        if ($this->GetY() + $tinggiBlok > $this->PageBreakTrigger) {
            $this->AddPage($this->CurOrientation);
        }
        $this->Ln(6);

        $lebarHal = $this->GetPageWidth() - $this->lMargin - $this->rMargin;
        $lebarTtd = 75;
        $jumlah   = count($blok);
        $yAwal    = $this->GetY();

        foreach ($blok as $i => $b) {
            if ($jumlah === 1) {
                $x = $this->lMargin + $lebarHal - $lebarTtd;
            } else {
                $x = $i === $jumlah - 1
                    ? $this->lMargin + $lebarHal - $lebarTtd
                    : $this->lMargin + ($lebarHal / $jumlah) * $i;
            }
            $this->SetXY($x, $yAwal);
            $this->SetFont('Helvetica', '', 9.5);
            // Tempat & tanggal hanya pada blok paling kanan
            $this->Cell($lebarTtd, 5, $i === $jumlah - 1 ? $this->txt($tempatTanggal) : '', 0, 2, 'C');
            $this->Cell($lebarTtd, 5, $this->txt($b['atas'] ?? ''), 0, 2, 'C');
            $this->SetFont('Helvetica', 'B', 9.5);
            $this->Cell($lebarTtd, 5, $this->txt($b['jabatan'] ?? ''), 0, 2, 'C');
            $this->Ln(18);
            $this->SetX($x);
            $nama = (string) ($b['nama'] ?? '');
            $this->SetFont('Helvetica', 'BU', 9.5);
            $this->Cell($lebarTtd, 5, $this->txt($nama !== '' ? $nama : '(.......................................)'), 0, 2, 'C');
            $this->SetFont('Helvetica', '', 8.5);
            $this->Cell($lebarTtd, 4.5, $this->txt($b['nip'] ?? ''), 0, 2, 'C');
        }
        $this->SetY($yAwal + $tinggiBlok);
    }

    /** Header halaman lanjutan (halaman 2 dst.). Halaman pertama memakai KopSurat(). */
    public function Header(): void
    {
        if ($this->PageNo() === 1) {
            return;
        }
        $lebar = $this->GetPageWidth() - $this->lMargin - $this->rMargin;
        $this->SetFont('Helvetica', 'B', 9);
        $this->SetTextColor(...self::BIRU_TUA);
        $this->Cell($lebar / 2, 6, $this->txt('SMK NUSANTARA - PPDB ' . TAHUN_AJARAN), 0, 0, 'L');
        $this->SetFont('Helvetica', '', 9);
        $this->SetTextColor(...self::ABU);
        $this->Cell($lebar / 2, 6, $this->txt($this->judulLaporan), 0, 1, 'R');
        $this->SetDrawColor(...self::BIRU_TUA);
        $this->SetLineWidth(0.4);
        $this->Line($this->lMargin, $this->GetY(), $this->GetPageWidth() - $this->rMargin, $this->GetY());
        $this->SetLineWidth(0.2);
        $this->SetDrawColor(0, 0, 0);
        $this->SetTextColor(0, 0, 0);
        $this->Ln(4);
    }

    /** Footer: info cetak & nomor halaman. */
    public function Footer(): void
    {
        $lebar = $this->GetPageWidth() - $this->lMargin - $this->rMargin;
        $this->SetY(-13);
        $this->SetDrawColor(203, 213, 225);
        $this->SetLineWidth(0.2);
        $this->Line($this->lMargin, $this->GetY(), $this->GetPageWidth() - $this->rMargin, $this->GetY());
        $this->Ln(1.5);
        $this->SetFont('Helvetica', 'I', 7.5);
        $this->SetTextColor(...self::ABU);
        $info = 'Dicetak dari Sistem PPDB Online ' . SCHOOL_NAME . ' pada ' . format_tanggal(date('Y-m-d H:i:s'), true);
        if ($this->dicetakOleh !== '') {
            $info .= ' oleh ' . $this->dicetakOleh;
        }
        $this->Cell($lebar * 0.75, 5, $this->txt($info), 0, 0, 'L');
        $this->Cell($lebar * 0.25, 5, $this->txt('Halaman ' . $this->PageNo() . ' dari {nb}'), 0, 0, 'R');
        $this->SetTextColor(0, 0, 0);
    }
}

/** Mode output PDF dari parameter ?mode= (I = tampil di browser, D = unduh). */
function pdf_mode_output(): string
{
    return strtoupper(get_str('mode')) === 'D' ? 'D' : 'I';
}
