<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("Skrip ini hanya dapat dijalankan melalui CLI.\n");
}

date_default_timezone_set('Asia/Jakarta');

$results = [];
$check = static function (string $name, callable $test) use (&$results): bool {
    try {
        $detail = $test();
        $results[] = ['name' => $name, 'passed' => true, 'detail' => is_string($detail) ? $detail : ''];
        echo '[PASS] ' . $name . (is_string($detail) && $detail !== '' ? ' — ' . $detail : '') . PHP_EOL;
        return true;
    } catch (Throwable $exception) {
        $results[] = ['name' => $name, 'passed' => false, 'detail' => $exception->getMessage()];
        echo '[FAIL] ' . $name . ' — ' . $exception->getMessage() . PHP_EOL;
        return false;
    }
};

function uji_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function uji_sorted_names(array $names): array
{
    $names = array_map('strval', $names);
    sort($names, SORT_STRING);
    return $names;
}

function uji_call(PDO $pdo, string $sql, array $parameters = []): array
{
    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);
    $row = $statement->fetch(PDO::FETCH_ASSOC);
    $statement->closeCursor();
    return is_array($row) ? $row : [];
}

function uji_sqlstate(Throwable $exception): string
{
    if ($exception instanceof PDOException) {
        return (string)($exception->errorInfo[0] ?? $exception->getCode());
    }
    return '';
}

function uji_signal_error(Throwable $exception): bool
{
    if (!$exception instanceof PDOException) {
        return false;
    }
    $state = uji_sqlstate($exception);
    $driverCode = (int)($exception->errorInfo[1] ?? 0);
    return $state === '45000' || $driverCode === 1644;
}

function uji_http_session(): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('Ekstensi PHP cURL tidak tersedia.');
    }
    $cookieFile = tempnam(sys_get_temp_dir(), 'uji_cookie_');
    if ($cookieFile === false) {
        throw new RuntimeException('Tidak dapat membuat cookie jar sementara.');
    }
    $handle = curl_init();
    if ($handle === false) {
        @unlink($cookieFile);
        throw new RuntimeException('Tidak dapat membuat sesi cURL.');
    }
    curl_setopt_array($handle, [
        CURLOPT_COOKIEFILE => $cookieFile,
        CURLOPT_COOKIEJAR => $cookieFile,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 120,
        CURLOPT_USERAGENT => 'UjiSistemPeminjamanAlat/1.0',
    ]);
    return ['handle' => $handle, 'cookie' => $cookieFile];
}

function uji_http_request($handle, string $method, string $path, ?array $form = null): array
{
    $headers = [];
    $options = [
        CURLOPT_URL => 'http://localhost/db_peminjaman_alat/' . ltrim($path, '/'),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$headers): int {
            $length = strlen($line);
            $separator = strpos($line, ':');
            if ($separator !== false) {
                $key = strtolower(trim(substr($line, 0, $separator)));
                $headers[$key] = trim(substr($line, $separator + 1));
            }
            return $length;
        },
        CURLOPT_HTTPGET => $method === 'GET',
        CURLOPT_POST => $method === 'POST',
    ];
    if ($method === 'POST') {
        $options[CURLOPT_POSTFIELDS] = $form ?? [];
    }
    curl_setopt_array($handle, $options);
    $body = curl_exec($handle);
    if ($body === false) {
        throw new RuntimeException('cURL gagal: ' . curl_error($handle));
    }
    return [
        'status' => (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE),
        'headers' => $headers,
        'body' => (string)$body,
    ];
}

function uji_login(array $session, string $username, string $password): array
{
    $loginPage = uji_http_request($session['handle'], 'GET', 'login.php');
    uji_assert($loginPage['status'] === 200, 'Halaman login HTTP ' . $loginPage['status'] . '.');
    uji_assert(
        preg_match('/name=["\']csrf_token["\']\s+value=["\']([^"\']+)["\']/i', $loginPage['body'], $matches) === 1,
        'Token CSRF tidak ditemukan pada halaman login.'
    );
    return uji_http_request($session['handle'], 'POST', 'login.php', [
        'csrf_token' => html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        'username' => $username,
        'password' => $password,
    ]);
}

function uji_http_has_php_error(string $body): bool
{
    return preg_match('/Fatal error|Parse error|Warning:|Notice:/i', $body) === 1;
}

function uji_http_denied(array $response, string $requestedPath): bool
{
    if ($response['status'] === 403) {
        return true;
    }
    if (!in_array($response['status'], [301, 302, 303, 307, 308], true)) {
        return false;
    }
    $location = (string)($response['headers']['location'] ?? '');
    return $location !== '' && !str_contains($location, $requestedPath);
}

function uji_php_files(string $root): array
{
    $files = [];
    foreach (['config', 'includes', 'admin', 'petugas', 'peminjam', 'pages'] as $directory) {
        $base = $root . DIRECTORY_SEPARATOR . $directory;
        if (!is_dir($base)) {
            continue;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
                $files[] = $file->getPathname();
            }
        }
    }
    foreach (['index.php', 'login.php', 'logout.php'] as $file) {
        $path = $root . DIRECTORY_SEPARATOR . $file;
        if (is_file($path)) {
            $files[] = $path;
        }
    }
    return array_values(array_unique($files));
}

function uji_local_route_exists(string $root, string $route): bool
{
    $route = trim($route);
    if ($route === '' || $route[0] === '#' || preg_match('/^(?:https?:|mailto:|javascript:)/i', $route)) {
        return true;
    }
    $route = preg_split('/[?#]/', $route, 2)[0] ?? '';
    $route = ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $route), DIRECTORY_SEPARATOR);
    if ($route === '') {
        return true;
    }
    $fullPath = realpath($root . DIRECTORY_SEPARATOR . $route);
    $rootPath = realpath($root);
    if ($fullPath === false || $rootPath === false) {
        return false;
    }
    $normalizedRoot = rtrim(str_replace('\\', '/', $rootPath), '/') . '/';
    $normalizedPath = str_replace('\\', '/', $fullPath);
    return stripos($normalizedPath, $normalizedRoot) === 0 && is_file($fullPath);
}

function uji_static_route_errors(string $root, array $files): array
{
    $errors = [];
    foreach ($files as $file) {
        $source = file_get_contents($file);
        if (!is_string($source)) {
            $errors[] = 'Tidak dapat membaca ' . basename($file);
            continue;
        }
        preg_match_all('/\b(?:url|redirect)\(\s*([\'"])(.*?)\1/s', $source, $matches);
        foreach ($matches[2] as $route) {
            if (!uji_local_route_exists($root, $route)) {
                $errors[] = str_replace($root . DIRECTORY_SEPARATOR, '', $file) . ' → ' . $route;
            }
        }
        preg_match_all('/[\'"]href[\'"]\s*=>\s*[\'"]([^\'"]+)[\'"]/', $source, $menuMatches);
        foreach ($menuMatches[1] as $route) {
            if (!uji_local_route_exists($root, $route)) {
                $errors[] = str_replace($root . DIRECTORY_SEPARATOR, '', $file) . ' → ' . $route;
            }
        }
    }
    return $errors;
}

function uji_static_post_form_errors(array $files): array
{
    $errors = [];
    foreach ($files as $file) {
        $source = file_get_contents($file);
        if (!is_string($source)) {
            continue;
        }
        preg_match_all(
            '/<form\b(?:(?!>).)*\bmethod\s*=\s*([\'"])\s*post\s*\1(?:(?!>).)*>/is',
            $source,
            $forms,
            PREG_OFFSET_CAPTURE
        );
        foreach ($forms[0] as $form) {
            $start = $form[1];
            $end = stripos($source, '</form>', $start);
            $block = substr($source, $start, ($end === false ? strlen($source) : $end) - $start);
            if (!preg_match('/csrf_field\s*\(|name\s*=\s*["\']csrf_token["\']/i', $block)) {
                $errors[] = basename($file) . ' memiliki form POST tanpa token CSRF';
            }
            $action = '';
            if (preg_match('/\baction\s*=\s*["\']\s*<\?=\s*e\(url\(["\']([^"\']+)/i', $form[0], $actionMatch)) {
                $action = preg_split('/[?#]/', $actionMatch[1], 2)[0] ?? '';
            }
            $endpoint = $action !== '' ? dirname($file) . DIRECTORY_SEPARATOR . basename($file) : $file;
            if ($action !== '') {
                $endpoint = dirname($file);
                $root = dirname(dirname($file));
                $segments = explode('/', str_replace('\\', '/', $action));
                $endpoint = $root . DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, $segments);
            }
            $endpointSource = is_file($endpoint) ? file_get_contents($endpoint) : $source;
            if (!is_string($endpointSource) || !preg_match('/require_valid_csrf\s*\(|verify_csrf\s*\(/', $endpointSource)) {
                $errors[] = basename($file) . ' memiliki form POST tanpa validasi CSRF server';
            }
        }
    }
    return $errors;
}

$root = __DIR__;
$pdo = null;
$databaseError = '';
try {
    require_once $root . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';
    $pdo = get_pdo();
    $connectionCheck = $pdo->query('SELECT 1');
    $connectionCheck->fetchColumn();
    $connectionCheck->closeCursor();
} catch (Throwable $exception) {
    $databaseError = $exception->getMessage();
}

$check('1.1 Koneksi PDO ke db_peminjaman_alat', static function () use ($pdo, $databaseError): string {
    uji_assert($pdo instanceof PDO, 'Koneksi gagal' . ($databaseError !== '' ? ': ' . $databaseError : '.'));
    return 'terhubung';
});

$expectedTables = ['alat', 'kategori', 'log_aktivitas', 'peminjaman', 'pengembalian', 'users'];
$expectedViews = ['v_inventaris_alat', 'v_laporan_peminjaman'];
$expectedFunctions = ['fn_hitung_denda', 'fn_pinjam_aktif'];
$expectedProcedures = ['sp_ajukan_peminjaman', 'sp_proses_pengembalian', 'sp_setujui_peminjaman', 'sp_tolak_peminjaman'];
$expectedTriggers = [
    'trg_alat_bi_barcode',
    'trg_alat_bu_cek_stok',
    'trg_peminjaman_ai_log',
    'trg_peminjaman_au_log',
    'trg_pengembalian_ai',
];

$readObjects = static function (PDO $pdo, string $sql, array $parameters = []): array {
    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);
    return array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN));
};

$schemaChecks = [
    '1.2 Struktur tepat 6 tabel' => [
        "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'",
        $expectedTables,
    ],
    '1.3 Struktur tepat 2 VIEW' => [
        "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'VIEW'",
        $expectedViews,
    ],
    '1.4 Struktur tepat 2 Function' => [
        "SELECT ROUTINE_NAME FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = ? AND ROUTINE_TYPE = 'FUNCTION'",
        $expectedFunctions,
    ],
    '1.5 Struktur tepat 4 Stored Procedure' => [
        "SELECT ROUTINE_NAME FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = ? AND ROUTINE_TYPE = 'PROCEDURE'",
        $expectedProcedures,
    ],
    '1.6 Struktur tepat 5 Trigger' => [
        'SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ?',
        $expectedTriggers,
    ],
];
foreach ($schemaChecks as $name => [$sql, $expected]) {
    $check($name, static function () use ($pdo, $sql, $expected, $readObjects): string {
        uji_assert($pdo instanceof PDO, 'Koneksi database tidak tersedia.');
        $actual = uji_sorted_names($readObjects($pdo, $sql, [DB_NAME]));
        $expectedSorted = uji_sorted_names($expected);
        uji_assert(
            $actual === $expectedSorted,
            'Ditemukan ' . count($actual) . ' objek; daftar aktual: ' . implode(', ', $actual)
        );
        return implode(', ', $actual);
    });
}

$phpFiles = uji_php_files($root);
$check('1.7 Audit tautan internal PHP', static function () use ($root, $phpFiles): string {
    $errors = uji_static_route_errors($root, $phpFiles);
    uji_assert($errors === [], implode('; ', $errors));
    return 'semua rute literal mengarah ke file yang tersedia';
});

$fixture = [
    'tag' => 'U' . date('ymdHis') . bin2hex(random_bytes(3)),
    'user_ids' => [],
    'tool_ids' => [],
    'category_id' => null,
    'loan_ids' => [],
    'log_baseline' => 0,
    'staff_id' => null,
];
$fixtureReady = false;
$testToolId = null;
$zeroStockToolId = null;
$flowUserId = null;
$quotaUserId = null;
$staffId = null;
$planDate = date('Y-m-d', strtotime('-2 days'));
$loanDate = date('Y-m-d', strtotime('-7 days'));
$returnDate = date('Y-m-d');

$check('2.1 Function fn_hitung_denda terlambat', static function () use ($pdo): string {
    uji_assert($pdo instanceof PDO, 'Koneksi database tidak tersedia.');
    $value = $pdo->query("SELECT fn_hitung_denda('2026-03-10','2026-03-15',3)")->fetchColumn();
    uji_assert(round((float)$value, 2) === 30000.0, 'Nilai aktual: ' . (string)$value);
    return 'Rp30.000,00';
});
$check('2.2 Function fn_hitung_denda tidak terlambat', static function () use ($pdo): string {
    uji_assert($pdo instanceof PDO, 'Koneksi database tidak tersedia.');
    $value = $pdo->query("SELECT fn_hitung_denda('2026-03-10','2026-03-08',3)")->fetchColumn();
    uji_assert(round((float)$value, 2) === 0.0, 'Nilai aktual: ' . (string)$value);
    return 'Rp0,00';
});

$check('2.3 Membuat fixture sementara', static function () use (
    $pdo,
    &$fixture,
    &$fixtureReady,
    &$testToolId,
    &$zeroStockToolId,
    &$flowUserId,
    &$quotaUserId,
    &$staffId
): string {
    uji_assert($pdo instanceof PDO, 'Koneksi database tidak tersedia.');
    $fixture['log_baseline'] = (int)$pdo->query('SELECT COALESCE(MAX(id_log), 0) FROM log_aktivitas')->fetchColumn();

    $staff = $pdo->query(
        "SELECT id_user FROM users WHERE status = 'aktif' AND role IN ('petugas','admin')
         ORDER BY CASE WHEN role = 'petugas' THEN 0 ELSE 1 END LIMIT 1"
    )->fetchColumn();
    uji_assert($staff !== false, 'Tidak ada user admin/petugas aktif sebagai fixture.');
    $staffId = (int)$staff;
    $fixture['staff_id'] = $staffId;

    $category = $pdo->prepare('INSERT INTO kategori (nama_kategori, deskripsi) VALUES (?, ?)');
    $category->execute(['Kategori ' . $fixture['tag'], 'Fixture otomatis sementara']);
    $fixture['category_id'] = (int)$pdo->lastInsertId();

    $toolInsert = $pdo->prepare(
        'INSERT INTO alat (id_kategori, kode_alat, barcode, nama_alat, stok, kondisi, keterangan)
         VALUES (?, ?, NULL, ?, ?, ?, ?)'
    );
    $toolInsert->execute([
        $fixture['category_id'],
        $fixture['tag'],
        'Alat fixture ' . $fixture['tag'],
        5,
        'baik',
        'Fixture uji sistem',
    ]);
    $testToolId = (int)$pdo->lastInsertId();
    $fixture['tool_ids'][] = $testToolId;

    $zeroCode = substr($fixture['tag'], 0, 17) . 'Z';
    $toolInsert->execute([
        $fixture['category_id'],
        $zeroCode,
        'Alat stok nol ' . $fixture['tag'],
        0,
        'baik',
        'Fixture uji sistem',
    ]);
    $zeroStockToolId = (int)$pdo->lastInsertId();
    $fixture['tool_ids'][] = $zeroStockToolId;

    $userInsert = $pdo->prepare(
        "INSERT INTO users (nama_lengkap, username, password, role, no_telp, status)
         VALUES (?, ?, ?, 'peminjam', NULL, 'aktif')"
    );
    foreach (['flow', 'quota'] as $suffix) {
        $username = 'uji_' . strtolower($suffix) . '_' . strtolower($fixture['tag']);
        $userInsert->execute([
            'User Uji ' . strtoupper($suffix),
            $username,
            hash('sha256', bin2hex(random_bytes(16))),
        ]);
        $id = (int)$pdo->lastInsertId();
        $fixture['user_ids'][] = $id;
        if ($suffix === 'flow') {
            $flowUserId = $id;
        } else {
            $quotaUserId = $id;
        }
    }
    $fixtureReady = true;

    $barcode = $pdo->prepare('SELECT barcode FROM alat WHERE id_alat = ?');
    $barcode->execute([$testToolId]);
    $actualBarcode = (string)$barcode->fetchColumn();
    uji_assert($actualBarcode === $fixture['tag'], 'Trigger tidak mengisi barcode dengan kode alat.');

    return 'user, kategori, dan alat uji berhasil dibuat; barcode otomatis terisi';
});

$check('2.4 Trigger stok menolak nilai negatif dengan SQLSTATE 45000', static function () use (
    $pdo,
    $fixtureReady,
    $testToolId
): string {
    uji_assert($pdo instanceof PDO && $fixtureReady && is_int($testToolId), 'Fixture alat tidak tersedia.');
    try {
        $statement = $pdo->prepare('UPDATE alat SET stok = -1 WHERE id_alat = ?');
        $statement->execute([$testToolId]);
        throw new RuntimeException('Update stok negatif ternyata berhasil.');
    } catch (PDOException $exception) {
        uji_assert(uji_signal_error($exception), 'Kesalahan bukan SQLSTATE 45000: ' . uji_sqlstate($exception));
    }
    $statement = $pdo->prepare('SELECT stok FROM alat WHERE id_alat = ?');
    $statement->execute([$testToolId]);
    uji_assert((int)$statement->fetchColumn() === 5, 'Stok berubah setelah update yang seharusnya gagal.');
    return 'trigger menolak stok negatif dan mempertahankan stok awal';
});

$check('3.1 Ajukan, setujui, dan kembalikan peminjaman', static function () use (
    $pdo,
    $fixtureReady,
    $flowUserId,
    $testToolId,
    $staffId,
    $loanDate,
    $planDate,
    $returnDate,
    &$fixture
): string {
    uji_assert(
        $pdo instanceof PDO && $fixtureReady && is_int($flowUserId) && is_int($testToolId) && is_int($staffId),
        'Fixture transaksi tidak tersedia.'
    );
    $stockBefore = (int)$pdo->query('SELECT stok FROM alat WHERE id_alat = ' . $testToolId)->fetchColumn();

    $application = uji_call(
        $pdo,
        'CALL sp_ajukan_peminjaman(?, ?, ?, ?, ?)',
        [$flowUserId, $testToolId, 2, $loanDate, $planDate]
    );
    $loanId = (int)($application['id_peminjaman_baru'] ?? 0);
    uji_assert($loanId > 0, 'Procedure tidak mengembalikan id peminjaman.');
    $fixture['loan_ids'][] = $loanId;

    $approval = uji_call($pdo, 'CALL sp_setujui_peminjaman(?, ?)', [$loanId, $staffId]);
    uji_assert(
        str_starts_with((string)($approval['hasil'] ?? ''), 'BERHASIL'),
        'Persetujuan gagal: ' . (string)($approval['hasil'] ?? 'hasil tidak tersedia')
    );
    $stockAfterApproval = (int)$pdo->query('SELECT stok FROM alat WHERE id_alat = ' . $testToolId)->fetchColumn();
    uji_assert($stockAfterApproval === $stockBefore - 2, 'Stok tidak berkurang sesuai jumlah pinjaman.');

    $return = uji_call(
        $pdo,
        'CALL sp_proses_pengembalian(?, ?, ?, ?)',
        [$loanId, $staffId, $returnDate, 'baik']
    );
    uji_assert(!isset($return['hasil']), 'Pengembalian gagal: ' . (string)($return['hasil'] ?? ''));
    $expectedLateDays = max(0, (int)((strtotime($returnDate) - strtotime($planDate)) / 86400));
    $expectedFine = $expectedLateDays * 2 * 2000;
    uji_assert((int)($return['hari_terlambat'] ?? -1) === $expectedLateDays, 'Jumlah hari terlambat tidak sesuai.');
    uji_assert(round((float)($return['denda'] ?? -1), 2) === (float)$expectedFine, 'Denda tidak sesuai.');

    $loanStatement = $pdo->prepare('SELECT status FROM peminjaman WHERE id_peminjaman = ?');
    $loanStatement->execute([$loanId]);
    uji_assert($loanStatement->fetchColumn() === 'dikembalikan', 'Trigger tidak mengubah status menjadi dikembalikan.');
    $stockAfterReturn = (int)$pdo->query('SELECT stok FROM alat WHERE id_alat = ' . $testToolId)->fetchColumn();
    uji_assert($stockAfterReturn === $stockBefore, 'Trigger pengembalian tidak memulihkan stok.');

    $logStatement = $pdo->prepare(
        "SELECT COUNT(*) FROM log_aktivitas
         WHERE keterangan LIKE ? AND aktivitas IN ('PENGAJUAN PEMINJAMAN','STATUS DISETUJUI','STATUS DIKEMBALIKAN')"
    );
    $logStatement->execute(['%Peminjaman ID ' . $loanId . '%']);
    uji_assert((int)$logStatement->fetchColumn() >= 3, 'Log pengajuan/perubahan status tidak lengkap.');

    return 'stok pulih, status dikembalikan, denda Rp' . number_format($expectedFine, 0, ',', '.') . ', log tercatat';
});

$check('3.2 Penolakan peminjaman tercatat', static function () use (
    $pdo,
    $fixtureReady,
    $flowUserId,
    $testToolId,
    $staffId,
    $loanDate,
    $planDate,
    &$fixture
): string {
    uji_assert(
        $pdo instanceof PDO && $fixtureReady && is_int($flowUserId) && is_int($testToolId) && is_int($staffId),
        'Fixture transaksi tidak tersedia.'
    );
    $application = uji_call(
        $pdo,
        'CALL sp_ajukan_peminjaman(?, ?, ?, ?, ?)',
        [$flowUserId, $testToolId, 1, $loanDate, $planDate]
    );
    $loanId = (int)($application['id_peminjaman_baru'] ?? 0);
    uji_assert($loanId > 0, 'Procedure tidak mengembalikan id peminjaman.');
    $fixture['loan_ids'][] = $loanId;

    $statement = $pdo->prepare('CALL sp_tolak_peminjaman(?, ?, ?)');
    $statement->execute([$loanId, $staffId, 'Uji otomatis']);
    $statement->closeCursor();
    $status = $pdo->prepare('SELECT status, catatan FROM peminjaman WHERE id_peminjaman = ?');
    $status->execute([$loanId]);
    $row = $status->fetch(PDO::FETCH_ASSOC);
    uji_assert(
        is_array($row) && $row['status'] === 'ditolak' && $row['catatan'] === 'Uji otomatis',
        'Procedure penolakan tidak memperbarui status dan catatan.'
    );
    return 'status dan catatan penolakan tersimpan';
});

$check('3.3 Persetujuan menolak stok tidak cukup tanpa mengubah stok', static function () use (
    $pdo,
    $fixtureReady,
    $flowUserId,
    $zeroStockToolId,
    $staffId,
    $loanDate,
    $planDate,
    &$fixture
): string {
    uji_assert(
        $pdo instanceof PDO && $fixtureReady && is_int($flowUserId) && is_int($zeroStockToolId) && is_int($staffId),
        'Fixture stok nol tidak tersedia.'
    );
    $application = uji_call(
        $pdo,
        'CALL sp_ajukan_peminjaman(?, ?, ?, ?, ?)',
        [$flowUserId, $zeroStockToolId, 1, $loanDate, $planDate]
    );
    $loanId = (int)($application['id_peminjaman_baru'] ?? 0);
    uji_assert($loanId > 0, 'Pengajuan stok nol tidak menghasilkan id peminjaman.');
    $fixture['loan_ids'][] = $loanId;

    $approval = uji_call($pdo, 'CALL sp_setujui_peminjaman(?, ?)', [$loanId, $staffId]);
    uji_assert(
        str_starts_with((string)($approval['hasil'] ?? ''), 'GAGAL'),
        'Procedure tidak menolak persetujuan stok yang kurang.'
    );
    $statement = $pdo->prepare('SELECT status FROM peminjaman WHERE id_peminjaman = ?');
    $statement->execute([$loanId]);
    uji_assert($statement->fetchColumn() === 'menunggu', 'Status berubah meski persetujuan gagal.');
    uji_assert((int)$pdo->query('SELECT stok FROM alat WHERE id_alat = ' . $zeroStockToolId)->fetchColumn() === 0, 'Stok nol berubah.');
    return (string)$approval['hasil'];
});

$check('3.4 Batas maksimal tiga peminjaman aktif (SQLSTATE 45000)', static function () use (
    $pdo,
    $fixtureReady,
    $quotaUserId,
    $testToolId,
    $loanDate,
    $planDate,
    &$fixture
): string {
    uji_assert($pdo instanceof PDO && $fixtureReady && is_int($quotaUserId) && is_int($testToolId), 'Fixture kuota tidak tersedia.');
    for ($index = 0; $index < 3; $index++) {
        $application = uji_call(
            $pdo,
            'CALL sp_ajukan_peminjaman(?, ?, ?, ?, ?)',
            [$quotaUserId, $testToolId, 1, $loanDate, $planDate]
        );
        $loanId = (int)($application['id_peminjaman_baru'] ?? 0);
        uji_assert($loanId > 0, 'Pengajuan aktif ke-' . ($index + 1) . ' gagal.');
        $fixture['loan_ids'][] = $loanId;
    }

    $active = $pdo->prepare('SELECT fn_pinjam_aktif(?)');
    $active->execute([$quotaUserId]);
    uji_assert((int)$active->fetchColumn() === 3, 'Function tidak menghitung tiga pengajuan aktif.');
    try {
        $application = uji_call(
            $pdo,
            'CALL sp_ajukan_peminjaman(?, ?, ?, ?, ?)',
            [$quotaUserId, $testToolId, 1, $loanDate, $planDate]
        );
        $unexpectedId = (int)($application['id_peminjaman_baru'] ?? 0);
        if ($unexpectedId > 0) {
            $fixture['loan_ids'][] = $unexpectedId;
        }
        throw new RuntimeException('Pengajuan keempat ternyata berhasil.');
    } catch (PDOException $exception) {
        uji_assert(uji_signal_error($exception), 'Kesalahan bukan SQLSTATE 45000: ' . uji_sqlstate($exception));
    }
    return 'tiga aktif diterima; pengajuan keempat ditolak oleh database';
});

$staticSecurityChecks = [
    '4.1 Semua form POST memiliki token dan verifikasi CSRF' => static function () use ($phpFiles): string {
        $errors = uji_static_post_form_errors($phpFiles);
        uji_assert($errors === [], implode('; ', $errors));
        return 'form POST dilindungi di sisi browser dan server';
    },
    '4.2 Semua CALL procedure ditutup dan ditangani' => static function () use ($phpFiles): string {
        $errors = [];
        foreach ($phpFiles as $file) {
            $source = file_get_contents($file);
            if (!is_string($source) || !preg_match('/\bCALL\s+sp_[a-z_]+\s*\(/i', $source)) {
                continue;
            }
            if (!str_contains($source, 'closeCursor()') || !preg_match('/catch\s*\(\s*PDOException\b/', $source)) {
                $errors[] = basename($file) . ' tidak menutup cursor/menangani PDOException';
            }
        }
        uji_assert($errors === [], implode('; ', $errors));
        return 'seluruh halaman pemanggil procedure menutup cursor dan menangkap PDOException';
    },
    '4.3 RBAC halaman sensitif dan kepemilikan struk' => static function () use ($root): string {
        foreach (['admin' => 'admin', 'petugas' => 'petugas'] as $directory => $role) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator(
                    $root . DIRECTORY_SEPARATOR . $directory,
                    FilesystemIterator::SKIP_DOTS
                )
            );
            foreach ($iterator as $file) {
                if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
                    continue;
                }
                $source = file_get_contents($file->getPathname());
                uji_assert(is_string($source), 'Tidak dapat membaca ' . $file->getFilename() . '.');
                $head = substr($source, 0, 2500);
                $pattern = $role === 'admin'
                    ? "/require_role\\(\\s*\\[\\s*['\"]admin['\"]/"
                    : "/require_role\\(\\s*\\[\\s*['\"]petugas['\"]\\s*,\\s*['\"]admin['\"]/";
                uji_assert(
                    preg_match($pattern, $head) === 1,
                    'RBAC ' . $role . '/admin tidak ditemukan di awal ' . $file->getFilename() . '.'
                );
            }
        }
        $backup = file_get_contents($root . DIRECTORY_SEPARATOR . 'pages' . DIRECTORY_SEPARATOR . 'backup_restore.php');
        $barcode = file_get_contents($root . DIRECTORY_SEPARATOR . 'pages' . DIRECTORY_SEPARATOR . 'cetak_barcode.php');
        $legacyReturn = file_get_contents($root . DIRECTORY_SEPARATOR . 'pages' . DIRECTORY_SEPARATOR . 'pengembalian.php');
        uji_assert(is_string($backup) && preg_match("/require_role\\(\\s*\\[\\s*['\"]admin['\"]/", substr($backup, 0, 2500)) === 1, 'Backup tidak khusus admin.');
        uji_assert(
            is_string($barcode)
            && preg_match("/require_role\\(\\s*\\[\\s*['\"]admin['\"]\\s*,\\s*['\"]petugas['\"]/", substr($barcode, 0, 2500)) === 1,
            'Cetak barcode tidak membatasi admin/petugas.'
        );
        uji_assert(
            is_string($legacyReturn)
            && preg_match("/require_role\\(\\s*\\[\\s*['\"]petugas['\"]\\s*,\\s*['\"]admin['\"]/", substr($legacyReturn, 0, 2500)) === 1,
            'Halaman pengembalian tidak membatasi petugas/admin.'
        );
        $receipt = file_get_contents($root . DIRECTORY_SEPARATOR . 'pages' . DIRECTORY_SEPARATOR . 'cetak_struk.php');
        uji_assert(
            is_string($receipt)
            && str_contains($receipt, 'require_login()')
            && str_contains($receipt, "(int)\$transaction['id_user'] !== (int)\$user['id_user']"),
            'Struk tidak memvalidasi kepemilikan transaksi peminjam.'
        );
        return 'role admin/petugas dan kepemilikan transaksi diperiksa';
    },
    '4.4 Backup memproses POST sebelum HTML dan mengakhiri download' => static function () use ($root): string {
        $source = file_get_contents($root . DIRECTORY_SEPARATOR . 'pages' . DIRECTORY_SEPARATOR . 'backup_restore.php');
        uji_assert(is_string($source), 'File backup/restore tidak ditemukan.');
        $postPosition = strpos($source, "if (\$_SERVER['REQUEST_METHOD'] === 'POST')");
        $headerPosition = strpos($source, "includes/header.php");
        $exitPosition = strpos($source, 'exit;', (int)$postPosition);
        uji_assert(
            $postPosition !== false && ($headerPosition === false || $postPosition < $headerPosition) && $exitPosition !== false,
            'Urutan handler POST/download tidak aman.'
        );
        return 'handler download berada sebelum layout HTML dan memakai exit';
    },
];
foreach ($staticSecurityChecks as $name => $test) {
    $check($name, $test);
}

$sessions = [];
$check('4.5 Login dengan password salah ditolak', static function () use (&$sessions): string {
    $session = uji_http_session();
    $sessions[] = $session;
    $response = uji_login($session, 'admin', 'password-salah-uji');
    uji_assert(
        $response['status'] === 200
        && str_contains($response['body'], 'Username atau password tidak valid.')
        && !str_contains((string)($response['headers']['location'] ?? ''), 'dashboard.php'),
        'Password salah tidak ditolak sebagaimana mestinya.'
    );
    return 'kredensial salah tetap berada di halaman login';
});

$roleSessions = [];
$testAccounts = [
    'admin' => ['admin', 'admin123', 'admin/dashboard.php'],
    'petugas' => ['petugas1', 'petugas123', 'petugas/dashboard.php'],
    'peminjam' => ['siswa1', 'siswa123', 'peminjam/dashboard.php'],
];
foreach ($testAccounts as $roleName => [$username, $password, $dashboard]) {
    $check('4.6 Login sukses ' . $roleName, static function () use (
        &$sessions,
        &$roleSessions,
        $roleName,
        $username,
        $password,
        $dashboard
    ): string {
        $session = uji_http_session();
        $sessions[] = $session;
        $response = uji_login($session, $username, $password);
        uji_assert(
            in_array($response['status'], [301, 302, 303], true)
            && str_contains((string)($response['headers']['location'] ?? ''), $dashboard),
            'Login tidak mengarah ke dashboard yang diharapkan (HTTP ' . $response['status'] . ').'
        );
        $roleSessions[$roleName] = $session;
        return 'dialihkan ke ' . $dashboard;
    });
}

$mainPages = [
    'admin' => [
        'admin/dashboard.php',
        'admin/users.php',
        'admin/kategori.php',
        'admin/alat.php',
        'admin/log_aktivitas.php',
        'admin/laporan.php',
        'pages/cetak_barcode.php',
        'pages/backup_restore.php',
    ],
    'petugas' => [
        'petugas/dashboard.php',
        'petugas/persetujuan.php',
        'petugas/pengembalian.php',
        'petugas/inventaris.php',
        'petugas/laporan.php',
        'pages/cetak_barcode.php',
    ],
    'peminjam' => [
        'peminjam/dashboard.php',
        'peminjam/katalog.php',
        'peminjam/ajukan.php',
        'peminjam/riwayat.php',
    ],
];
foreach ($mainPages as $roleName => $paths) {
    foreach ($paths as $path) {
        $check('4.7 HTTP ' . $roleName . ' ' . $path, static function () use (&$roleSessions, $roleName, $path): string {
            uji_assert(isset($roleSessions[$roleName]), 'Sesi login ' . $roleName . ' tidak tersedia.');
            $response = uji_http_request($roleSessions[$roleName]['handle'], 'GET', $path);
            uji_assert($response['status'] === 200, 'HTTP ' . $response['status'] . '.');
            uji_assert(!uji_http_has_php_error($response['body']), 'Body memuat Fatal/Parse error, Warning, atau Notice.');
            return 'HTTP 200 tanpa pesan error PHP';
        });
    }
}

$forbiddenTests = [
    '5.1 Siswa ditolak admin/dashboard.php' => ['peminjam', 'admin/dashboard.php'],
    '5.2 Siswa ditolak petugas/dashboard.php' => ['peminjam', 'petugas/dashboard.php'],
    '5.3 Siswa ditolak pages/cetak_barcode.php' => ['peminjam', 'pages/cetak_barcode.php'],
    '5.4 Siswa ditolak pages/backup_restore.php' => ['peminjam', 'pages/backup_restore.php'],
    '5.5 Siswa ditolak struk milik user lain' => ['peminjam', 'pages/cetak_struk.php?id_peminjaman=1'],
    '5.6 Petugas ditolak pages/backup_restore.php' => ['petugas', 'pages/backup_restore.php'],
    '5.7 Petugas ditolak admin/users.php' => ['petugas', 'admin/users.php'],
];
foreach ($forbiddenTests as $name => [$roleName, $path]) {
    $check($name, static function () use (&$roleSessions, $roleName, $path): string {
        uji_assert(isset($roleSessions[$roleName]), 'Sesi ' . $roleName . ' tidak tersedia.');
        $response = uji_http_request($roleSessions[$roleName]['handle'], 'GET', $path);
        uji_assert(uji_http_denied($response, $path), 'Akses tidak ditolak (HTTP ' . $response['status'] . ').');
        return 'akses ditolak melalui HTTP ' . $response['status'];
    });
}

$check('6.1 Barcode dan renderer pada katalog, alat, inventaris, dan halaman cetak', static function () use (
    &$roleSessions
): string {
    $requests = [
        ['peminjam', 'peminjam/katalog.php'],
        ['admin', 'admin/alat.php'],
        ['petugas', 'petugas/inventaris.php'],
        ['admin', 'pages/cetak_barcode.php'],
    ];
    $bodies = [];
    foreach ($requests as [$role, $path]) {
        uji_assert(isset($roleSessions[$role]), 'Sesi ' . $role . ' tidak tersedia.');
        $response = uji_http_request($roleSessions[$role]['handle'], 'GET', $path);
        uji_assert($response['status'] === 200, $path . ' mengembalikan HTTP ' . $response['status'] . '.');
        uji_assert(str_contains($response['body'], 'jsbarcode'), $path . ' tidak memuat svg.jsbarcode.');
        uji_assert(stripos($response['body'], 'JsBarcode') !== false, $path . ' tidak memuat renderer JsBarcode.');
        $bodies[] = $response['body'];
    }
    $combined = implode("\n", $bodies);
    uji_assert(str_contains($combined, 'break-inside-avoid'), 'Kelas break-inside-avoid tidak ditemukan pada halaman barcode.');
    uji_assert(str_contains($combined, 'print:hidden'), 'Kelas print:hidden tidak ditemukan pada halaman terkait.');
    uji_assert(str_contains($bodies[0], 'catalogLiveSearch') && str_contains($bodies[0], "addEventListener('input'"), 'Live search katalog tidak ditemukan.');
    uji_assert(str_contains($bodies[1], 'liveAlatSearch') && str_contains($bodies[1], "addEventListener('input'"), 'Live search alat tidak ditemukan.');
    uji_assert(str_contains($bodies[2], 'inventoryLiveSearch') && str_contains($bodies[2], "addEventListener('input'"), 'Live search inventaris tidak ditemukan.');
    return 'SVG, JsBarcode, live search, dan kelas cetak ditemukan';
});

$check('6.2 Struk admin menampilkan transaksi dan nilai denda', static function () use (&$roleSessions): string {
    uji_assert(isset($roleSessions['admin']), 'Sesi admin tidak tersedia.');
    $response = uji_http_request($roleSessions['admin']['handle'], 'GET', 'pages/cetak_struk.php?id_peminjaman=1');
    uji_assert($response['status'] === 200, 'Struk mengembalikan HTTP ' . $response['status'] . '.');
    foreach (['TRX-0001', '16.000', 'JsBarcode'] as $text) {
        uji_assert(stripos($response['body'], $text) !== false, 'Teks ' . $text . ' tidak ditemukan pada struk.');
    }
    uji_assert(!uji_http_has_php_error($response['body']), 'Struk memuat pesan error PHP.');
    return 'TRX-0001 dan denda Rp16.000 tampil';
});

$backupFilename = null;
$backupLogBaseline = null;
$check('7.1 Backup HTTP menghasilkan file SQL murni dan lengkap', static function () use (
    &$roleSessions,
    $pdo,
    &$backupFilename,
    &$backupLogBaseline
): string {
    uji_assert(isset($roleSessions['admin']), 'Sesi admin tidak tersedia.');
    if (!($pdo instanceof PDO)) {
        throw new RuntimeException('Koneksi PDO tidak tersedia untuk mencatat/bersihkan log backup.');
    }
    $backupLogBaseline = (int)$pdo->query('SELECT COALESCE(MAX(id_log), 0) FROM log_aktivitas')->fetchColumn();
    $page = uji_http_request($roleSessions['admin']['handle'], 'GET', 'pages/backup_restore.php');
    uji_assert($page['status'] === 200, 'Halaman backup mengembalikan HTTP ' . $page['status'] . '.');
    uji_assert(
        preg_match('/name=["\']csrf_token["\']\s+value=["\']([^"\']+)["\']/i', $page['body'], $matches) === 1,
        'Token CSRF admin tidak ditemukan pada halaman backup.'
    );
    $response = uji_http_request($roleSessions['admin']['handle'], 'POST', 'pages/backup_restore.php', [
        'csrf_token' => html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        'action' => 'backup',
    ]);
    $disposition = (string)($response['headers']['content-disposition'] ?? '');
    $hasFilename = preg_match('/filename=["\']?([^"\';]+\.sql)/i', $disposition, $filenameMatch) === 1;
    if ($hasFilename) {
        $backupFilename = basename($filenameMatch[1]);
    }
    uji_assert($response['status'] === 200, 'Backup HTTP ' . $response['status'] . '.');
    uji_assert(stripos($disposition, 'attachment') !== false && stripos($disposition, '.sql') !== false, 'Header attachment .sql tidak ditemukan.');
    uji_assert(strlen($response['body']) > 0, 'File hasil backup kosong.');
    uji_assert($hasFilename, 'Nama file backup tidak ditemukan pada header.');
    uji_assert(
        preg_match('/<html|<!doctype/i', $response['body']) !== 1,
        'Response backup tercampur HTML.'
    );
    $sql = preg_replace('/\/\*![0-9]{5,6}\s*(.*?)\*\//s', '$1', $response['body']);
    uji_assert(is_string($sql), 'Tidak dapat memeriksa isi dump.');
    uji_assert(
        preg_match('/CREATE\s+(?:DEFINER\s*=\s*.+?\s+)?PROCEDURE\b/is', $sql) === 1,
        'CREATE PROCEDURE tidak ditemukan pada dump.'
    );
    uji_assert(
        preg_match('/CREATE\s+(?:DEFINER\s*=\s*.+?\s+)?TRIGGER\b/is', $sql) === 1,
        'CREATE TRIGGER tidak ditemukan pada dump.'
    );
    return 'file ' . $backupFilename . ', ' . number_format(strlen($response['body'])) . ' byte';
});

$check('7.2 Cleanup seluruh fixture database uji', static function () use (
    $pdo,
    &$fixture,
    &$backupFilename,
    &$backupLogBaseline,
    &$fixtureReady
): string {
    uji_assert($pdo instanceof PDO, 'Koneksi database tidak tersedia untuk cleanup.');
    $errors = [];
    $userIds = array_values(array_unique(array_filter(array_map('intval', $fixture['user_ids']))));
    $loanIds = array_values(array_unique(array_filter(array_map('intval', $fixture['loan_ids']))));

    if ($userIds !== []) {
        $marks = implode(',', array_fill(0, count($userIds), '?'));
        try {
            $statement = $pdo->prepare("SELECT id_peminjaman FROM peminjaman WHERE id_user IN ({$marks})");
            $statement->execute($userIds);
            $loanIds = array_values(array_unique(array_merge($loanIds, array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN)))));
        } catch (Throwable $exception) {
            $errors[] = 'mencari transaksi: ' . $exception->getMessage();
        }
    }

    if ($userIds !== [] || $loanIds !== []) {
        $conditions = [];
        $parameters = [];
        if ($userIds !== []) {
            $conditions[] = 'id_user IN (' . implode(',', array_fill(0, count($userIds), '?')) . ')';
            array_push($parameters, ...$userIds);
        }
        foreach ($loanIds as $loanId) {
            $conditions[] = 'keterangan LIKE ?';
            $parameters[] = '%Peminjaman ID ' . $loanId . '%';
        }
        if ($conditions !== []) {
            try {
                $statement = $pdo->prepare(
                    'DELETE FROM log_aktivitas WHERE id_log > ? AND (' . implode(' OR ', $conditions) . ')'
                );
                $statement->execute(array_merge([(int)$fixture['log_baseline']], $parameters));
            } catch (Throwable $exception) {
                $errors[] = 'menghapus log fixture: ' . $exception->getMessage();
            }
        }
    }

    if ($loanIds !== []) {
        $marks = implode(',', array_fill(0, count($loanIds), '?'));
        try {
            $statement = $pdo->prepare("DELETE FROM pengembalian WHERE id_peminjaman IN ({$marks})");
            $statement->execute($loanIds);
        } catch (Throwable $exception) {
            $errors[] = 'menghapus pengembalian: ' . $exception->getMessage();
        }
        try {
            $statement = $pdo->prepare("DELETE FROM peminjaman WHERE id_peminjaman IN ({$marks})");
            $statement->execute($loanIds);
        } catch (Throwable $exception) {
            $errors[] = 'menghapus peminjaman: ' . $exception->getMessage();
        }
    }

    if ($fixture['tool_ids'] !== []) {
        $toolIds = array_values(array_unique(array_filter(array_map('intval', $fixture['tool_ids']))));
        if ($toolIds !== []) {
            $marks = implode(',', array_fill(0, count($toolIds), '?'));
            try {
                $statement = $pdo->prepare("DELETE FROM alat WHERE id_alat IN ({$marks})");
                $statement->execute($toolIds);
            } catch (Throwable $exception) {
                $errors[] = 'menghapus alat: ' . $exception->getMessage();
            }
        }
    }
    if ($fixture['category_id'] !== null) {
        try {
            $statement = $pdo->prepare('DELETE FROM kategori WHERE id_kategori = ?');
            $statement->execute([(int)$fixture['category_id']]);
        } catch (Throwable $exception) {
            $errors[] = 'menghapus kategori: ' . $exception->getMessage();
        }
    }
    if ($userIds !== []) {
        $marks = implode(',', array_fill(0, count($userIds), '?'));
        try {
            $statement = $pdo->prepare("DELETE FROM users WHERE id_user IN ({$marks})");
            $statement->execute($userIds);
        } catch (Throwable $exception) {
            $errors[] = 'menghapus user fixture: ' . $exception->getMessage();
        }
    }

    if (is_string($backupFilename) && $backupFilename !== '' && is_int($backupLogBaseline)) {
        try {
            $statement = $pdo->prepare(
                "DELETE FROM log_aktivitas
                 WHERE id_log > ? AND aktivitas = 'BACKUP DATABASE'
                   AND keterangan = ? AND id_user = (SELECT id_user FROM users WHERE username = 'admin' LIMIT 1)"
            );
            $statement->execute([$backupLogBaseline, 'File backup: ' . $backupFilename]);
        } catch (Throwable $exception) {
            $errors[] = 'menghapus log backup uji: ' . $exception->getMessage();
        }
    }

    $remaining = [];
    if ($fixture['category_id'] !== null) {
        $statement = $pdo->prepare('SELECT COUNT(*) FROM kategori WHERE id_kategori = ?');
        $statement->execute([(int)$fixture['category_id']]);
        if ((int)$statement->fetchColumn() > 0) {
            $remaining[] = 'kategori';
        }
    }
    if ($fixture['tool_ids'] !== []) {
        $marks = implode(',', array_fill(0, count($fixture['tool_ids']), '?'));
        $statement = $pdo->prepare("SELECT COUNT(*) FROM alat WHERE id_alat IN ({$marks})");
        $statement->execute($fixture['tool_ids']);
        if ((int)$statement->fetchColumn() > 0) {
            $remaining[] = 'alat';
        }
    }
    if ($userIds !== []) {
        $marks = implode(',', array_fill(0, count($userIds), '?'));
        $statement = $pdo->prepare("SELECT COUNT(*) FROM users WHERE id_user IN ({$marks})");
        $statement->execute($userIds);
        if ((int)$statement->fetchColumn() > 0) {
            $remaining[] = 'user';
        }
    }
    $fixtureReady = false;
    uji_assert($errors === [] && $remaining === [], implode('; ', array_merge($errors, $remaining === [] ? [] : ['fixture tersisa: ' . implode(', ', $remaining)])));
    return 'seluruh baris fixture uji dibersihkan';
});

foreach ($sessions as $session) {
    if (isset($session['handle']) && is_object($session['handle'])) {
        curl_close($session['handle']);
    }
    if (isset($session['cookie']) && is_file($session['cookie'])) {
        @unlink($session['cookie']);
    }
}

$passed = count(array_filter($results, static fn (array $result): bool => $result['passed']));
$failed = count($results) - $passed;
echo PHP_EOL . 'Ringkasan uji sistem' . PHP_EOL;
echo 'Total pengujian: ' . count($results) . PHP_EOL;
echo '[PASS]: ' . $passed . PHP_EOL;
echo '[FAIL]: ' . $failed . PHP_EOL;
if ($failed > 0) {
    echo 'Detail kegagalan:' . PHP_EOL;
    foreach ($results as $result) {
        if (!$result['passed']) {
            echo '- ' . $result['name'] . ': ' . $result['detail'] . PHP_EOL;
        }
    }
}
exit($failed === 0 ? 0 : 1);
