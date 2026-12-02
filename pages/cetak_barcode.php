<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role(['admin', 'petugas']);
$pdo = get_pdo();

$categoryStatement = $pdo->prepare('SELECT id_kategori, nama_kategori FROM kategori ORDER BY nama_kategori');
$categoryStatement->execute();
$categories = $categoryStatement->fetchAll();
$categoryFilter = filter_var($_GET['kategori'] ?? '', FILTER_VALIDATE_INT);
$categoryFilter = $categoryFilter !== false && $categoryFilter > 0 ? $categoryFilter : 0;
$singleId = filter_var($_GET['single_id'] ?? ($_GET['id_alat'] ?? ''), FILTER_VALIDATE_INT);
$singleId = $singleId !== false && $singleId > 0 ? $singleId : 0;
$requestedIds = $_GET['selected_ids'] ?? [];
$selectedIds = [];
if (is_array($requestedIds)) {
    foreach ($requestedIds as $value) {
        $id = filter_var($value, FILTER_VALIDATE_INT);
        if ($id !== false && $id > 0) {
            $selectedIds[] = $id;
        }
    }
}
$selectedIds = array_values(array_unique($selectedIds));
$mode = $_GET['mode'] ?? ($singleId > 0 ? 'single' : 'bulk');
if (!is_string($mode)) {
    $mode = '';
}
if (!in_array($mode, ['single', 'bulk'], true)) {
    $mode = 'single';
}
$copies = filter_var($_GET['copies'] ?? ($_GET['salinan'] ?? 1), FILTER_VALIDATE_INT);
$copies = $copies !== false ? max(1, $copies) : 1;

$inventoryQuery = 'SELECT v.id_alat, v.kode_alat, v.barcode, v.nama_alat, v.nama_kategori, v.stok_tersedia
                   FROM v_inventaris_alat v';
$inventoryParams = [];
if ($categoryFilter > 0) {
    $inventoryQuery .= ' JOIN alat a ON a.id_alat = v.id_alat WHERE a.id_kategori = ?';
    $inventoryParams[] = $categoryFilter;
}
$inventoryQuery .= ' ORDER BY v.nama_kategori, v.nama_alat';
$inventoryStatement = $pdo->prepare($inventoryQuery);
$inventoryStatement->execute($inventoryParams);
$inventory = $inventoryStatement->fetchAll();

$printItems = [];
$stockWarnings = [];
$singleStock = null;
if ($mode === 'single' && $singleId > 0) {
    $statement = $pdo->prepare(
        'SELECT id_alat, kode_alat, barcode, nama_alat, nama_kategori, stok_tersedia
         FROM v_inventaris_alat WHERE id_alat = ?'
    );
    $statement->execute([$singleId]);
    $item = $statement->fetch();
    if ($item) {
        $availableStock = (int)$item['stok_tersedia'];
        $singleStock = $availableStock;
        if ($availableStock <= 0) {
            $stockWarnings[] = 'Stok ' . $item['nama_alat'] . ' saat ini 0 unit, tidak ada label yang dapat dicetak.';
        } else {
            if ($copies > $availableStock) {
                $requestedCopies = $copies;
                $stockWarnings[] = 'Jumlah salinan (' . $requestedCopies . ') melebihi stok tersedia untuk '
                    . $item['nama_alat'] . '. Dibatasi maksimal ' . $availableStock . ' label.';
                $copies = max(1, min($copies, $availableStock));
            }
            $printItems = array_fill(0, $copies, $item);
        }
    }
} elseif ($mode === 'bulk' && $selectedIds !== []) {
    $placeholders = implode(',', array_fill(0, count($selectedIds), '?'));
    $printQuery = "SELECT v.id_alat, v.kode_alat, v.barcode, v.nama_alat, v.nama_kategori, v.stok_tersedia
                   FROM v_inventaris_alat v
                   JOIN alat a ON a.id_alat = v.id_alat
                   WHERE v.id_alat IN ({$placeholders})";
    $printParams = $selectedIds;
    if ($categoryFilter > 0) {
        $printQuery .= ' AND a.id_kategori = ?';
        $printParams[] = $categoryFilter;
    }
    $printQuery .= ' ORDER BY v.nama_kategori, v.nama_alat';
    $statement = $pdo->prepare($printQuery);
    $statement->execute($printParams);
    foreach ($statement->fetchAll() as $item) {
        if ((int)$item['stok_tersedia'] <= 0) {
            $stockWarnings[] = 'Stok ' . $item['nama_alat'] . ' saat ini 0 unit, label tidak disertakan.';
            continue;
        }
        $printItems[] = $item;
    }
}

$pageTitle = 'Cetak Label Barcode';
$activeMenu = 'barcode';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="print:hidden mb-6 rounded-2xl border border-slate-200/80 bg-white/90 p-5 shadow-lg shadow-slate-900/5 backdrop-blur dark:border-slate-800/80 dark:bg-slate-900/80">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 class="text-lg font-bold text-slate-900 dark:text-white">Cetak Label Barcode A4</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Pilih satu alat untuk mencetak salinan berulang atau pilih beberapa alat sekaligus.</p>
        </div>
        <button type="button" onclick="window.print()" <?= $printItems ? '' : 'disabled' ?> class="rounded-xl bg-gradient-to-r from-indigo-600 to-violet-600 px-4 py-2.5 text-sm font-bold text-white shadow-lg shadow-indigo-600/20 transition hover:-translate-y-0.5 disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:translate-y-0">Cetak Label (A4)</button>
    </div>

    <?php if ($stockWarnings): ?>
        <div class="mb-4 rounded-xl border px-4 py-3 text-sm font-medium <?= $mode === 'bulk' ? 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-500/25 dark:bg-amber-500/15 dark:text-amber-300' : 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-500/25 dark:bg-rose-500/15 dark:text-rose-300' ?>" role="alert">
            <?php foreach ($stockWarnings as $warning): ?>
                <p><?= e($warning) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form id="barcodeForm" method="GET" action="<?= e(url('pages/cetak_barcode.php')) ?>" class="space-y-4">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <label class="text-sm font-medium text-slate-700 dark:text-slate-300">
                Mode cetak
                <select name="mode" id="barcodeMode" class="mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 dark:border-slate-700 dark:bg-slate-800">
                    <option value="single" <?= $mode === 'single' ? 'selected' : '' ?>>Satuan</option>
                    <option value="bulk" <?= $mode === 'bulk' ? 'selected' : '' ?>>Massal</option>
                </select>
            </label>
            <label id="singleToolField" class="text-sm font-medium text-slate-700 dark:text-slate-300">
                Pilih alat
                <select id="singleToolSelect" name="single_id" class="mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 dark:border-slate-700 dark:bg-slate-800">
                    <option value="">Pilih alat...</option>
                    <?php foreach ($inventory as $item): ?>
                        <option value="<?= (int)$item['id_alat'] ?>" data-stok="<?= (int)$item['stok_tersedia'] ?>" data-nama="<?= e($item['nama_alat']) ?>" <?= $singleId === (int)$item['id_alat'] ? 'selected' : '' ?>>
                            <?= e($item['kode_alat'] . ' · ' . $item['nama_alat'] . ' (Stok: ' . (int)$item['stok_tersedia'] . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label id="copiesField" class="text-sm font-medium text-slate-700 dark:text-slate-300">
                <span id="copiesLabel"><?= $singleStock !== null ? 'Jumlah salinan (maks. ' . max(0, $singleStock) . ' unit)' : 'Jumlah salinan' ?></span>
                <input type="number" id="copiesInput" name="copies" min="1" max="<?= $singleStock !== null ? max(0, $singleStock) : 1 ?>" value="<?= $copies ?>" <?= $mode === 'single' && ($singleStock === null || $singleStock <= 0) ? 'disabled' : '' ?> class="mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 dark:border-slate-700 dark:bg-slate-800">
                <span id="copiesError" class="mt-1.5 hidden text-xs font-medium text-rose-600 dark:text-rose-300" role="alert"></span>
            </label>
            <label id="categoryField" class="text-sm font-medium text-slate-700 dark:text-slate-300">
                Filter kategori
                <select name="kategori" class="mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 dark:border-slate-700 dark:bg-slate-800">
                    <option value="">Semua kategori</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= (int)$category['id_kategori'] ?>" <?= $categoryFilter === (int)$category['id_kategori'] ? 'selected' : '' ?>>
                            <?= e($category['nama_kategori']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>

        <div id="bulkToolField" class="hidden overflow-hidden rounded-xl border border-slate-200 bg-slate-50/70 dark:border-slate-800 dark:bg-slate-950/30">
            <div class="flex items-center justify-between gap-3 border-b border-slate-200 bg-white/70 px-4 py-3 dark:border-slate-800 dark:bg-slate-900/60">
                <span class="text-sm font-semibold text-slate-800 dark:text-slate-200">Pilih alat untuk label massal</span>
                <button type="button" id="selectAllTools" class="text-sm font-semibold text-indigo-600 hover:underline dark:text-indigo-400">Pilih Semua</button>
            </div>
            <div class="grid max-h-56 gap-2 overflow-y-auto p-4 sm:grid-cols-2 lg:grid-cols-3">
                <?php foreach ($inventory as $item): ?>
                    <?php $stockEmpty = (int)$item['stok_tersedia'] <= 0; ?>
                    <label class="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-300">
                        <input type="checkbox" name="selected_ids[]" value="<?= (int)$item['id_alat'] ?>" <?= !$stockEmpty && in_array((int)$item['id_alat'], $selectedIds, true) ? 'checked' : '' ?> <?= $stockEmpty ? 'disabled' : '' ?> class="mt-1 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 disabled:cursor-not-allowed disabled:opacity-50">
                        <span>
                            <strong><?= e($item['kode_alat']) ?></strong> · <?= e($item['nama_alat']) ?>
                            <span class="block text-xs text-slate-500"><?= e($item['nama_kategori']) ?> · Stok: <?= (int)$item['stok_tersedia'] ?> unit</span>
                            <?php if ($stockEmpty): ?>
                                <span class="mt-1 inline-flex rounded-full border border-rose-200 bg-rose-50 px-2 py-0.5 text-[10px] font-semibold text-rose-700 dark:border-rose-500/25 dark:bg-rose-500/15 dark:text-rose-300">Stok Habis</span>
                            <?php endif; ?>
                        </span>
                    </label>
                <?php endforeach; ?>
                <?php if (!$inventory): ?>
                    <p class="text-sm text-slate-500">Tidak ada alat pada kategori ini.</p>
                <?php endif; ?>
            </div>
        </div>

        <button type="submit" id="showLabelsButton" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800" <?= $mode === 'single' && ($singleStock === null || $singleStock <= 0) ? 'disabled' : '' ?>>Tampilkan Label</button>
    </form>
</section>

<section class="barcode-sheet grid grid-cols-3 gap-3 rounded-2xl border border-slate-200 bg-slate-100/70 p-4 shadow-inner dark:border-slate-800 dark:bg-slate-900/40">
    <?php foreach ($printItems as $item): ?>
        <article class="barcode-card break-inside-avoid rounded-lg border border-slate-300 bg-white p-3 text-center text-black">
            <div class="text-[9px] font-bold uppercase tracking-wide">LAB RPL · SMK PGRI 2 PONOROGO</div>
            <div class="mt-1 truncate text-sm font-bold"><?= e($item['nama_alat']) ?></div>
            <div class="text-xs"><?= e($item['nama_kategori']) ?></div>
            <svg class="jsbarcode label-barcode mx-auto mt-1" data-code="<?= e($item['barcode'] ?: $item['kode_alat']) ?>" data-height="45" data-width="1.6" data-font-size="12" data-margin="4"></svg>
        </article>
    <?php endforeach; ?>
</section>

<?php if (!$printItems): ?>
    <p class="rounded-xl border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500 dark:border-slate-700 print:hidden">Pilih alat dan tekan “Tampilkan Label” untuk menyiapkan cetakan.</p>
<?php endif; ?>

<script>
    var modeSelect = document.getElementById('barcodeMode');
    var singleToolField = document.getElementById('singleToolField');
    var singleToolSelect = document.getElementById('singleToolSelect');
    var copiesField = document.getElementById('copiesField');
    var copiesLabel = document.getElementById('copiesLabel');
    var copiesInput = document.getElementById('copiesInput');
    var copiesError = document.getElementById('copiesError');
    var categoryField = document.getElementById('categoryField');
    var bulkToolField = document.getElementById('bulkToolField');
    var showLabelsButton = document.getElementById('showLabelsButton');

    function updateCopiesValidation() {
        var option = singleToolSelect.options[singleToolSelect.selectedIndex];
        var hasTool = Boolean(option && option.value);
        var stock = hasTool ? parseInt(option.dataset.stok || '0', 10) : 0;
        var toolName = hasTool ? option.dataset.nama : '';
        var isSingleMode = modeSelect.value === 'single';
        var valid = false;
        var errorMessage = '';

        copiesInput.min = '1';
        copiesInput.max = String(stock);
        copiesLabel.textContent = hasTool
            ? 'Jumlah salinan (maks. ' + stock + ' unit)'
            : 'Jumlah salinan';
        copiesInput.disabled = isSingleMode && (!hasTool || stock <= 0);

        if (!isSingleMode) {
            copiesInput.disabled = true;
            copiesError.textContent = '';
            copiesError.classList.add('hidden');
            copiesInput.classList.remove('border-rose-500', 'dark:border-rose-400');
            showLabelsButton.disabled = false;
            return true;
        }

        if (!hasTool) {
            errorMessage = 'Pilih alat terlebih dahulu.';
        } else if (stock <= 0) {
            errorMessage = 'Stok alat habis (0 unit).';
        } else {
            var requestedCopies = Number(copiesInput.value);
            if (!Number.isInteger(requestedCopies) || requestedCopies < 1) {
                errorMessage = 'Jumlah salinan minimal 1 label.';
            } else if (requestedCopies > stock) {
                errorMessage = 'Melebihi stok! Maksimal cetak untuk ' + toolName + ' adalah ' + stock + ' label.';
            } else {
                valid = true;
            }
        }

        copiesError.textContent = errorMessage;
        copiesError.classList.toggle('hidden', valid);
        copiesInput.classList.toggle('border-rose-500', !valid && hasTool);
        copiesInput.classList.toggle('dark:border-rose-400', !valid && hasTool);
        showLabelsButton.disabled = !valid;
        return valid;
    }

    function syncBarcodeMode() {
        var single = modeSelect.value === 'single';
        singleToolField.classList.toggle('hidden', !single);
        copiesField.classList.toggle('hidden', !single);
        bulkToolField.classList.toggle('hidden', single);
        categoryField.classList.toggle('hidden', single);
        updateCopiesValidation();
    }

    modeSelect.addEventListener('change', syncBarcodeMode);
    singleToolSelect.addEventListener('change', updateCopiesValidation);
    copiesInput.addEventListener('input', updateCopiesValidation);
    copiesInput.addEventListener('change', updateCopiesValidation);
    document.getElementById('barcodeForm').addEventListener('submit', function (event) {
        if (modeSelect.value === 'single' && !updateCopiesValidation()) {
            event.preventDefault();
            if (!copiesInput.disabled) copiesInput.focus();
        }
    });
    syncBarcodeMode();

    document.getElementById('selectAllTools').addEventListener('click', function () {
        document.querySelectorAll('input[name="selected_ids[]"]').forEach(function (checkbox) {
            if (!checkbox.disabled) checkbox.checked = true;
        });
    });
</script>
<style>
    @page { size: A4 portrait; margin: 10mm; }
    .barcode-card { page-break-inside: avoid; }
    @media print {
        html, body { background: #fff !important; color: #000 !important; }
        body * { color: #000 !important; }
        .print\:hidden { display: none !important; }
        .print-container { padding: 0 !important; margin: 0 !important; width: 100% !important; }
        .barcode-sheet { background: #fff !important; border: 0 !important; box-shadow: none !important; padding: 0 !important; }
        .barcode-sheet { display: grid !important; grid-template-columns: repeat(3, minmax(0, 1fr)) !important; gap: 12px !important; }
        .barcode-card { background: #fff !important; border: 1px solid #000 !important; }
    }
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
