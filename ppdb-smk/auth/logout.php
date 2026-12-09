<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';

// Logout hanya melalui POST + CSRF agar tidak bisa dipicu dari tautan pihak lain.
if (!is_post() || !validate_csrf($_POST['csrf_token'] ?? null)) {
    redirect(is_logged_in() ? dashboard_path((string) current_user()['role']) : 'index.php');
}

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

// Mulai sesi baru yang bersih hanya untuk menampilkan pesan logout
session_start();
session_regenerate_id(true);
set_flash('success', 'Anda telah berhasil logout.');

redirect('index.php');
