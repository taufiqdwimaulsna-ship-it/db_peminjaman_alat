<?php
declare(strict_types=1);

/**
 * Header layout utama aplikasi: Tailwind CSS CDN (Dark/Light Mode), Sidebar dinamis per role, Topbar, & Flash alert.
 * Variabel yang diharapkan sebelum include:
 *   - $user (array user login dari require_role)
 *   - $pageTitle (string judul halaman)
 *   - $activeMenu (string kunci menu aktif, opsional)
 *   - $pageSubtitle (string subjudul halaman, opsional)
 */

$user = $user ?? current_user();
$pageTitle = $pageTitle ?? 'Sistem Peminjaman Alat Lab RPL';
$pageSubtitle = $pageSubtitle ?? '';
$activeMenu = $activeMenu ?? '';
$flash = get_flash();
$role = $user['role'] ?? '';

$navMap = [
    'admin' => [
        ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => 'admin/dashboard.php', 'icon' => 'home'],
        ['key' => 'users', 'label' => 'Manajemen Users', 'href' => 'admin/users.php', 'icon' => 'users'],
        ['key' => 'kategori', 'label' => 'Kategori Alat', 'href' => 'admin/kategori.php', 'icon' => 'tag'],
        ['key' => 'alat', 'label' => 'Alat & Inventaris', 'href' => 'admin/alat.php', 'icon' => 'cpu'],
        ['key' => 'barcode', 'label' => 'Cetak Barcode', 'href' => 'pages/cetak_barcode.php', 'icon' => 'barcode'],
        ['key' => 'backup', 'label' => 'Backup & Restore', 'href' => 'pages/backup_restore.php', 'icon' => 'database'],
        ['key' => 'log', 'label' => 'Log Aktivitas', 'href' => 'admin/log_aktivitas.php', 'icon' => 'clock'],
        ['key' => 'laporan', 'label' => 'Laporan Peminjaman', 'href' => 'admin/laporan.php', 'icon' => 'document'],
    ],
    'petugas' => [
        ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => 'petugas/dashboard.php', 'icon' => 'home'],
        ['key' => 'persetujuan', 'label' => 'Persetujuan Pinjam', 'href' => 'petugas/persetujuan.php', 'icon' => 'check'],
        ['key' => 'pengembalian', 'label' => 'Pengembalian Alat', 'href' => 'petugas/pengembalian.php', 'icon' => 'refresh'],
        ['key' => 'inventaris', 'label' => 'Inventaris Alat', 'href' => 'petugas/inventaris.php', 'icon' => 'cpu'],
        ['key' => 'barcode', 'label' => 'Cetak Barcode', 'href' => 'pages/cetak_barcode.php', 'icon' => 'barcode'],
        ['key' => 'laporan', 'label' => 'Laporan Peminjaman', 'href' => 'petugas/laporan.php', 'icon' => 'document'],
    ],
    'peminjam' => [
        ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => 'peminjam/dashboard.php', 'icon' => 'home'],
        ['key' => 'katalog', 'label' => 'Katalog Alat', 'href' => 'peminjam/katalog.php', 'icon' => 'grid'],
        ['key' => 'ajukan', 'label' => 'Ajukan Peminjaman', 'href' => 'peminjam/ajukan.php', 'icon' => 'plus'],
        ['key' => 'riwayat', 'label' => 'Riwayat Saya', 'href' => 'peminjam/riwayat.php', 'icon' => 'clock'],
    ],
];

$navItems = $navMap[$role] ?? [];
$navSections = match ($role) {
    'admin' => [
        ['label' => 'UTAMA', 'keys' => ['dashboard', 'users', 'kategori']],
        ['label' => 'INVENTARIS & LAPORAN', 'keys' => ['alat', 'barcode', 'backup', 'log', 'laporan']],
    ],
    'petugas' => [
        ['label' => 'UTAMA', 'keys' => ['dashboard']],
        ['label' => 'TRANSAKSI', 'keys' => ['persetujuan', 'pengembalian']],
        ['label' => 'INVENTARIS & LAPORAN', 'keys' => ['inventaris', 'barcode', 'laporan']],
    ],
    default => [
        ['label' => 'UTAMA', 'keys' => ['dashboard']],
        ['label' => 'TRANSAKSI', 'keys' => ['katalog', 'ajukan', 'riwayat']],
    ],
};

// Ambil badge ringkas untuk menu petugas agar petugas langsung melihat antrean
$petugasCounts = ['menunggu' => 0, 'disetujui' => 0];
if ($role === 'petugas') {
    try {
        $pdoHeader = get_pdo();
        $stmtCounts = $pdoHeader->query(
            "SELECT
                SUM(CASE WHEN status = 'menunggu' THEN 1 ELSE 0 END) AS menunggu,
                SUM(CASE WHEN status = 'disetujui' THEN 1 ELSE 0 END) AS disetujui
             FROM peminjaman"
        );
        $cntRow = $stmtCounts->fetch();
        if ($cntRow) {
            $petugasCounts['menunggu'] = (int)$cntRow['menunggu'];
            $petugasCounts['disetujui'] = (int)$cntRow['disetujui'];
        }
    } catch (Throwable) {
        // Abaikan jika gagal hitung badge
    }
}

$renderNavIcon = static function (string $icon): string {
    $paths = [
        'home' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 10.5L12 3l9 7.5V20a1 1 0 01-1 1h-5.5v-6h-5v6H4a1 1 0 01-1-1v-9.5z" />',
        'users' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 20h5v-1a4 4 0 00-5-3.87M9 20H4v-1a4 4 0 015-3.87m6-4.13a4 4 0 11-8 0 4 4 0 018 0zm6 1a3 3 0 10-6 0" />',
        'tag' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z" />',
        'cpu' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 3v2m6-2v2M9 19v2m6-2v2M5 9H3m2 6H3m18-6h-2m2 6h-2M7 19h10a2 2 0 002-2V7a2 2 0 00-2-2H7a2 2 0 00-2 2v10a2 2 0 002 2zM9 9h6v6H9V9z" />',
        'clock' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />',
        'document' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />',
        'check' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />',
        'refresh' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />',
        'grid' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zm10 0a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zm10 0a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" />',
        'plus' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 4v16m8-8H4" />',
        'barcode' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 5v14m3-14v14m4-14v14m3-14v14m3-14v14m3-14v14" />',
        'database' => '<ellipse cx="12" cy="5" rx="8" ry="3" stroke-width="1.8" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 5v14c0 1.657 3.582 3 8 3s8-1.343 8-3V5M4 12c0 1.657 3.582 3 8 3s8-1.343 8-3" />',
    ];
    return '<svg class="w-5 h-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">' . ($paths[$icon] ?? $paths['home']) . '</svg>';
};

$initials = strtoupper(substr((string)($user['nama_lengkap'] ?? 'U'), 0, 1));
?>
<!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — Lab RPL</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('lab_rpl_theme');
                var prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
                if (saved === 'dark' || (!saved && prefersDark)) {
                    document.documentElement.classList.add('dark');
                } else {
                    document.documentElement.classList.remove('dark');
                }
            } catch (e) {}
        })();
    </script>
    <script>
        window.tailwind = window.tailwind || {};
        window.tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Plus Jakarta Sans', 'ui-sans-serif', 'system-ui', 'sans-serif'],
                        mono: ['JetBrains Mono', 'ui-monospace', 'SFMono-Regular', 'monospace']
                    }
                }
            }
        };
    </script>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        .print-only { display: none; }
        html {
            min-height: 100%;
            background: #F2F4F2;
            color-scheme: light;
            font-family: 'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif;
        }
        html.dark { background: #121619; color-scheme: dark; }
        body {
            background-color: #F2F4F2;
            color: #1E2930;
            transition: background-color .2s ease, color .2s ease;
        }
        .dark body {
            background-color: #121619 !important;
            background-image:
                radial-gradient(ellipse at 18% 0%, rgba(45, 212, 191, .045), transparent 38rem),
                radial-gradient(ellipse at 86% 8%, rgba(45, 212, 191, .025), transparent 32rem);
            background-attachment: fixed;
            color: #E2E7EB;
        }
        code, pre, .font-mono { font-family: 'JetBrains Mono', ui-monospace, SFMono-Regular, monospace !important; }
        .app-sidebar {
            background: #E8ECE8 !important;
            border-color: #D7DFD7 !important;
            box-shadow: 16px 0 42px -38px rgba(15, 23, 42, .22);
            transition: background-color .2s ease, border-color .2s ease, transform .2s ease;
        }
        .dark .app-sidebar { background: #161B1F !important; border-color: #242C32 !important; }
        .app-sidebar [class*="border-slate-200"] { border-color: #D7DFD7 !important; }
        .dark .app-sidebar [class*="dark:border-slate-800"] { border-color: #242C32 !important; }
        .app-sidebar [class*="bg-slate-50"] { background-color: #E8ECE8 !important; }
        .dark .app-sidebar [class*="dark:bg-slate-800"] { background-color: #1B2126 !important; }
        .app-sidebar [class*="text-slate-900"] { color: #1E2930 !important; }
        .app-sidebar [class*="text-slate-600"] { color: #556268 !important; }
        .app-sidebar [class*="text-slate-500"] { color: #738086 !important; }
        .dark .app-sidebar [class*="dark:text-white"],
        .dark .app-sidebar [class*="dark:text-slate-200"] { color: #E2E7EB !important; }
        .dark .app-sidebar [class*="dark:text-slate-300"],
        .dark .app-sidebar [class*="dark:text-slate-400"] { color: #94A3AE !important; }
        .app-topbar {
            background: rgba(242, 244, 242, .9) !important;
            border-color: #D7DFD7 !important;
        }
        .dark .app-topbar {
            background: rgba(18, 22, 25, .9) !important;
            border-color: #242C32 !important;
        }
        .app-topbar [class*="text-slate-900"],
        .app-topbar [class*="text-slate-700"] { color: #1E2930 !important; }
        .app-topbar [class*="text-slate-500"],
        .app-topbar [class*="text-slate-600"] { color: #556268 !important; }
        .app-topbar [class*="bg-slate-100"] { background-color: #E8ECE8 !important; }
        .dark .app-topbar [class*="dark:text-white"],
        .dark .app-topbar [class*="dark:text-slate-200"] { color: #E2E7EB !important; }
        .dark .app-topbar [class*="dark:text-slate-300"],
        .dark .app-topbar [class*="dark:text-slate-400"] { color: #94A3AE !important; }
        .dark .app-topbar [class*="dark:bg-slate-800"] { background-color: #21282F !important; }
        .app-topbar [class*="bg-indigo-100"],
        .app-topbar [class*="bg-cyan-100"] {
            background-color: rgba(20, 184, 166, .12) !important;
            border-color: rgba(20, 184, 166, .26) !important;
            color: #0F766E !important;
        }
        .dark .app-topbar [class*="dark:bg-indigo-900"],
        .dark .app-topbar [class*="dark:bg-cyan-900"] {
            background-color: rgba(20, 184, 166, .15) !important;
            border-color: rgba(45, 212, 191, .25) !important;
            color: #5EEAD4 !important;
        }
        .app-main { min-width: 0; color: #1E2930; }
        .app-main [class*="bg-white"]:not(.barcode-surface):not(.barcode-card):not(.receipt) {
            background-color: #FAFBF9 !important;
        }
        .dark .app-main [class*="bg-white"]:not([class*="dark:bg-"]):not(.barcode-surface):not(.barcode-card):not(.receipt) {
            background-color: #1B2126 !important;
        }
        .dark .app-main [class*="dark:bg-slate-950"] { background-color: #121619 !important; }
        .dark .app-main [class*="dark:bg-slate-900"] { background-color: #1B2126 !important; }
        .dark .app-main [class*="dark:bg-slate-800"] { background-color: #21282F !important; }
        .dark .app-main [class*="dark:bg-slate-700"] { background-color: #293239 !important; }
        .app-main [class*="border-slate-200"] { border-color: #DCE3DC !important; }
        .app-main [class*="border-indigo-"],
        .app-main [class*="border-violet-"] { border-color: rgba(15, 118, 110, .24) !important; }
        .app-main [class*="divide-slate-200"] { --tw-divide-opacity: 1; --tw-divide-color: #DCE3DC; }
        .dark .app-main [class*="dark:border-slate-800"],
        .dark .app-main [class*="dark:border-slate-700"] { border-color: #293239 !important; }
        .dark .app-main [class*="dark:divide-slate-800"] { --tw-divide-opacity: 1; --tw-divide-color: #293239; }
        .app-main [class*="text-slate-950"],
        .app-main [class*="text-slate-900"] { color: #1E2930 !important; }
        .app-main [class*="text-slate-700"],
        .app-main [class*="text-slate-600"] { color: #556268 !important; }
        .app-main [class*="text-slate-500"],
        .app-main [class*="text-slate-400"] { color: #738086 !important; }
        .app-main [class~="text-white"] { color: #F4FAFA !important; }
        .dark .app-main [class*="dark:text-white"],
        .dark .app-main [class*="dark:text-slate-100"],
        .dark .app-main [class*="dark:text-slate-200"] { color: #E2E7EB !important; }
        .dark .app-main [class*="dark:text-slate-300"] { color: #B5C0C7 !important; }
        .dark .app-main [class*="dark:text-slate-400"] { color: #94A3AE !important; }
        .dark .app-main [class*="dark:text-slate-500"] { color: #6E7D88 !important; }
        .app-main [class*="shadow-"] { --tw-shadow-color: rgba(15, 23, 42, .04) !important; }
        .app-main .rounded-2xl.border {
            border-color: #DCE3DC;
            box-shadow: 0 1px 3px rgba(15, 23, 42, .04);
            transition: background-color .2s ease, border-color .2s ease, box-shadow .2s ease;
        }
        .dark .app-main .rounded-2xl.border { border-color: #293239; box-shadow: none; }
        .barcode-surface,
        .app-main .barcode-card { background: #fff !important; color: #000 !important; }
        .app-main thead[class*="bg-slate-50"] { background: #EBF0EB !important; }
        .dark .app-main thead[class*="dark:bg-slate-800"] { background: #161B1F !important; }
        .app-main table thead th { letter-spacing: .075em; }
        .app-main table tbody tr { transition: background-color .16s ease, color .16s ease; }
        .app-main table tbody tr:hover { background-color: rgba(232, 236, 232, .5) !important; }
        .dark .app-main table tbody tr:hover { background-color: rgba(33, 40, 47, .7) !important; }
        .app-main [class*="bg-slate-50"] { background-color: #EBF0EB !important; }
        .app-main [class*="bg-slate-100"] { background-color: #E8ECE8 !important; }
        .app-main [class*="bg-slate-200"] { background-color: #DCE3DC !important; }
        .dark .app-main [class*="bg-slate-50"]:not([class*="dark:bg-"]) { background-color: #1B2126 !important; }
        .dark .app-main [class*="bg-slate-100"]:not([class*="dark:bg-"]) { background-color: #1B2126 !important; }
        .dark .app-main [class*="bg-slate-200"]:not([class*="dark:bg-"]) { background-color: #293239 !important; }
        .app-main [class*="bg-indigo-50"],
        .app-main [class*="bg-indigo-100"],
        .app-main [class*="bg-violet-50"],
        .app-main [class*="bg-violet-100"],
        .app-main [class*="bg-purple-50"],
        .app-main [class*="bg-purple-100"],
        .app-main [class*="bg-blue-50"],
        .app-main [class*="bg-blue-100"],
        .app-main [class*="bg-sky-50"],
        .app-main [class*="bg-cyan-50"],
        .app-main [class*="bg-cyan-100"] { background-color: rgba(15, 118, 110, .08) !important; }
        .dark .app-main [class*="bg-indigo-50"]:not([class*="dark:bg-"]),
        .dark .app-main [class*="bg-indigo-100"]:not([class*="dark:bg-"]),
        .dark .app-main [class*="bg-violet-50"]:not([class*="dark:bg-"]),
        .dark .app-main [class*="bg-violet-100"]:not([class*="dark:bg-"]),
        .dark .app-main [class*="bg-blue-50"]:not([class*="dark:bg-"]),
        .dark .app-main [class*="bg-sky-50"]:not([class*="dark:bg-"]) { background-color: rgba(13, 148, 136, .14) !important; }
        .dark .app-main [class*="dark:bg-indigo-950"],
        .dark .app-main [class*="dark:bg-violet-950"],
        .dark .app-main [class*="dark:bg-purple-950"],
        .dark .app-main [class*="dark:bg-blue-950"],
        .dark .app-main [class*="dark:bg-sky-950"] { background-color: rgba(13, 148, 136, .14) !important; }
        .dark .app-main [class*="dark:bg-slate-800"] { background-color: #21282F !important; }
        .app-main [class*="bg-indigo-600"],
        .app-main [class*="bg-indigo-700"],
        .app-main [class*="bg-violet-600"],
        .app-main [class*="bg-blue-600"],
        .app-main [class*="bg-sky-600"],
        .app-main [class*="bg-cyan-600"],
        .app-main [class*="bg-gradient-to-"][class*="from-indigo-"] {
            background-color: #0F766E !important;
            background-image: none !important;
        }
        .dark .app-main [class*="bg-indigo-600"],
        .dark .app-main [class*="bg-indigo-700"],
        .dark .app-main [class*="bg-violet-600"],
        .dark .app-main [class*="bg-blue-600"],
        .dark .app-main [class*="bg-sky-600"],
        .dark .app-main [class*="bg-cyan-600"],
        .dark .app-main [class*="bg-gradient-to-"][class*="from-indigo-"] {
            background-color: #0D9488 !important;
            background-image: none !important;
        }
        .app-main [class*="text-indigo-"],
        .app-main [class*="text-violet-"],
        .app-main [class*="text-blue-"],
        .app-main [class*="text-sky-"],
        .app-main [class*="text-purple-"] { color: #0F766E !important; }
        .dark .app-main [class*="dark:text-indigo-"],
        .dark .app-main [class*="dark:text-violet-"],
        .dark .app-main [class*="dark:text-blue-"],
        .dark .app-main [class*="dark:text-sky-"],
        .dark .app-main [class*="dark:text-purple-"] { color: #2DD4BF !important; }
        .app-main [class*="hover:bg-indigo-"]:hover,
        .app-main [class*="hover:bg-violet-"]:hover,
        .app-main [class*="hover:bg-blue-"]:hover,
        .app-main [class*="hover:bg-sky-"]:hover,
        .app-main [class*="hover:bg-cyan-"]:hover { background-color: #115E59 !important; }
        .app-main [class*="hover:border-indigo-"]:hover,
        .app-main [class*="hover:border-violet-"]:hover { border-color: #0F766E !important; }
        .app-main :where(input:not([type="checkbox"]):not([type="radio"]), select, textarea) {
            border-radius: .8rem;
            border-color: #CCD6D0;
            background-color: #FAFBF9;
            color: #1E2930;
            transition: border-color .16s ease, box-shadow .16s ease, background-color .2s ease;
        }
        .dark .app-main :where(input:not([type="checkbox"]):not([type="radio"]), select, textarea) {
            border-color: #293239;
            background-color: #1B2126;
            color: #E2E7EB;
        }
        .app-main :where(input, select, textarea)::placeholder { color: #738086; opacity: 1; }
        .dark .app-main :where(input, select, textarea)::placeholder { color: #94A3AE; }
        .app-main :where(input, select, textarea):focus {
            border-color: #0F766E !important;
            box-shadow: 0 0 0 3px rgba(15, 118, 110, .14) !important;
            outline: none;
        }
        .dark .app-main :where(input, select, textarea):focus {
            border-color: #2DD4BF !important;
            box-shadow: 0 0 0 3px rgba(45, 212, 191, .14) !important;
        }
        .app-main [class*="bg-emerald-50"][class*="border-emerald-200"],
        .app-main [class*="bg-emerald-100"][class*="border-emerald-200"] { background-color: rgba(16, 185, 129, .12) !important; }
        .app-main [class*="bg-sky-50"][class*="border-sky-200"],
        .app-main [class*="bg-cyan-100"][class*="border-cyan-200"] {
            background-color: rgba(20, 184, 166, .12) !important;
            border-color: rgba(20, 184, 166, .26) !important;
            color: #0F766E !important;
        }
        .app-main [class*="bg-amber-50"][class*="border-amber-200"],
        .app-main [class*="bg-amber-100"][class*="border-amber-200"] { background-color: rgba(245, 158, 11, .13) !important; }
        .app-main [class*="bg-rose-50"][class*="border-rose-200"],
        .app-main [class*="bg-rose-100"][class*="border-rose-200"] { background-color: rgba(244, 63, 94, .11) !important; }
        .dark .app-main [class*="dark:bg-emerald-900"] { background-color: rgba(16, 185, 129, .15) !important; border-color: rgba(16, 185, 129, .25) !important; }
        .dark .app-main [class*="dark:bg-sky-900"],
        .dark .app-main [class*="dark:bg-cyan-900"] { background-color: rgba(20, 184, 166, .15) !important; border-color: rgba(45, 212, 191, .25) !important; color: #5EEAD4 !important; }
        .dark .app-main [class*="dark:bg-amber-900"] { background-color: rgba(245, 158, 11, .15) !important; border-color: rgba(245, 158, 11, .25) !important; }
        .dark .app-main [class*="dark:bg-rose-900"] { background-color: rgba(244, 63, 94, .15) !important; border-color: rgba(244, 63, 94, .25) !important; }
        [data-modal] { background: rgba(18, 22, 25, .66) !important; backdrop-filter: blur(7px); }
        [data-modal] > div { animation: modal-rise .18s ease-out both; }
        @keyframes modal-rise {
            from { opacity: 0; transform: translateY(8px) scale(.985); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }
        .flash-alert { border-left-width: 4px !important; }
        @media print {
            .no-print { display: none !important; }
            .print-only { display: block !important; }
            html, body { background: #ffffff !important; color: #000000 !important; }
            .print-container { padding-left: 0 !important; margin: 0 !important; width: 100% !important; }
            .print-card {
                border: 1px solid #cbd5e1 !important;
                box-shadow: none !important;
                background: #ffffff !important;
                color: #000000 !important;
            }
            .barcode-surface, .barcode-card, .barcode-card * {
                background-color: #ffffff !important;
                color: #000000 !important;
            }
            .app-main [class*="bg-white"],
            .app-main [class*="dark:bg-slate-"] { background-color: #ffffff !important; }
            table { font-size: 11px !important; }
        }
    </style>
</head>
<body class="bg-[#F2F4F2] text-[#1E2930] dark:bg-[#121619] dark:text-[#E2E7EB] antialiased min-h-screen transition-colors duration-200">

    <!-- Backdrop Sidebar Mobile -->
    <div id="sidebarBackdrop" class="no-print fixed inset-0 z-30 bg-slate-900/60 backdrop-blur-xs hidden lg:hidden" aria-hidden="true"></div>

    <!-- Sidebar -->
    <aside id="appSidebar" class="app-sidebar no-print fixed inset-y-0 left-0 z-40 w-64 border-r flex flex-col transform -translate-x-full lg:translate-x-0 transition-transform duration-200 ease-in-out">
        <!-- Brand -->
        <div class="h-16 px-5 flex items-center justify-between border-b border-slate-200 dark:border-slate-800 shrink-0">
            <a href="<?= e(url(role_home_url($role))) ?>" class="flex items-center gap-3 min-w-0">
                <div class="w-9 h-9 rounded-xl bg-[#0F766E] dark:bg-[#0D9488] text-[#F4FAFA] flex items-center justify-center shadow-sm shrink-0">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 3v2m6-2v2M9 19v2m6-2v2M5 9H3m2 6H3m18-6h-2m2 6h-2M7 19h10a2 2 0 002-2V7a2 2 0 00-2-2H7a2 2 0 00-2 2v10a2 2 0 002 2zM9 9h6v6H9V9z" />
                    </svg>
                </div>
                <div class="truncate">
                    <div class="text-sm font-bold tracking-tight text-slate-900 dark:text-white leading-tight">Lab RPL</div>
                    <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400 truncate">SMK PGRI 2 Ponorogo</div>
                </div>
            </a>
            <button type="button" id="sidebarCloseBtn" class="lg:hidden p-1.5 rounded-lg text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800" aria-label="Tutup menu">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>

        <!-- Menu Navigasi -->
        <nav class="flex-1 px-3 py-5 space-y-5 overflow-y-auto" aria-label="Navigasi Utama">
            <?php foreach ($navSections as $section):
                $sectionItems = array_values(array_filter(
                    $navItems,
                    static fn (array $item): bool => in_array($item['key'], $section['keys'], true)
                ));
                if (!$sectionItems) {
                    continue;
                }
            ?>
                <section class="space-y-1" aria-label="<?= e($section['label']) ?>">
                    <div class="px-3 pb-1 text-[11px] font-semibold tracking-wider uppercase text-slate-500 dark:text-slate-400"><?= e($section['label']) ?></div>
                    <?php foreach ($sectionItems as $item):
                $isActive = ($activeMenu === $item['key']);
                $linkClass = $isActive
                    ? 'bg-[#0F766E] text-[#F8FAFA] font-semibold border border-[#0F766E]/20 dark:bg-[#0D9488]/20 dark:text-[#5EEAD4] dark:border-[#2DD4BF]/25'
                    : 'text-slate-600 hover:bg-[#DCE3DC] hover:text-[#1E2930] dark:text-slate-300 dark:hover:bg-[#21282F] dark:hover:text-[#E2E7EB] border border-transparent';
            ?>
                <a href="<?= e(url($item['href'])) ?>" class="flex items-center justify-between gap-2.5 px-3 py-2.5 rounded-xl text-[13px] transition-all duration-150 <?= $linkClass ?>">
                    <span class="flex items-center gap-3 min-w-0">
                        <?= $renderNavIcon($item['icon']) ?>
                        <span class="truncate"><?= e($item['label']) ?></span>
                    </span>
                    <?php if ($role === 'petugas' && $item['key'] === 'persetujuan' && $petugasCounts['menunggu'] > 0): ?>
                        <span class="px-2 py-0.5 text-xs font-semibold rounded-full bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-300"><?= $petugasCounts['menunggu'] ?></span>
                    <?php elseif ($role === 'petugas' && $item['key'] === 'pengembalian' && $petugasCounts['disetujui'] > 0): ?>
                        <span class="px-2 py-0.5 text-xs font-semibold rounded-full bg-blue-100 text-blue-800 dark:bg-blue-900/50 dark:text-blue-300"><?= $petugasCounts['disetujui'] ?></span>
                    <?php endif; ?>
                </a>
                    <?php endforeach; ?>
                </section>
            <?php endforeach; ?>
        </nav>

        <!-- Info User Bawah Sidebar -->
        <div class="p-3 border-t border-slate-200 dark:border-slate-800 shrink-0">
            <div class="flex items-center gap-3 px-2.5 py-2 rounded-xl bg-slate-50 dark:bg-slate-800/60">
                <div class="w-9 h-9 rounded-full bg-[#0F766E] dark:bg-[#0D9488] text-[#F4FAFA] flex items-center justify-center text-sm font-bold shrink-0">
                    <?= e($initials) ?>
                </div>
                <div class="min-w-0 flex-1">
                    <div class="text-sm font-semibold text-slate-900 dark:text-white truncate"><?= e($user['nama_lengkap'] ?? '') ?></div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 truncate">@<?= e($user['username'] ?? '') ?> · <?= e(ucfirst($role)) ?></div>
                </div>
            </div>
            <form method="POST" action="<?= e(url('logout.php')) ?>" class="mt-2">
                <?= csrf_field() ?>
                <button type="submit" class="w-full flex items-center justify-center gap-2 px-3 py-2 rounded-xl text-sm font-medium text-rose-600 hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-950/40 transition-colors">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                    </svg>
                    <span>Keluar</span>
                </button>
            </form>
        </div>
    </aside>

    <!-- Main Wrapper -->
    <div class="print-container min-w-0 flex-1 overflow-x-hidden lg:pl-64 min-h-screen flex flex-col">
        <!-- Topbar -->
        <header class="app-topbar no-print sticky top-0 z-30 min-h-16 border-b backdrop-blur-md transition-colors duration-200">
            <div class="w-full max-w-[1380px] mx-auto px-5 sm:px-7 py-2.5 flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
            <div class="flex items-center gap-3 min-w-0 flex-1">
                <button type="button" id="sidebarToggleBtn" class="lg:hidden p-2 -ml-2 rounded-xl text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800" aria-label="Buka menu navigasi">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                </button>
                <div class="min-w-0">
                    <div class="mb-0.5 text-[9px] font-bold uppercase tracking-[.18em] text-[#0F766E] dark:text-[#2DD4BF]">Workspace / <?= e(ucfirst($role)) ?></div>
                    <h1 class="text-base sm:text-lg font-bold text-slate-900 dark:text-white truncate"><?= e($pageTitle) ?></h1>
                    <?php if ($pageSubtitle !== ''): ?>
                        <p class="hidden sm:block text-xs text-slate-500 dark:text-slate-400 truncate"><?= e($pageSubtitle) ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-end gap-2 sm:gap-3 shrink-0 max-w-full">
                <!-- Toggle Dark / Light Mode -->
                <button type="button" id="themeToggleBtn" class="inline-flex items-center gap-2 px-3 py-2 rounded-xl border border-[#D7DFD7] dark:border-[#293239] bg-[#FAFBF9] dark:bg-[#1B2126] text-[#556268] dark:text-[#E2E7EB] hover:bg-[#E8ECE8] dark:hover:bg-[#21282F] text-xs sm:text-sm font-medium transition-colors" aria-label="Ganti tema tampilan">
                    <span class="relative h-4 w-4 shrink-0">
                        <svg id="themeIconSun" class="absolute inset-0 h-4 w-4 -rotate-45 scale-75 text-amber-400 opacity-0 transition-all duration-200" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
                        </svg>
                        <svg id="themeIconMoon" class="absolute inset-0 h-4 w-4 rotate-0 scale-100 text-slate-600 opacity-100 transition-all duration-200 dark:text-slate-300" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
                        </svg>
                    </span>
                    <span id="themeToggleLabel" class="hidden sm:inline">Mode Gelap</span>
                </button>

                <div class="flex items-center gap-2 pl-2 border-l border-slate-200 dark:border-slate-800">
                    <?= role_badge($role) ?>
                    <span class="hidden max-w-[140px] truncate text-sm font-medium text-slate-700 dark:text-slate-200 sm:inline"><?= e($user['nama_lengkap'] ?? '') ?></span>
                </div>
            </div>
            </div>
        </header>

        <!-- Konten Utama -->
        <main class="app-main min-w-0 flex-1 overflow-x-hidden w-full max-w-[1380px] mx-auto px-5 sm:px-7 py-6">
            <?php if ($flash !== null):
                $fType = $flash['type'] ?? 'info';
                $flashStyles = match ($fType) {
                    'success' => 'bg-emerald-50 border-emerald-200 text-emerald-800 dark:bg-emerald-950/50 dark:border-emerald-800 dark:text-emerald-200',
                    'error' => 'bg-rose-50 border-rose-200 text-rose-800 dark:bg-rose-950/50 dark:border-rose-800 dark:text-rose-200',
                    'warning' => 'bg-amber-50 border-amber-200 text-amber-800 dark:bg-amber-950/50 dark:border-amber-800 dark:text-amber-200',
                    default => 'bg-blue-50 border-blue-200 text-blue-800 dark:bg-blue-950/50 dark:border-blue-800 dark:text-blue-200',
                };
                $flashAccent = match ($fType) {
                    'success' => 'border-l-emerald-500',
                    'error' => 'border-l-rose-500',
                    'warning' => 'border-l-amber-500',
                    default => 'border-l-sky-500',
                };
            ?>
                <div id="flashAlert" class="flash-alert no-print mb-6 rounded-xl border px-4 py-3.5 flex flex-wrap items-start justify-between gap-3 shadow-sm <?= $flashStyles ?> <?= $flashAccent ?>" role="alert">
                    <div class="flex min-w-0 flex-1 items-start gap-2.5 text-sm font-medium">
                        <svg class="w-5 h-5 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <?php if ($fType === 'success'): ?>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                            <?php elseif ($fType === 'error'): ?>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            <?php else: ?>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            <?php endif; ?>
                        </svg>
                        <span class="break-words"><?= e($flash['message'] ?? '') ?></span>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <?php if (!empty($flash['link']) && !empty($flash['link_label'])): ?>
                            <a href="<?= e($flash['link']) ?>" target="_blank" rel="noopener" class="rounded-lg bg-gradient-to-r from-indigo-600 to-violet-600 px-3 py-1.5 text-xs font-bold text-white shadow-sm transition hover:-translate-y-0.5">
                                <?= e($flash['link_label']) ?>
                            </a>
                        <?php endif; ?>
                        <?php if (!empty($flash['additional_links']) && is_array($flash['additional_links'])): ?>
                            <?php foreach ($flash['additional_links'] as $additionalLink): ?>
                                <?php if (is_array($additionalLink) && !empty($additionalLink['url']) && !empty($additionalLink['label'])): ?>
                                    <a href="<?= e($additionalLink['url']) ?>" target="_blank" rel="noopener" class="rounded-lg border border-[#0F766E]/25 bg-[#FAFBF9] px-3 py-1.5 text-xs font-bold text-[#0F766E] shadow-sm transition hover:bg-[#E8ECE8] dark:border-[#2DD4BF]/25 dark:bg-[#1B2126] dark:text-[#5EEAD4] dark:hover:bg-[#21282F]">
                                        <?= e($additionalLink['label']) ?>
                                    </a>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        <button type="button" onclick="document.getElementById('flashAlert')?.remove()" class="p-1 rounded-lg opacity-70 hover:opacity-100" aria-label="Tutup notifikasi">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                </div>
            <?php endif; ?>
