<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
require_role(['admin', 'petugas']);

$respond = static function (array $payload, int $status = 200): never {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
};

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    $respond(['error' => 'Metode permintaan tidak didukung.'], 405);
}

$barcodeInput = $_GET['barcode'] ?? '';
if (!is_string($barcodeInput)) {
    $respond(['error' => 'Format barcode tidak valid.'], 422);
}
$barcode = trim($barcodeInput);
$barcodeLength = function_exists('mb_strlen') ? mb_strlen($barcode, 'UTF-8') : strlen($barcode);
if ($barcode === '' || $barcodeLength > 30) {
    $respond(['error' => 'Barcode wajib diisi dan maksimal 30 karakter.'], 422);
}

try {
    $pdo = get_pdo();
    $statement = $pdo->prepare(
        'SELECT id_alat, kode_alat, barcode, nama_alat, nama_kategori, kondisi,
                stok_tersedia, sedang_dipinjam, total_aset
         FROM v_inventaris_alat
         WHERE barcode = ? OR kode_alat = ?
         LIMIT 1'
    );
    $statement->execute([$barcode, $barcode]);
    $alat = $statement->fetch(PDO::FETCH_ASSOC);
    $statement->closeCursor();

    if ($alat) {
        $respond([
            'found' => true,
            'alat' => [
                'id_alat' => (int)$alat['id_alat'],
                'kode_alat' => (string)$alat['kode_alat'],
                'barcode' => $alat['barcode'] !== null ? (string)$alat['barcode'] : null,
                'nama_alat' => (string)$alat['nama_alat'],
                'nama_kategori' => (string)$alat['nama_kategori'],
                'kondisi' => (string)$alat['kondisi'],
                'stok_tersedia' => (int)$alat['stok_tersedia'],
                'sedang_dipinjam' => (int)$alat['sedang_dipinjam'],
                'total_aset' => (int)$alat['total_aset'],
            ],
        ]);
    }

    $nextCode = (int)$pdo->query(
        "SELECT COALESCE(MAX(CAST(SUBSTRING(kode_alat, 5) AS UNSIGNED)), 0)
         FROM alat
         WHERE kode_alat REGEXP '^ALT-[0-9]+$'"
    )->fetchColumn() + 1;

    $respond([
        'found' => false,
        'barcode' => $barcode,
        'suggested_kode' => sprintf('ALT-%03d', $nextCode),
    ]);
} catch (PDOException $exception) {
    error_log('api_scan_alat database error: ' . $exception->getMessage());
    $respond(['error' => 'Data inventaris tidak dapat diperiksa saat ini.'], 500);
} catch (JsonException $exception) {
    error_log('api_scan_alat JSON error: ' . $exception->getMessage());
    http_response_code(500);
    echo '{"error":"Respons barcode tidak dapat dibuat."}';
    exit;
}
