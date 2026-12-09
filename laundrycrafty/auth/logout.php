<?php
/**
 * LaundryCrafty - Logout
 * Hanya menerima POST dengan token CSRF yang valid.
 */

require_once __DIR__ . '/../config/app.php';

if (!is_post()) {
    redirect(is_logged_in() ? 'dashboard.php' : 'auth/login.php');
}

if (!verify_csrf()) {
    set_flash('danger', 'Token keamanan tidak valid. Logout dibatalkan.');
    redirect(is_logged_in() ? 'dashboard.php' : 'auth/login.php');
}

// Hapus seluruh data session
$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires'  => time() - 42000,
        'path'     => $params['path'],
        'domain'   => $params['domain'],
        'secure'   => $params['secure'],
        'httponly' => $params['httponly'],
        'samesite' => $params['samesite'] ?? 'Lax',
    ]);
}

session_destroy();

// Mulai session baru hanya untuk pesan flash
session_start();
session_regenerate_id(true);
set_flash('success', 'Anda berhasil logout.');

redirect('auth/login.php');
