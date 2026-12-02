<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role(['admin']);
$pdo = get_pdo();

// Statistik inventaris dari view v_inventaris_alat
$invStats = $pdo->query(
    'SELECT
        COUNT(*) AS jenis_alat,
        COALESCE(SUM(total_aset), 0) AS total_aset,
        COALESCE(SUM(sedang_dipinjam), 0) AS sedang_dipinjam,
        COALESCE(SUM(stok_tersedia), 0) AS stok_tersedia
     FROM v_inventaris_alat'
)->fetch() ?: ['jenis_alat' => 0, 'total_aset' => 0, 'sedang_dipinjam' => 0, 'stok_tersedia' => 0];

// Statistik peminjaman & keterlambatan
$loanStats = $pdo->query(
    "SELECT
        SUM(CASE WHEN status = 'menunggu' THEN 1 ELSE 0 END) AS menunggu,
        SUM(CASE WHEN status = 'disetujui' THEN 1 ELSE 0 END) AS disetujui,
        SUM(CASE WHEN status = 'disetujui' AND tgl_kembali_rencana < CURDATE() THEN 1 ELSE 0 END) AS terlambat
     FROM peminjaman"
)->fetch() ?: ['menunggu' => 0, 'disetujui' => 0, 'terlambat' => 0];

// Total denda terkumpul
$totalDenda = (float)($pdo->query('SELECT COALESCE(SUM(denda), 0) FROM pengembalian')->fetchColumn() ?: 0);

// Daftar peminjaman terlambat aktif
$overdueRows = $pdo->query(
    "SELECT
        p.id_peminjaman,
        u.nama_lengkap AS peminjam,
        a.nama_alat,
        p.jumlah,
        p.tgl_kembali_rencana,
        DATEDIFF(CURDATE(), p.tgl_kembali_rencana) AS hari_terlambat,
        fn_hitung_denda(p.tgl_kembali_rencana, CURDATE(), p.jumlah) AS estimasi_denda
     FROM peminjaman p
     JOIN users u ON p.id_user = u.id_user
     JOIN alat a ON p.id_alat = a.id_alat
     WHERE p.status = 'disetujui'
       AND p.tgl_kembali_rencana < CURDATE()
     ORDER BY p.tgl_kembali_rencana ASC
     LIMIT 5"
)->fetchAll();

// 10 Log aktivitas terbaru
$latestLogs = $pdo->query(
    'SELECT l.id_log, l.aktivitas, l.keterangan, l.waktu, u.nama_lengkap, u.username
     FROM log_aktivitas l
     LEFT JOIN users u ON l.id_user = u.id_user
     ORDER BY l.waktu DESC, l.id_log DESC
     LIMIT 10'
)->fetchAll();

$pageTitle = 'Dashboard Admin';
$pageSubtitle = 'Ringkasan inventaris, peminjaman, denda, dan aktivitas sistem';
$activeMenu = 'dashboard';

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Kartu Statistik Utama -->
<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4 mb-6">
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-5 shadow-2xs h-full flex flex-col justify-between">
        <div class="flex items-center justify-between">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Jenis Alat</span>
            <span class="w-9 h-9 rounded-xl bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 3v2m6-2v2M9 19v2m6-2v2M5 9H3m2 6H3m18-6h-2m2 6h-2M7 19h10a2 2 0 002-2V7a2 2 0 00-2-2H7a2 2 0 00-2 2v10a2 2 0 002 2zM9 9h6v6H9V9z" /></svg>
            </span>
        </div>
        <div class="mt-3 text-2xl font-bold tabular-nums text-slate-900 dark:text-white"><?= (int)$invStats['jenis_alat'] ?> Jenis</div>
        <div class="mt-1 text-xs text-slate-500 dark:text-slate-400">Stok tersedia di lab: <strong class="text-slate-700 dark:text-slate-200"><?= (int)$invStats['stok_tersedia'] ?> unit</strong></div>
    </div>

    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-5 shadow-2xs h-full flex flex-col justify-between">
        <div class="flex items-center justify-between">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Total Aset</span>
            <span class="w-9 h-9 rounded-xl bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" /></svg>
            </span>
        </div>
        <div class="mt-3 text-2xl font-bold tabular-nums text-slate-900 dark:text-white"><?= (int)$invStats['total_aset'] ?> Unit</div>
        <div class="mt-1 text-xs text-slate-500 dark:text-slate-400">Tersedia + sedang dipinjam</div>
    </div>

    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-5 shadow-2xs h-full flex flex-col justify-between">
        <div class="flex items-center justify-between">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Sedang Dipinjam</span>
            <span class="w-9 h-9 rounded-xl bg-blue-50 dark:bg-blue-950/60 text-blue-600 dark:text-blue-400 flex items-center justify-center">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" /></svg>
            </span>
        </div>
        <div class="mt-3 text-2xl font-bold tabular-nums text-blue-600 dark:text-blue-400"><?= (int)$invStats['sedang_dipinjam'] ?> Unit</div>
        <div class="mt-1 text-xs text-slate-500 dark:text-slate-400">Dalam <?= (int)$loanStats['disetujui'] ?> transaksi aktif</div>
    </div>

    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-5 shadow-2xs h-full flex flex-col justify-between">
        <div class="flex items-center justify-between">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Pengajuan Menunggu</span>
            <span class="w-9 h-9 rounded-xl bg-amber-50 dark:bg-amber-950/60 text-amber-600 dark:text-amber-400 flex items-center justify-center">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
            </span>
        </div>
        <div class="mt-3 text-2xl font-bold tabular-nums text-amber-600 dark:text-amber-400"><?= (int)$loanStats['menunggu'] ?></div>
        <div class="mt-1 text-xs text-slate-500 dark:text-slate-400">Menunggu persetujuan petugas</div>
    </div>

    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-5 shadow-2xs h-full flex flex-col justify-between">
        <div class="flex items-center justify-between">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Peminjaman Terlambat</span>
            <span class="w-9 h-9 rounded-xl bg-rose-50 dark:bg-rose-950/60 text-rose-600 dark:text-rose-400 flex items-center justify-center">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" /></svg>
            </span>
        </div>
        <div class="mt-3 text-2xl font-bold tabular-nums text-rose-600 dark:text-rose-400"><?= (int)$loanStats['terlambat'] ?></div>
        <div class="mt-1 text-xs text-slate-500 dark:text-slate-400">Melewati tanggal rencana kembali</div>
    </div>

    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-5 shadow-2xs h-full flex flex-col justify-between">
        <div class="flex items-center justify-between">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Total Denda Terkumpul</span>
            <span class="w-9 h-9 rounded-xl bg-purple-50 dark:bg-purple-950/60 text-purple-600 dark:text-purple-400 flex items-center justify-center">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
            </span>
        </div>
        <div class="mt-3 font-mono text-2xl font-bold tabular-nums text-slate-900 dark:text-white"><?= e(format_rupiah($totalDenda)) ?></div>
        <div class="mt-1 text-xs text-slate-500 dark:text-slate-400">Akumulasi denda pengembalian</div>
    </div>
</div>

<!-- Seksi Bawah: Keterlambatan & 10 Log Terbaru -->
<div class="grid grid-cols-1 xl:grid-cols-12 gap-5">
    <!-- Log Aktivitas Terbaru -->
    <div class="xl:col-span-8 bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xs overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-bold text-slate-900 dark:text-white">10 Log Aktivitas Terbaru</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400">Dicatat otomatis oleh trigger database</p>
            </div>
            <a href="<?= e(url('admin/log_aktivitas.php')) ?>" class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">Lihat Semua</a>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-800 text-sm">
                <thead class="bg-slate-50 dark:bg-slate-800/70">
                    <tr>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold text-slate-500 dark:text-slate-400">Waktu</th>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold text-slate-500 dark:text-slate-400">Aktor</th>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold text-slate-500 dark:text-slate-400">Aktivitas & Keterangan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                    <?php if (!$latestLogs): ?>
                        <tr>
                            <td colspan="3" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">
                                <span class="mx-auto mb-2 flex h-10 w-10 items-center justify-center rounded-full bg-slate-100 text-slate-400 dark:bg-slate-800">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                </span>
                                Belum ada log aktivitas. Aktivitas sistem akan muncul di sini.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($latestLogs as $log):
                            $activity = strtoupper((string)$log['aktivitas']);
                            $activityBadge = match (true) {
                                str_contains($activity, 'BACKUP'), str_contains($activity, 'RESTORE') => 'bg-teal-100/75 text-teal-800 border border-teal-200 dark:bg-teal-500/15 dark:text-teal-300 dark:border-teal-500/25',
                                str_contains($activity, 'PENGAJUAN') => 'bg-amber-100/80 text-amber-800 border border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/25',
                                str_contains($activity, 'DISETUJUI'), str_contains($activity, 'DIKEMBALIKAN') => 'bg-emerald-100/75 text-emerald-800 border border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/25',
                                str_contains($activity, 'DITOLAK') => 'bg-rose-100/80 text-rose-700 border border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/25',
                                default => 'bg-slate-100 text-slate-700 border border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
                            };
                        ?>
                            <tr class="hover:bg-[#E8ECE8]/50 dark:hover:bg-[#21282F]/70">
                                <td class="px-4 py-3 text-xs font-mono text-slate-500 dark:text-slate-400 whitespace-nowrap"><?= e(format_datetime($log['waktu'])) ?></td>
                                <td class="px-4 py-3 text-xs font-medium text-slate-800 dark:text-slate-200 whitespace-nowrap">
                                    <?= e($log['nama_lengkap'] ?? 'Sistem') ?>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="inline-block px-2 py-0.5 rounded-md text-[11px] font-semibold mb-1 <?= $activityBadge ?>">
                                        <?= e($log['aktivitas']) ?>
                                    </span>
                                    <div class="text-xs text-slate-600 dark:text-slate-300"><?= e($log['keterangan'] ?? '-') ?></div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Peminjaman Terlambat & Akses Cepat -->
    <div class="xl:col-span-4 space-y-5">
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xs overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
                <div>
                    <h2 class="text-base font-bold text-slate-900 dark:text-white">Peminjaman Terlambat</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Estimasi denda Rp 2.000/hari/unit</p>
                </div>
                <a href="<?= e(url('admin/laporan.php?status=disetujui')) ?>" class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">Laporan</a>
            </div>
            <div class="divide-y divide-slate-200 dark:divide-slate-800">
                <?php if (!$overdueRows): ?>
                    <div class="px-5 py-10 text-center text-sm text-slate-500 dark:text-slate-400">
                        <span class="mx-auto mb-2 flex h-10 w-10 items-center justify-center rounded-full bg-emerald-50 text-emerald-500 dark:bg-emerald-950/50">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                        </span>
                        Tidak ada peminjaman yang terlambat saat ini.
                    </div>
                <?php else: ?>
                    <?php foreach ($overdueRows as $ov): ?>
                        <div class="px-5 py-3.5 flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <div class="text-sm font-semibold text-slate-900 dark:text-white truncate"><?= e($ov['peminjam']) ?></div>
                                <div class="text-xs text-slate-500 dark:text-slate-400 truncate">
                                    <?= e($ov['nama_alat']) ?> (<?= (int)$ov['jumlah'] ?> unit) · Jatuh tempo <?= e(format_tanggal($ov['tgl_kembali_rencana'])) ?>
                                </div>
                            </div>
                            <div class="text-right shrink-0">
                                <div class="text-xs font-bold text-rose-600 dark:text-rose-400">+<?= (int)$ov['hari_terlambat'] ?> hari</div>
                                <div class="font-mono text-xs font-semibold text-slate-700 dark:text-slate-300"><?= e(format_rupiah($ov['estimasi_denda'])) ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-5 shadow-2xs">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white mb-3">Akses Cepat Administrasi</h2>
            <div class="grid grid-cols-2 gap-3">
                <a href="<?= e(url('admin/alat.php')) ?>" class="group rounded-xl border border-[#DCE3DC] p-3.5 text-sm font-semibold text-[#1E2930] transition-all hover:border-[#0F766E] hover:bg-[#F1F7F5] dark:border-[#293239] dark:text-[#E2E7EB] dark:hover:border-[#2DD4BF] dark:hover:bg-[#21282F]">
                    <span class="mb-2 flex h-9 w-9 items-center justify-center rounded-lg bg-[#0F766E]/10 text-[#0F766E] dark:bg-[#0D9488]/15 dark:text-[#2DD4BF]">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 3v2m6-2v2M9 19v2m6-2v2M5 9H3m2 6H3m18-6h-2m2 6h-2M7 19h10a2 2 0 002-2V7a2 2 0 00-2-2H7a2 2 0 00-2 2v10a2 2 0 002 2zM9 9h6v6H9V9z" /></svg>
                    </span>
                    Kelola Alat
                </a>
                <a href="<?= e(url('admin/users.php')) ?>" class="group rounded-xl border border-[#DCE3DC] p-3.5 text-sm font-semibold text-[#1E2930] transition-all hover:border-[#0F766E] hover:bg-[#F1F7F5] dark:border-[#293239] dark:text-[#E2E7EB] dark:hover:border-[#2DD4BF] dark:hover:bg-[#21282F]">
                    <span class="mb-2 flex h-9 w-9 items-center justify-center rounded-lg bg-[#0F766E]/10 text-[#0F766E] dark:bg-[#0D9488]/15 dark:text-[#2DD4BF]">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2m16-13a4 4 0 11-8 0 4 4 0 018 0zm6 13v-2a4 4 0 00-3-3.87M18 3.13a4 4 0 010 7.75" /></svg>
                    </span>
                    Kelola Users
                </a>
                <a href="<?= e(url('admin/kategori.php')) ?>" class="group rounded-xl border border-[#DCE3DC] p-3.5 text-sm font-semibold text-[#1E2930] transition-all hover:border-[#0F766E] hover:bg-[#F1F7F5] dark:border-[#293239] dark:text-[#E2E7EB] dark:hover:border-[#2DD4BF] dark:hover:bg-[#21282F]">
                    <span class="mb-2 flex h-9 w-9 items-center justify-center rounded-lg bg-[#0F766E]/10 text-[#0F766E] dark:bg-[#0D9488]/15 dark:text-[#2DD4BF]">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 7h.01M7 3h5l9 9-9 9-9-9V7a4 4 0 014-4z" /></svg>
                    </span>
                    Kelola Kategori
                </a>
                <a href="<?= e(url('admin/laporan.php')) ?>" class="group rounded-xl border border-[#DCE3DC] p-3.5 text-sm font-semibold text-[#1E2930] transition-all hover:border-[#0F766E] hover:bg-[#F1F7F5] dark:border-[#293239] dark:text-[#E2E7EB] dark:hover:border-[#2DD4BF] dark:hover:bg-[#21282F]">
                    <span class="mb-2 flex h-9 w-9 items-center justify-center rounded-lg bg-[#0F766E]/10 text-[#0F766E] dark:bg-[#0D9488]/15 dark:text-[#2DD4BF]">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 3h7l5 5v13H7a2 2 0 01-2-2V5a2 2 0 012-2zm7 0v5h5m-9 5h5m-5 4h5" /></svg>
                    </span>
                    Cetak Laporan
                </a>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
