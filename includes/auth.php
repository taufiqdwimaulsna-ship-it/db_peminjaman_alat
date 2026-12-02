<?php
declare(strict_types=1);

/**
 * Helper autentikasi, manajemen sesi, RBAC, CSRF, flash message, sanitasi, dan error PDO.
 */

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../config/database.php';

if (!defined('APP_ROOT')) {
    $resolvedRoot = realpath(__DIR__ . '/..');
    define('APP_ROOT', str_replace('\\', '/', $resolvedRoot !== false ? $resolvedRoot : dirname(__DIR__)));
}

if (!defined('BASE_URL')) {
    $baseUrl = '';
    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath((string)$_SERVER['DOCUMENT_ROOT']) : false;

    if ($docRoot !== false) {
        $normDoc = rtrim(str_replace('\\', '/', $docRoot), '/');
        if ($normDoc !== '' && stripos(APP_ROOT, $normDoc) === 0) {
            $rel = substr(APP_ROOT, strlen($normDoc));
            $baseUrl = $rel === false ? '' : rtrim($rel, '/');
        }
    } elseif (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'], $_SERVER['SCRIPT_NAME'])) {
        $scriptFile = realpath((string)$_SERVER['SCRIPT_FILENAME']);
        if ($scriptFile !== false) {
            $normScript = str_replace('\\', '/', $scriptFile);
            if (stripos($normScript, APP_ROOT) === 0) {
                $relScript = substr($normScript, strlen(APP_ROOT));
                $scriptName = str_replace('\\', '/', (string)$_SERVER['SCRIPT_NAME']);
                if ($relScript !== false && str_ends_with($scriptName, $relScript)) {
                    $baseUrl = rtrim(substr($scriptName, 0, -strlen($relScript)), '/');
                }
            }
        }
    }

    define('BASE_URL', $baseUrl);
}

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    session_name('LABRPL_SESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => BASE_URL === '' ? '/' : BASE_URL . '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Menghasilkan URL aplikasi berbasis BASE_URL.
 */
function url(string $path = ''): string
{
    $clean = ltrim($path, '/');
    if ($clean === '') {
        return BASE_URL === '' ? '/' : BASE_URL . '/';
    }
    return (BASE_URL === '' ? '' : BASE_URL) . '/' . $clean;
}

/**
 * Redirect ke path internal aplikasi dan menghentikan eksekusi.
 */
function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

/**
 * Escape string untuk output HTML yang aman.
 */
function e(mixed $str): string
{
    return htmlspecialchars((string)($str ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Format angka ke format mata uang Rupiah.
 */
function format_rupiah(int|float|string|null $angka): string
{
    return 'Rp ' . number_format((float)($angka ?? 0), 0, ',', '.');
}

/**
 * Format tanggal (YYYY-MM-DD) menjadi format Indonesia ringkas.
 */
function format_tanggal(?string $date): string
{
    if ($date === null || trim($date) === '') {
        return '-';
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', substr($date, 0, 10));
    if ($dt === false) {
        return e($date);
    }
    $bulan = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];
    $m = (int)$dt->format('n');
    return $dt->format('d') . ' ' . ($bulan[$m] ?? $dt->format('M')) . ' ' . $dt->format('Y');
}

/**
 * Format datetime menjadi tanggal & jam Indonesia.
 */
function format_datetime(?string $dtString): string
{
    if ($dtString === null || trim($dtString) === '') {
        return '-';
    }
    try {
        $dt = new DateTimeImmutable($dtString);
        return format_tanggal($dt->format('Y-m-d')) . ', ' . $dt->format('H:i');
    } catch (Throwable) {
        return e($dtString);
    }
}

/**
 * Menghasilkan atau mengambil CSRF token sesi saat ini.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Menghasilkan elemen input hidden CSRF.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Memverifikasi token CSRF dari POST atau argumen eksplisit.
 */
function verify_csrf(?string $token = null): bool
{
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    $submittedToken = $token ?? ($_POST['csrf_token'] ?? '');
    if (!is_string($sessionToken) || !is_string($submittedToken) || $sessionToken === '' || $submittedToken === '') {
        return false;
    }
    return hash_equals($sessionToken, $submittedToken);
}

/**
 * Memastikan permintaan POST memiliki CSRF token valid, atau redirect dengan pesan error.
 */
function require_valid_csrf(string $redirectPath): void
{
    if (!verify_csrf()) {
        set_flash('error', 'Sesi formulir tidak valid atau kedaluwarsa. Silakan ulangi aksi Anda.');
        redirect($redirectPath);
    }
}

/**
 * Menyimpan flash message untuk satu kali tampil.
 */
function set_flash(
    string $type,
    string $message,
    ?string $link = null,
    ?string $linkLabel = null,
    array $additionalLinks = []
): void
{
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message,
        'link' => $link,
        'link_label' => $linkLabel,
        'additional_links' => $additionalLinks,
    ];
}

/**
 * Mengambil dan menghapus flash message dari sesi.
 */
function get_flash(): ?array
{
    if (empty($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

/**
 * Mengembalikan URL dashboard default berdasarkan role user.
 */
function role_home_url(string $role): string
{
    return match ($role) {
        'admin' => 'admin/dashboard.php',
        'petugas' => 'petugas/dashboard.php',
        'peminjam' => 'peminjam/dashboard.php',
        default => 'login.php',
    };
}

/**
 * Mengambil data user yang tersimpan di sesi saat ini.
 */
function current_user(): ?array
{
    $user = $_SESSION['user'] ?? null;
    return is_array($user) ? $user : null;
}

/**
 * Memastikan user sudah login dan berstatus aktif di database.
 */
function require_login(): array
{
    $sessionUser = current_user();
    if ($sessionUser === null || empty($sessionUser['id_user'])) {
        set_flash('warning', 'Silakan login terlebih dahulu untuk melanjutkan.');
        redirect('login.php');
    }

    $pdo = get_pdo();
    $stmt = $pdo->prepare(
        'SELECT id_user, nama_lengkap, username, role, no_telp, status
         FROM users
         WHERE id_user = ?
         LIMIT 1'
    );
    $stmt->execute([(int)$sessionUser['id_user']]);
    $dbUser = $stmt->fetch();

    if (!$dbUser || $dbUser['status'] !== 'aktif') {
        unset($_SESSION['user']);
        set_flash('error', 'Akun Anda tidak aktif atau tidak ditemukan. Silakan hubungi administrator.');
        redirect('login.php');
    }

    $_SESSION['user'] = [
        'id_user' => (int)$dbUser['id_user'],
        'nama_lengkap' => $dbUser['nama_lengkap'],
        'username' => $dbUser['username'],
        'role' => $dbUser['role'],
        'no_telp' => $dbUser['no_telp'],
        'status' => $dbUser['status'],
    ];

    return $_SESSION['user'];
}

/**
 * Memastikan user login memiliki salah satu role yang diizinkan.
 */
function require_role(array $roles): array
{
    $user = require_login();
    if (!in_array($user['role'], $roles, true)) {
        set_flash('error', 'Akses ditolak. Halaman tersebut tidak sesuai dengan hak akses Anda.');
        redirect(role_home_url($user['role']));
    }
    return $user;
}

/**
 * Menerjemahkan PDOException menjadi pesan Bahasa Indonesia yang aman dan informatif.
 */
function handle_pdo_exception(PDOException $e, string $fallback = 'Terjadi kesalahan saat memproses data.'): string
{
    $sqlState = (string)($e->errorInfo[0] ?? $e->getCode());
    $driverCode = (int)($e->errorInfo[1] ?? 0);
    $driverMsg = trim((string)($e->errorInfo[2] ?? $e->getMessage()));

    // Error custom dari trigger/stored procedure (SIGNAL SQLSTATE '45000')
    if ($driverCode === 1644 || $sqlState === '45000') {
        return $driverMsg !== '' ? $driverMsg : $fallback;
    }

    // Pelanggaran constraint integritas data (23000)
    if ($sqlState === '23000' || in_array($driverCode, [1062, 1451, 1452, 4025], true)) {
        if ($driverCode === 1062) {
            $lower = strtolower($driverMsg);
            if (str_contains($lower, 'username')) {
                return 'Username sudah digunakan. Silakan gunakan username lain.';
            }
            if (str_contains($lower, 'kategori')) {
                return 'Nama kategori sudah terdaftar.';
            }
            if (str_contains($lower, 'kode')) {
                return 'Kode alat sudah digunakan pada data lain.';
            }
            if (str_contains($lower, 'barcode')) {
                return 'Barcode sudah terdaftar pada alat lain.';
            }
            return 'Data duplikat terdeteksi. Nilai unik tersebut sudah digunakan.';
        }

        if ($driverCode === 1451) {
            return 'Data tidak dapat dihapus karena masih digunakan oleh data terkait lainnya.';
        }

        if ($driverCode === 1452) {
            return 'Referensi data induk tidak ditemukan atau tidak valid.';
        }

        if ($driverCode === 4025) {
            return 'Data tidak memenuhi aturan validasi (jumlah harus lebih dari 0 dan tanggal kembali minimal sama dengan tanggal pinjam).';
        }

        return 'Terjadi pelanggaran relasi atau keunikan data di database.';
    }

    return $fallback;
}

/**
 * Badge HTML untuk status peminjaman.
 */
function status_badge(string $status): string
{
    $map = [
        'menunggu' => ['Menunggu', 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800', 'bg-amber-500'],
        'disetujui' => ['Disetujui', 'bg-sky-50 text-sky-800 border-sky-200 dark:bg-sky-900/30 dark:text-sky-300 dark:border-sky-800', 'bg-sky-500'],
        'dikembalikan' => ['Dikembalikan', 'bg-emerald-50 text-emerald-800 border-emerald-200 dark:bg-emerald-900/30 dark:text-emerald-300 dark:border-emerald-800', 'bg-emerald-500'],
        'ditolak' => ['Ditolak', 'bg-rose-50 text-rose-800 border-rose-200 dark:bg-rose-900/30 dark:text-rose-300 dark:border-rose-800', 'bg-rose-500'],
    ];

    [$label, $classes, $dot] = $map[$status] ?? [
        ucfirst($status),
        'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
        'bg-slate-400',
    ];

    return '<span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold border ' . $classes . '"><span class="h-1.5 w-1.5 rounded-full ' . $dot . '"></span><span>' . e($label) . '</span></span>';
}

/**
 * Badge HTML untuk kondisi alat.
 */
function kondisi_badge(string $kondisi): string
{
    $map = [
        'baik' => ['Baik', 'bg-emerald-50 text-emerald-800 border-emerald-200 dark:bg-emerald-900/30 dark:text-emerald-300 dark:border-emerald-800', 'bg-emerald-500'],
        'rusak ringan' => ['Rusak Ringan', 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800', 'bg-amber-500'],
        'rusak berat' => ['Rusak Berat', 'bg-rose-50 text-rose-800 border-rose-200 dark:bg-rose-900/30 dark:text-rose-300 dark:border-rose-800', 'bg-rose-500'],
    ];

    [$label, $classes, $dot] = $map[$kondisi] ?? [
        ucfirst($kondisi),
        'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
        'bg-slate-400',
    ];

    return '<span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold border ' . $classes . '"><span class="h-1.5 w-1.5 rounded-full ' . $dot . '"></span><span>' . e($label) . '</span></span>';
}

/**
 * Badge HTML untuk role user.
 */
function role_badge(string $role): string
{
    $map = [
        'admin' => ['Admin', 'bg-indigo-100 text-indigo-800 border-indigo-200 dark:bg-indigo-900/40 dark:text-indigo-300 dark:border-indigo-800'],
        'petugas' => ['Petugas', 'bg-cyan-100 text-cyan-800 border-cyan-200 dark:bg-cyan-900/40 dark:text-cyan-300 dark:border-cyan-800'],
        'peminjam' => ['Peminjam', 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700'],
    ];

    [$label, $classes] = $map[$role] ?? [ucfirst($role), 'bg-slate-100 text-slate-700 border-slate-200'];

    return '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border ' . $classes . '">' . e($label) . '</span>';
}
