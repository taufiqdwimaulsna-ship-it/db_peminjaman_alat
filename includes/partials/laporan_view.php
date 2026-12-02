<?php
declare(strict_types=1);

/**
 * Komponen bersama untuk halaman Laporan Peminjaman (Admin & Petugas).
 * Menggunakan view database: v_laporan_peminjaman.
 * Variabel yang diharapkan: $pdo (PDO), $user (array), $reportActionUrl (string).
 */

$statusFilter = trim((string)($_GET['status'] ?? ''));
$tglDari = trim((string)($_GET['tgl_dari'] ?? ''));
$tglSampai = trim((string)($_GET['tgl_sampai'] ?? ''));
$keyword = trim((string)($_GET['q'] ?? ''));

$allowedStatuses = ['menunggu', 'disetujui', 'ditolak', 'dikembalikan'];
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

$isValidDate = static function (string $d): bool {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        return false;
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
};

if ($tglDari !== '' && !$isValidDate($tglDari)) {
    $tglDari = '';
}
if ($tglSampai !== '' && !$isValidDate($tglSampai)) {
    $tglSampai = '';
}

$conditions = [];
$params = [];

if ($statusFilter !== '') {
    $conditions[] = 'status = ?';
    $params[] = $statusFilter;
}
if ($tglDari !== '') {
    $conditions[] = 'tgl_pinjam >= ?';
    $params[] = $tglDari;
}
if ($tglSampai !== '') {
    $conditions[] = 'tgl_pinjam <= ?';
    $params[] = $tglSampai;
}
if ($keyword !== '') {
    $conditions[] = '(peminjam LIKE ? OR nama_alat LIKE ? OR nama_kategori LIKE ?)';
    $like = '%' . $keyword . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$whereSql = $conditions ? ('WHERE ' . implode(' AND ', $conditions)) : '';

$stmt = $pdo->prepare(
    "SELECT id_peminjaman, peminjam, nama_alat, nama_kategori, jumlah,
            tgl_pinjam, tgl_kembali_rencana, tgl_kembali, denda, status
     FROM v_laporan_peminjaman
     {$whereSql}
     ORDER BY id_peminjaman DESC"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$totalTransaksi = count($rows);
$totalUnit = 0;
$totalDenda = 0.0;
$countByStatus = ['menunggu' => 0, 'disetujui' => 0, 'dikembalikan' => 0, 'ditolak' => 0];

foreach ($rows as $r) {
    $totalUnit += (int)$r['jumlah'];
    $totalDenda += (float)$r['denda'];
    if (isset($countByStatus[$r['status']])) {
        $countByStatus[$r['status']]++;
    }
}
?>

<!-- Header khusus Cetak -->
<div class="print-only mb-6 border-b-2 border-slate-800 pb-4">
    <div class="flex items-start justify-between">
        <div>
            <h2 class="text-xl font-bold uppercase tracking-wide">Laporan Peminjaman Alat Laboratorium RPL</h2>
            <p class="text-xs text-slate-600 mt-1">
                Filter Status: <?= e($statusFilter !== '' ? ucfirst($statusFilter) : 'Semua Status') ?>
                | Periode Tgl Pinjam: <?= e($tglDari !== '' ? format_tanggal($tglDari) : 'Awal') ?> s/d <?= e($tglSampai !== '' ? format_tanggal($tglSampai) : 'Akhir') ?>
                <?php if ($keyword !== ''): ?> | Kata kunci: "<?= e($keyword) ?>"<?php endif; ?>
            </p>
        </div>
        <div class="text-right text-xs text-slate-600">
            <div>Dicetak: <?= e(date('d/m/Y H:i')) ?> WIB</div>
            <div>Oleh: <?= e($user['nama_lengkap'] ?? '') ?></div>
        </div>
    </div>
</div>

<!-- Panel Filter & Aksi Cetak -->
<div class="no-print bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-4 sm:p-5 mb-6 shadow-2xs">
    <form method="GET" action="<?= e(url($reportActionUrl)) ?>" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
        <div>
            <label for="filter_status" class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1.5">Status</label>
            <select id="filter_status" name="status" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                <option value="">Semua Status</option>
                <?php foreach ($allowedStatuses as $st): ?>
                    <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label for="tgl_dari" class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1.5">Tgl Pinjam Dari</label>
            <input type="date" id="tgl_dari" name="tgl_dari" value="<?= e($tglDari) ?>" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500">
        </div>

        <div>
            <label for="tgl_sampai" class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1.5">Tgl Pinjam Sampai</label>
            <input type="date" id="tgl_sampai" name="tgl_sampai" value="<?= e($tglSampai) ?>" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500">
        </div>

        <div>
            <label for="q" class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1.5">Cari Peminjam / Alat</label>
            <input type="text" id="q" name="q" value="<?= e($keyword) ?>" placeholder="Nama peminjam atau alat..." class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500">
        </div>

        <div class="flex items-center gap-2">
            <button type="submit" class="flex-1 inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold transition-colors">
                Terapkan
            </button>
            <a href="<?= e(url($reportActionUrl)) ?>" class="px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 text-sm font-medium transition-colors">
                Reset
            </a>
            <button type="button" onclick="window.print()" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 dark:bg-slate-700 dark:hover:bg-slate-600 text-white text-sm font-semibold transition-colors" title="Cetak Laporan">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                </svg>
                <span>Cetak</span>
            </button>
        </div>
    </form>
</div>

<!-- Ringkasan Statistik Laporan -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="print-card bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-4">
        <div class="text-xs font-medium text-slate-500 dark:text-slate-400">Total Transaksi</div>
        <div class="mt-1 text-2xl font-bold text-slate-900 dark:text-white"><?= $totalTransaksi ?></div>
        <div class="mt-1 text-xs text-slate-500 dark:text-slate-400"><?= $totalUnit ?> total unit dipinjam</div>
    </div>
    <div class="print-card bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-4">
        <div class="text-xs font-medium text-slate-500 dark:text-slate-400">Sedang Dipinjam</div>
        <div class="mt-1 text-2xl font-bold text-blue-600 dark:text-blue-400"><?= $countByStatus['disetujui'] ?></div>
        <div class="mt-1 text-xs text-slate-500 dark:text-slate-400"><?= $countByStatus['menunggu'] ?> menunggu persetujuan</div>
    </div>
    <div class="print-card bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-4">
        <div class="text-xs font-medium text-slate-500 dark:text-slate-400">Sudah Dikembalikan</div>
        <div class="mt-1 text-2xl font-bold text-emerald-600 dark:text-emerald-400"><?= $countByStatus['dikembalikan'] ?></div>
        <div class="mt-1 text-xs text-slate-500 dark:text-slate-400"><?= $countByStatus['ditolak'] ?> ditolak</div>
    </div>
    <div class="print-card bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-4">
        <div class="text-xs font-medium text-slate-500 dark:text-slate-400">Total Denda</div>
        <div class="mt-1 font-mono text-2xl font-bold text-rose-600 dark:text-rose-400"><?= e(format_rupiah($totalDenda)) ?></div>
        <div class="mt-1 text-xs text-slate-500 dark:text-slate-400">Dari data terfilter</div>
    </div>
</div>

<!-- Tabel Data Laporan -->
<div class="print-card bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xs overflow-hidden">
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-800 text-sm">
            <thead class="bg-slate-50 dark:bg-slate-800/70">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">ID</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Peminjam</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Alat & Kategori</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Jumlah</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Tgl Pinjam</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Rencana Kembali</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Tgl Kembali</th>
                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Denda</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Status</th>
                    <th class="no-print px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Struk</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                <?php if (!$rows): ?>
                    <tr>
                        <td colspan="10" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">
                            Tidak ada data peminjaman yang sesuai dengan filter.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <tr class="hover:bg-slate-50/80 dark:hover:bg-slate-800/40 transition-colors">
                            <td class="px-4 py-3 font-mono text-xs text-slate-500 dark:text-slate-400">#<?= (int)$row['id_peminjaman'] ?></td>
                            <td class="px-4 py-3 font-medium text-slate-900 dark:text-white"><?= e($row['peminjam']) ?></td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-slate-900 dark:text-white"><?= e($row['nama_alat']) ?></div>
                                <div class="text-xs text-slate-500 dark:text-slate-400"><?= e($row['nama_kategori']) ?></div>
                            </td>
                            <td class="px-4 py-3 text-center font-semibold text-slate-800 dark:text-slate-200"><?= (int)$row['jumlah'] ?></td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300 whitespace-nowrap"><?= e(format_tanggal($row['tgl_pinjam'])) ?></td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300 whitespace-nowrap"><?= e(format_tanggal($row['tgl_kembali_rencana'])) ?></td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300 whitespace-nowrap"><?= e(format_tanggal($row['tgl_kembali'])) ?></td>
                            <td class="px-4 py-3 text-right font-mono font-semibold whitespace-nowrap <?= (float)$row['denda'] > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-600 dark:text-slate-400' ?>">
                                <?= e(format_rupiah($row['denda'])) ?>
                            </td>
                            <td class="px-4 py-3 text-center whitespace-nowrap"><?= status_badge($row['status']) ?></td>
                            <td class="no-print px-4 py-3 text-right whitespace-nowrap">
                                <a href="<?= e(url('pages/cetak_struk.php?id_peminjaman=' . (int)$row['id_peminjaman'])) ?>" target="_blank" rel="noopener" class="inline-flex rounded-lg border border-indigo-200 px-3 py-1.5 text-xs font-semibold text-indigo-700 dark:border-indigo-800 dark:text-indigo-300">
                                    Cetak Struk
                                </a>
                                <a href="<?= e(url('pages/cetak_struk.php?id_peminjaman=' . (int)$row['id_peminjaman'] . '&download=pdf')) ?>" target="_blank" rel="noopener" class="ml-1 inline-flex rounded-lg border border-[#0F766E]/25 bg-[#FAFBF9] px-3 py-1.5 text-xs font-semibold text-[#0F766E] transition hover:bg-[#E8ECE8] dark:border-[#2DD4BF]/25 dark:bg-[#1B2126] dark:text-[#5EEAD4] dark:hover:bg-[#21282F]">
                                    PDF
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <?php if ($rows): ?>
                <tfoot class="bg-slate-50 dark:bg-slate-800/60 font-semibold">
                    <tr>
                        <td colspan="7" class="px-4 py-3 text-right text-slate-700 dark:text-slate-200">Total Akumulasi Denda:</td>
                        <td class="px-4 py-3 text-right font-mono text-rose-600 dark:text-rose-400 whitespace-nowrap"><?= e(format_rupiah($totalDenda)) ?></td>
                        <td></td>
                        <td class="no-print"></td>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>
