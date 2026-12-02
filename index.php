<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = current_user();
if ($user !== null && !empty($user['id_user'])) {
    $pdo = get_pdo();
    $stmt = $pdo->prepare('SELECT role, status FROM users WHERE id_user = ? LIMIT 1');
    $stmt->execute([(int)$user['id_user']]);
    $dbUser = $stmt->fetch();
    if ($dbUser && $dbUser['status'] === 'aktif') {
        redirect(role_home_url($dbUser['role']));
    }
    unset($_SESSION['user']);
}

redirect('login.php');
