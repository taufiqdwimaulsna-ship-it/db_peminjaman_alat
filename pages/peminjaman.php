<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role(['admin', 'petugas', 'peminjam']);
$pdo = get_pdo();
$allowedStatuses = ['menunggu', 'disetujui', 'dikembalikan', 'ditolak'];
$statusValue = $_GET['status'] ?? '';
$status = is_string($statusValue) ? trim($statusValue) : '';
if (!in_array($status, $allowedStatuses, true)) {
    $status = '';
}

$conditions = [];
$params = [];
if ($user['role'] === 'peminjam') {
    $conditions[] = 'p.id_user = ?';
    $params[] = (int)$user['id_user'];
}
if ($status !== '') {
    $conditions[] = 'p.status = ?';
    $params[] = $status;
}
$where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
$statement = $pdo->prepare(
    "SELECT p.id_peminjaman, p.jumlah, p.tgl_pengajuan, p.tgl_pinjam,
            p.tgl_kembali_rencana, p.status, p.catatan,
            peminjam.nama_lengkap AS nama_peminjam, alat.kode_alat,
            alat.barcode, alat.nama_alat, kategori.nama_kategori,
            pg.tgl_kembali, pg.hari_terlambat, pg.denda
     FROM peminjaman p
     JOIN users peminjam ON peminjam.id_user = p.id_user
     JOIN alat ON alat.id_alat = p.id_alat
     JOIN kategori ON kategori.id_kategori = alat.id_kategori
     LEFT JOIN pengembalian pg ON pg.id_peminjaman = p.id_peminjaman
     {$where}
     ORDER BY p.id_peminjaman DESC"
);
$statement->execute($params);
$transactions = $statement->fetchAll();

$pageTitle = 'Transaksi Peminjaman';
$pageSubtitle = 'Daftar transaksi peminjaman dan akses ke bukti cetak';
$activeMenu = $user['role'] === 'peminjam' ? 'riwayat' : '';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="mb-5 flex flex-wrap gap-2">
    <a href="<?= e(url('pages/peminjaman.php')) ?>" class="rounded-xl border px-3 py-2 text-xs font-semibold <?= $status === '' ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-slate-300 text-slate-700 dark:border-slate-700 dark:text-slate-200' ?>">Semua</a>
    <?php foreach ($allowedStatuses as $filterStatus): ?>
        <a href="<?= e(url('pages/peminjaman.php?status=' . rawurlencode($filterStatus))) ?>" class="rounded-xl border px-3 py-2 text-xs font-semibold <?= $status === $filterStatus ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-slate-300 text-slate-700 dark:border-slate-700 dark:text-slate-200' ?>"><?= e(ucfirst($filterStatus)) ?></a>
    <?php endforeach; ?>
</div>

<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
            <thead class="bg-slate-50 dark:bg-slate-800/70">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase text-slate-500">Transaksi</th>
                    <?php if ($user['role'] !== 'peminjam'): ?>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase text-slate-500">Peminjam</th>
                    <?php endif; ?>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase text-slate-500">Alat</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase text-slate-500">Jadwal</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold uppercase text-slate-500">Status</th>
                    <?php if (in_array($user['role'], ['admin', 'petugas'], true)): ?>
                        <th class="px-4 py-3 text-right text-xs font-semibold uppercase text-slate-500">Struk</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                <?php if (!$transactions): ?>
                    <tr><td colspan="<?= $user['role'] === 'peminjam' ? 5 : 6 ?>" class="px-4 py-10 text-center text-slate-500">Tidak ada transaksi yang sesuai.</td></tr>
                <?php else: ?>
                    <?php foreach ($transactions as $transaction): ?>
                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                            <td class="whitespace-nowrap px-4 py-3">
                                <div class="font-mono font-semibold">TRX-<?= e(str_pad((string)$transaction['id_peminjaman'], 4, '0', STR_PAD_LEFT)) ?></div>
                                <div class="text-xs text-slate-500"><?= e(format_datetime($transaction['tgl_pengajuan'])) ?></div>
                            </td>
                            <?php if ($user['role'] !== 'peminjam'): ?>
                                <td class="px-4 py-3"><?= e($transaction['nama_peminjam']) ?></td>
                            <?php endif; ?>
                            <td class="px-4 py-3">
                                <div class="font-semibold"><?= e($transaction['nama_alat']) ?> (<?= (int)$transaction['jumlah'] ?> unit)</div>
                                <div class="text-xs text-slate-500"><?= e($transaction['kode_alat']) ?> · <?= e($transaction['nama_kategori']) ?></div>
                                <?php if ($transaction['status'] === 'ditolak'): ?>
                                    <div class="mt-1 text-xs text-rose-600"><?= e($transaction['catatan'] ?: 'Tidak ada catatan penolakan.') ?></div>
                                <?php elseif ($transaction['status'] === 'dikembalikan'): ?>
                                    <div class="mt-1 text-xs text-slate-500">Kembali <?= e(format_tanggal($transaction['tgl_kembali'])) ?> · Terlambat <?= (int)$transaction['hari_terlambat'] ?> hari · <span class="font-mono"><?= e(format_rupiah($transaction['denda'])) ?></span></div>
                                <?php endif; ?>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-xs">
                                <div>Pinjam: <?= e(format_tanggal($transaction['tgl_pinjam'])) ?></div>
                                <div>Rencana kembali: <?= e(format_tanggal($transaction['tgl_kembali_rencana'])) ?></div>
                            </td>
                            <td class="px-4 py-3 text-center"><?= status_badge($transaction['status']) ?></td>
                            <?php if (in_array($user['role'], ['admin', 'petugas'], true)): ?>
                                <td class="px-4 py-3 text-right">
                                    <a href="<?= e(url('pages/cetak_struk.php?id_peminjaman=' . (int)$transaction['id_peminjaman'])) ?>" target="_blank" rel="noopener" class="inline-flex whitespace-nowrap rounded-lg border border-indigo-200 px-3 py-1.5 text-xs font-semibold text-indigo-700 dark:border-indigo-800 dark:text-indigo-300">Cetak Struk</a>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
