<?php
/**
 * LaundryCrafty - Entry point
 * Redirect ke dashboard jika sudah login, atau ke halaman login jika belum.
 */

require_once __DIR__ . '/config/app.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

redirect('auth/login.php');
