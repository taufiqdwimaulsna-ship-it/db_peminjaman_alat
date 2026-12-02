<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role(['petugas', 'admin']);
$pdo = get_pdo();

$pageTitle = 'Laporan Peminjaman';
$pageSubtitle = 'Rekap transaksi peminjaman dari view v_laporan_peminjaman siap cetak';
$activeMenu = 'laporan';
$reportActionUrl = 'petugas/laporan.php';

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/partials/laporan_view.php';
require_once __DIR__ . '/../includes/footer.php';
