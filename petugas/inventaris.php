<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role(['petugas', 'admin']);
$pdo = get_pdo();

$kategoriOptions = $pdo->query('SELECT id_kategori, nama_kategori FROM kategori ORDER BY nama_kategori ASC')->fetchAll();

$q = trim((string)($_GET['q'] ?? ''));
$katFilter = (int)($_GET['kategori'] ?? 0);
$kondisiFilter = trim((string)($_GET['kondisi'] ?? ''));

$where = [];
$params = [];

if ($katFilter > 0) {
    $where[] = 'a.id_kategori = ?';
    $params[] = $katFilter;
}
if (in_array($kondisiFilter, ['baik', 'rusak ringan', 'rusak berat'], true)) {
    $where[] = 'v.kondisi = ?';
    $params[] = $kondisiFilter;
} else {
    $kondisiFilter = '';
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$stmt = $pdo->prepare(
    "SELECT v.id_alat, v.kode_alat, v.barcode, v.nama_alat, v.nama_kategori,
            v.kondisi, v.stok_tersedia, v.sedang_dipinjam, v.total_aset, a.keterangan
     FROM v_inventaris_alat v
     JOIN alat a ON v.id_alat = a.id_alat
     {$whereSql}
     ORDER BY v.kode_alat ASC"
);
$stmt->execute($params);
$inventaris = $stmt->fetchAll();

$pageTitle = 'Inventaris Alat';
$pageSubtitle = 'Pantau stok tersedia, unit dipinjam, dan kondisi dari view v_inventaris_alat';
$activeMenu = 'inventaris';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="mb-6 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900/80 sm:p-5">
    <form method="GET" action="<?= e(url('petugas/inventaris.php')) ?>" class="flex flex-wrap items-center gap-2.5">
        <label class="relative min-w-[220px] flex-1">
            <span class="sr-only">Cari alat</span>
            <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m21 21-4.5-4.5m2-5.5a7.5 7.5 0 11-15 0 7.5 7.5 0 0115 0z" /></svg>
            <input id="inventoryLiveSearch" type="text" name="q" value="<?= e($q) ?>" placeholder="Cari kode, barcode, atau nama alat..." class="w-full rounded-xl border border-slate-200 bg-slate-50 py-2.5 pl-10 pr-3.5 text-sm dark:border-slate-700 dark:bg-slate-800">
        </label>
        <select name="kategori" class="rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
            <option value="">Semua Kategori</option>
            <?php foreach ($kategoriOptions as $kat): ?>
                <option value="<?= (int)$kat['id_kategori'] ?>" <?= $katFilter === (int)$kat['id_kategori'] ? 'selected' : '' ?>>
                    <?= e($kat['nama_kategori']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <select name="kondisi" class="rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
            <option value="">Semua Kondisi</option>
            <option value="baik" <?= $kondisiFilter === 'baik' ? 'selected' : '' ?>>Baik</option>
            <option value="rusak ringan" <?= $kondisiFilter === 'rusak ringan' ? 'selected' : '' ?>>Rusak Ringan</option>
            <option value="rusak berat" <?= $kondisiFilter === 'rusak berat' ? 'selected' : '' ?>>Rusak Berat</option>
        </select>
        <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold">Cari</button>
        <?php if ($q !== '' || $katFilter > 0 || $kondisiFilter !== ''): ?>
            <a href="<?= e(url('petugas/inventaris.php')) ?>" class="px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-sm">Reset</a>
        <?php endif; ?>
        <a href="<?= e(url('pages/cetak_barcode.php')) ?>" class="px-4 py-2 rounded-xl border border-indigo-200 dark:border-indigo-800 text-indigo-700 dark:text-indigo-300 text-sm font-semibold">Cetak Barcode Massal</a>
    </form>
</div>

<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900/80">
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-800 text-sm">
            <thead class="bg-slate-50 dark:bg-slate-800/70">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Kode / Barcode</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Nama Alat</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Kategori</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Kondisi</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Stok Tersedia</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Sedang Dipinjam</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Total Aset</th>
                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Label</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                <?php if (!$inventaris): ?>
                    <tr>
                        <td id="inventoryNoMatches" colspan="8" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">Data inventaris tidak ditemukan.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($inventaris as $item): ?>
                        <tr class="inventory-row hover:bg-slate-50/70 dark:hover:bg-slate-800/40" data-search="<?= e(strtolower($item['nama_alat'] . ' ' . $item['kode_alat'] . ' ' . ($item['barcode'] ?? ''))) ?>">
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="font-mono text-xs font-bold text-indigo-600 dark:text-indigo-400"><?= e($item['kode_alat']) ?></div>
                                <div class="barcode-surface bg-white p-1.5 rounded w-fit">
                                    <svg class="jsbarcode" data-code="<?= e($item['barcode'] ?: $item['kode_alat']) ?>" data-height="28" data-width="1.15" data-font-size="9" data-margin="2"></svg>
                                </div>
                                <div class="font-mono text-[11px] text-slate-500 dark:text-slate-400"><?= e($item['barcode'] ?: $item['kode_alat']) ?></div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900 dark:text-white"><?= e($item['nama_alat']) ?></div>
                                <?php if (!empty($item['keterangan'])): ?>
                                    <div class="text-xs text-slate-500 dark:text-slate-400"><?= e($item['keterangan']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-slate-700 dark:text-slate-300"><?= e($item['nama_kategori']) ?></td>
                            <td class="px-4 py-3 text-center whitespace-nowrap"><?= kondisi_badge($item['kondisi']) ?></td>
                            <td class="px-4 py-3 text-center font-bold <?= (int)$item['stok_tersedia'] > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' ?>">
                                <?= (int)$item['stok_tersedia'] ?>
                            </td>
                            <td class="px-4 py-3 text-center font-semibold text-blue-600 dark:text-blue-400"><?= (int)$item['sedang_dipinjam'] ?></td>
                            <td class="px-4 py-3 text-center font-bold text-slate-900 dark:text-white"><?= (int)$item['total_aset'] ?></td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <a href="<?= e(url('pages/cetak_barcode.php?id_alat=' . (int)$item['id_alat'])) ?>" target="_blank" rel="noopener" class="px-2.5 py-1.5 rounded-lg border border-indigo-200 dark:border-indigo-800 text-xs font-semibold text-indigo-700 dark:text-indigo-300">Cetak Barcode</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr id="inventoryNoMatches" class="hidden">
                        <td colspan="8" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">Tidak ada alat yang cocok dengan pencarian.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
    var inventorySearch = document.getElementById('inventoryLiveSearch');
    if (inventorySearch) {
        function filterInventoryRows() {
            var term = inventorySearch.value.trim().toLocaleLowerCase('id-ID');
            var visibleCount = 0;
            document.querySelectorAll('.inventory-row').forEach(function (row) {
                var matches = row.dataset.search.includes(term);
                row.classList.toggle('hidden', !matches);
                if (matches) visibleCount++;
            });
            var noMatches = document.getElementById('inventoryNoMatches');
            if (noMatches) noMatches.classList.toggle('hidden', visibleCount !== 0);
        }
        inventorySearch.addEventListener('input', filterInventoryRows);
        filterInventoryRows();
    }
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
