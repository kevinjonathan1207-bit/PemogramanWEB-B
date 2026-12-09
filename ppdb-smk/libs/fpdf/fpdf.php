<?php
/*******************************************************************************
 * FPDF (kompatibel API FPDF 1.8x) - versi mandiri untuk proyek PPDB SMK Nusantara
 *
 * Kelas ini mengikuti nama method, parameter, dan perilaku FPDF 1.8x
 * (http://www.fpdf.org) sehingga kode laporan dapat dipindahkan ke FPDF resmi
 * tanpa perubahan. Cukup timpa file ini dengan fpdf.php resmi bila diinginkan.
 *
 * Fitur yang didukung:
 *   - Ukuran halaman A3/A4/A5/Letter/Legal atau ukuran kustom, orientasi P/L
 *   - Satuan pt, mm, cm, in
 *   - 14 font standar PDF (Courier, Helvetica/Arial, Times, Symbol, ZapfDingbats)
 *     dengan metrik di folder font/ (encoding cp1252), gaya B, I, U
 *   - Header()/Footer() yang dapat di-override, AliasNbPages(), page break otomatis
 *   - Cell, MultiCell (L/C/R/J), Write, Ln, Text, Line, Rect, Image (JPEG & PNG)
 *   - Warna garis/isi/teks, ketebalan garis, tautan (Link/AddLink/SetLink)
 *   - Metadata (SetTitle, SetAuthor, SetSubject, SetKeywords, SetCreator)
 *   - Output I (tampil di browser), D (unduh), F (simpan file), S (string)
 *   - Kompresi stream (zlib) bila tersedia
 *
 * Lisensi: bebas digunakan, dimodifikasi, dan didistribusikan.
 ******************************************************************************/

if (!defined('FPDF_VERSION')) {
    define('FPDF_VERSION', '1.86');
}

class FPDF
{
    protected $page;               // nomor halaman saat ini
    protected $n;                  // nomor objek PDF terakhir
    protected $offsets;            // offset objek di buffer
    protected $buffer;             // buffer dokumen
    protected $pages;              // isi tiap halaman
    protected $state;              // 0=belum mulai, 1=di halaman, 2=halaman selesai, 3=dokumen selesai
    protected $compress;           // kompresi aktif?
    protected $iconv;              // iconv tersedia?
    protected $k;                  // faktor skala (titik per satuan)
    protected $DefOrientation;     // orientasi default
    protected $CurOrientation;     // orientasi saat ini
    protected $StdPageSizes;       // ukuran halaman standar
    protected $DefPageSize;        // ukuran halaman default
    protected $CurPageSize;        // ukuran halaman saat ini
    protected $CurRotation;        // rotasi halaman saat ini
    protected $PageInfo;           // info tiap halaman
    protected $wPt, $hPt;          // dimensi halaman (pt)
    protected $w, $h;              // dimensi halaman (satuan pengguna)
    protected $lMargin;            // margin kiri
    protected $tMargin;            // margin atas
    protected $rMargin;            // margin kanan
    protected $bMargin;            // margin bawah (page break)
    protected $cMargin;            // margin dalam sel
    protected $x, $y;              // posisi saat ini
    protected $lasth;              // tinggi sel terakhir
    protected $LineWidth;          // ketebalan garis
    protected $fontpath;           // folder file font
    protected $CoreFonts;          // daftar font inti
    protected $fonts;              // font yang dipakai
    protected $FontFiles;          // file font tertanam (tidak dipakai untuk font inti)
    protected $encodings;          // encoding yang dipakai
    protected $cmaps;              // ToUnicode cmap
    protected $FontFamily;         // keluarga font aktif
    protected $FontStyle;          // gaya font aktif
    protected $underline;          // garis bawah aktif?
    protected $CurrentFont;        // info font aktif
    protected $FontSizePt;         // ukuran font (pt)
    protected $FontSize;           // ukuran font (satuan pengguna)
    protected $DrawColor;          // perintah warna garis
    protected $FillColor;          // perintah warna isi
    protected $TextColor;          // perintah warna teks
    protected $ColorFlag;          // warna isi berbeda dengan warna teks?
    protected $WithAlpha;          // ada gambar dengan transparansi?
    protected $ws;                 // spasi kata (justify)
    protected $images;             // gambar yang dipakai
    protected $PageLinks;          // tautan tiap halaman
    protected $links;              // tautan internal
    protected $AutoPageBreak;      // page break otomatis?
    protected $PageBreakTrigger;   // batas Y pemicu page break
    protected $InHeader;           // sedang di Header()?
    protected $InFooter;           // sedang di Footer()?
    protected $AliasNbPages;       // alias jumlah halaman
    protected $ZoomMode;           // mode zoom
    protected $LayoutMode;         // mode tata letak
    protected $metadata;           // metadata dokumen
    protected $CreationDate;       // tanggal pembuatan
    protected $PDFVersion;         // versi PDF

    /*******************************************************************************
     *                               Method publik                                 *
     *******************************************************************************/

    public function __construct($orientation = 'P', $unit = 'mm', $size = 'A4')
    {
        $this->state = 0;
        $this->page = 0;
        $this->n = 2;
        $this->buffer = '';
        $this->pages = array();
        $this->PageInfo = array();
        $this->fonts = array();
        $this->FontFiles = array();
        $this->encodings = array();
        $this->cmaps = array();
        $this->images = array();
        $this->links = array();
        $this->InHeader = false;
        $this->InFooter = false;
        $this->lasth = 0;
        $this->FontFamily = '';
        $this->FontStyle = '';
        $this->FontSizePt = 12;
        $this->underline = false;
        $this->DrawColor = '0 G';
        $this->FillColor = '0 g';
        $this->TextColor = '0 g';
        $this->ColorFlag = false;
        $this->WithAlpha = false;
        $this->ws = 0;
        $this->iconv = function_exists('iconv');

        // Folder font
        if (defined('FPDF_FONTPATH')) {
            $this->fontpath = FPDF_FONTPATH;
            if (substr($this->fontpath, -1) != '/' && substr($this->fontpath, -1) != '\\') {
                $this->fontpath .= '/';
            }
        } elseif (is_dir(dirname(__FILE__) . '/font')) {
            $this->fontpath = dirname(__FILE__) . '/font/';
        } else {
            $this->fontpath = '';
        }

        $this->CoreFonts = array('courier', 'helvetica', 'times', 'symbol', 'zapfdingbats');

        // Faktor skala
        if ($unit == 'pt') {
            $this->k = 1;
        } elseif ($unit == 'mm') {
            $this->k = 72 / 25.4;
        } elseif ($unit == 'cm') {
            $this->k = 72 / 2.54;
        } elseif ($unit == 'in') {
            $this->k = 72;
        } else {
            $this->Error('Satuan tidak valid: ' . $unit);
        }

        // Ukuran halaman
        $this->StdPageSizes = array(
            'a3' => array(841.89, 1190.55),
            'a4' => array(595.28, 841.89),
            'a5' => array(420.94, 595.28),
            'letter' => array(612, 792),
            'legal' => array(612, 1008),
        );
        $size = $this->_getpagesize($size);
        $this->DefPageSize = $size;
        $this->CurPageSize = $size;

        // Orientasi
        $orientation = strtolower($orientation);
        if ($orientation == 'p' || $orientation == 'portrait') {
            $this->DefOrientation = 'P';
            $this->w = $size[0];
            $this->h = $size[1];
        } elseif ($orientation == 'l' || $orientation == 'landscape') {
            $this->DefOrientation = 'L';
            $this->w = $size[1];
            $this->h = $size[0];
        } else {
            $this->Error('Orientasi tidak valid: ' . $orientation);
        }
        $this->CurOrientation = $this->DefOrientation;
        $this->wPt = $this->w * $this->k;
        $this->hPt = $this->h * $this->k;

        $this->CurRotation = 0;

        // Margin (1 cm) dan margin sel (1 mm)
        $margin = 28.35 / $this->k;
        $this->SetMargins($margin, $margin);
        $this->cMargin = $margin / 10;

        // Ketebalan garis (0.2 mm)
        $this->LineWidth = .567 / $this->k;

        // Page break otomatis (2 cm dari bawah)
        $this->SetAutoPageBreak(true, 2 * $margin);

        $this->SetDisplayMode('default');
        $this->SetCompression(true);
        $this->metadata = array('Producer' => 'FPDF ' . FPDF_VERSION);
        $this->PDFVersion = '1.3';
    }

    public function SetMargins($left, $top, $right = null)
    {
        $this->lMargin = $left;
        $this->tMargin = $top;
        if ($right === null) {
            $right = $left;
        }
        $this->rMargin = $right;
    }

    public function SetLeftMargin($margin)
    {
        $this->lMargin = $margin;
        if ($this->page > 0 && $this->x < $margin) {
            $this->x = $margin;
        }
    }

    public function SetTopMargin($margin)
    {
        $this->tMargin = $margin;
    }

    public function SetRightMargin($margin)
    {
        $this->rMargin = $margin;
    }

    public function SetAutoPageBreak($auto, $margin = 0)
    {
        $this->AutoPageBreak = $auto;
        $this->bMargin = $margin;
        $this->PageBreakTrigger = $this->h - $margin;
    }

    public function SetDisplayMode($zoom, $layout = 'default')
    {
        if ($zoom == 'fullpage' || $zoom == 'fullwidth' || $zoom == 'real' || $zoom == 'default' || !is_string($zoom)) {
            $this->ZoomMode = $zoom;
        } else {
            $this->Error('Mode zoom tidak valid: ' . $zoom);
        }
        if ($layout == 'single' || $layout == 'continuous' || $layout == 'two' || $layout == 'default') {
            $this->LayoutMode = $layout;
        } else {
            $this->Error('Mode tata letak tidak valid: ' . $layout);
        }
    }

    public function SetCompression($compress)
    {
        $this->compress = function_exists('gzcompress') ? (bool) $compress : false;
    }

    public function SetTitle($title, $isUTF8 = false)
    {
        $this->metadata['Title'] = $isUTF8 ? $title : $this->_UTF8encode($title);
    }

    public function SetAuthor($author, $isUTF8 = false)
    {
        $this->metadata['Author'] = $isUTF8 ? $author : $this->_UTF8encode($author);
    }

    public function SetSubject($subject, $isUTF8 = false)
    {
        $this->metadata['Subject'] = $isUTF8 ? $subject : $this->_UTF8encode($subject);
    }

    public function SetKeywords($keywords, $isUTF8 = false)
    {
        $this->metadata['Keywords'] = $isUTF8 ? $keywords : $this->_UTF8encode($keywords);
    }

    public function SetCreator($creator, $isUTF8 = false)
    {
        $this->metadata['Creator'] = $isUTF8 ? $creator : $this->_UTF8encode($creator);
    }

    public function AliasNbPages($alias = '{nb}')
    {
        $this->AliasNbPages = $alias;
    }

    public function Error($msg)
    {
        throw new Exception('FPDF error: ' . $msg);
    }

    public function Close()
    {
        if ($this->state == 3) {
            return;
        }
        if ($this->page == 0) {
            $this->AddPage();
        }
        // Footer halaman terakhir
        $this->InFooter = true;
        $this->Footer();
        $this->InFooter = false;
        $this->_endpage();
        $this->_enddoc();
    }

    public function AddPage($orientation = '', $size = '', $rotation = 0)
    {
        if ($this->state == 3) {
            $this->Error('Dokumen sudah ditutup');
        }
        $family = $this->FontFamily;
        $style = $this->FontStyle . ($this->underline ? 'U' : '');
        $fontsize = $this->FontSizePt;
        $lw = $this->LineWidth;
        $dc = $this->DrawColor;
        $fc = $this->FillColor;
        $tc = $this->TextColor;
        $cf = $this->ColorFlag;
        if ($this->page > 0) {
            // Footer halaman sebelumnya
            $this->InFooter = true;
            $this->Footer();
            $this->InFooter = false;
            $this->_endpage();
        }
        $this->_beginpage($orientation, $size, $rotation);
        // Kembalikan pengaturan grafis
        $this->_out('2 J');
        $this->LineWidth = $lw;
        $this->_out(sprintf('%.2F w', $lw * $this->k));
        if ($family) {
            $this->SetFont($family, $style, $fontsize);
        }
        $this->DrawColor = $dc;
        if ($dc != '0 G') {
            $this->_out($dc);
        }
        $this->FillColor = $fc;
        if ($fc != '0 g') {
            $this->_out($fc);
        }
        $this->TextColor = $tc;
        $this->ColorFlag = $cf;
        // Header halaman baru
        $this->InHeader = true;
        $this->Header();
        $this->InHeader = false;
        // Pulihkan pengaturan bila diubah di Header()
        if ($this->LineWidth != $lw) {
            $this->LineWidth = $lw;
            $this->_out(sprintf('%.2F w', $lw * $this->k));
        }
        if ($family) {
            $this->SetFont($family, $style, $fontsize);
        }
        if ($this->DrawColor != $dc) {
            $this->DrawColor = $dc;
            $this->_out($dc);
        }
        if ($this->FillColor != $fc) {
            $this->FillColor = $fc;
            $this->_out($fc);
        }
        $this->TextColor = $tc;
        $this->ColorFlag = $cf;
    }

    public function Header()
    {
        // Di-override oleh kelas turunan
    }

    public function Footer()
    {
        // Di-override oleh kelas turunan
    }

    public function PageNo()
    {
        return $this->page;
    }

    public function SetDrawColor($r, $g = null, $b = null)
    {
        if (($r == 0 && $g == 0 && $b == 0) || $g === null) {
            $this->DrawColor = sprintf('%.3F G', $r / 255);
        } else {
            $this->DrawColor = sprintf('%.3F %.3F %.3F RG', $r / 255, $g / 255, $b / 255);
        }
        if ($this->page > 0) {
            $this->_out($this->DrawColor);
        }
    }

    public function SetFillColor($r, $g = null, $b = null)
    {
        if (($r == 0 && $g == 0 && $b == 0) || $g === null) {
            $this->FillColor = sprintf('%.3F g', $r / 255);
        } else {
            $this->FillColor = sprintf('%.3F %.3F %.3F rg', $r / 255, $g / 255, $b / 255);
        }
        $this->ColorFlag = ($this->FillColor != $this->TextColor);
        if ($this->page > 0) {
            $this->_out($this->FillColor);
        }
    }

    public function SetTextColor($r, $g = null, $b = null)
    {
        if (($r == 0 && $g == 0 && $b == 0) || $g === null) {
            $this->TextColor = sprintf('%.3F g', $r / 255);
        } else {
            $this->TextColor = sprintf('%.3F %.3F %.3F rg', $r / 255, $g / 255, $b / 255);
        }
        $this->ColorFlag = ($this->FillColor != $this->TextColor);
    }

    public function GetStringWidth($s)
    {
        $s = (string) $s;
        $cw = $this->CurrentFont['cw'];
        $w = 0;
        $l = strlen($s);
        for ($i = 0; $i < $l; $i++) {
            $w += isset($cw[$s[$i]]) ? $cw[$s[$i]] : 0;
        }
        return $w * $this->FontSize / 1000;
    }

    public function SetLineWidth($width)
    {
        $this->LineWidth = $width;
        if ($this->page > 0) {
            $this->_out(sprintf('%.2F w', $width * $this->k));
        }
    }

    public function Line($x1, $y1, $x2, $y2)
    {
        $this->_out(sprintf('%.2F %.2F m %.2F %.2F l S', $x1 * $this->k, ($this->h - $y1) * $this->k, $x2 * $this->k, ($this->h - $y2) * $this->k));
    }

    public function Rect($x, $y, $w, $h, $style = '')
    {
        if ($style == 'F') {
            $op = 'f';
        } elseif ($style == 'FD' || $style == 'DF') {
            $op = 'B';
        } else {
            $op = 'S';
        }
        $this->_out(sprintf('%.2F %.2F %.2F %.2F re %s', $x * $this->k, ($this->h - $y) * $this->k, $w * $this->k, -$h * $this->k, $op));
    }

    public function AddFont($family, $style = '', $file = '', $dir = '')
    {
        $family = strtolower($family);
        if ($file == '') {
            $file = str_replace(' ', '', $family) . strtolower($style) . '.php';
        }
        $style = strtoupper($style);
        if ($style == 'IB') {
            $style = 'BI';
        }
        $fontkey = $family . $style;
        if (isset($this->fonts[$fontkey])) {
            return;
        }
        if (strpos($file, '/') !== false || strpos($file, '\\') !== false) {
            $this->Error('Nama file font tidak boleh berisi folder: ' . $file);
        }
        if ($dir == '') {
            $dir = $this->fontpath;
        }
        if (substr($dir, -1) != '/' && substr($dir, -1) != '\\') {
            $dir .= '/';
        }
        $info = $this->_loadfont($dir . $file);
        $info['i'] = count($this->fonts) + 1;
        if (!empty($info['file'])) {
            $this->Error('Versi ini hanya mendukung 14 font standar PDF (tanpa embedding font): ' . $file);
        }
        $this->fonts[$fontkey] = $info;
    }

    public function SetFont($family, $style = '', $size = 0)
    {
        if ($family == '') {
            $family = $this->FontFamily;
        } else {
            $family = strtolower($family);
        }
        $style = strtoupper($style);
        if (strpos($style, 'U') !== false) {
            $this->underline = true;
            $style = str_replace('U', '', $style);
        } else {
            $this->underline = false;
        }
        if ($style == 'IB') {
            $style = 'BI';
        }
        if ($size == 0) {
            $size = $this->FontSizePt;
        }
        // Font sama: tidak perlu diubah
        if ($this->FontFamily == $family && $this->FontStyle == $style && $this->FontSizePt == $size) {
            return;
        }
        // Arial = Helvetica
        if ($family == 'arial') {
            $family = 'helvetica';
        }
        $fontkey = $family . $style;
        if (!isset($this->fonts[$fontkey])) {
            if (in_array($family, $this->CoreFonts)) {
                if ($family == 'symbol' || $family == 'zapfdingbats') {
                    $style = '';
                }
                $fontkey = $family . $style;
                if (!isset($this->fonts[$fontkey])) {
                    $this->AddFont($family, $style);
                }
            } else {
                $this->Error('Font tidak dikenal: ' . $family . ' ' . $style);
            }
        }
        $this->FontFamily = $family;
        $this->FontStyle = $style;
        $this->FontSizePt = $size;
        $this->FontSize = $size / $this->k;
        $this->CurrentFont = $this->fonts[$fontkey];
        if ($this->page > 0) {
            $this->_out(sprintf('BT /F%d %.2F Tf ET', $this->CurrentFont['i'], $this->FontSizePt));
        }
    }

    public function SetFontSize($size)
    {
        if ($this->FontSizePt == $size) {
            return;
        }
        $this->FontSizePt = $size;
        $this->FontSize = $size / $this->k;
        if ($this->page > 0 && isset($this->CurrentFont)) {
            $this->_out(sprintf('BT /F%d %.2F Tf ET', $this->CurrentFont['i'], $this->FontSizePt));
        }
    }

    public function AddLink()
    {
        $n = count($this->links) + 1;
        $this->links[$n] = array(0, 0);
        return $n;
    }

    public function SetLink($link, $y = 0, $page = -1)
    {
        if ($y == -1) {
            $y = $this->y;
        }
        if ($page == -1) {
            $page = $this->page;
        }
        $this->links[$link] = array($page, $y);
    }

    public function Link($x, $y, $w, $h, $link)
    {
        $this->PageLinks[$this->page][] = array($x * $this->k, $this->hPt - $y * $this->k, $w * $this->k, $h * $this->k, $link);
    }

    public function Text($x, $y, $txt)
    {
        if (!isset($this->CurrentFont)) {
            $this->Error('Belum ada font yang dipilih (SetFont)');
        }
        $txt = (string) $txt;
        $s = sprintf('BT %.2F %.2F Td (%s) Tj ET', $x * $this->k, ($this->h - $y) * $this->k, $this->_escape($txt));
        if ($this->underline && $txt != '') {
            $s .= ' ' . $this->_dounderline($x, $y, $txt);
        }
        if ($this->ColorFlag) {
            $s = 'q ' . $this->TextColor . ' ' . $s . ' Q';
        }
        $this->_out($s);
    }

    public function AcceptPageBreak()
    {
        return $this->AutoPageBreak;
    }

    public function Cell($w, $h = 0, $txt = '', $border = 0, $ln = 0, $align = '', $fill = false, $link = '')
    {
        $txt = (string) $txt;
        $k = $this->k;
        if ($this->y + $h > $this->PageBreakTrigger && !$this->InHeader && !$this->InFooter && $this->AcceptPageBreak()) {
            // Page break otomatis
            $x = $this->x;
            $ws = $this->ws;
            if ($ws > 0) {
                $this->ws = 0;
                $this->_out('0 Tw');
            }
            $this->AddPage($this->CurOrientation, $this->CurPageSize, $this->CurRotation);
            $this->x = $x;
            if ($ws > 0) {
                $this->ws = $ws;
                $this->_out(sprintf('%.3F Tw', $ws * $k));
            }
        }
        if ($w == 0) {
            $w = $this->w - $this->rMargin - $this->x;
        }
        $s = '';
        if ($fill || $border == 1) {
            if ($fill) {
                $op = ($border == 1) ? 'B' : 'f';
            } else {
                $op = 'S';
            }
            $s = sprintf('%.2F %.2F %.2F %.2F re %s ', $this->x * $k, ($this->h - $this->y) * $k, $w * $k, -$h * $k, $op);
        }
        if (is_string($border)) {
            $x = $this->x;
            $y = $this->y;
            if (strpos($border, 'L') !== false) {
                $s .= sprintf('%.2F %.2F m %.2F %.2F l S ', $x * $k, ($this->h - $y) * $k, $x * $k, ($this->h - ($y + $h)) * $k);
            }
            if (strpos($border, 'T') !== false) {
                $s .= sprintf('%.2F %.2F m %.2F %.2F l S ', $x * $k, ($this->h - $y) * $k, ($x + $w) * $k, ($this->h - $y) * $k);
            }
            if (strpos($border, 'R') !== false) {
                $s .= sprintf('%.2F %.2F m %.2F %.2F l S ', ($x + $w) * $k, ($this->h - $y) * $k, ($x + $w) * $k, ($this->h - ($y + $h)) * $k);
            }
            if (strpos($border, 'B') !== false) {
                $s .= sprintf('%.2F %.2F m %.2F %.2F l S ', $x * $k, ($this->h - ($y + $h)) * $k, ($x + $w) * $k, ($this->h - ($y + $h)) * $k);
            }
        }
        if ($txt !== '') {
            if (!isset($this->CurrentFont)) {
                $this->Error('Belum ada font yang dipilih (SetFont)');
            }
            if ($align == 'R') {
                $dx = $w - $this->cMargin - $this->GetStringWidth($txt);
            } elseif ($align == 'C') {
                $dx = ($w - $this->GetStringWidth($txt)) / 2;
            } else {
                $dx = $this->cMargin;
            }
            if ($this->ColorFlag) {
                $s .= 'q ' . $this->TextColor . ' ';
            }
            $s .= sprintf('BT %.2F %.2F Td (%s) Tj ET', ($this->x + $dx) * $k, ($this->h - ($this->y + .5 * $h + .3 * $this->FontSize)) * $k, $this->_escape($txt));
            if ($this->underline) {
                $s .= ' ' . $this->_dounderline($this->x + $dx, $this->y + .5 * $h + .3 * $this->FontSize, $txt);
            }
            if ($this->ColorFlag) {
                $s .= ' Q';
            }
            if ($link) {
                $this->Link($this->x + $dx, $this->y + .5 * $h - .5 * $this->FontSize, $this->GetStringWidth($txt), $this->FontSize, $link);
            }
        }
        if ($s) {
            $this->_out($s);
        }
        $this->lasth = $h;
        if ($ln > 0) {
            // Pindah ke baris berikutnya
            $this->y += $h;
            if ($ln == 1) {
                $this->x = $this->lMargin;
            }
        } else {
            $this->x += $w;
        }
    }

    public function MultiCell($w, $h, $txt, $border = 0, $align = 'J', $fill = false)
    {
        if (!isset($this->CurrentFont)) {
            $this->Error('Belum ada font yang dipilih (SetFont)');
        }
        $cw = $this->CurrentFont['cw'];
        if ($w == 0) {
            $w = $this->w - $this->rMargin - $this->x;
        }
        $wmax = ($w - 2 * $this->cMargin) * 1000 / $this->FontSize;
        $s = str_replace("\r", '', (string) $txt);
        $nb = strlen($s);
        if ($nb > 0 && $s[$nb - 1] == "\n") {
            $nb--;
        }
        $b = 0;
        $b2 = '';
        if ($border) {
            if ($border == 1) {
                $border = 'LTRB';
                $b = 'LRT';
                $b2 = 'LR';
            } else {
                $b2 = '';
                if (strpos($border, 'L') !== false) {
                    $b2 .= 'L';
                }
                if (strpos($border, 'R') !== false) {
                    $b2 .= 'R';
                }
                $b = (strpos($border, 'T') !== false) ? $b2 . 'T' : $b2;
            }
        }
        $sep = -1;
        $i = 0;
        $j = 0;
        $l = 0;
        $ns = 0;
        $nl = 1;
        $ls = 0;
        while ($i < $nb) {
            $c = $s[$i];
            if ($c == "\n") {
                // Ganti baris eksplisit
                if ($this->ws > 0) {
                    $this->ws = 0;
                    $this->_out('0 Tw');
                }
                $this->Cell($w, $h, substr($s, $j, $i - $j), $b, 2, $align, $fill);
                $i++;
                $sep = -1;
                $j = $i;
                $l = 0;
                $ns = 0;
                $nl++;
                if ($border && $nl == 2) {
                    $b = $b2;
                }
                continue;
            }
            if ($c == ' ') {
                $sep = $i;
                $ls = $l;
                $ns++;
            }
            $l += isset($cw[$c]) ? $cw[$c] : 0;
            if ($l > $wmax) {
                // Baris terlalu panjang
                if ($sep == -1) {
                    if ($i == $j) {
                        $i++;
                    }
                    if ($this->ws > 0) {
                        $this->ws = 0;
                        $this->_out('0 Tw');
                    }
                    $this->Cell($w, $h, substr($s, $j, $i - $j), $b, 2, $align, $fill);
                } else {
                    if ($align == 'J') {
                        $this->ws = ($ns > 1) ? ($wmax - $ls) / 1000 * $this->FontSize / ($ns - 1) : 0;
                        $this->_out(sprintf('%.3F Tw', $this->ws * $this->k));
                    }
                    $this->Cell($w, $h, substr($s, $j, $sep - $j), $b, 2, $align, $fill);
                    $i = $sep + 1;
                }
                $sep = -1;
                $j = $i;
                $l = 0;
                $ns = 0;
                $nl++;
                if ($border && $nl == 2) {
                    $b = $b2;
                }
            } else {
                $i++;
            }
        }
        // Baris terakhir
        if ($this->ws > 0) {
            $this->ws = 0;
            $this->_out('0 Tw');
        }
        if ($border && strpos($border, 'B') !== false) {
            $b .= 'B';
        }
        $this->Cell($w, $h, substr($s, $j, $i - $j), $b, 2, $align, $fill);
        $this->x = $this->lMargin;
    }

    public function Write($h, $txt, $link = '')
    {
        if (!isset($this->CurrentFont)) {
            $this->Error('Belum ada font yang dipilih (SetFont)');
        }
        $cw = $this->CurrentFont['cw'];
        $w = $this->w - $this->rMargin - $this->x;
        $wmax = ($w - 2 * $this->cMargin) * 1000 / $this->FontSize;
        $s = str_replace("\r", '', (string) $txt);
        $nb = strlen($s);
        $sep = -1;
        $i = 0;
        $j = 0;
        $l = 0;
        $nl = 1;
        while ($i < $nb) {
            $c = $s[$i];
            if ($c == "\n") {
                $this->Cell($w, $h, substr($s, $j, $i - $j), 0, 2, '', false, $link);
                $i++;
                $sep = -1;
                $j = $i;
                $l = 0;
                if ($nl == 1) {
                    $this->x = $this->lMargin;
                    $w = $this->w - $this->rMargin - $this->x;
                    $wmax = ($w - 2 * $this->cMargin) * 1000 / $this->FontSize;
                }
                $nl++;
                continue;
            }
            if ($c == ' ') {
                $sep = $i;
            }
            $l += isset($cw[$c]) ? $cw[$c] : 0;
            if ($l > $wmax) {
                if ($sep == -1) {
                    if ($this->x > $this->lMargin) {
                        // Pindah ke awal baris berikutnya
                        $this->x = $this->lMargin;
                        $this->y += $h;
                        $w = $this->w - $this->rMargin - $this->x;
                        $wmax = ($w - 2 * $this->cMargin) * 1000 / $this->FontSize;
                        $i++;
                        $nl++;
                        continue;
                    }
                    if ($i == $j) {
                        $i++;
                    }
                    $this->Cell($w, $h, substr($s, $j, $i - $j), 0, 2, '', false, $link);
                } else {
                    $this->Cell($w, $h, substr($s, $j, $sep - $j), 0, 2, '', false, $link);
                    $i = $sep + 1;
                }
                $sep = -1;
                $j = $i;
                $l = 0;
                if ($nl == 1) {
                    $this->x = $this->lMargin;
                    $w = $this->w - $this->rMargin - $this->x;
                    $wmax = ($w - 2 * $this->cMargin) * 1000 / $this->FontSize;
                }
                $nl++;
            } else {
                $i++;
            }
        }
        // Potongan terakhir
        if ($i != $j) {
            $this->Cell($l / 1000 * $this->FontSize, $h, substr($s, $j), 0, 0, '', false, $link);
        }
    }

    public function Ln($h = null)
    {
        $this->x = $this->lMargin;
        if ($h === null) {
            $this->y += $this->lasth;
        } else {
            $this->y += $h;
        }
    }

    public function Image($file, $x = null, $y = null, $w = 0, $h = 0, $type = '', $link = '')
    {
        if ($file == '') {
            $this->Error('Nama file gambar kosong');
        }
        if (!isset($this->images[$file])) {
            if ($type == '') {
                $pos = strrpos($file, '.');
                if (!$pos) {
                    $this->Error('Tipe gambar tidak diketahui: ' . $file);
                }
                $type = substr($file, $pos + 1);
            }
            $type = strtolower($type);
            if ($type == 'jpeg') {
                $type = 'jpg';
            }
            if ($type == 'jpg') {
                $info = $this->_parsejpg($file);
            } elseif ($type == 'png') {
                $info = $this->_parsepng($file);
            } else {
                $this->Error('Tipe gambar tidak didukung: ' . $type);
            }
            $info['i'] = count($this->images) + 1;
            $this->images[$file] = $info;
        } else {
            $info = $this->images[$file];
        }

        // Ukuran otomatis
        if ($w == 0 && $h == 0) {
            $w = -96;
            $h = -96;
        }
        if ($w < 0) {
            $w = -$info['w'] * 72 / $w / $this->k;
        }
        if ($h < 0) {
            $h = -$info['h'] * 72 / $h / $this->k;
        }
        if ($w == 0) {
            $w = $h * $info['w'] / $info['h'];
        }
        if ($h == 0) {
            $h = $w * $info['h'] / $info['w'];
        }

        // Mode alir (flowing)
        if ($y === null) {
            if ($this->y + $h > $this->PageBreakTrigger && !$this->InHeader && !$this->InFooter && $this->AcceptPageBreak()) {
                $x2 = $this->x;
                $this->AddPage($this->CurOrientation, $this->CurPageSize, $this->CurRotation);
                $this->x = $x2;
            }
            $y = $this->y;
            $this->y += $h;
        }

        if ($x === null) {
            $x = $this->x;
        }
        $this->_out(sprintf('q %.2F 0 0 %.2F %.2F %.2F cm /I%d Do Q', $w * $this->k, $h * $this->k, $x * $this->k, ($this->h - ($y + $h)) * $this->k, $info['i']));
        if ($link) {
            $this->Link($x, $y, $w, $h, $link);
        }
    }

    public function GetPageWidth()
    {
        return $this->w;
    }

    public function GetPageHeight()
    {
        return $this->h;
    }

    public function GetX()
    {
        return $this->x;
    }

    public function SetX($x)
    {
        if ($x >= 0) {
            $this->x = $x;
        } else {
            $this->x = $this->w + $x;
        }
    }

    public function GetY()
    {
        return $this->y;
    }

    public function SetY($y, $resetX = true)
    {
        if ($y >= 0) {
            $this->y = $y;
        } else {
            $this->y = $this->h + $y;
        }
        if ($resetX) {
            $this->x = $this->lMargin;
        }
    }

    public function SetXY($x, $y)
    {
        $this->SetX($x);
        $this->SetY($y, false);
    }

    public function Output($dest = '', $name = '', $isUTF8 = false)
    {
        // Selesaikan dokumen
        $this->Close();
        // Kompatibel urutan parameter lama Output($name, $dest)
        if (strlen($name) == 1 && strlen($dest) != 1) {
            $tmp = $dest;
            $dest = $name;
            $name = $tmp;
        }
        if ($dest == '') {
            $dest = 'I';
        }
        if ($name == '') {
            $name = 'doc.pdf';
        }
        switch (strtoupper($dest)) {
            case 'I':
                // Kirim ke browser (tampil inline)
                $this->_checkoutput();
                if (PHP_SAPI != 'cli') {
                    header('Content-Type: application/pdf');
                    header('Content-Disposition: inline; ' . $this->_httpencode('filename', $name, $isUTF8));
                    header('Cache-Control: private, max-age=0, must-revalidate');
                    header('Pragma: public');
                }
                echo $this->buffer;
                break;
            case 'D':
                // Unduh sebagai file
                $this->_checkoutput();
                header('Content-Type: application/pdf');
                header('Content-Disposition: attachment; ' . $this->_httpencode('filename', $name, $isUTF8));
                header('Cache-Control: private, max-age=0, must-revalidate');
                header('Pragma: public');
                echo $this->buffer;
                break;
            case 'F':
                // Simpan ke file lokal
                if (!file_put_contents($name, $this->buffer)) {
                    $this->Error('Tidak dapat membuat file: ' . $name);
                }
                break;
            case 'S':
                // Kembalikan sebagai string
                return $this->buffer;
            default:
                $this->Error('Tujuan output tidak valid: ' . $dest);
        }
        return '';
    }

    /*******************************************************************************
     *                              Method protected                               *
     *******************************************************************************/

    protected function _checkoutput()
    {
        if (PHP_SAPI != 'cli') {
            if (headers_sent($file, $line)) {
                $this->Error("Data sudah terkirim ke browser (output dimulai di $file baris $line)");
            }
        }
        if (ob_get_length()) {
            // Buang output yang hanya berupa BOM/spasi
            if (preg_match('/^(\xEF\xBB\xBF)?\s*$/', ob_get_contents())) {
                ob_clean();
            } else {
                $this->Error('Data sudah terkirim ke output, PDF tidak dapat dikirim');
            }
        }
    }

    protected function _getpagesize($size)
    {
        if (is_string($size)) {
            $size = strtolower($size);
            if (!isset($this->StdPageSizes[$size])) {
                $this->Error('Ukuran halaman tidak dikenal: ' . $size);
            }
            $a = $this->StdPageSizes[$size];
            return array($a[0] / $this->k, $a[1] / $this->k);
        }
        if ($size[0] > $size[1]) {
            return array($size[1], $size[0]);
        }
        return $size;
    }

    protected function _beginpage($orientation, $size, $rotation)
    {
        $this->page++;
        $this->pages[$this->page] = '';
        $this->PageLinks[$this->page] = array();
        $this->state = 2;
        $this->x = $this->lMargin;
        $this->y = $this->tMargin;
        $this->FontFamily = '';
        // Orientasi & ukuran halaman
        if ($orientation == '') {
            $orientation = $this->DefOrientation;
        } else {
            $orientation = strtoupper($orientation[0]);
        }
        if ($size == '') {
            $size = $this->DefPageSize;
        } else {
            $size = $this->_getpagesize($size);
        }
        if ($orientation != $this->CurOrientation || $size[0] != $this->CurPageSize[0] || $size[1] != $this->CurPageSize[1]) {
            if ($orientation == 'P') {
                $this->w = $size[0];
                $this->h = $size[1];
            } else {
                $this->w = $size[1];
                $this->h = $size[0];
            }
            $this->wPt = $this->w * $this->k;
            $this->hPt = $this->h * $this->k;
            $this->PageBreakTrigger = $this->h - $this->bMargin;
            $this->CurOrientation = $orientation;
            $this->CurPageSize = $size;
        }
        if ($orientation != $this->DefOrientation || $size[0] != $this->DefPageSize[0] || $size[1] != $this->DefPageSize[1]) {
            $this->PageInfo[$this->page]['size'] = array($this->wPt, $this->hPt);
        }
        if ($rotation != 0) {
            if ($rotation % 90 != 0) {
                $this->Error('Rotasi halaman tidak valid: ' . $rotation);
            }
            $this->PageInfo[$this->page]['rotation'] = $rotation;
        }
        $this->CurRotation = $rotation;
    }

    protected function _endpage()
    {
        $this->state = 1;
    }

    protected function _loadfont($path)
    {
        if (!is_file($path)) {
            $this->Error('File font tidak ditemukan: ' . $path);
        }
        $type = null;
        $name = null;
        $up = null;
        $ut = null;
        $cw = null;
        $enc = null;
        $uv = null;
        include $path;
        if (!isset($name) || !isset($cw)) {
            $this->Error('File definisi font tidak valid: ' . $path);
        }
        if (isset($enc) && $enc) {
            $enc = strtolower($enc);
        }
        return array(
            'type' => $type,
            'name' => $name,
            'up' => $up,
            'ut' => $ut,
            'cw' => $cw,
            'enc' => $enc,
            'uv' => $uv,
            'subsetted' => false,
            'file' => isset($file) ? $file : '',
        );
    }

    protected function _isascii($s)
    {
        $nb = strlen($s);
        for ($i = 0; $i < $nb; $i++) {
            if (ord($s[$i]) > 127) {
                return false;
            }
        }
        return true;
    }

    protected function _httpencode($param, $value, $isUTF8)
    {
        if ($this->_isascii($value)) {
            return $param . '="' . $value . '"';
        }
        if (!$isUTF8) {
            $value = $this->_UTF8encode($value);
        }
        return $param . "*=UTF-8''" . rawurlencode($value);
    }

    protected function _UTF8encode($s)
    {
        // ISO-8859-1 / cp1252 ke UTF-8
        if (function_exists('mb_convert_encoding')) {
            return mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
        }
        if ($this->iconv) {
            return iconv('windows-1252', 'UTF-8', $s);
        }
        return $s;
    }

    protected function _UTF8toUTF16($s)
    {
        // UTF-8 ke UTF-16BE dengan BOM
        if (function_exists('mb_convert_encoding')) {
            return "\xFE\xFF" . mb_convert_encoding($s, 'UTF-16BE', 'UTF-8');
        }
        return "\xFE\xFF" . iconv('UTF-8', 'UTF-16BE', $s);
    }

    protected function _escape($s)
    {
        if (strpos($s, '(') !== false || strpos($s, ')') !== false || strpos($s, '\\') !== false || strpos($s, "\r") !== false) {
            return str_replace(array('\\', '(', ')', "\r"), array('\\\\', '\\(', '\\)', '\\r'), $s);
        }
        return $s;
    }

    protected function _textstring($s)
    {
        // String teks metadata (UTF-16 bila bukan ASCII)
        if (!$this->_isascii($s)) {
            $s = $this->_UTF8toUTF16($s);
        }
        return '(' . $this->_escape($s) . ')';
    }

    protected function _dounderline($x, $y, $txt)
    {
        $up = $this->CurrentFont['up'];
        $ut = $this->CurrentFont['ut'];
        $w = $this->GetStringWidth($txt) + $this->ws * substr_count($txt, ' ');
        return sprintf('%.2F %.2F %.2F %.2F re f', $x * $this->k, ($this->h - ($y - $up / 1000 * $this->FontSize)) * $this->k, $w * $this->k, -$ut / 1000 * $this->FontSizePt);
    }

    protected function _parsejpg($file)
    {
        $a = @getimagesize($file);
        if (!$a) {
            $this->Error('Gambar tidak ditemukan atau rusak: ' . $file);
        }
        if ($a[2] != 2) {
            $this->Error('Bukan file JPEG: ' . $file);
        }
        if (!isset($a['channels']) || $a['channels'] == 3) {
            $colspace = 'DeviceRGB';
        } elseif ($a['channels'] == 4) {
            $colspace = 'DeviceCMYK';
        } else {
            $colspace = 'DeviceGray';
        }
        $bpc = isset($a['bits']) ? $a['bits'] : 8;
        $data = file_get_contents($file);
        return array('w' => $a[0], 'h' => $a[1], 'cs' => $colspace, 'bpc' => $bpc, 'f' => 'DCTDecode', 'data' => $data);
    }

    protected function _parsepng($file)
    {
        // PNG dikonversi ke JPEG melalui GD (latar transparan menjadi putih)
        if (!function_exists('imagecreatefrompng')) {
            $this->Error('Ekstensi GD diperlukan untuk memuat gambar PNG: ' . $file);
        }
        $src = @imagecreatefrompng($file);
        if (!$src) {
            $this->Error('Gambar PNG tidak ditemukan atau rusak: ' . $file);
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $dst = imagecreatetruecolor($w, $h);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopy($dst, $src, 0, 0, 0, 0, $w, $h);
        ob_start();
        imagejpeg($dst, null, 92);
        $data = ob_get_clean();
        imagedestroy($src);
        imagedestroy($dst);
        return array('w' => $w, 'h' => $h, 'cs' => 'DeviceRGB', 'bpc' => 8, 'f' => 'DCTDecode', 'data' => $data);
    }

    protected function _out($s)
    {
        // Tambahkan baris ke halaman aktif
        if ($this->state == 2) {
            $this->pages[$this->page] .= $s . "\n";
        } elseif ($this->state == 1) {
            $this->_put($s);
        } elseif ($this->state == 0) {
            $this->Error('Belum ada halaman (panggil AddPage terlebih dahulu)');
        } elseif ($this->state == 3) {
            $this->Error('Dokumen sudah ditutup');
        }
    }

    protected function _put($s)
    {
        $this->buffer .= $s . "\n";
    }

    protected function _getoffset()
    {
        return strlen($this->buffer);
    }

    protected function _newobj($n = null)
    {
        // Mulai objek baru
        if ($n === null) {
            $n = ++$this->n;
        }
        $this->offsets[$n] = $this->_getoffset();
        $this->_put($n . ' 0 obj');
    }

    protected function _putstream($data)
    {
        $this->_put('stream');
        $this->_put($data);
        $this->_put('endstream');
    }

    protected function _putstreamobject($data)
    {
        if ($this->compress) {
            $entries = '/Filter /FlateDecode ';
            $data = gzcompress($data);
        } else {
            $entries = '';
        }
        $entries .= '/Length ' . strlen($data);
        $this->_newobj();
        $this->_put('<<' . $entries . '>>');
        $this->_putstream($data);
        $this->_put('endobj');
    }

    protected function _putlinks($n)
    {
        foreach ($this->PageLinks[$n] as $pl) {
            $this->_newobj();
            $rect = sprintf('%.2F %.2F %.2F %.2F', $pl[0], $pl[1], $pl[0] + $pl[2], $pl[1] - $pl[3]);
            $s = '<</Type /Annot /Subtype /Link /Rect [' . $rect . '] /Border [0 0 0] ';
            if (is_string($pl[4])) {
                $s .= '/A <</S /URI /URI ' . $this->_textstring($pl[4]) . '>>>>';
            } else {
                $l = $this->links[$pl[4]];
                if (isset($this->PageInfo[$l[0]]['size'])) {
                    $h = $this->PageInfo[$l[0]]['size'][1];
                } else {
                    $h = ($this->DefOrientation == 'P') ? $this->DefPageSize[1] * $this->k : $this->DefPageSize[0] * $this->k;
                }
                $s .= sprintf('/Dest [%d 0 R /XYZ 0 %.2F null]>>', $this->PageInfo[$l[0]]['n'], $h - $l[1] * $this->k);
            }
            $this->_put($s);
            $this->_put('endobj');
        }
    }

    protected function _putpage($n)
    {
        $this->_newobj();
        $this->_put('<</Type /Page');
        $this->_put('/Parent 1 0 R');
        if (isset($this->PageInfo[$n]['size'])) {
            $this->_put(sprintf('/MediaBox [0 0 %.2F %.2F]', $this->PageInfo[$n]['size'][0], $this->PageInfo[$n]['size'][1]));
        }
        if (isset($this->PageInfo[$n]['rotation'])) {
            $this->_put('/Rotate ' . $this->PageInfo[$n]['rotation']);
        }
        $this->_put('/Resources 2 0 R');
        if (!empty($this->PageLinks[$n])) {
            $s = '/Annots [';
            foreach ($this->PageLinks[$n] as $pl) {
                $s .= $pl[5] . ' 0 R ';
            }
            $s .= ']';
            $this->_put($s);
        }
        if ($this->WithAlpha) {
            $this->_put('/Group <</Type /Group /S /Transparency /CS /DeviceRGB>>');
        }
        $this->_put('/Contents ' . ($this->n + 1) . ' 0 R>>');
        $this->_put('endobj');
        // Isi halaman
        if (!empty($this->AliasNbPages)) {
            $this->pages[$n] = str_replace($this->AliasNbPages, (string) $this->page, $this->pages[$n]);
        }
        $this->_putstreamobject($this->pages[$n]);
        // Tautan
        $this->_putlinks($n);
    }

    protected function _putpages()
    {
        $nb = $this->page;
        $n = $this->n;
        for ($i = 1; $i <= $nb; $i++) {
            $this->PageInfo[$i]['n'] = ++$n;
            $n++;
            foreach ($this->PageLinks[$i] as &$pl) {
                $pl[5] = ++$n;
            }
            unset($pl);
        }
        for ($i = 1; $i <= $nb; $i++) {
            $this->_putpage($i);
        }
        // Objek Pages
        $this->_newobj(1);
        $this->_put('<</Type /Pages');
        $kids = '/Kids [';
        for ($i = 1; $i <= $nb; $i++) {
            $kids .= $this->PageInfo[$i]['n'] . ' 0 R ';
        }
        $kids .= ']';
        $this->_put($kids);
        $this->_put('/Count ' . $nb);
        if ($this->DefOrientation == 'P') {
            $w = $this->DefPageSize[0];
            $h = $this->DefPageSize[1];
        } else {
            $w = $this->DefPageSize[1];
            $h = $this->DefPageSize[0];
        }
        $this->_put(sprintf('/MediaBox [0 0 %.2F %.2F]', $w * $this->k, $h * $this->k));
        $this->_put('>>');
        $this->_put('endobj');
    }

    protected function _putfonts()
    {
        foreach ($this->fonts as $k => $font) {
            $this->fonts[$k]['n'] = $this->n + 1;
            $name = $font['name'];
            // Font inti (Type1 standar, tanpa embedding)
            $this->_newobj();
            $this->_put('<</Type /Font');
            $this->_put('/BaseFont /' . $name);
            $this->_put('/Subtype /Type1');
            if ($name != 'Symbol' && $name != 'ZapfDingbats') {
                $this->_put('/Encoding /WinAnsiEncoding');
            }
            $this->_put('>>');
            $this->_put('endobj');
        }
    }

    protected function _putimages()
    {
        foreach (array_keys($this->images) as $file) {
            $this->_putimage($this->images[$file]);
            unset($this->images[$file]['data']);
        }
    }

    protected function _putimage(&$info)
    {
        $this->_newobj();
        $info['n'] = $this->n;
        $this->_put('<</Type /XObject');
        $this->_put('/Subtype /Image');
        $this->_put('/Width ' . $info['w']);
        $this->_put('/Height ' . $info['h']);
        $this->_put('/ColorSpace /' . $info['cs']);
        if ($info['cs'] == 'DeviceCMYK') {
            $this->_put('/Decode [1 0 1 0 1 0 1 0]');
        }
        $this->_put('/BitsPerComponent ' . $info['bpc']);
        if (isset($info['f'])) {
            $this->_put('/Filter /' . $info['f']);
        }
        $this->_put('/Length ' . strlen($info['data']) . '>>');
        $this->_putstream($info['data']);
        $this->_put('endobj');
    }

    protected function _putxobjectdict()
    {
        foreach ($this->images as $image) {
            $this->_put('/I' . $image['i'] . ' ' . $image['n'] . ' 0 R');
        }
    }

    protected function _putresourcedict()
    {
        $this->_put('/ProcSet [/PDF /Text /ImageB /ImageC /ImageI]');
        $this->_put('/Font <<');
        foreach ($this->fonts as $font) {
            $this->_put('/F' . $font['i'] . ' ' . $font['n'] . ' 0 R');
        }
        $this->_put('>>');
        $this->_put('/XObject <<');
        $this->_putxobjectdict();
        $this->_put('>>');
    }

    protected function _putresources()
    {
        $this->_putfonts();
        $this->_putimages();
        // Kamus resource
        $this->_newobj(2);
        $this->_put('<<');
        $this->_putresourcedict();
        $this->_put('>>');
        $this->_put('endobj');
    }

    protected function _putinfo()
    {
        $date = @date('YmdHisO', $this->CreationDate);
        $this->metadata['CreationDate'] = 'D:' . substr($date, 0, -2) . "'" . substr($date, -2) . "'";
        foreach ($this->metadata as $key => $value) {
            $this->_put('/' . $key . ' ' . $this->_textstring($value));
        }
    }

    protected function _putcatalog()
    {
        $n = $this->PageInfo[1]['n'];
        $this->_put('/Type /Catalog');
        $this->_put('/Pages 1 0 R');
        if ($this->ZoomMode == 'fullpage') {
            $this->_put('/OpenAction [' . $n . ' 0 R /Fit]');
        } elseif ($this->ZoomMode == 'fullwidth') {
            $this->_put('/OpenAction [' . $n . ' 0 R /FitH null]');
        } elseif ($this->ZoomMode == 'real') {
            $this->_put('/OpenAction [' . $n . ' 0 R /XYZ null null 1]');
        } elseif (!is_string($this->ZoomMode)) {
            $this->_put('/OpenAction [' . $n . ' 0 R /XYZ null null ' . sprintf('%.2F', $this->ZoomMode / 100) . ']');
        }
        if ($this->LayoutMode == 'single') {
            $this->_put('/PageLayout /SinglePage');
        } elseif ($this->LayoutMode == 'continuous') {
            $this->_put('/PageLayout /OneColumn');
        } elseif ($this->LayoutMode == 'two') {
            $this->_put('/PageLayout /TwoColumnLeft');
        }
    }

    protected function _putheader()
    {
        $this->_put('%PDF-' . $this->PDFVersion);
        $this->_put("%\xE2\xE3\xCF\xD3");
    }

    protected function _puttrailer()
    {
        $this->_put('/Size ' . ($this->n + 1));
        $this->_put('/Root ' . $this->n . ' 0 R');
        $this->_put('/Info ' . ($this->n - 1) . ' 0 R');
    }

    protected function _enddoc()
    {
        $this->CreationDate = time();
        $this->_putheader();
        $this->_putpages();
        $this->_putresources();
        // Info
        $this->_newobj();
        $this->_put('<<');
        $this->_putinfo();
        $this->_put('>>');
        $this->_put('endobj');
        // Katalog
        $this->_newobj();
        $this->_put('<<');
        $this->_putcatalog();
        $this->_put('>>');
        $this->_put('endobj');
        // Tabel referensi silang (xref)
        $offset = $this->_getoffset();
        $this->_put('xref');
        $this->_put('0 ' . ($this->n + 1));
        $this->_put('0000000000 65535 f ');
        for ($i = 1; $i <= $this->n; $i++) {
            $this->_put(sprintf('%010d 00000 n ', $this->offsets[$i]));
        }
        // Trailer
        $this->_put('trailer');
        $this->_put('<<');
        $this->_puttrailer();
        $this->_put('>>');
        $this->_put('startxref');
        $this->_put($offset);
        $this->_put('%%EOF');
        $this->state = 3;
    }
}
