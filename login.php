<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$pdo = get_pdo();

// Jika sudah login dan masih aktif, langsung arahkan ke dashboard role masing-masing
$existing = current_user();
if ($existing !== null && !empty($existing['id_user'])) {
    $stmtCheck = $pdo->prepare('SELECT role, status FROM users WHERE id_user = ? LIMIT 1');
    $stmtCheck->execute([(int)$existing['id_user']]);
    $dbCheck = $stmtCheck->fetch();
    if ($dbCheck && $dbCheck['status'] === 'aktif') {
        redirect(role_home_url($dbCheck['role']));
    }
    unset($_SESSION['user']);
}

$usernameInput = '';
$errorMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf('login.php');

    $usernameInput = trim((string)($_POST['username'] ?? ''));
    $passwordInput = (string)($_POST['password'] ?? '');

    if ($usernameInput === '' || $passwordInput === '') {
        $errorMsg = 'Username dan password wajib diisi.';
    } else {
        $stmt = $pdo->prepare(
            'SELECT id_user, nama_lengkap, username, password, role, no_telp, status
             FROM users
             WHERE username = ?
             LIMIT 1'
        );
        $stmt->execute([$usernameInput]);
        $userRow = $stmt->fetch();

        $hashedInput = hash('sha256', $passwordInput);
        if (!$userRow || !hash_equals((string)$userRow['password'], $hashedInput)) {
            $errorMsg = 'Username atau password tidak valid.';
        } elseif ($userRow['status'] !== 'aktif') {
            $errorMsg = 'Akun Anda berstatus nonaktif. Silakan hubungi administrator.';
        } else {
            session_regenerate_id(true);
            unset($_SESSION['csrf_token']);
            csrf_token();

            $_SESSION['user'] = [
                'id_user' => (int)$userRow['id_user'],
                'nama_lengkap' => $userRow['nama_lengkap'],
                'username' => $userRow['username'],
                'role' => $userRow['role'],
                'no_telp' => $userRow['no_telp'],
                'status' => $userRow['status'],
            ];

            set_flash('success', 'Selamat datang, ' . $userRow['nama_lengkap'] . '!');
            redirect(role_home_url($userRow['role']));
        }
    }
}

$flash = get_flash();
$demoAccounts = [
    ['username' => 'admin', 'password' => 'admin123', 'role' => 'Admin', 'nama' => 'Administrator', 'badge' => 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/50 dark:text-indigo-300'],
    ['username' => 'petugas1', 'password' => 'petugas123', 'role' => 'Petugas', 'nama' => 'Budi Petugas', 'badge' => 'bg-cyan-100 text-cyan-700 dark:bg-cyan-900/50 dark:text-cyan-300'],
    ['username' => 'siswa1', 'password' => 'siswa123', 'role' => 'Peminjam', 'nama' => 'Siti Aminah', 'badge' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/50 dark:text-emerald-300'],
    ['username' => 'siswa2', 'password' => 'siswa123', 'role' => 'Peminjam', 'nama' => 'Andi Pratama', 'badge' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/50 dark:text-emerald-300'],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — Sistem Peminjaman Alat Lab RPL</title>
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
        html, body { font-family: 'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif; }
        html { background-color: #F2F4F2; color-scheme: light; }
        html.dark { background-color: #121619; color-scheme: dark; }
        body { background-image: radial-gradient(ellipse at 12% 0%, rgba(15, 118, 110, .06), transparent 34rem); }
        .dark body {
            background-color: #121619;
            background-image:
                radial-gradient(ellipse at 12% 0%, rgba(45, 212, 191, .06), transparent 36rem),
                radial-gradient(ellipse at 92% 18%, rgba(45, 212, 191, .025), transparent 30rem);
        }
        .font-mono { font-family: 'JetBrains Mono', ui-monospace, monospace !important; }
        body.login-page { background-color: #F2F4F2; color: #1E2930; }
        .dark body.login-page { background-color: #121619; color: #E2E7EB; }
        body.login-page [class~="bg-white"] { background-color: #FAFBF9 !important; }
        body.login-page [class*="bg-slate-50"] { background-color: #EBF0EB !important; }
        body.login-page [class*="bg-slate-100"] { background-color: #E8ECE8 !important; }
        body.login-page [class*="bg-indigo-"],
        body.login-page [class*="bg-violet-"],
        body.login-page [class*="bg-cyan-"] { background-color: rgba(15, 118, 110, .1) !important; }
        .dark body.login-page [class*="dark:bg-slate-900"] { background-color: #1B2126 !important; }
        .dark body.login-page [class*="dark:bg-slate-800"] { background-color: #21282F !important; }
        .dark body.login-page [class*="bg-slate-100"]:not([class*="dark:bg-"]) { background-color: #1B2126 !important; }
        .dark body.login-page [class*="dark:bg-indigo-"],
        .dark body.login-page [class*="dark:bg-violet-"],
        .dark body.login-page [class*="dark:bg-cyan-"] { background-color: rgba(13, 148, 136, .14) !important; }
        body.login-page [class*="border-slate-200"] { border-color: #DCE3DC !important; }
        .dark body.login-page [class*="dark:border-slate-800"],
        .dark body.login-page [class*="dark:border-slate-700"] { border-color: #293239 !important; }
        body.login-page [class*="from-indigo-"] { background-color: #0F766E !important; background-image: none !important; }
        .dark body.login-page [class*="from-indigo-"] { background-color: #0D9488 !important; }
        body.login-page [class*="text-indigo-"],
        body.login-page [class*="text-violet-"],
        body.login-page [class*="text-blue-"],
        body.login-page [class*="text-sky-"] { color: #0F766E !important; }
        body.login-page [class*="text-slate-950"],
        body.login-page [class*="text-slate-900"] { color: #1E2930 !important; }
        body.login-page [class*="text-slate-700"],
        body.login-page [class*="text-slate-600"] { color: #556268 !important; }
        body.login-page [class*="text-slate-500"],
        body.login-page [class*="text-slate-400"] { color: #738086 !important; }
        .dark body.login-page [class*="dark:text-indigo-"],
        .dark body.login-page [class*="dark:text-violet-"],
        .dark body.login-page [class*="dark:text-blue-"],
        .dark body.login-page [class*="dark:text-sky-"] { color: #2DD4BF !important; }
        .dark body.login-page [class*="dark:text-white"],
        .dark body.login-page [class*="dark:text-slate-100"],
        .dark body.login-page [class*="dark:text-slate-200"] { color: #E2E7EB !important; }
        .dark body.login-page [class*="dark:text-slate-300"],
        .dark body.login-page [class*="dark:text-slate-400"] { color: #94A3AE !important; }
        body.login-page .login-brand [class*="text-indigo-"] { color: #D6EFEB !important; }
        .dark body.login-page .login-brand [class*="text-indigo-"] { color: #94A3AE !important; }
        body.login-page [class*="hover:bg-indigo-"]:hover { background-color: #115E59 !important; }
        body.login-page [class*="hover:border-indigo-"]:hover { border-color: #0F766E !important; }
        body.login-page [class*="hover:text-indigo-"]:hover { color: #0F766E !important; }
        body.login-page .group:hover [class*="group-hover:bg-indigo-600"] { background-color: #0F766E !important; }
        body.login-page [class*="shadow-indigo-"] { --tw-shadow-color: rgba(15, 118, 110, .18) !important; }
        body.login-page form button[type="submit"] { color: #F4FAFA !important; }
        body.login-page .group:hover [class*="group-hover:text-white"] { color: #F4FAFA !important; }
        body.login-page input {
            background-color: #FAFBF9 !important;
            color: #1E2930 !important;
            caret-color: #0F766E;
        }
        body.login-page input::placeholder { color: #738086 !important; opacity: 1; }
        .dark body.login-page input {
            background-color: #121619 !important;
            color: #E2E7EB !important;
            caret-color: #2DD4BF;
        }
        .dark body.login-page .login-demo-account { background-color: #1B2126 !important; }
        .dark body.login-page .login-demo-account:hover { background-color: #0D9488 !important; }
        .dark body.login-page input::placeholder { color: #6E7D88 !important; opacity: 1; }
        body.login-page input:-webkit-autofill,
        body.login-page input:-webkit-autofill:hover,
        body.login-page input:-webkit-autofill:focus,
        body.login-page input:-webkit-autofill:active {
            -webkit-text-fill-color: #1E2930 !important;
            caret-color: #0F766E;
            -webkit-box-shadow: 0 0 0 1000px #FAFBF9 inset !important;
            box-shadow: 0 0 0 1000px #FAFBF9 inset !important;
        }
        .dark body.login-page input:-webkit-autofill,
        .dark body.login-page input:-webkit-autofill:hover,
        .dark body.login-page input:-webkit-autofill:focus,
        .dark body.login-page input:-webkit-autofill:active {
            -webkit-text-fill-color: #E2E7EB !important;
            caret-color: #2DD4BF;
            -webkit-box-shadow: 0 0 0 1000px #121619 inset !important;
            box-shadow: 0 0 0 1000px #121619 inset !important;
        }
        body.login-page input:focus { border-color: #0F766E !important; box-shadow: 0 0 0 3px rgba(15, 118, 110, .14) !important; }
        .dark body.login-page input:focus { border-color: #2DD4BF !important; box-shadow: 0 0 0 3px rgba(45, 212, 191, .14) !important; }
    </style>
</head>
<body class="login-page min-h-screen bg-[#F2F4F2] dark:bg-[#121619] text-[#1E2930] dark:text-[#E2E7EB] flex flex-col justify-center py-8 px-4 sm:px-6 transition-colors duration-200">
    <!-- Toggle Tema Pojok Kanan Atas -->
    <div class="fixed top-4 right-4 z-10">
        <button type="button" id="loginThemeToggle" class="inline-flex items-center gap-2 px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-200 shadow-sm hover:bg-slate-50 dark:hover:bg-slate-800 text-xs font-medium transition-colors">
            <span class="relative h-4 w-4 shrink-0">
                <svg id="loginSunIcon" class="absolute inset-0 h-4 w-4 -rotate-45 scale-75 text-amber-400 opacity-0 transition-all duration-200" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
                </svg>
                <svg id="loginMoonIcon" class="absolute inset-0 h-4 w-4 rotate-0 scale-100 text-slate-600 opacity-100 transition-all duration-200 dark:text-slate-300" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
                </svg>
            </span>
            <span id="loginThemeText">Mode Gelap</span>
        </button>
    </div>

    <div class="max-w-6xl w-full mx-auto grid grid-cols-1 lg:grid-cols-2 gap-5 lg:gap-0 items-stretch">
        <section class="login-brand relative overflow-hidden rounded-3xl bg-[#0F766E] dark:bg-[#1B2126] p-7 sm:p-10 lg:p-12 text-[#F4FAFA] shadow-xl shadow-slate-900/10">
            <div class="absolute -right-20 -top-20 h-72 w-72 rounded-full bg-teal-300/10 blur-3xl"></div>
            <div class="absolute -bottom-28 -left-20 h-72 w-72 rounded-full bg-emerald-300/10 blur-3xl"></div>
            <div class="relative flex h-full flex-col">
                <div class="inline-flex w-fit items-center gap-2 rounded-full border border-white/25 bg-white/15 px-3 py-1.5 text-[11px] font-semibold tracking-wide text-white backdrop-blur">
                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-400"></span>
                    LABORATORIUM REKAYASA PERANGKAT LUNAK
                </div>
                <div class="mt-12 flex h-14 w-14 items-center justify-center rounded-2xl border border-white/25 bg-white/15 text-white shadow-lg backdrop-blur">
                    <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M9 3v2m6-2v2M9 19v2m6-2v2M5 9H3m2 6H3m18-6h-2m2 6h-2M7 19h10a2 2 0 002-2V7a2 2 0 00-2-2H7a2 2 0 00-2 2v10a2 2 0 002 2zM9 9h6v6H9V9z" />
                    </svg>
                </div>
                <h1 class="mt-6 max-w-lg text-3xl font-extrabold leading-tight tracking-tight sm:text-4xl">Kelola peminjaman alat dengan lebih mudah.</h1>
                <p class="mt-4 max-w-md text-sm leading-6 text-indigo-100/80">Satu ruang kerja untuk mengelola inventaris, memantau transaksi, dan menjaga setiap perangkat laboratorium tetap terdata.</p>

                <div class="mt-9 grid gap-3 sm:grid-cols-3">
                    <div class="rounded-2xl border border-white/20 bg-white/[.12] p-3.5 text-white backdrop-blur">
                        <div class="mb-2 flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-400/15 text-emerald-200">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 5h16M4 10h16M4 15h10m-10 4h7" /></svg>
                        </div>
                        <div class="text-xs font-bold">Inventaris</div>
                        <div class="mt-1 text-[10px] text-teal-50/90">Stok real-time</div>
                    </div>
                    <div class="rounded-2xl border border-white/20 bg-white/[.12] p-3.5 text-white backdrop-blur">
                        <div class="mb-2 flex h-8 w-8 items-center justify-center rounded-lg bg-sky-400/15 text-sky-200">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 5v14m3-14v14m4-14v14m3-14v14m3-14v14m3-14v14" /></svg>
                        </div>
                        <div class="text-xs font-bold">Barcode</div>
                        <div class="mt-1 text-[10px] text-teal-50/90">CODE128 siap cetak</div>
                    </div>
                    <div class="rounded-2xl border border-white/20 bg-white/[.12] p-3.5 text-white backdrop-blur">
                        <div class="mb-2 flex h-8 w-8 items-center justify-center rounded-lg bg-amber-400/15 text-amber-200">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 8h10M7 12h10M7 16h6m-8 5h14a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16z" /></svg>
                        </div>
                        <div class="text-xs font-bold">Bukti Transaksi</div>
                        <div class="mt-1 text-[10px] text-teal-50/90">Struk peminjaman</div>
                    </div>
                </div>
                <div class="mt-auto pt-12 text-xs text-indigo-100/70">
                    <div class="font-semibold text-white">SMK PGRI 2 Ponorogo</div>
                    <div class="mt-1">Sistem Peminjaman Alat Laboratorium RPL</div>
                </div>
            </div>
        </section>

        <div class="space-y-4 rounded-3xl border border-slate-200/80 bg-white p-5 shadow-xl shadow-slate-900/5 dark:border-slate-800 dark:bg-slate-900/80 sm:p-7 lg:rounded-l-none lg:rounded-r-3xl lg:p-9">
        <!-- Form Login -->
        <div class="flex flex-col justify-center">
            <div class="mb-5">
                <p class="text-xs font-bold uppercase tracking-[.16em] text-indigo-600 dark:text-indigo-400">Portal Laboratorium RPL</p>
                <h2 class="mt-2 text-2xl font-extrabold tracking-tight text-[#1E2930] dark:text-[#E2E7EB]">Selamat datang</h2>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Masuk untuk melanjutkan ke ruang kerja Anda.</p>
            </div>

            <?php if ($flash !== null):
                $fType = $flash['type'] ?? 'info';
                $fStyles = match ($fType) {
                    'success' => 'bg-emerald-50 border-emerald-200 text-emerald-800 dark:bg-emerald-950/50 dark:border-emerald-800 dark:text-emerald-200',
                    'error' => 'bg-rose-50 border-rose-200 text-rose-800 dark:bg-rose-950/50 dark:border-rose-800 dark:text-rose-200',
                    'warning' => 'bg-amber-50 border-amber-200 text-amber-800 dark:bg-amber-950/50 dark:border-amber-800 dark:text-amber-200',
                    default => 'bg-blue-50 border-blue-200 text-blue-800 dark:bg-blue-950/50 dark:border-blue-800 dark:text-blue-200',
                };
            ?>
                <div class="mb-4 flex items-center gap-2.5 rounded-xl border-l-4 border px-4 py-3 text-sm font-medium shadow-sm <?= $fStyles ?>">
                    <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full border border-current text-xs font-bold" aria-hidden="true">i</span>
                    <?= e($flash['message'] ?? '') ?>
                </div>
            <?php endif; ?>

            <?php if ($errorMsg !== ''): ?>
                <div class="mb-4 flex items-center gap-2.5 rounded-xl border-l-4 border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800 shadow-sm dark:border-rose-800 dark:bg-rose-950/50 dark:text-rose-200">
                    <span aria-hidden="true">!</span>
                    <?= e($errorMsg) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= e(url('login.php')) ?>" class="space-y-4">
                <?= csrf_field() ?>
                <div>
                    <label for="username" class="block text-sm font-semibold text-slate-700 dark:text-slate-200 mb-1.5">Username</label>
                    <div class="relative">
                        <svg class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM4 21a8 8 0 0116 0" /></svg>
                        <input type="text" id="username" name="username" value="<?= e($usernameInput) ?>" required autofocus autocomplete="username" placeholder="Masukkan username Anda" class="w-full rounded-xl border border-[#DCE3DC] bg-white py-3 pl-10 pr-3.5 text-sm text-[#1E2930] placeholder:text-[#738086] caret-[#0F766E] transition focus:border-[#0F766E] focus:outline-none focus:ring-2 focus:ring-[#0F766E]/20 dark:border-[#293239] dark:bg-[#121619] dark:text-[#E2E7EB] dark:placeholder:text-[#6E7D88] dark:caret-[#2DD4BF] dark:focus:border-[#2DD4BF]">
                    </div>
                </div>

                <div>
                    <label for="password" class="block text-sm font-semibold text-slate-700 dark:text-slate-200 mb-1.5">Password</label>
                    <div class="relative">
                        <svg class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 10V7a5 5 0 0110 0v3m-11 0h12a2 2 0 012 2v7a2 2 0 01-2 2H6a2 2 0 01-2-2v-7a2 2 0 012-2zm5 4v3" /></svg>
                        <input type="password" id="password" name="password" required autocomplete="current-password" placeholder="Masukkan password" class="w-full rounded-xl border border-[#DCE3DC] bg-white py-3 pl-10 pr-20 text-sm text-[#1E2930] placeholder:text-[#738086] caret-[#0F766E] transition focus:border-[#0F766E] focus:outline-none focus:ring-2 focus:ring-[#0F766E]/20 dark:border-[#293239] dark:bg-[#121619] dark:text-[#E2E7EB] dark:placeholder:text-[#6E7D88] dark:caret-[#2DD4BF] dark:focus:border-[#2DD4BF]">
                        <button type="button" id="togglePassword" class="absolute inset-y-0 right-2 my-auto rounded-lg px-2.5 py-1 text-xs font-semibold text-[#556268] transition hover:bg-[#E8ECE8] hover:text-[#0F766E] dark:text-[#94A3AE] dark:hover:bg-[#21282F] dark:hover:text-[#2DD4BF]" aria-label="Tampilkan password" aria-pressed="false">Lihat</button>
                    </div>
                </div>

                <button type="submit" class="mt-2 w-full rounded-xl bg-gradient-to-r from-indigo-600 to-violet-600 px-4 py-3 text-sm font-bold text-white shadow-lg shadow-indigo-600/20 transition hover:-translate-y-0.5 hover:shadow-indigo-600/30 focus:outline-none focus:ring-4 focus:ring-indigo-500/20">
                    Masuk ke Sistem
                </button>
            </form>

            <p class="mt-4 text-center text-sm text-slate-600 dark:text-slate-300">
                Belum punya akun peminjam?
                <a href="<?= e(url('register.php')) ?>" class="font-bold text-[#0F766E] hover:underline dark:text-[#2DD4BF]">Daftar sekarang</a>
            </p>
        </div>

        <!-- Panel Akun Demo -->
        <div class="border-t border-slate-200 pt-5 dark:border-slate-800">
            <div>
                <div class="flex flex-wrap items-end justify-between gap-2">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900 dark:text-white">Akun demo</h2>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Pilih akun untuk mengisi form otomatis.</p>
                    </div>
                    <span class="rounded-full bg-slate-100 px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:bg-slate-800 dark:text-slate-400">Testing</span>
                </div>

                <div class="mt-4 grid grid-cols-1 gap-2 sm:grid-cols-2">
                    <?php foreach ($demoAccounts as $acc): ?>
                        <div class="group rounded-xl border border-slate-200 bg-slate-50/80 p-3 transition hover:border-indigo-300 hover:bg-indigo-50/50 dark:border-slate-800 dark:bg-slate-800/50 dark:hover:border-indigo-700 dark:hover:bg-indigo-950/20">
                            <div class="min-w-0">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-mono text-xs font-semibold text-[#1E2930] dark:text-[#E2E7EB]"><?= e($acc['username']) ?></span>
                                    <span class="rounded-full px-2 py-0.5 text-[10px] font-bold <?= $acc['badge'] ?>"><?= e($acc['role']) ?></span>
                                </div>
                                <div class="mt-1 truncate text-[11px] text-slate-500 dark:text-slate-400">
                                    <?= e($acc['nama']) ?> · <code class="font-mono text-slate-700 dark:text-slate-300"><?= e($acc['password']) ?></code>
                                </div>
                            </div>
                            <button type="button" onclick="fillDemoLogin('<?= e($acc['username']) ?>', '<?= e($acc['password']) ?>')" class="login-demo-account mt-2 inline-flex w-full items-center justify-center gap-1.5 rounded-lg border border-[#0F766E]/30 bg-white px-2.5 py-1.5 text-[11px] font-bold text-[#0F766E] shadow-sm transition hover:bg-[#0F766E] hover:text-white dark:border-[#2DD4BF]/30 dark:bg-[#1B2126] dark:text-[#5EEAD4] dark:hover:bg-[#0D9488] dark:hover:text-white">
                                Gunakan akun
                            </button>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="mt-4 rounded-xl bg-indigo-50/80 px-3.5 py-3 text-[11px] leading-relaxed text-indigo-900 dark:bg-indigo-950/40 dark:text-indigo-200">
                Denda keterlambatan <strong class="font-mono">Rp 2.000 / hari / unit</strong>. Maksimal <strong>3 transaksi aktif</strong> per siswa.
            </div>
        </div>
        </div>
    </div>

    <script>
        function fillDemoLogin(username, password) {
            var u = document.getElementById('username');
            var p = document.getElementById('password');
            if (u && p) {
                u.value = username;
                p.value = password;
                u.focus();
            }
        }

        (function () {
            var password = document.getElementById('password');
            var toggle = document.getElementById('togglePassword');
            if (!password || !toggle) return;
            toggle.addEventListener('click', function () {
                var show = password.type === 'password';
                password.type = show ? 'text' : 'password';
                toggle.textContent = show ? 'Sembunyikan' : 'Lihat';
                toggle.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');
                toggle.setAttribute('aria-pressed', show ? 'true' : 'false');
            });
        })();

        (function () {
            var btn = document.getElementById('loginThemeToggle');
            var sun = document.getElementById('loginSunIcon');
            var moon = document.getElementById('loginMoonIcon');
            var text = document.getElementById('loginThemeText');

            function sync() {
                var isDark = document.documentElement.classList.contains('dark');
                if (sun && moon) {
                    sun.classList.toggle('opacity-100', isDark);
                    sun.classList.toggle('opacity-0', !isDark);
                    sun.classList.toggle('rotate-0', isDark);
                    sun.classList.toggle('-rotate-45', !isDark);
                    sun.classList.toggle('scale-100', isDark);
                    sun.classList.toggle('scale-75', !isDark);
                    moon.classList.toggle('opacity-100', !isDark);
                    moon.classList.toggle('opacity-0', isDark);
                    moon.classList.toggle('rotate-0', !isDark);
                    moon.classList.toggle('-rotate-45', isDark);
                    moon.classList.toggle('scale-100', !isDark);
                    moon.classList.toggle('scale-75', isDark);
                }
                if (text) text.textContent = isDark ? 'Mode Terang' : 'Mode Gelap';
            }
            sync();

            if (btn) {
                btn.addEventListener('click', function () {
                    var isDark = document.documentElement.classList.toggle('dark');
                    try { localStorage.setItem('lab_rpl_theme', isDark ? 'dark' : 'light'); } catch (e) {}
                    sync();
                });
            }
        })();
    </script>
</body>
</html>
