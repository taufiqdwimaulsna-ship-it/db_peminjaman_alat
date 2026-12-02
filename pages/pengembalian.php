<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role(['petugas', 'admin']);

require __DIR__ . '/../petugas/pengembalian.php';
