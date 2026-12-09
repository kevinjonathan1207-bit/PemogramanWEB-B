<?php
/**
 * Proses hapus pengguna (khusus admin).
 * Wajib melalui POST + token CSRF dan dijalankan di dalam transaksi database.
 * Aturan keamanan:
 *   1. Admin tidak dapat menghapus akunnya sendiri.
 *   2. Admin terakhir tidak boleh dihapus.
 *   3. Akun siswa yang sudah memiliki riwayat pendaftaran tidak boleh dihapus permanen.
 */
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';

require_role(['admin']);

$admin = current_user();

$back    = safe_back_query(post_str('back'));
$backUrl = 'admin/users.php' . ($back !== '' ? '?' . $back : '');

// Hanya menerima POST (akses langsung lewat URL/GET ditolak)
if (!is_post()) {
    http_response_code(405);
    set_flash('warning', 'Penghapusan pengguna hanya dapat dilakukan melalui tombol Hapus.');
    redirect('admin/users.php');
}

verify_csrf_or_fail($backUrl);

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    set_flash('danger', 'ID pengguna tidak valid.');
    redirect($backUrl);
}

// Aturan 1: tidak boleh menghapus akun sendiri
if ($id === (int) $admin['id']) {
    set_flash('danger', 'Anda tidak dapat menghapus akun Anda sendiri.');
    redirect($backUrl);
}

$fotoDihapus = null;

try {
    $pdo->beginTransaction();

    // Kunci baris pengguna yang akan dihapus
    $stmt = $pdo->prepare('SELECT id, nama, email, role FROM users WHERE id = ? FOR UPDATE');
    $stmt->execute([$id]);
    $target = $stmt->fetch();

    if (!$target) {
        $pdo->rollBack();
        set_flash('danger', 'Pengguna tidak ditemukan (mungkin sudah dihapus).');
        redirect($backUrl);
    }

    // Aturan 2: admin terakhir tidak boleh dihapus
    if ($target['role'] === 'admin') {
        $stmt = $pdo->query("SELECT id FROM users WHERE role = 'admin' FOR UPDATE");
        if (count($stmt->fetchAll()) <= 1) {
            $pdo->rollBack();
            set_flash('danger', 'Admin terakhir tidak boleh dihapus. Tambahkan admin lain terlebih dahulu.');
            redirect($backUrl);
        }
    }

    // Aturan 3: siswa yang sudah memiliki riwayat pendaftaran tidak boleh dihapus permanen
    $stmt = $pdo->prepare(
        'SELECT p.no_pendaftaran
         FROM siswa s
         JOIN pendaftaran p ON p.siswa_id = s.id
         WHERE s.user_id = ?
         LIMIT 1'
    );
    $stmt->execute([$id]);
    $noPendaftaran = $stmt->fetchColumn();
    if ($noPendaftaran !== false) {
        $pdo->rollBack();
        set_flash('danger', 'Akun ' . $target['nama'] . ' tidak dapat dihapus karena sudah memiliki riwayat pendaftaran ('
            . $noPendaftaran . '). Data pendaftaran harus tetap tersimpan untuk arsip PPDB.');
        redirect($backUrl);
    }

    // Simpan nama file pas foto (jika ada) untuk dihapus setelah commit
    $stmt = $pdo->prepare('SELECT foto FROM siswa WHERE user_id = ? LIMIT 1');
    $stmt->execute([$id]);
    $fotoDihapus = $stmt->fetchColumn() ?: null;

    // Hapus pengguna (biodata siswa ikut terhapus via ON DELETE CASCADE,
    // log aktivitas miliknya tetap ada dengan user_id = NULL via ON DELETE SET NULL)
    $stmt = $pdo->prepare('DELETE FROM users WHERE id = ?');
    $stmt->execute([$id]);

    catat_log(
        $pdo,
        (int) $admin['id'],
        'Hapus Pengguna',
        'Menghapus pengguna #' . $target['id'] . ' ' . $target['nama'] . ' (' . $target['email'] . ') dengan role ' . $target['role'] . '.'
    );

    $pdo->commit();
} catch (PDOException $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    set_flash('danger', 'Gagal menghapus pengguna. Silakan coba lagi.');
    redirect($backUrl);
}

// Bersihkan file pas foto milik akun yang dihapus (file contoh bawaan tidak dihapus)
if (is_string($fotoDihapus) && foto_exists($fotoDihapus) && !str_starts_with(foto_basename($fotoDihapus), 'contoh_')) {
    @unlink(foto_full_path($fotoDihapus));
}

set_flash('success', 'Pengguna ' . $target['nama'] . ' (' . $target['email'] . ') berhasil dihapus.');
redirect($backUrl);
