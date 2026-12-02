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

$namaInput = '';
$usernameInput = '';
$noTelpInput = '';
$errorMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf('register.php');

    $namaInput = trim((string)($_POST['nama_lengkap'] ?? ''));
    $usernameInput = trim((string)($_POST['username'] ?? ''));
    $noTelpInput = trim((string)($_POST['no_telp'] ?? ''));
    $passwordInput = (string)($_POST['password'] ?? '');
    $konfirmasiInput = (string)($_POST['konfirmasi_password'] ?? '');

    $namaLen = function_exists('mb_strlen') ? mb_strlen($namaInput, 'UTF-8') : strlen($namaInput);

    if ($namaLen < 3 || $namaLen > 100) {
        $errorMsg = 'Nama lengkap wajib diisi antara 3 hingga 100 karakter.';
    } elseif (preg_match('/^[a-zA-Z0-9_]{4,30}$/', $usernameInput) !== 1) {
        $errorMsg = 'Username harus terdiri dari 4–30 karakter (hanya huruf, angka, atau underscore).';
    } elseif ($noTelpInput !== '' && preg_match('/^[0-9+\-\s]{6,15}$/', $noTelpInput) !== 1) {
        $errorMsg = 'Nomor telepon tidak valid (gunakan 6–15 karakter angka).';
    } elseif (strlen($passwordInput) < 6) {
        $errorMsg = 'Password wajib diisi minimal 6 karakter.';
    } elseif (!hash_equals($passwordInput, $konfirmasiInput)) {
        $errorMsg = 'Konfirmasi password tidak cocok dengan password.';
    } else {
        try {
            $stmtDup = $pdo->prepare('SELECT id_user FROM users WHERE username = ? LIMIT 1');
            $stmtDup->execute([$usernameInput]);
            if ($stmtDup->fetch()) {
                $errorMsg = 'Username sudah terdaftar, silakan pilih username lain.';
            } else {
                // Hardcode role = 'peminjam' dan status = 'aktif' di sisi server (anti privilege escalation)
                $stmtInsert = $pdo->prepare(
                    "INSERT INTO users (nama_lengkap, username, password, role, no_telp, status)
                     VALUES (?, ?, ?, 'peminjam', ?, 'aktif')"
                );
                $stmtInsert->execute([
                    $namaInput,
                    $usernameInput,
                    hash('sha256', $passwordInput),
                    $noTelpInput !== '' ? $noTelpInput : null,
                ]);
                $newUserId = (int)$pdo->lastInsertId();

                try {
                    $stmtLog = $pdo->prepare(
                        'INSERT INTO log_aktivitas (id_user, aktivitas, keterangan)
                         VALUES (?, ?, ?)'
                    );
                    $stmtLog->execute([
                        $newUserId > 0 ? $newUserId : null,
                        'REGISTRASI PEMINJAM',
                        'Registrasi akun peminjam baru: ' . $namaInput . ' (@' . $usernameInput . ')',
                    ]);
                } catch (Throwable) {
                    // Log aktivitas bersifat audit; jangan batalkan registrasi yang sudah tersimpan
                }

                set_flash('success', 'Pendaftaran berhasil! Silakan masuk menggunakan akun yang baru dibuat.');
                redirect('login.php');
            }
        } catch (PDOException $e) {
            $sqlState = (string)($e->errorInfo[0] ?? $e->getCode());
            $driverCode = (int)($e->errorInfo[1] ?? 0);
            if ($sqlState === '23000' && $driverCode === 1062) {
                $errorMsg = 'Username sudah terdaftar, silakan pilih username lain.';
            } else {
                $errorMsg = handle_pdo_exception($e, 'Gagal memproses pendaftaran akun. Silakan coba lagi.');
            }
        }
    }
}

$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Akun Peminjam — Sistem Peminjaman Alat Lab RPL</title>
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
        body.register-page {
            background-color: #F2F4F2;
            color: #1E2930;
            background-image: radial-gradient(ellipse at 12% 0%, rgba(15, 118, 110, .06), transparent 34rem);
        }
        .dark body.register-page {
            background-color: #121619;
            color: #E2E7EB;
            background-image:
                radial-gradient(ellipse at 12% 0%, rgba(45, 212, 191, .06), transparent 36rem),
                radial-gradient(ellipse at 92% 18%, rgba(45, 212, 191, .025), transparent 30rem);
        }
        .font-mono { font-family: 'JetBrains Mono', ui-monospace, monospace !important; }
        body.register-page input {
            background-color: #FFFFFF !important;
            color: #1E2930 !important;
            caret-color: #0F766E;
        }
        body.register-page input::placeholder { color: #738086 !important; opacity: 1; }
        .dark body.register-page input {
            background-color: #121619 !important;
            color: #E2E7EB !important;
            caret-color: #2DD4BF;
        }
        .dark body.register-page input::placeholder { color: #6E7D88 !important; opacity: 1; }
        body.register-page input:-webkit-autofill,
        body.register-page input:-webkit-autofill:hover,
        body.register-page input:-webkit-autofill:focus,
        body.register-page input:-webkit-autofill:active {
            -webkit-text-fill-color: #1E2930 !important;
            caret-color: #0F766E;
            -webkit-box-shadow: 0 0 0 1000px #FFFFFF inset !important;
            box-shadow: 0 0 0 1000px #FFFFFF inset !important;
        }
        .dark body.register-page input:-webkit-autofill,
        .dark body.register-page input:-webkit-autofill:hover,
        .dark body.register-page input:-webkit-autofill:focus,
        .dark body.register-page input:-webkit-autofill:active {
            -webkit-text-fill-color: #E2E7EB !important;
            caret-color: #2DD4BF;
            -webkit-box-shadow: 0 0 0 1000px #121619 inset !important;
            box-shadow: 0 0 0 1000px #121619 inset !important;
        }
        body.register-page input:focus { border-color: #0F766E !important; box-shadow: 0 0 0 3px rgba(15, 118, 110, .14) !important; }
        .dark body.register-page input:focus { border-color: #2DD4BF !important; box-shadow: 0 0 0 3px rgba(45, 212, 191, .14) !important; }
    </style>
</head>
<body class="register-page min-h-screen flex flex-col justify-center py-8 px-4 sm:px-6 transition-colors duration-200">
    <!-- Toggle Tema Pojok Kanan Atas -->
    <div class="fixed top-4 right-4 z-10">
        <button type="button" id="registerThemeToggle" class="inline-flex items-center gap-2 px-3 py-2 rounded-xl border border-[#DCE3DC] dark:border-[#293239] bg-[#FAFBF9] dark:bg-[#1B2126] text-[#556268] dark:text-[#E2E7EB] shadow-sm hover:bg-[#E8ECE8] dark:hover:bg-[#21282F] text-xs font-medium transition-colors">
            <span class="relative h-4 w-4 shrink-0">
                <svg id="registerSunIcon" class="absolute inset-0 h-4 w-4 -rotate-45 scale-75 text-amber-400 opacity-0 transition-all duration-200" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
                </svg>
                <svg id="registerMoonIcon" class="absolute inset-0 h-4 w-4 rotate-0 scale-100 text-[#556268] opacity-100 transition-all duration-200 dark:text-[#94A3AE]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
                </svg>
            </span>
            <span id="registerThemeText">Mode Gelap</span>
        </button>
    </div>

    <div class="max-w-6xl w-full mx-auto grid grid-cols-1 lg:grid-cols-2 gap-5 lg:gap-0 items-stretch">
        <!-- Panel Kiri: Branding & Informasi Peminjam -->
        <section class="relative overflow-hidden rounded-3xl lg:rounded-r-none bg-[#0F766E] dark:bg-[#1B2126] p-7 sm:p-10 lg:p-12 text-[#F4FAFA] shadow-xl shadow-slate-900/10">
            <div class="absolute -right-20 -top-20 h-72 w-72 rounded-full bg-teal-300/10 blur-3xl"></div>
            <div class="absolute -bottom-28 -left-20 h-72 w-72 rounded-full bg-emerald-300/10 blur-3xl"></div>
            <div class="relative flex h-full flex-col">
                <div class="inline-flex w-fit items-center gap-2 rounded-full border border-white/25 bg-white/15 px-3 py-1.5 text-[11px] font-semibold tracking-wide text-white backdrop-blur">
                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-300"></span>
                    PENDAFTARAN AKUN PEMINJAM
                </div>

                <div class="mt-10 flex h-14 w-14 items-center justify-center rounded-2xl border border-white/25 bg-white/15 text-white shadow-lg backdrop-blur">
                    <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z" />
                    </svg>
                </div>

                <h1 class="mt-6 max-w-lg text-3xl font-extrabold leading-tight tracking-tight text-white sm:text-4xl">
                    Lab RPL — SMK PGRI 2 Ponorogo
                </h1>
                <p class="mt-4 max-w-md text-sm leading-6 text-teal-50/90 dark:text-[#94A3AE]">
                    Daftarkan akun peminjam Anda untuk mengajukan peminjaman perangkat praktik laboratorium secara tertib dan transparan.
                </p>

                <div class="mt-8 space-y-3">
                    <div class="rounded-2xl border border-white/20 bg-white/[.12] p-4 text-white backdrop-blur">
                        <div class="flex items-start gap-3">
                            <div class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-emerald-400/20 text-emerald-200">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h10" /></svg>
                            </div>
                            <div>
                                <div class="text-xs font-bold">Akses Katalog Real-Time</div>
                                <div class="mt-0.5 text-xs text-teal-50/85 dark:text-[#B5C0C7]">Pantau stok tersedia dan status pengajuan langsung dari dashboard Anda.</div>
                            </div>
                        </div>
                    </div>

                    <div class="rounded-2xl border border-white/20 bg-white/[.12] p-4 text-white backdrop-blur">
                        <div class="flex items-start gap-3">
                            <div class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-sky-400/20 text-sky-200">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                            </div>
                            <div>
                                <div class="text-xs font-bold">Kuota Maksimal 3 Transaksi Aktif</div>
                                <div class="mt-0.5 text-xs text-teal-50/85 dark:text-[#B5C0C7]">Setiap peminjam dapat memiliki maksimal 3 pengajuan/pinjaman aktif secara bersamaan.</div>
                            </div>
                        </div>
                    </div>

                    <div class="rounded-2xl border border-white/20 bg-white/[.12] p-4 text-white backdrop-blur">
                        <div class="flex items-start gap-3">
                            <div class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-amber-400/20 text-amber-200">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                            </div>
                            <div>
                                <div class="text-xs font-bold">Denda Keterlambatan Rp 2.000 / Hari / Unit</div>
                                <div class="mt-0.5 text-xs text-teal-50/85 dark:text-[#B5C0C7]">Kembalikan alat tepat waktu sesuai rencana agar terhindar dari denda keterlambatan.</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mt-auto pt-10 text-xs text-teal-50/80 dark:text-[#94A3AE]">
                    <div class="font-semibold text-white">SMK PGRI 2 Ponorogo</div>
                    <div class="mt-1">Sistem Peminjaman Alat Laboratorium RPL</div>
                </div>
            </div>
        </section>

        <!-- Panel Kanan: Form Registrasi -->
        <div class="rounded-3xl border border-[#DCE3DC] bg-[#FAFBF9] p-6 shadow-xl shadow-slate-900/5 dark:border-[#293239] dark:bg-[#1B2126] sm:p-8 lg:rounded-l-none lg:rounded-r-3xl lg:p-10 flex flex-col justify-center">
            <div class="mb-6">
                <p class="text-xs font-bold uppercase tracking-[.16em] text-[#0F766E] dark:text-[#2DD4BF]">Registrasi Akun Baru</p>
                <h2 class="mt-2 text-2xl font-extrabold tracking-tight text-[#1E2930] dark:text-[#E2E7EB]">Buat akun peminjam</h2>
                <p class="mt-1 text-sm text-[#556268] dark:text-[#94A3AE]">Lengkapi data diri Anda untuk mulai meminjam alat laboratorium.</p>
            </div>

            <?php if ($flash !== null):
                $fType = $flash['type'] ?? 'info';
                $fStyles = match ($fType) {
                    'success' => 'bg-emerald-50 border-emerald-200 text-emerald-800 dark:bg-emerald-950/50 dark:border-emerald-800 dark:text-emerald-200',
                    'error' => 'bg-rose-50 border-rose-200 text-rose-800 dark:bg-rose-950/50 dark:border-rose-800 dark:text-rose-200',
                    default => 'bg-sky-50 border-sky-200 text-sky-800 dark:bg-sky-950/50 dark:border-sky-800 dark:text-sky-200',
                };
            ?>
                <div class="mb-4 flex items-center gap-2.5 rounded-xl border border-l-4 px-4 py-3 text-sm font-medium shadow-sm <?= $fStyles ?>" role="alert">
                    <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full border border-current text-xs font-bold" aria-hidden="true">i</span>
                    <span><?= e($flash['message'] ?? '') ?></span>
                </div>
            <?php endif; ?>

            <?php if ($errorMsg !== ''): ?>
                <div class="mb-4 flex items-center gap-2.5 rounded-xl border border-l-4 border-rose-200 border-l-rose-500 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800 shadow-sm dark:border-rose-800 dark:bg-rose-950/50 dark:text-rose-200" role="alert">
                    <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full border border-current text-xs font-bold" aria-hidden="true">!</span>
                    <span><?= e($errorMsg) ?></span>
                </div>
            <?php endif; ?>

            <form id="registerForm" method="POST" action="<?= e(url('register.php')) ?>" class="space-y-4">
                <?= csrf_field() ?>

                <div>
                    <label for="nama_lengkap" class="block text-sm font-semibold text-[#1E2930] dark:text-[#E2E7EB] mb-1.5">Nama Lengkap *</label>
                    <input
                        type="text"
                        id="nama_lengkap"
                        name="nama_lengkap"
                        value="<?= e($namaInput) ?>"
                        required
                        minlength="3"
                        maxlength="100"
                        autofocus
                        autocomplete="name"
                        placeholder="Masukkan nama lengkap Anda"
                        class="w-full rounded-xl border border-[#DCE3DC] bg-white px-3.5 py-2.5 text-sm text-[#1E2930] placeholder:text-[#738086] focus:outline-none dark:border-[#293239] dark:bg-[#121619] dark:text-[#E2E7EB] dark:placeholder:text-[#6E7D88]"
                    >
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="username" class="block text-sm font-semibold text-[#1E2930] dark:text-[#E2E7EB] mb-1.5">Username *</label>
                        <input
                            type="text"
                            id="username"
                            name="username"
                            value="<?= e($usernameInput) ?>"
                            required
                            minlength="4"
                            maxlength="30"
                            pattern="[a-zA-Z0-9_]{4,30}"
                            autocomplete="username"
                            placeholder="cth: budi_rpl1"
                            class="w-full rounded-xl border border-[#DCE3DC] bg-white px-3.5 py-2.5 text-sm font-mono text-[#1E2930] placeholder:text-[#738086] focus:outline-none dark:border-[#293239] dark:bg-[#121619] dark:text-[#E2E7EB] dark:placeholder:text-[#6E7D88]"
                        >
                        <p class="mt-1 text-[11px] text-[#738086] dark:text-[#94A3AE]">Huruf, angka, atau underscore, 4–30 karakter.</p>
                    </div>

                    <div>
                        <label for="no_telp" class="block text-sm font-semibold text-[#1E2930] dark:text-[#E2E7EB] mb-1.5">No. Telepon <span class="font-normal text-[#738086]">(Opsional)</span></label>
                        <input
                            type="text"
                            id="no_telp"
                            name="no_telp"
                            value="<?= e($noTelpInput) ?>"
                            maxlength="15"
                            autocomplete="tel"
                            placeholder="cth: 081234567890"
                            class="w-full rounded-xl border border-[#DCE3DC] bg-white px-3.5 py-2.5 text-sm text-[#1E2930] placeholder:text-[#738086] focus:outline-none dark:border-[#293239] dark:bg-[#121619] dark:text-[#E2E7EB] dark:placeholder:text-[#6E7D88]"
                        >
                    </div>
                </div>

                <div>
                    <label for="password" class="block text-sm font-semibold text-[#1E2930] dark:text-[#E2E7EB] mb-1.5">Password *</label>
                    <div class="relative">
                        <input
                            type="password"
                            id="password"
                            name="password"
                            required
                            minlength="6"
                            autocomplete="new-password"
                            placeholder="Minimal 6 karakter"
                            class="w-full rounded-xl border border-[#DCE3DC] bg-white py-2.5 pl-3.5 pr-24 text-sm text-[#1E2930] placeholder:text-[#738086] focus:outline-none dark:border-[#293239] dark:bg-[#121619] dark:text-[#E2E7EB] dark:placeholder:text-[#6E7D88]"
                        >
                        <button type="button" data-toggle-pass="password" class="toggle-pass-btn absolute inset-y-0 right-2 my-auto rounded-lg px-2.5 py-1 text-xs font-semibold text-[#556268] transition hover:bg-[#E8ECE8] hover:text-[#0F766E] dark:text-[#94A3AE] dark:hover:bg-[#21282F] dark:hover:text-[#2DD4BF]" aria-label="Tampilkan password" aria-pressed="false">
                            Lihat
                        </button>
                    </div>
                </div>

                <div>
                    <label for="konfirmasi_password" class="block text-sm font-semibold text-[#1E2930] dark:text-[#E2E7EB] mb-1.5">Konfirmasi Password *</label>
                    <div class="relative">
                        <input
                            type="password"
                            id="konfirmasi_password"
                            name="konfirmasi_password"
                            required
                            minlength="6"
                            autocomplete="new-password"
                            placeholder="Ulangi password Anda"
                            class="w-full rounded-xl border border-[#DCE3DC] bg-white py-2.5 pl-3.5 pr-24 text-sm text-[#1E2930] placeholder:text-[#738086] focus:outline-none dark:border-[#293239] dark:bg-[#121619] dark:text-[#E2E7EB] dark:placeholder:text-[#6E7D88]"
                        >
                        <button type="button" data-toggle-pass="konfirmasi_password" class="toggle-pass-btn absolute inset-y-0 right-2 my-auto rounded-lg px-2.5 py-1 text-xs font-semibold text-[#556268] transition hover:bg-[#E8ECE8] hover:text-[#0F766E] dark:text-[#94A3AE] dark:hover:bg-[#21282F] dark:hover:text-[#2DD4BF]" aria-label="Tampilkan konfirmasi password" aria-pressed="false">
                            Lihat
                        </button>
                    </div>
                    <p id="passwordMatchStatus" class="mt-1.5 hidden text-xs font-medium" role="status"></p>
                </div>

                <button type="submit" id="registerSubmitBtn" class="mt-2 w-full rounded-xl bg-[#0F766E] hover:bg-[#115E59] dark:bg-[#0D9488] dark:hover:bg-[#0F766E] px-4 py-3 text-sm font-bold text-[#F4FAFA] shadow-lg shadow-[#0F766E]/20 transition hover:-translate-y-0.5 focus:outline-none focus:ring-4 focus:ring-[#0F766E]/25">
                    Daftar Akun Peminjam
                </button>
            </form>

            <p class="mt-5 text-center text-sm text-[#556268] dark:text-[#94A3AE]">
                Sudah punya akun?
                <a href="<?= e(url('login.php')) ?>" class="font-bold text-[#0F766E] hover:underline dark:text-[#2DD4BF]">Masuk di sini</a>
            </p>
        </div>
    </div>

    <script>
        (function () {
            // Show / Hide Password
            document.querySelectorAll('.toggle-pass-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var targetId = btn.getAttribute('data-toggle-pass');
                    var input = targetId ? document.getElementById(targetId) : null;
                    if (!input) return;
                    var show = input.type === 'password';
                    input.type = show ? 'text' : 'password';
                    btn.textContent = show ? 'Sembunyikan' : 'Lihat';
                    btn.setAttribute('aria-pressed', show ? 'true' : 'false');
                });
            });

            // Pencocokan Password & Konfirmasi Password Real-Time
            var pass = document.getElementById('password');
            var confirmPass = document.getElementById('konfirmasi_password');
            var statusEl = document.getElementById('passwordMatchStatus');
            var regForm = document.getElementById('registerForm');

            function updatePasswordMatch() {
                if (!pass || !confirmPass || !statusEl) return true;
                var pVal = pass.value;
                var cVal = confirmPass.value;
                if (cVal === '') {
                    statusEl.textContent = '';
                    statusEl.className = 'mt-1.5 hidden text-xs font-medium';
                    return true;
                }
                if (pVal === cVal) {
                    statusEl.textContent = 'Password dan konfirmasi password cocok.';
                    statusEl.className = 'mt-1.5 text-xs font-medium text-emerald-600 dark:text-emerald-400';
                    return true;
                }
                statusEl.textContent = 'Konfirmasi password belum cocok dengan password.';
                statusEl.className = 'mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400';
                return false;
            }

            if (pass && confirmPass) {
                pass.addEventListener('input', updatePasswordMatch);
                confirmPass.addEventListener('input', updatePasswordMatch);
            }

            if (regForm) {
                regForm.addEventListener('submit', function (ev) {
                    if (pass && confirmPass && confirmPass.value !== '' && pass.value !== confirmPass.value) {
                        ev.preventDefault();
                        updatePasswordMatch();
                        confirmPass.focus();
                    }
                });
            }

            // Toggle Mode Siang / Malam
            var themeBtn = document.getElementById('registerThemeToggle');
            var sun = document.getElementById('registerSunIcon');
            var moon = document.getElementById('registerMoonIcon');
            var text = document.getElementById('registerThemeText');

            function syncTheme() {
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
            syncTheme();

            if (themeBtn) {
                themeBtn.addEventListener('click', function () {
                    var isDark = document.documentElement.classList.toggle('dark');
                    try { localStorage.setItem('lab_rpl_theme', isDark ? 'dark' : 'light'); } catch (e) {}
                    syncTheme();
                });
            }
        })();
    </script>
</body>
</html>
