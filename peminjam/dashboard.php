<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role(['peminjam']);
$pdo = get_pdo();
$idUser = (int)$user['id_user'];

// Kuota pinjaman aktif dari function database fn_pinjam_aktif
$stmtQuota = $pdo->prepare('SELECT fn_pinjam_aktif(?) AS aktif');
$stmtQuota->execute([$idUser]);
$pinjamAktif = (int)$stmtQuota->fetchColumn();
$maxKuota = 3;
$pct = min(100, (int)round(($pinjamAktif / $maxKuota) * 100));

// Ringkasan jumlah transaksi milik user
$stmtSummary = $pdo->prepare(
    "SELECT
        SUM(CASE WHEN status = 'menunggu' THEN 1 ELSE 0 END) AS menunggu,
        SUM(CASE WHEN status = 'disetujui' THEN 1 ELSE 0 END) AS disetujui,
        SUM(CASE WHEN status = 'dikembalikan' THEN 1 ELSE 0 END) AS dikembalikan,
        SUM(CASE WHEN status = 'ditolak' THEN 1 ELSE 0 END) AS ditolak
     FROM peminjaman
     WHERE id_user = ?"
);
$stmtSummary->execute([$idUser]);
$summary = $stmtSummary->fetch() ?: ['menunggu' => 0, 'disetujui' => 0, 'dikembalikan' => 0, 'ditolak' => 0];

// Pinjaman berjalan (menunggu & disetujui) + estimasi keterlambatan
$stmtActive = $pdo->prepare(
    "SELECT
        p.id_peminjaman,
        p.jumlah,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.status,
        a.kode_alat,
        a.nama_alat,
        DATEDIFF(p.tgl_kembali_rencana, CURDATE()) AS sisa_hari,
        fn_hitung_denda(p.tgl_kembali_rencana, CURDATE(), p.jumlah) AS estimasi_denda
     FROM peminjaman p
     JOIN alat a ON p.id_alat = a.id_alat
     WHERE p.id_user = ?
       AND p.status IN ('menunggu', 'disetujui')
     ORDER BY p.status DESC, p.tgl_kembali_rencana ASC"
);
$stmtActive->execute([$idUser]);
$activeLoans = $stmtActive->fetchAll();

// Pisahkan notifikasi jatuh tempo (<= 2 hari atau terlambat)
$dueAlerts = array_filter($activeLoans, static function (array $row): bool {
    return $row['status'] === 'disetujui' && (int)$row['sisa_hari'] <= 2;
});

$pageTitle = 'Dashboard Peminjam';
$pageSubtitle = 'Pantau kuota pinjaman aktif dan jadwal pengembalian alat Anda';
$activeMenu = 'dashboard';

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Notifikasi Jatuh Tempo / Keterlambatan -->
<?php if ($dueAlerts): ?>
    <div class="mb-6 space-y-2.5">
        <?php foreach ($dueAlerts as $al):
            $sisa = (int)$al['sisa_hari'];
            $isOverdue = ($sisa < 0);
        ?>
            <div class="rounded-2xl border p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 <?= $isOverdue ? 'bg-rose-50 border-rose-200 text-rose-900 dark:bg-rose-950/40 dark:border-rose-800 dark:text-rose-200' : 'bg-amber-50 border-amber-200 text-amber-900 dark:bg-amber-950/40 dark:border-amber-800 dark:text-amber-200' ?>">
                <div class="text-sm">
                    <span class="font-bold">
                        <?= $isOverdue ? 'Terlambat ' . abs($sisa) . ' hari!' : ($sisa === 0 ? 'Jatuh Tempo Hari Ini!' : 'Jatuh Tempo dalam ' . $sisa . ' hari:') ?>
                    </span>
                    Peminjaman <strong><?= e($al['nama_alat']) ?></strong> (<?= (int)$al['jumlah'] ?> unit) jatuh tempo pada <strong><?= e(format_tanggal($al['tgl_kembali_rencana'])) ?></strong>.
                    <?php if ($isOverdue): ?>
                        Estimasi denda berjalan: <strong class="font-mono"><?= e(format_rupiah($al['estimasi_denda'])) ?></strong>.
                    <?php endif; ?>
                </div>
                <a href="<?= e(url('peminjam/riwayat.php')) ?>" class="px-3 py-1.5 rounded-xl bg-white/80 dark:bg-slate-900/70 border border-current text-xs font-semibold shrink-0 text-center">
                    Detail Riwayat
                </a>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- Indikator Kuota & Statistik -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-5 mb-6">
    <div class="lg:col-span-5 bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-5 shadow-2xs flex flex-col justify-between">
        <div>
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Kuota Peminjaman Aktif</span>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-bold <?= $pinjamAktif >= $maxKuota ? 'bg-rose-100 text-rose-700 dark:bg-rose-900/50 dark:text-rose-300' : ($pinjamAktif === 2 ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/50 dark:text-amber-300' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/50 dark:text-emerald-300') ?>">
                    <?= $pinjamAktif ?> / <?= $maxKuota ?>
                </span>
            </div>
            <div class="mt-3 flex items-baseline gap-2">
                <span class="text-3xl font-bold text-slate-900 dark:text-white"><?= $pinjamAktif ?></span>
                <span class="text-sm text-slate-500 dark:text-slate-400">dari maksimal <?= $maxKuota ?> transaksi aktif</span>
            </div>
            <div class="mt-3 w-full h-2.5 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                <div class="h-full rounded-full transition-all <?= $pinjamAktif >= $maxKuota ? 'bg-rose-500' : ($pinjamAktif === 2 ? 'bg-amber-500' : 'bg-emerald-500') ?>" style="width: <?= $pct ?>%"></div>
            </div>
            <p class="mt-2.5 text-xs text-slate-500 dark:text-slate-400">
                Dihitung melalui <code class="font-mono">fn_pinjam_aktif()</code> untuk status <strong>menunggu</strong> dan <strong>disetujui</strong>.
            </p>
        </div>
        <div class="mt-4 flex items-center gap-2">
            <a href="<?= e(url('peminjam/katalog.php')) ?>" class="flex-1 text-center px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 text-xs font-semibold">
                Lihat Katalog
            </a>
            <a href="<?= e(url('peminjam/ajukan.php')) ?>" class="flex-1 text-center px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold">
                Ajukan Baru
            </a>
        </div>
    </div>

    <div class="lg:col-span-7 grid grid-cols-2 gap-4">
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-5">
            <div class="flex items-start justify-between gap-2"><div class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Menunggu Persetujuan</div><span class="flex h-9 w-9 items-center justify-center rounded-xl bg-amber-50 text-amber-600 dark:bg-amber-950/60 dark:text-amber-400"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg></span></div>
            <div class="mt-2 text-3xl font-bold text-amber-600 dark:text-amber-400"><?= (int)$summary['menunggu'] ?></div>
            <div class="mt-1 text-xs text-slate-500 dark:text-slate-400">Menunggu verifikasi petugas</div>
        </div>
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-5">
            <div class="flex items-start justify-between gap-2"><div class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Sedang Dipinjam</div><span class="flex h-9 w-9 items-center justify-center rounded-xl bg-sky-50 text-sky-600 dark:bg-sky-950/60 dark:text-sky-400"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4M4 17h12m0 0l-4-4m4 4l-4 4" /></svg></span></div>
            <div class="mt-2 text-3xl font-bold text-blue-600 dark:text-blue-400"><?= (int)$summary['disetujui'] ?></div>
            <div class="mt-1 text-xs text-slate-500 dark:text-slate-400">Harus dikembalikan tepat waktu</div>
        </div>
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-5">
            <div class="flex items-start justify-between gap-2"><div class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Dikembalikan</div><span class="flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600 dark:bg-emerald-950/60 dark:text-emerald-400"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg></span></div>
            <div class="mt-2 text-3xl font-bold text-emerald-600 dark:text-emerald-400"><?= (int)$summary['dikembalikan'] ?></div>
            <div class="mt-1 text-xs text-slate-500 dark:text-slate-400">Transaksi selesai</div>
        </div>
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-5">
            <div class="flex items-start justify-between gap-2"><div class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Ditolak</div><span class="flex h-9 w-9 items-center justify-center rounded-xl bg-rose-50 text-rose-600 dark:bg-rose-950/60 dark:text-rose-400"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg></span></div>
            <div class="mt-2 text-3xl font-bold text-rose-600 dark:text-rose-400"><?= (int)$summary['ditolak'] ?></div>
            <div class="mt-1 text-xs text-slate-500 dark:text-slate-400">Pengajuan tidak disetujui</div>
        </div>
    </div>
</div>

<!-- Daftar Pinjaman Berjalan -->
<div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xs overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
        <div>
            <h2 class="text-base font-bold text-slate-900 dark:text-white">Pinjaman Berjalan Anda</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Transaksi yang sedang menunggu persetujuan atau sedang aktif dipinjam</p>
        </div>
        <a href="<?= e(url('peminjam/riwayat.php')) ?>" class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">Semua Riwayat</a>
    </div>
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-800 text-sm">
            <thead class="bg-slate-50 dark:bg-slate-800/70">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">ID</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Alat</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Jumlah</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Tgl Pinjam</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Rencana Kembali</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                <?php if (!$activeLoans): ?>
                    <tr>
                        <td colspan="6" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">
                            <span class="mx-auto mb-2 flex h-10 w-10 items-center justify-center rounded-full bg-indigo-50 text-indigo-500 dark:bg-indigo-950/50">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 7h12m0 0l-4-4m4 4l-4 4M4 17h12m0 0l-4-4m4 4l4 4" /></svg>
                            </span>
                            Anda belum memiliki peminjaman aktif. Jelajahi katalog untuk mengajukan peminjaman.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($activeLoans as $row): ?>
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="px-4 py-3 font-mono text-xs text-slate-500 dark:text-slate-400">#<?= (int)$row['id_peminjaman'] ?></td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900 dark:text-white"><?= e($row['nama_alat']) ?></div>
                                <div class="text-xs text-slate-500 dark:text-slate-400"><?= e($row['kode_alat']) ?></div>
                            </td>
                            <td class="px-4 py-3 text-center font-semibold text-slate-800 dark:text-slate-200"><?= (int)$row['jumlah'] ?> unit</td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300 whitespace-nowrap"><?= e(format_tanggal($row['tgl_pinjam'])) ?></td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="text-slate-700 dark:text-slate-300"><?= e(format_tanggal($row['tgl_kembali_rencana'])) ?></div>
                                <?php if ($row['status'] === 'disetujui' && (int)$row['sisa_hari'] < 0): ?>
                                    <div class="text-[11px] font-semibold text-rose-600 dark:text-rose-400">
                                        Terlambat <?= abs((int)$row['sisa_hari']) ?> hari (Est. <span class="font-mono"><?= e(format_rupiah($row['estimasi_denda'])) ?></span>)
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-center whitespace-nowrap"><?= status_badge($row['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
