<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role(['peminjam']);
$pdo = get_pdo();
$idUser = (int)$user['id_user'];

$stmtQuota = $pdo->prepare('SELECT fn_pinjam_aktif(?)');
$stmtQuota->execute([$idUser]);
$pinjamAktif = (int)$stmtQuota->fetchColumn();

$kategoriOptions = $pdo->query('SELECT DISTINCT nama_kategori FROM v_inventaris_alat ORDER BY nama_kategori ASC')->fetchAll(PDO::FETCH_COLUMN);

$q = trim((string)($_GET['q'] ?? ''));
$katFilter = trim((string)($_GET['kategori'] ?? ''));

$where = ['v.stok_tersedia > 0'];
$params = [];

if ($katFilter !== '') {
    $where[] = 'v.nama_kategori = ?';
    $params[] = $katFilter;
}

$whereSql = 'WHERE ' . implode(' AND ', $where);
$stmtKatalog = $pdo->prepare(
    "SELECT v.id_alat, v.kode_alat, v.barcode, v.nama_alat, v.nama_kategori,
            v.kondisi, v.stok_tersedia, v.sedang_dipinjam, v.total_aset, a.keterangan
     FROM v_inventaris_alat v
     JOIN alat a ON v.id_alat = a.id_alat
     {$whereSql}
     ORDER BY v.nama_alat ASC"
);
$stmtKatalog->execute($params);
$katalog = $stmtKatalog->fetchAll();

$pageTitle = 'Katalog Alat Laboratorium';
$pageSubtitle = 'Daftar alat yang tersedia untuk dipinjam dari view v_inventaris_alat';
$activeMenu = 'katalog';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 mb-6">
    <form method="GET" action="<?= e(url('peminjam/katalog.php')) ?>" class="flex flex-1 flex-wrap items-center gap-2.5 rounded-2xl border border-slate-200 bg-white p-2.5 shadow-sm dark:border-slate-800 dark:bg-slate-900/80">
        <label class="relative min-w-[220px] flex-1">
            <span class="sr-only">Cari alat</span>
            <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m21 21-4.5-4.5m2-5.5a7.5 7.5 0 11-15 0 7.5 7.5 0 0115 0z" /></svg>
            <input id="catalogLiveSearch" type="text" name="q" value="<?= e($q) ?>" placeholder="Cari nama, kode, atau barcode..." class="w-full rounded-xl border border-slate-200 bg-slate-50 py-2.5 pl-10 pr-3.5 text-sm dark:border-slate-700 dark:bg-slate-800">
        </label>
        <select name="kategori" class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
            <option value="">Semua Kategori</option>
            <?php foreach ($kategoriOptions as $katName): ?>
                <option value="<?= e($katName) ?>" <?= $katFilter === $katName ? 'selected' : '' ?>><?= e($katName) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:-translate-y-0.5">Cari</button>
        <?php if ($q !== '' || $katFilter !== ''): ?>
            <a href="<?= e(url('peminjam/katalog.php')) ?>" class="rounded-xl border border-slate-200 px-3 py-2.5 text-sm font-medium text-slate-600 transition hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">Reset</a>
        <?php endif; ?>
    </form>

    <div class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border <?= $pinjamAktif >= 3 ? 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-300' : 'border-indigo-200 bg-indigo-50 text-indigo-700 dark:border-indigo-800 dark:bg-indigo-950/40 dark:text-indigo-300' ?> text-xs font-semibold shrink-0">
        <span>Kuota Pinjaman Aktif:</span>
        <span class="font-bold"><?= $pinjamAktif ?> / 3</span>
    </div>
</div>

<?php if (!$katalog): ?>
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-10 text-center text-slate-500 dark:text-slate-400">
        Tidak ada alat tersedia yang sesuai dengan filter pencarian Anda.
    </div>
<?php else: ?>
    <div id="catalogGrid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
        <?php foreach ($katalog as $item):
            $categoryStyle = match (strtolower((string)$item['nama_kategori'])) {
                'komputer' => 'bg-indigo-50 text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-300',
                'jaringan' => 'bg-cyan-50 text-cyan-700 dark:bg-cyan-950/50 dark:text-cyan-300',
                'elektronika' => 'bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300',
                'presentasi' => 'bg-violet-50 text-violet-700 dark:bg-violet-950/50 dark:text-violet-300',
                default => 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
            };
        ?>
            <div class="catalog-item flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition-all duration-200 hover:-translate-y-1 hover:border-indigo-500/50 dark:border-slate-800 dark:bg-slate-900/80" data-search="<?= e(strtolower($item['nama_alat'] . ' ' . $item['kode_alat'] . ' ' . ($item['barcode'] ?? ''))) ?>">
                <div>
                    <div class="flex items-center justify-between gap-2 mb-3">
                        <span class="rounded-lg bg-slate-100 px-2.5 py-1 font-mono text-xs font-bold text-slate-700 dark:bg-slate-800 dark:text-slate-300">
                            <?= e($item['kode_alat']) ?>
                        </span>
                        <?= kondisi_badge($item['kondisi']) ?>
                    </div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white"><?= e($item['nama_alat']) ?></h3>
                    <span class="mt-2 inline-flex rounded-full px-2.5 py-1 text-[10px] font-bold <?= $categoryStyle ?>"><?= e($item['nama_kategori']) ?></span>
                    <p class="mt-2 text-xs text-slate-500 dark:text-slate-400 line-clamp-2">
                        <?= e($item['keterangan'] ?: 'Perangkat praktik Laboratorium RPL siap digunakan.') ?>
                    </p>
                    <div class="barcode-surface my-3 flex justify-center rounded-xl border border-slate-200 bg-white p-2.5 shadow-inner">
                        <svg class="jsbarcode" data-code="<?= e($item['barcode'] ?: $item['kode_alat']) ?>"></svg>
                    </div>
                </div>

                <div class="mt-5 pt-4 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between gap-3">
                    <div>
                        <div class="text-[11px] text-slate-500 dark:text-slate-400">Stok Tersedia</div>
                        <div class="font-mono text-sm font-bold text-emerald-600 dark:text-emerald-400"><?= (int)$item['stok_tersedia'] ?> unit</div>
                    </div>
                    <a href="<?= e(url('peminjam/ajukan.php?id_alat=' . (int)$item['id_alat'])) ?>" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold transition-colors">
                        <span>Pinjam</span>
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" /></svg>
                    </a>
                </div>
            </div>
        <?php endforeach; ?>
        <p id="catalogNoMatches" class="hidden col-span-full rounded-xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500 dark:border-slate-700 dark:text-slate-400">
            Tidak ada alat yang cocok dengan pencarian.
        </p>
    </div>
<?php endif; ?>

<script>
    var catalogSearch = document.getElementById('catalogLiveSearch');
    if (catalogSearch) {
        catalogSearch.addEventListener('input', function () {
            filterCatalogCards();
        });
        function filterCatalogCards() {
            var term = catalogSearch.value.trim().toLocaleLowerCase('id-ID');
            var visibleCount = 0;
            document.querySelectorAll('.catalog-item').forEach(function (card) {
                var matches = card.dataset.search.includes(term);
                card.classList.toggle('hidden', !matches);
                if (matches) visibleCount++;
            });
            var noMatches = document.getElementById('catalogNoMatches');
            if (noMatches) noMatches.classList.toggle('hidden', visibleCount !== 0);
        }
        filterCatalogCards();
    }
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
