<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role(['peminjam']);
$pdo = get_pdo();
$idUser = (int)$user['id_user'];

$statusFilter = trim((string)($_GET['status'] ?? ''));
$allowedStatuses = ['menunggu', 'disetujui', 'dikembalikan', 'ditolak'];
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

$params = [$idUser];
$statusSql = '';
if ($statusFilter !== '') {
    $statusSql = 'AND p.status = ?';
    $params[] = $statusFilter;
}

$stmt = $pdo->prepare(
    "SELECT
        p.id_peminjaman,
        p.jumlah,
        p.tgl_pengajuan,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.status,
        p.catatan,
        a.kode_alat,
        a.nama_alat,
        k.nama_kategori,
        pt.nama_lengkap AS nama_petugas,
        pg.tgl_kembali,
        pg.kondisi_kembali,
        pg.hari_terlambat,
        pg.denda,
        DATEDIFF(CURDATE(), p.tgl_kembali_rencana) AS terlambat_berjalan,
        fn_hitung_denda(p.tgl_kembali_rencana, CURDATE(), p.jumlah) AS estimasi_denda
     FROM peminjaman p
     JOIN alat a ON p.id_alat = a.id_alat
     JOIN kategori k ON a.id_kategori = k.id_kategori
     LEFT JOIN users pt ON p.id_petugas = pt.id_user
     LEFT JOIN pengembalian pg ON p.id_peminjaman = pg.id_peminjaman
     WHERE p.id_user = ?
       {$statusSql}
     ORDER BY p.id_peminjaman DESC"
);
$stmt->execute($params);
$riwayat = $stmt->fetchAll();

$pageTitle = 'Riwayat Peminjaman Saya';
$pageSubtitle = 'Pantau seluruh status pengajuan, catatan petugas, dan rincian denda';
$activeMenu = 'riwayat';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
    <div class="flex flex-wrap items-center gap-2">
        <a href="<?= e(url('peminjam/riwayat.php')) ?>" class="px-3.5 py-2 rounded-xl text-xs font-semibold border transition-colors <?= $statusFilter === '' ? 'bg-indigo-600 border-indigo-600 text-white' : 'bg-white dark:bg-slate-900 border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800' ?>">
            Semua
        </a>
        <?php foreach ($allowedStatuses as $st): ?>
            <a href="<?= e(url('peminjam/riwayat.php?status=' . $st)) ?>" class="px-3.5 py-2 rounded-xl text-xs font-semibold border transition-colors <?= $statusFilter === $st ? 'bg-indigo-600 border-indigo-600 text-white' : 'bg-white dark:bg-slate-900 border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800' ?>">
                <?= e(ucfirst($st)) ?>
            </a>
        <?php endforeach; ?>
    </div>

    <a href="<?= e(url('peminjam/ajukan.php')) ?>" class="inline-flex items-center justify-center gap-2 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs sm:text-sm font-semibold shrink-0">
        + Ajukan Peminjaman
    </a>
</div>

<div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xs overflow-hidden">
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-800 text-sm">
            <thead class="bg-slate-50 dark:bg-slate-800/70">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">ID</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Alat & Kategori</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Jumlah</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Jadwal Pinjam</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Pengembalian / Catatan</th>
                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Denda</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                <?php if (!$riwayat): ?>
                    <tr>
                        <td colspan="7" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">
                            Belum ada data peminjaman yang sesuai dengan filter.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($riwayat as $row):
                        $isActiveLate = ($row['status'] === 'disetujui' && (int)$row['terlambat_berjalan'] > 0);
                        $displayDenda = $row['status'] === 'dikembalikan'
                            ? (float)$row['denda']
                            : ($isActiveLate ? (float)$row['estimasi_denda'] : 0.0);
                    ?>
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="px-4 py-3 font-mono text-xs text-slate-500 dark:text-slate-400">#<?= (int)$row['id_peminjaman'] ?></td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900 dark:text-white"><?= e($row['nama_alat']) ?></div>
                                <div class="text-xs text-slate-500 dark:text-slate-400"><?= e($row['kode_alat']) ?> · <?= e($row['nama_kategori']) ?></div>
                            </td>
                            <td class="px-4 py-3 text-center font-semibold text-slate-800 dark:text-slate-200"><?= (int)$row['jumlah'] ?> unit</td>
                            <td class="px-4 py-3 text-xs text-slate-600 dark:text-slate-300 whitespace-nowrap">
                                <div>Pinjam: <strong><?= e(format_tanggal($row['tgl_pinjam'])) ?></strong></div>
                                <div>Rencana: <strong><?= e(format_tanggal($row['tgl_kembali_rencana'])) ?></strong></div>
                            </td>
                            <td class="px-4 py-3 text-xs">
                                <?php if ($row['status'] === 'dikembalikan'): ?>
                                    <div class="text-slate-700 dark:text-slate-300">
                                        Kembali: <strong><?= e(format_tanggal($row['tgl_kembali'])) ?></strong>
                                    </div>
                                    <div class="text-slate-500 dark:text-slate-400">
                                        Kondisi: <?= e(ucfirst((string)$row['kondisi_kembali'])) ?> · Terlambat: <?= (int)$row['hari_terlambat'] ?> hari
                                    </div>
                                <?php elseif ($row['status'] === 'ditolak'): ?>
                                    <div class="text-rose-600 dark:text-rose-400 font-medium">
                                        Alasan: <?= e($row['catatan'] ?: 'Tidak ada catatan.') ?>
                                    </div>
                                    <?php if (!empty($row['nama_petugas'])): ?>
                                        <div class="text-slate-500 dark:text-slate-400 mt-0.5">Oleh: <?= e($row['nama_petugas']) ?></div>
                                    <?php endif; ?>
                                <?php elseif ($row['status'] === 'disetujui'): ?>
                                    <div class="text-slate-600 dark:text-slate-300">
                                        Disetujui oleh: <strong><?= e($row['nama_petugas'] ?: 'Petugas') ?></strong>
                                    </div>
                                    <?php if ($isActiveLate): ?>
                                        <div class="text-rose-600 dark:text-rose-400 font-semibold mt-0.5">
                                            Terlambat <?= (int)$row['terlambat_berjalan'] ?> hari (estimasi berjalan)
                                        </div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-slate-400 dark:text-slate-500">Menunggu verifikasi petugas</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-right font-mono font-semibold whitespace-nowrap <?= $displayDenda > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-500 dark:text-slate-400' ?>">
                                <?= e(format_rupiah($displayDenda)) ?>
                                <?php if ($isActiveLate): ?>
                                    <div class="text-[10px] font-normal text-rose-500">(Estimasi)</div>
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
