<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $user = current_user();
    if ($user !== null) {
        redirect(role_home_url($user['role'] ?? ''));
    }
    redirect('login.php');
}

require_valid_csrf('index.php');

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        (bool)$params['secure'],
        (bool)$params['httponly']
    );
}
session_destroy();

session_start();
set_flash('info', 'Anda telah berhasil keluar dari sistem.');
redirect('login.php');
