FPDF untuk PPDB SMK Nusantara
==============================

Folder ini berisi kelas FPDF dengan API yang sama dengan FPDF 1.8x (http://www.fpdf.org),
sehingga aplikasi bisa langsung membuat PDF tanpa Composer dan tanpa mengunduh apa pun.

Isi:
  fpdf.php      Kelas FPDF (AddPage, SetFont, Cell, MultiCell, Write, Text, Line, Rect,
                Image JPEG/PNG, Header/Footer, AliasNbPages, Link, Output I/D/F/S, dll.)
  font/*.php    Metrik 14 font standar PDF (Courier, Helvetica/Arial, Times, Symbol,
                ZapfDingbats) dalam format file font FPDF, encoding cp1252.

Catatan:
- Kelas ini ditulis ulang agar kompatibel dengan FPDF 1.8x, bukan salinan file resmi.
  Jika ingin memakai FPDF resmi, unduh fpdf186 dari http://www.fpdf.org lalu timpa
  fpdf.php (dan folder font/) di sini. Kode laporan tidak perlu diubah.
- Yang tidak didukung: embedding font TrueType buatan sendiri (AddFont dengan file
  hasil MakeFont). Laporan PPDB hanya memakai font standar Helvetica.
- Teks UTF-8 dari database dikonversi ke cp1252 oleh LaporanPDF::txt()
  (includes/laporan_pdf.php) agar huruf seperti é, ï, dan tanda "–" tampil benar.
