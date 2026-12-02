<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role(['petugas', 'admin']);
$pdo = get_pdo();

$stats = $pdo->query(
    "SELECT
        SUM(CASE WHEN status = 'menunggu' THEN 1 ELSE 0 END) AS menunggu,
        SUM(CASE WHEN status = 'disetujui' THEN 1 ELSE 0 END) AS disetujui,
        SUM(CASE WHEN status = 'disetujui' AND tgl_kembali_rencana < CURDATE() THEN 1 ELSE 0 END) AS terlambat,
        SUM(CASE WHEN status = 'dikembalikan' THEN 1 ELSE 0 END) AS dikembalikan
     FROM peminjaman"
)->fetch() ?: ['menunggu' => 0, 'disetujui' => 0, 'terlambat' => 0, 'dikembalikan' => 0];

// Daftar peminjaman terlambat beserta estimasi denda dari fn_hitung_denda
$overdueList = $pdo->query(
    "SELECT
        p.id_peminjaman,
        u.nama_lengkap AS peminjam,
        u.no_telp,
        a.kode_alat,
        a.nama_alat,
        p.jumlah,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        DATEDIFF(CURDATE(), p.tgl_kembali_rencana) AS hari_terlambat,
        fn_hitung_denda(p.tgl_kembali_rencana, CURDATE(), p.jumlah) AS estimasi_denda
     FROM peminjaman p
     JOIN users u ON p.id_user = u.id_user
     JOIN alat a ON p.id_alat = a.id_alat
     WHERE p.status = 'disetujui'
       AND p.tgl_kembali_rencana < CURDATE()
     ORDER BY p.tgl_kembali_rencana ASC"
)->fetchAll();

// Antrean persetujuan terbaru
$pendingPreview = $pdo->query(
    "SELECT p.id_peminjaman, u.nama_lengkap AS peminjam, a.nama_alat, p.jumlah, p.tgl_pengajuan, a.stok
     FROM peminjaman p
     JOIN users u ON p.id_user = u.id_user
     JOIN alat a ON p.id_alat = a.id_alat
     WHERE p.status = 'menunggu'
     ORDER BY p.tgl_pengajuan ASC, p.id_peminjaman ASC
     LIMIT 5"
)->fetchAll();

$pageTitle = 'Dashboard Petugas';
$pageSubtitle = 'Pantau antrean persetujuan, peminjaman aktif, dan keterlambatan pengembalian';
$activeMenu = 'dashboard';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <a href="<?= e(url('petugas/persetujuan.php')) ?>" class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-5 shadow-2xs transition-all hover:-translate-y-0.5 hover:border-amber-400 dark:hover:border-amber-600">
        <div class="flex items-start justify-between gap-2"><div class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Pengajuan Menunggu</div><span class="flex h-9 w-9 items-center justify-center rounded-xl bg-amber-50 text-amber-600 dark:bg-amber-950/60 dark:text-amber-400"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg></span></div>
        <div class="mt-2 text-3xl font-bold text-amber-600 dark:text-amber-400"><?= (int)$stats['menunggu'] ?></div>
        <div class="mt-1 text-xs text-slate-500 dark:text-slate-400">Perlu persetujuan Anda &rarr;</div>
    </a>

    <a href="<?= e(url('petugas/pengembalian.php')) ?>" class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-5 shadow-2xs transition-all hover:-translate-y-0.5 hover:border-sky-400 dark:hover:border-sky-600">
        <div class="flex items-start justify-between gap-2"><div class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Pinjaman Aktif</div><span class="flex h-9 w-9 items-center justify-center rounded-xl bg-sky-50 text-sky-600 dark:bg-sky-950/60 dark:text-sky-400"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4M4 17h12m0 0l-4-4m4 4l-4 4" /></svg></span></div>
        <div class="mt-2 text-3xl font-bold text-blue-600 dark:text-blue-400"><?= (int)$stats['disetujui'] ?></div>
        <div class="mt-1 text-xs text-slate-500 dark:text-slate-400">Sedang dipinjam siswa &rarr;</div>
    </a>

    <a href="<?= e(url('petugas/pengembalian.php')) ?>" class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-5 shadow-2xs transition-all hover:-translate-y-0.5 hover:border-rose-400 dark:hover:border-rose-600">
        <div class="flex items-start justify-between gap-2"><div class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Terlambat Kembali</div><span class="flex h-9 w-9 items-center justify-center rounded-xl bg-rose-50 text-rose-600 dark:bg-rose-950/60 dark:text-rose-400"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" /></svg></span></div>
        <div class="mt-2 text-3xl font-bold text-rose-600 dark:text-rose-400"><?= (int)$stats['terlambat'] ?></div>
        <div class="mt-1 text-xs text-slate-500 dark:text-slate-400">Melewati jatuh tempo</div>
    </a>

    <a href="<?= e(url('petugas/laporan.php?status=dikembalikan')) ?>" class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-5 shadow-2xs transition-all hover:-translate-y-0.5 hover:border-emerald-400 dark:hover:border-emerald-600">
        <div class="flex items-start justify-between gap-2"><div class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Selesai Dikembalikan</div><span class="flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600 dark:bg-emerald-950/60 dark:text-emerald-400"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg></span></div>
        <div class="mt-2 text-3xl font-bold text-emerald-600 dark:text-emerald-400"><?= (int)$stats['dikembalikan'] ?></div>
        <div class="mt-1 text-xs text-slate-500 dark:text-slate-400">Lihat riwayat laporan &rarr;</div>
    </a>
</div>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <!-- Daftar Peminjaman Terlambat -->
    <div class="lg:col-span-7 bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xs overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-bold text-slate-900 dark:text-white">Daftar Peminjaman Terlambat</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400">Dihitung otomatis melalui fungsi fn_hitung_denda()</p>
            </div>
            <a href="<?= e(url('petugas/pengembalian.php')) ?>" class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">Proses Pengembalian</a>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-800 text-sm">
                <thead class="bg-slate-50 dark:bg-slate-800/70">
                    <tr>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold text-slate-500 dark:text-slate-400">Peminjam</th>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold text-slate-500 dark:text-slate-400">Alat</th>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold text-slate-500 dark:text-slate-400">Jatuh Tempo</th>
                        <th class="px-4 py-2.5 text-right text-xs font-semibold text-slate-500 dark:text-slate-400">Estimasi Denda</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                    <?php if (!$overdueList): ?>
                        <tr>
                            <td colspan="4" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">
                                <span class="mx-auto mb-2 flex h-10 w-10 items-center justify-center rounded-full bg-emerald-50 text-emerald-500 dark:bg-emerald-950/50">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                </span>
                                Tidak ada peminjaman yang terlambat saat ini.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($overdueList as $ov): ?>
                            <tr class="hover:bg-rose-50/40 dark:hover:bg-rose-950/20">
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-slate-900 dark:text-white"><?= e($ov['peminjam']) ?></div>
                                    <div class="text-xs text-slate-500 dark:text-slate-400"><?= e($ov['no_telp'] ?: '-') ?></div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-900 dark:text-white"><?= e($ov['nama_alat']) ?></div>
                                    <div class="text-xs text-slate-500 dark:text-slate-400"><?= e($ov['kode_alat']) ?> · <?= (int)$ov['jumlah'] ?> unit</div>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <div class="text-xs font-medium text-slate-700 dark:text-slate-300"><?= e(format_tanggal($ov['tgl_kembali_rencana'])) ?></div>
                                    <span class="inline-block mt-0.5 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-rose-100 text-rose-700 dark:bg-rose-900/50 dark:text-rose-300">
                                        Terlambat <?= (int)$ov['hari_terlambat'] ?> hari
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right font-mono font-bold text-rose-600 dark:text-rose-400 whitespace-nowrap">
                                    <?= e(format_rupiah($ov['estimasi_denda'])) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Antrean Persetujuan -->
    <div class="lg:col-span-5 bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xs overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-bold text-slate-900 dark:text-white">Antrean Persetujuan</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400">Pengajuan terbaru berstatus menunggu</p>
            </div>
            <a href="<?= e(url('petugas/persetujuan.php')) ?>" class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">Kelola Semua</a>
        </div>
        <div class="divide-y divide-slate-200 dark:divide-slate-800">
            <?php if (!$pendingPreview): ?>
                <div class="px-5 py-10 text-center text-sm text-slate-500 dark:text-slate-400">
                    <span class="mx-auto mb-2 flex h-10 w-10 items-center justify-center rounded-full bg-indigo-50 text-indigo-500 dark:bg-indigo-950/50">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                    </span>
                    Semua pengajuan sudah diproses.
                </div>
            <?php else: ?>
                <?php foreach ($pendingPreview as $pend): ?>
                    <div class="px-5 py-3.5 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <div class="text-sm font-semibold text-slate-900 dark:text-white truncate"><?= e($pend['peminjam']) ?></div>
                            <div class="text-xs text-slate-500 dark:text-slate-400 truncate">
                                <?= e($pend['nama_alat']) ?> · <strong><?= (int)$pend['jumlah'] ?> unit</strong> (Stok: <?= (int)$pend['stok'] ?>)
                            </div>
                        </div>
                        <a href="<?= e(url('petugas/persetujuan.php')) ?>" class="px-3 py-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300 text-xs font-semibold shrink-0">
                            Tinjau
                        </a>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
