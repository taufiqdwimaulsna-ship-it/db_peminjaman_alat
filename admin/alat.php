<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role(['admin']);
$pdo = get_pdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf('admin/alat.php');
    $postString = static function (string $key): string {
        $value = $_POST[$key] ?? '';
        return is_string($value) ? trim($value) : '';
    };
    $action = $postString('action');
    $stringLength = static fn (string $value): int => function_exists('mb_strlen')
        ? mb_strlen($value, 'UTF-8')
        : strlen($value);

    try {
        if ($action === 'create') {
            $idKategori = filter_var($_POST['id_kategori'] ?? null, FILTER_VALIDATE_INT);
            $idKategori = $idKategori === false || $idKategori === null ? 0 : $idKategori;
            $kodeAlat = $postString('kode_alat');
            $barcode = $postString('barcode');
            $namaAlat = $postString('nama_alat');
            $stokValue = filter_var($_POST['stok'] ?? null, FILTER_VALIDATE_INT);
            $stok = $stokValue === false || $stokValue === null ? -1 : $stokValue;
            $kondisi = $postString('kondisi') ?: 'baik';
            $keterangan = $postString('keterangan');

            if ($idKategori <= 0 || $kodeAlat === '' || $namaAlat === '') {
                set_flash('error', 'Kategori, kode alat, dan nama alat wajib diisi.');
            } elseif (
                $stringLength($kodeAlat) > 20
                || $stringLength($barcode) > 30
                || $stringLength($namaAlat) > 100
            ) {
                set_flash('error', 'Kode alat maksimal 20 karakter, barcode 30 karakter, dan nama alat 100 karakter.');
            } elseif ($stok < 0) {
                set_flash('error', 'Stok awal alat tidak boleh negatif.');
            } elseif (!in_array($kondisi, ['baik', 'rusak ringan', 'rusak berat'], true)) {
                set_flash('error', 'Pilihan kondisi alat tidak valid.');
            } else {
                // Jika barcode dikosongkan, kirim NULL agar trigger trg_alat_bi_barcode mengisi barcode = kode_alat
                $stmt = $pdo->prepare(
                    'INSERT INTO alat (id_kategori, kode_alat, barcode, nama_alat, stok, kondisi, keterangan)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $idKategori,
                    $kodeAlat,
                    $barcode !== '' ? $barcode : null,
                    $namaAlat,
                    $stok,
                    $kondisi,
                    $keterangan !== '' ? $keterangan : null,
                ]);
                set_flash('success', 'Alat "' . $namaAlat . '" (' . $kodeAlat . ') berhasil ditambahkan.');
            }
        } elseif ($action === 'restok_barcode') {
            $idAlat = filter_var($_POST['id_alat'] ?? null, FILTER_VALIDATE_INT);
            $tambahStok = filter_var($_POST['tambah_stok'] ?? null, FILTER_VALIDATE_INT);

            if ($idAlat === false || $idAlat === null || $idAlat < 1) {
                set_flash('error', 'Alat yang akan ditambah stoknya tidak valid.');
            } elseif ($tambahStok === false || $tambahStok === null || $tambahStok < 1) {
                set_flash('error', 'Jumlah tambahan stok harus berupa bilangan bulat minimal 1.');
            } else {
                $pdo->beginTransaction();
                $alatStatement = $pdo->prepare(
                    'SELECT nama_alat, kode_alat, barcode FROM alat WHERE id_alat = ? FOR UPDATE'
                );
                $alatStatement->execute([$idAlat]);
                $alat = $alatStatement->fetch(PDO::FETCH_ASSOC);
                $alatStatement->closeCursor();

                if (!$alat) {
                    $pdo->rollBack();
                    set_flash('error', 'Alat tidak ditemukan; stok tidak diubah.');
                } else {
                    $updateStatement = $pdo->prepare('UPDATE alat SET stok = stok + ? WHERE id_alat = ?');
                    $updateStatement->execute([$tambahStok, $idAlat]);

                    $barcodeLog = trim((string)($alat['barcode'] ?? ''));
                    if ($barcodeLog === '') {
                        $barcodeLog = (string)$alat['kode_alat'];
                    }
                    $details = sprintf(
                        '%s (barcode: %s), stok ditambah %d unit.',
                        (string)$alat['nama_alat'],
                        $barcodeLog !== '' ? $barcodeLog : '-',
                        $tambahStok
                    );
                    $logStatement = $pdo->prepare(
                        'INSERT INTO log_aktivitas (id_user, aktivitas, keterangan) VALUES (?, ?, ?)'
                    );
                    $logStatement->execute([
                        (int)$user['id_user'],
                        'TAMBAH STOK BARCODE',
                        $details,
                    ]);
                    $pdo->commit();
                    set_flash('success', 'Stok "' . $alat['nama_alat'] . '" berhasil ditambah ' . $tambahStok . ' unit.');
                }
            }
        } elseif ($action === 'update') {
            $idAlatValue = filter_var($_POST['id_alat'] ?? null, FILTER_VALIDATE_INT);
            $idKategoriValue = filter_var($_POST['id_kategori'] ?? null, FILTER_VALIDATE_INT);
            $idAlat = $idAlatValue === false || $idAlatValue === null ? 0 : $idAlatValue;
            $idKategori = $idKategoriValue === false || $idKategoriValue === null ? 0 : $idKategoriValue;
            $kodeAlat = $postString('kode_alat');
            $barcode = $postString('barcode');
            $namaAlat = $postString('nama_alat');
            $stokValue = filter_var($_POST['stok'] ?? null, FILTER_VALIDATE_INT);
            $stok = $stokValue === false || $stokValue === null ? -1 : $stokValue;
            $kondisi = $postString('kondisi') ?: 'baik';
            $keterangan = $postString('keterangan');

            if ($idAlat <= 0 || $idKategori <= 0 || $kodeAlat === '' || $namaAlat === '') {
                set_flash('error', 'Data alat belum lengkap.');
            } elseif (
                $stringLength($kodeAlat) > 20
                || $stringLength($barcode) > 30
                || $stringLength($namaAlat) > 100
            ) {
                set_flash('error', 'Kode alat maksimal 20 karakter, barcode 30 karakter, dan nama alat 100 karakter.');
            } elseif (!in_array($kondisi, ['baik', 'rusak ringan', 'rusak berat'], true)) {
                set_flash('error', 'Pilihan kondisi alat tidak valid.');
            } else {
                // Trigger trg_alat_bu_cek_stok otomatis menolak stok < 0 dengan SQLSTATE '45000'
                $stmt = $pdo->prepare(
                    'UPDATE alat
                     SET id_kategori = ?, kode_alat = ?, barcode = ?, nama_alat = ?, stok = ?, kondisi = ?, keterangan = ?
                     WHERE id_alat = ?'
                );
                $stmt->execute([
                    $idKategori,
                    $kodeAlat,
                    $barcode !== '' ? $barcode : null,
                    $namaAlat,
                    $stok,
                    $kondisi,
                    $keterangan !== '' ? $keterangan : null,
                    $idAlat,
                ]);
                set_flash('success', 'Data alat "' . $namaAlat . '" berhasil diperbarui.');
            }
        } elseif ($action === 'delete') {
            $idAlat = (int)($_POST['id_alat'] ?? 0);
            if ($idAlat <= 0) {
                set_flash('error', 'Data alat tidak ditemukan.');
            } else {
                $stmt = $pdo->prepare('DELETE FROM alat WHERE id_alat = ?');
                $stmt->execute([$idAlat]);
                set_flash('success', 'Data alat berhasil dihapus.');
            }
        }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('error', handle_pdo_exception($e, 'Gagal memproses data alat.'));
    }

    redirect('admin/alat.php');
}

$kategoriStatement = $pdo->prepare('SELECT id_kategori, nama_kategori FROM kategori ORDER BY nama_kategori ASC');
$kategoriStatement->execute();
$kategoriOptions = $kategoriStatement->fetchAll();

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

$stmtAlat = $pdo->prepare(
    "SELECT v.id_alat, v.kode_alat, v.barcode, v.nama_alat, v.nama_kategori,
            v.kondisi, v.stok_tersedia, v.sedang_dipinjam, v.total_aset,
            a.id_kategori, a.keterangan
     FROM v_inventaris_alat v
     JOIN alat a ON v.id_alat = a.id_alat
     {$whereSql}
     ORDER BY v.kode_alat ASC"
);
$stmtAlat->execute($params);
$alatList = $stmtAlat->fetchAll();

$pageTitle = 'Alat & Inventaris';
$pageSubtitle = 'Data inventaris dari view v_inventaris_alat serta manajemen CRUD alat';
$activeMenu = 'alat';

require_once __DIR__ . '/../includes/header.php';
?>

<section class="mb-5 rounded-2xl border border-[#DCE3DC] bg-[#FAFBF9] p-4 shadow-[0_1px_3px_rgba(15,23,42,0.04)] dark:border-[#293239] dark:bg-[#1B2126] sm:p-5">
    <div class="flex flex-col gap-3 lg:flex-row lg:items-end">
        <div class="min-w-0 flex-1">
            <label for="inputScanBarcode" class="mb-1.5 block text-sm font-bold text-[#1E2930] dark:text-[#E2E7EB]">Scan Barcode Cepat</label>
            <p class="mb-2 text-xs text-[#738086] dark:text-[#94A3AE]">Scan untuk membuka data alat atau menambahkan alat baru.</p>
            <input id="inputScanBarcode" type="text" maxlength="30" autocomplete="off" autofocus placeholder="Arahkan kursor ke sini lalu scan dengan Scanner USB, atau ketik kode lalu tekan Enter..." class="w-full rounded-xl border border-[#CCD6D0] bg-[#FAFBF9] px-3.5 py-3 text-sm text-[#1E2930] placeholder:text-[#738086] focus:border-[#0F766E] focus:ring-2 focus:ring-[#0F766E]/20 dark:border-[#293239] dark:bg-[#121619] dark:text-[#E2E7EB] dark:placeholder:text-[#94A3AE] dark:focus:border-[#2DD4BF]">
        </div>
        <div class="flex shrink-0 flex-wrap gap-2">
            <button id="checkScanBarcodeBtn" type="button" class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#0F766E] px-4 py-3 text-sm font-semibold text-[#F4FAFA] transition hover:bg-[#115E59] dark:bg-[#0D9488] dark:hover:bg-[#0F766E]">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m21 21-4.5-4.5m2-5.5a7.5 7.5 0 1 1-15 0 7.5 7.5 0 0 1 15 0Z" /></svg>
                Cek / Tambah
            </button>
            <button id="openCameraScannerBtn" type="button" class="inline-flex items-center justify-center gap-2 rounded-xl border border-[#B8D5CF] bg-[#F1F7F5] px-4 py-3 text-sm font-semibold text-[#0F766E] transition hover:border-[#0F766E] hover:bg-[#E4F1ED] dark:border-[#28534F] dark:bg-[#172B2A] dark:text-[#5EEAD4] dark:hover:border-[#2DD4BF] dark:hover:bg-[#1C3835]">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 8a2 2 0 0 1 2-2h2l1.5-2h7L17 6h2a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8Z" /><circle cx="12" cy="13" r="3.5" stroke-width="1.8" /></svg>
                Scan Kamera
            </button>
        </div>
    </div>
    <p id="scanFeedback" class="mt-3 hidden rounded-lg border px-3 py-2 text-sm" role="status" aria-live="polite"></p>
</section>

<div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 mb-6">
    <form method="GET" action="<?= e(url('admin/alat.php')) ?>" class="flex flex-1 flex-wrap items-center gap-2.5 rounded-2xl border border-slate-200 bg-white p-2.5 shadow-sm dark:border-slate-800 dark:bg-slate-900/80">
        <label class="relative min-w-[220px] flex-1">
            <span class="sr-only">Cari alat</span>
            <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m21 21-4.5-4.5m2-5.5a7.5 7.5 0 11-15 0 7.5 7.5 0 0115 0z" /></svg>
            <input id="liveAlatSearch" type="text" name="q" value="<?= e($q) ?>" placeholder="Cari kode, barcode, atau nama alat..." class="w-full rounded-xl border border-slate-200 bg-slate-50 py-2.5 pl-10 pr-3.5 text-sm dark:border-slate-700 dark:bg-slate-800">
        </label>
        <select name="kategori" class="rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-sm">
            <option value="">Semua Kategori</option>
            <?php foreach ($kategoriOptions as $kat): ?>
                <option value="<?= (int)$kat['id_kategori'] ?>" <?= $katFilter === (int)$kat['id_kategori'] ? 'selected' : '' ?>>
                    <?= e($kat['nama_kategori']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <select name="kondisi" class="rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-sm">
            <option value="">Semua Kondisi</option>
            <option value="baik" <?= $kondisiFilter === 'baik' ? 'selected' : '' ?>>Baik</option>
            <option value="rusak ringan" <?= $kondisiFilter === 'rusak ringan' ? 'selected' : '' ?>>Rusak Ringan</option>
            <option value="rusak berat" <?= $kondisiFilter === 'rusak berat' ? 'selected' : '' ?>>Rusak Berat</option>
        </select>
        <button type="submit" class="rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white">Cari</button>
        <?php if ($q !== '' || $katFilter > 0 || $kondisiFilter !== ''): ?>
            <a href="<?= e(url('admin/alat.php')) ?>" class="px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-sm">Reset</a>
        <?php endif; ?>
    </form>

    <button type="button" onclick="openCreateAlatModal()" class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold shadow-sm shrink-0">
        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
        <span>Tambah Alat</span>
    </button>
    <a href="<?= e(url('pages/cetak_barcode.php')) ?>" class="inline-flex items-center justify-center rounded-xl border border-indigo-200 px-4 py-2.5 text-sm font-semibold text-indigo-700 hover:bg-indigo-50 dark:border-indigo-800 dark:text-indigo-300 dark:hover:bg-indigo-950/40">
        Cetak Barcode Massal
    </a>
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
                    <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Tersedia</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Dipinjam</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Total Aset</th>
                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                <?php if (!$alatList): ?>
                    <tr>
                        <td id="alatNoMatches" colspan="8" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">Data alat tidak ditemukan.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($alatList as $row):
                        $payload = htmlspecialchars(json_encode($row, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                    ?>
                        <tr class="alat-row hover:bg-slate-50/70 dark:hover:bg-slate-800/40" data-search="<?= e(strtolower($row['nama_alat'] . ' ' . $row['kode_alat'] . ' ' . ($row['barcode'] ?? ''))) ?>">
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="font-mono text-xs font-bold text-indigo-600 dark:text-indigo-400"><?= e($row['kode_alat']) ?></div>
                                <div class="barcode-surface bg-white p-1.5 rounded w-fit">
                                    <svg class="jsbarcode" data-code="<?= e($row['barcode'] ?: $row['kode_alat']) ?>" data-height="28" data-width="1.15" data-font-size="9" data-margin="2"></svg>
                                </div>
                                <div class="font-mono text-[11px] text-slate-500 dark:text-slate-400"><?= e($row['barcode'] ?: $row['kode_alat']) ?></div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900 dark:text-white"><?= e($row['nama_alat']) ?></div>
                                <?php if (!empty($row['keterangan'])): ?>
                                    <div class="text-xs text-slate-500 dark:text-slate-400 truncate max-w-xs"><?= e($row['keterangan']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-slate-700 dark:text-slate-300"><?= e($row['nama_kategori']) ?></td>
                            <td class="px-4 py-3 text-center whitespace-nowrap"><?= kondisi_badge($row['kondisi']) ?></td>
                            <td class="px-4 py-3 text-center font-bold <?= (int)$row['stok_tersedia'] > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' ?>">
                                <?= (int)$row['stok_tersedia'] ?>
                            </td>
                            <td class="px-4 py-3 text-center font-semibold text-blue-600 dark:text-blue-400"><?= (int)$row['sedang_dipinjam'] ?></td>
                            <td class="px-4 py-3 text-center font-bold text-slate-900 dark:text-white"><?= (int)$row['total_aset'] ?></td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <a href="<?= e(url('pages/cetak_barcode.php?id_alat=' . (int)$row['id_alat'])) ?>" target="_blank" rel="noopener" class="px-2.5 py-1.5 rounded-lg border border-indigo-200 dark:border-indigo-800 hover:bg-indigo-50 dark:hover:bg-indigo-950/40 text-xs font-medium text-indigo-700 dark:text-indigo-300">
                                        Cetak Barcode
                                    </a>
                                    <button type="button" onclick="openEditAlatModal(<?= $payload ?>)" class="px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 text-xs font-medium text-slate-700 dark:text-slate-200">
                                        Edit
                                    </button>
                                    <form method="POST" action="<?= e(url('admin/alat.php')) ?>" class="inline" data-confirm="<?= e('Hapus alat ' . $row['nama_alat'] . '?') ?>" onsubmit="return confirm(this.dataset.confirm)">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id_alat" value="<?= (int)$row['id_alat'] ?>">
                                        <button type="submit" class="px-2.5 py-1.5 rounded-lg border border-rose-200 dark:border-rose-800/70 bg-rose-50 dark:bg-rose-950/30 hover:bg-rose-100 dark:hover:bg-rose-900/50 text-xs font-medium text-rose-700 dark:text-rose-300">
                                            Hapus
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr id="alatNoMatches" class="hidden">
                        <td colspan="8" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">Tidak ada alat yang cocok dengan pencarian.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Tambah Alat -->
<div id="modalCreateAlat" data-modal class="hidden fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 w-full max-w-lg shadow-xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
            <h3 class="text-base font-bold text-slate-900 dark:text-white">Tambah Alat Baru</h3>
            <button type="button" onclick="closeModal('modalCreateAlat')" class="p-1 text-slate-400 hover:text-slate-600">✕</button>
        </div>
        <form method="POST" action="<?= e(url('admin/alat.php')) ?>" class="p-5 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div id="barcodeNewNotice" class="hidden rounded-xl border border-teal-200 bg-teal-50/80 px-3.5 py-3 text-sm font-medium text-teal-800 dark:border-teal-500/25 dark:bg-teal-500/10 dark:text-teal-300" role="status">
                Barcode baru terdeteksi — lengkapi detail alat di bawah.
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Kode Alat *</label>
                    <input id="create_kode_alat" type="text" name="kode_alat" required maxlength="20" placeholder="cth: ALT-010" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Barcode (Opsional)</label>
                    <input id="create_barcode" type="text" name="barcode" maxlength="30" placeholder="Kosong = otomatis Kode Alat" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
                    <p class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">Kosongkan agar otomatis terisi sama dengan Kode Alat oleh trigger <code>trg_alat_bi_barcode</code>.</p>
                </div>
            </div>
            <div class="rounded-xl border border-[#DCE3DC] bg-[#F1F4F1] p-3 dark:border-[#293239] dark:bg-[#161B1F]">
                <p class="mb-2 text-[11px] font-semibold uppercase tracking-wide text-[#556268] dark:text-[#94A3AE]">Preview barcode</p>
                <div class="barcode-surface flex min-h-16 items-center justify-center rounded-lg border border-[#E3E7E3] bg-white p-2 dark:border-[#E3E7E3]">
                    <svg id="newBarcodePreview" class="jsbarcode" data-code="ALT-010" data-height="36" data-width="1.25" data-font-size="10" data-margin="2"></svg>
                </div>
                <p id="newBarcodePreviewText" class="mt-1.5 text-center font-mono text-[11px] text-[#556268] dark:text-[#94A3AE]"></p>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Nama Alat *</label>
                <input id="create_nama_alat" type="text" name="nama_alat" required maxlength="100" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Kategori *</label>
                    <select name="id_kategori" required class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
                        <?php foreach ($kategoriOptions as $kat): ?>
                            <option value="<?= (int)$kat['id_kategori'] ?>"><?= e($kat['nama_kategori']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Stok Tersedia *</label>
                    <input type="number" name="stok" min="0" value="1" required class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Kondisi</label>
                    <select name="kondisi" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
                        <option value="baik">Baik</option>
                        <option value="rusak ringan">Rusak Ringan</option>
                        <option value="rusak berat">Rusak Berat</option>
                    </select>
                </div>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Keterangan</label>
                <textarea name="keterangan" rows="2" maxlength="255" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm"></textarea>
            </div>
            <div class="pt-2 flex justify-end gap-2">
                <button type="button" onclick="closeModal('modalCreateAlat')" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-sm font-medium">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold">Simpan Alat</button>
            </div>
        </form>
    </div>
</div>

<div id="modalRestokBarcode" data-modal class="hidden fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
    <div class="w-full max-w-lg overflow-hidden rounded-2xl border border-[#DCE3DC] bg-[#FAFBF9] shadow-xl dark:border-[#293239] dark:bg-[#1B2126]">
        <div class="flex items-center justify-between border-b border-[#DCE3DC] px-5 py-4 dark:border-[#293239]">
            <div>
                <h3 class="text-base font-bold text-[#1E2930] dark:text-[#E2E7EB]">Alat Sudah Terdaftar</h3>
                <p class="mt-0.5 text-xs text-[#738086] dark:text-[#94A3AE]">Periksa detail lalu tambahkan stok.</p>
            </div>
            <button type="button" onclick="closeModal('modalRestokBarcode')" class="rounded-lg p-2 text-[#738086] transition hover:bg-[#E8ECE8] dark:text-[#94A3AE] dark:hover:bg-[#21282F]" aria-label="Tutup">✕</button>
        </div>
        <div class="space-y-4 p-5">
            <div class="grid gap-4 sm:grid-cols-[1fr_auto] sm:items-center">
                <div class="min-w-0">
                    <p id="restockAlatNama" class="truncate text-lg font-bold text-[#1E2930] dark:text-[#E2E7EB]"></p>
                    <p class="mt-1 text-sm text-[#556268] dark:text-[#94A3AE]"><span id="restockAlatKode" class="font-mono font-semibold"></span> · <span id="restockAlatKategori"></span></p>
                    <p class="mt-2 text-sm text-[#556268] dark:text-[#94A3AE]">Stok tersedia: <strong id="restockAlatStok" class="tabular-nums text-[#0F766E] dark:text-[#5EEAD4]"></strong></p>
                </div>
                <div class="barcode-surface rounded-lg border border-[#E3E7E3] bg-white p-2">
                    <svg id="restockBarcodePreview" class="jsbarcode" data-code="ALT-010" data-height="48" data-width="1.5" data-font-size="11" data-margin="2"></svg>
                </div>
            </div>
            <form method="POST" action="<?= e(url('admin/alat.php')) ?>" class="space-y-4">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="restok_barcode">
                <input id="restockAlatId" type="hidden" name="id_alat" value="">
                <div>
                    <label for="restockAmount" class="mb-1.5 block text-sm font-semibold text-[#1E2930] dark:text-[#E2E7EB]">Tambah stok</label>
                    <input id="restockAmount" type="number" name="tambah_stok" min="1" step="1" value="1" required class="w-full rounded-xl border border-[#CCD6D0] bg-[#FAFBF9] px-3 py-2.5 text-sm text-[#1E2930] focus:border-[#0F766E] focus:ring-2 focus:ring-[#0F766E]/20 dark:border-[#293239] dark:bg-[#121619] dark:text-[#E2E7EB] dark:focus:border-[#2DD4BF]">
                    <div class="mt-2 flex gap-2">
                        <button type="button" data-restock-amount="1" class="rounded-lg border border-[#DCE3DC] px-3 py-1.5 text-xs font-semibold text-[#556268] hover:border-[#0F766E] dark:border-[#293239] dark:text-[#E2E7EB] dark:hover:border-[#2DD4BF]">+1</button>
                        <button type="button" data-restock-amount="5" class="rounded-lg border border-[#DCE3DC] px-3 py-1.5 text-xs font-semibold text-[#556268] hover:border-[#0F766E] dark:border-[#293239] dark:text-[#E2E7EB] dark:hover:border-[#2DD4BF]">+5</button>
                        <button type="button" data-restock-amount="10" class="rounded-lg border border-[#DCE3DC] px-3 py-1.5 text-xs font-semibold text-[#556268] hover:border-[#0F766E] dark:border-[#293239] dark:text-[#E2E7EB] dark:hover:border-[#2DD4BF]">+10</button>
                    </div>
                </div>
                <div class="flex flex-wrap justify-end gap-2 pt-1">
                    <button type="button" onclick="closeModal('modalRestokBarcode')" class="rounded-xl border border-[#DCE3DC] px-4 py-2 text-sm font-semibold text-[#556268] hover:bg-[#E8ECE8] dark:border-[#293239] dark:text-[#E2E7EB] dark:hover:bg-[#21282F]">Batal</button>
                    <button type="submit" class="rounded-xl bg-[#0F766E] px-4 py-2 text-sm font-semibold text-[#F4FAFA] transition hover:bg-[#115E59] dark:bg-[#0D9488] dark:hover:bg-[#0F766E]">Simpan Tambahan Stok</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div id="modalCameraScanner" class="hidden fixed inset-0 z-[60] flex items-center justify-center bg-[#121619]/75 p-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="cameraScannerTitle">
    <div class="w-full max-w-xl overflow-hidden rounded-2xl border border-[#DCE3DC] bg-[#FAFBF9] shadow-2xl dark:border-[#293239] dark:bg-[#1B2126]">
        <div class="flex items-center justify-between border-b border-[#DCE3DC] px-5 py-4 dark:border-[#293239]">
            <div>
                <h3 id="cameraScannerTitle" class="font-bold text-[#1E2930] dark:text-[#E2E7EB]">Scan Barcode dengan Kamera</h3>
                <p class="mt-0.5 text-xs text-[#738086] dark:text-[#94A3AE]">Arahkan barcode ke dalam bingkai pemindai.</p>
            </div>
            <button id="closeCameraScannerBtn" type="button" class="rounded-lg p-2 text-[#738086] transition hover:bg-[#E8ECE8] dark:text-[#94A3AE] dark:hover:bg-[#21282F]" aria-label="Tutup pemindai">✕</button>
        </div>
        <div class="p-5">
            <div id="cameraSelectWrap" class="mb-3 hidden">
                <label for="cameraSelect" class="mb-1.5 block text-sm font-semibold text-[#1E2930] dark:text-[#E2E7EB]">Pilih kamera</label>
                <select id="cameraSelect" class="w-full rounded-xl border border-[#CCD6D0] bg-[#FAFBF9] px-3 py-2.5 text-sm text-[#1E2930] focus:border-[#0F766E] focus:ring-2 focus:ring-[#0F766E]/20 dark:border-[#293239] dark:bg-[#121619] dark:text-[#E2E7EB] dark:focus:border-[#2DD4BF]"></select>
            </div>
            <div id="reader" class="overflow-hidden rounded-xl border border-[#DCE3DC] bg-white dark:border-[#293239]"></div>
            <p id="cameraScannerStatus" class="mt-3 rounded-lg bg-[#F1F4F1] px-3 py-2 text-sm text-[#556268] dark:bg-[#161B1F] dark:text-[#94A3AE]" role="status" aria-live="polite">Menyiapkan kamera…</p>
            <div class="mt-4 rounded-xl border border-[#DCE3DC] bg-[#F1F4F1] p-4 dark:border-[#293239] dark:bg-[#161B1F]">
                <label for="barcodeImageFile" class="block text-sm font-semibold text-[#1E2930] dark:text-[#E2E7EB]">Upload Gambar Barcode</label>
                <p class="mt-1 text-xs text-[#738086] dark:text-[#94A3AE]">Pilih gambar yang menampilkan barcode dengan jelas.</p>
                <input id="barcodeImageFile" type="file" accept="image/*" class="mt-3 block w-full cursor-pointer rounded-lg border border-[#DCE3DC] bg-[#FAFBF9] p-2 text-sm text-[#556268] file:mr-3 file:rounded-md file:border-0 file:bg-[#0F766E] file:px-3 file:py-1.5 file:font-semibold file:text-white hover:file:bg-[#115E59] dark:border-[#293239] dark:bg-[#121619] dark:text-[#E2E7EB] dark:file:bg-[#0D9488] dark:hover:file:bg-[#0F766E]">
                <p id="barcodeImageStatus" class="mt-2 hidden text-sm text-[#556268] dark:text-[#94A3AE]" role="status" aria-live="polite"></p>
            </div>
            <div class="mt-4 flex justify-end">
                <button type="button" onclick="closeCameraScanner()" class="rounded-xl border border-[#DCE3DC] px-4 py-2 text-sm font-semibold text-[#556268] hover:bg-[#E8ECE8] dark:border-[#293239] dark:text-[#E2E7EB] dark:hover:bg-[#21282F]">Tutup Kamera</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Edit Alat -->
<div id="modalEditAlat" data-modal class="hidden fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 w-full max-w-lg shadow-xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
            <h3 class="text-base font-bold text-slate-900 dark:text-white">Edit Data Alat</h3>
            <button type="button" onclick="closeModal('modalEditAlat')" class="p-1 text-slate-400 hover:text-slate-600">✕</button>
        </div>
        <form method="POST" action="<?= e(url('admin/alat.php')) ?>" class="p-5 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id_alat" id="edit_id_alat">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Kode Alat *</label>
                    <input type="text" name="kode_alat" id="edit_kode_alat" required maxlength="20" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Barcode</label>
                    <input type="text" name="barcode" id="edit_barcode" maxlength="30" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
                </div>
            </div>
            <div class="rounded-xl border border-[#DCE3DC] bg-[#F1F4F1] p-3 dark:border-[#293239] dark:bg-[#161B1F]">
                <p class="mb-2 text-[11px] font-semibold uppercase tracking-wide text-[#556268] dark:text-[#94A3AE]">Preview barcode</p>
                <div class="barcode-surface flex min-h-16 items-center justify-center rounded-lg border border-[#E3E7E3] bg-white p-2">
                    <svg id="editBarcodePreview" class="jsbarcode" data-code="ALT-010" data-height="36" data-width="1.25" data-font-size="10" data-margin="2"></svg>
                </div>
                <p id="editBarcodePreviewText" class="mt-1.5 text-center font-mono text-[11px] text-[#556268] dark:text-[#94A3AE]"></p>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Nama Alat *</label>
                <input type="text" name="nama_alat" id="edit_nama_alat" required maxlength="100" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Kategori *</label>
                    <select name="id_kategori" id="edit_id_kategori_alat" required class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
                        <?php foreach ($kategoriOptions as $kat): ?>
                            <option value="<?= (int)$kat['id_kategori'] ?>"><?= e($kat['nama_kategori']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Stok Tersedia *</label>
                    <input type="number" name="stok" id="edit_stok" min="0" required class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Kondisi</label>
                    <select name="kondisi" id="edit_kondisi" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
                        <option value="baik">Baik</option>
                        <option value="rusak ringan">Rusak Ringan</option>
                        <option value="rusak berat">Rusak Berat</option>
                    </select>
                </div>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Keterangan</label>
                <textarea name="keterangan" id="edit_keterangan" rows="2" maxlength="255" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm"></textarea>
            </div>
            <div class="pt-2 flex justify-end gap-2">
                <button type="button" onclick="closeModal('modalEditAlat')" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-sm font-medium">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script>
    var scanInput = document.getElementById('inputScanBarcode');
    var scanFeedback = document.getElementById('scanFeedback');
    var barcodeLookupRunning = false;
    var html5Scanner = null;
    var scannerRunning = false;
    var scannerStartPromise = null;
    var cameraResultHandled = false;
    var cameraScannerStarting = false;
    var cameraCloseRequested = false;

    function showScanFeedback(message, tone) {
        if (!scanFeedback) return;
        scanFeedback.textContent = message;
        scanFeedback.className = 'mt-3 rounded-lg border px-3 py-2 text-sm';
        var tones = {
            success: 'border-emerald-200 bg-emerald-50/80 text-emerald-800 dark:border-emerald-500/25 dark:bg-emerald-500/10 dark:text-emerald-300',
            error: 'border-rose-200 bg-rose-50/80 text-rose-700 dark:border-rose-500/25 dark:bg-rose-500/10 dark:text-rose-300',
            info: 'border-teal-200 bg-teal-50/80 text-teal-800 dark:border-teal-500/25 dark:bg-teal-500/10 dark:text-teal-300'
        };
        scanFeedback.classList.add.apply(scanFeedback.classList, (tones[tone] || tones.info).split(' '));
    }

    function playScanBeep() {
        try {
            var AudioContextClass = window.AudioContext || window.webkitAudioContext;
            if (!AudioContextClass) return;
            var context = new AudioContextClass();
            var oscillator = context.createOscillator();
            var gain = context.createGain();
            oscillator.type = 'sine';
            oscillator.frequency.setValueAtTime(880, context.currentTime);
            gain.gain.setValueAtTime(0.08, context.currentTime);
            gain.gain.exponentialRampToValueAtTime(0.001, context.currentTime + 0.12);
            oscillator.connect(gain);
            gain.connect(context.destination);
            oscillator.start();
            oscillator.stop(context.currentTime + 0.12);
            window.setTimeout(function () {
                if (typeof context.close === 'function') context.close().catch(function () {});
            }, 180);
        } catch (error) {
            // Audio is optional; barcode lookup remains usable when the browser blocks it.
        }
    }

    function renderBarcodePreview(svgId, textId, rawValue) {
        var svg = document.getElementById(svgId);
        var text = document.getElementById(textId);
        if (!svg) return;
        var value = String(rawValue || '').trim();
        svg.innerHTML = '';
        svg.dataset.code = value;
        if (text) text.textContent = value;
        if (!value || typeof window.JsBarcode !== 'function') return;
        try {
            window.JsBarcode(svg, value, {
                format: 'CODE128',
                lineColor: '#000000',
                background: '#ffffff',
                displayValue: true,
                height: Number(svg.dataset.height) || 36,
                width: Number(svg.dataset.width) || 1.25,
                fontSize: Number(svg.dataset.fontSize) || 10,
                margin: Number(svg.dataset.margin) || 2
            });
        } catch (error) {
            svg.innerHTML = '';
            if (text) text.textContent = value + ' — preview tidak tersedia untuk format ini';
        }
    }

    function refreshCreateBarcodePreview() {
        var barcode = document.getElementById('create_barcode');
        var code = document.getElementById('create_kode_alat');
        renderBarcodePreview('newBarcodePreview', 'newBarcodePreviewText', barcode && barcode.value ? barcode.value : (code ? code.value : ''));
    }

    function refreshEditBarcodePreview() {
        var barcode = document.getElementById('edit_barcode');
        var code = document.getElementById('edit_kode_alat');
        renderBarcodePreview('editBarcodePreview', 'editBarcodePreviewText', barcode && barcode.value ? barcode.value : (code ? code.value : ''));
    }

    function openCreateAlatModal() {
        var notice = document.getElementById('barcodeNewNotice');
        if (notice) notice.classList.add('hidden');
        openModal('modalCreateAlat');
        refreshCreateBarcodePreview();
    }

    function displayNewAlatFromScan(result) {
        var barcode = document.getElementById('create_barcode');
        var code = document.getElementById('create_kode_alat');
        var notice = document.getElementById('barcodeNewNotice');
        if (barcode) barcode.value = result.barcode || '';
        if (code) code.value = result.suggested_kode || '';
        if (notice) notice.classList.remove('hidden');
        refreshCreateBarcodePreview();
        openModal('modalCreateAlat');
        window.setTimeout(function () {
            var name = document.getElementById('create_nama_alat');
            if (name) name.focus();
        }, 120);
        showScanFeedback('Barcode baru terdeteksi. Lengkapi detail alat untuk menyimpannya.', 'success');
    }

    function displayExistingAlatFromScan(alat) {
        document.getElementById('restockAlatId').value = alat.id_alat;
        document.getElementById('restockAlatNama').textContent = alat.nama_alat || '';
        document.getElementById('restockAlatKode').textContent = alat.kode_alat || '';
        document.getElementById('restockAlatKategori').textContent = alat.nama_kategori || '-';
        document.getElementById('restockAlatStok').textContent = String(alat.stok_tersedia);
        document.getElementById('restockAmount').value = '1';
        renderBarcodePreview('restockBarcodePreview', '', alat.barcode || alat.kode_alat || '');
        openModal('modalRestokBarcode');
        showScanFeedback('Alat ditemukan: ' + (alat.nama_alat || alat.kode_alat) + '. Anda dapat menambahkan stok.', 'info');
        window.setTimeout(function () {
            var amount = document.getElementById('restockAmount');
            if (amount) amount.focus();
        }, 120);
    }

    async function lookupScannedBarcode(rawBarcode) {
        if (barcodeLookupRunning) return;
        var barcode = String(rawBarcode || '').trim();
        if (!barcode) {
            showScanFeedback('Masukkan atau scan barcode terlebih dahulu.', 'error');
            if (scanInput) scanInput.focus();
            return;
        }
        if (Array.from(barcode).length > 30) {
            showScanFeedback('Barcode maksimal 30 karakter.', 'error');
            return;
        }

        barcodeLookupRunning = true;
        var checkButton = document.getElementById('checkScanBarcodeBtn');
        if (checkButton) checkButton.disabled = true;
        showScanFeedback('Memeriksa barcode…', 'info');
        try {
            var response = await fetch('../pages/api_scan_alat.php?barcode=' + encodeURIComponent(barcode), {
                method: 'GET',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' }
            });
            var result = await response.json();
            if (!response.ok) {
                throw new Error(result && result.error ? result.error : 'Pemeriksaan barcode gagal.');
            }
            if (result.found && result.alat) {
                displayExistingAlatFromScan(result.alat);
            } else if (result.found === false && result.suggested_kode) {
                displayNewAlatFromScan(result);
            } else {
                throw new Error('Respons pemeriksaan barcode tidak valid.');
            }
        } catch (error) {
            showScanFeedback(error && error.message ? error.message : 'Barcode tidak dapat diperiksa. Silakan coba kembali.', 'error');
        } finally {
            barcodeLookupRunning = false;
            if (checkButton) checkButton.disabled = false;
        }
    }

    function lookupBarcodeFromScan(rawBarcode) {
        if (String(rawBarcode || '').trim()) playScanBeep();
        return lookupScannedBarcode(rawBarcode);
    }

    if (scanInput) {
        scanInput.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                lookupBarcodeFromScan(scanInput.value);
            }
        });
    }
    document.getElementById('checkScanBarcodeBtn').addEventListener('click', function () {
        lookupBarcodeFromScan(scanInput ? scanInput.value : '');
    });

    document.getElementById('create_barcode').addEventListener('input', refreshCreateBarcodePreview);
    document.getElementById('create_kode_alat').addEventListener('input', refreshCreateBarcodePreview);
    document.getElementById('edit_barcode').addEventListener('input', refreshEditBarcodePreview);
    document.getElementById('edit_kode_alat').addEventListener('input', refreshEditBarcodePreview);

    document.querySelectorAll('[data-restock-amount]').forEach(function (button) {
        button.addEventListener('click', function () {
            var amount = document.getElementById('restockAmount');
            if (amount) amount.value = button.dataset.restockAmount || '1';
        });
    });

    function setCameraStatus(message, isError) {
        var status = document.getElementById('cameraScannerStatus');
        if (!status) return;
        status.textContent = message;
        status.className = 'mt-3 rounded-lg px-3 py-2 text-sm ' + (
            isError
                ? 'bg-rose-50 text-rose-700 dark:bg-rose-500/10 dark:text-rose-300'
                : 'bg-[#F1F4F1] text-[#556268] dark:bg-[#161B1F] dark:text-[#94A3AE]'
        );
    }

    function supportedBarcodeFormats() {
        var formatNames = ['CODE_128', 'EAN_13', 'EAN_8', 'UPC_A', 'CODE_39', 'QR_CODE'];
        return formatNames.map(function (name) {
            return window.Html5QrcodeSupportedFormats[name];
        }).filter(function (format) {
            return typeof format === 'number';
        });
    }

    function createBarcodeScanner() {
        return new window.Html5Qrcode('reader', {
            verbose: false,
            formatsToSupport: supportedBarcodeFormats()
        });
    }

    function updateCameraOptions(cameras, selectedId) {
        var select = document.getElementById('cameraSelect');
        var wrapper = document.getElementById('cameraSelectWrap');
        if (!select || !wrapper) return;
        while (select.firstChild) select.removeChild(select.firstChild);
        cameras.forEach(function (camera, index) {
            var option = document.createElement('option');
            option.value = camera.id;
            option.textContent = camera.label || ('Kamera ' + (index + 1));
            select.appendChild(option);
        });
        wrapper.classList.toggle('hidden', cameras.length <= 1);
        select.disabled = true;
        if (selectedId) select.value = selectedId;
    }

    async function stopCameraScanner() {
        var pendingStart = scannerStartPromise;
        if (pendingStart) {
            try {
                await pendingStart;
            } catch (error) {
                // The startup path presents its own user-facing error.
            }
        }

        var scanner = html5Scanner;
        var stopped = true;
        if (scanner) {
            try {
                if (scannerRunning) await scanner.stop();
            } catch (error) {
                stopped = false;
            }
            try {
                scanner.clear();
            } catch (error) {
                stopped = false;
            }
        }
        html5Scanner = null;
        scannerRunning = false;
        scannerStartPromise = null;
        return stopped;
    }

    async function closeCameraScanner() {
        cameraCloseRequested = true;
        var modal = document.getElementById('modalCameraScanner');
        if (modal) modal.classList.add('hidden');
        var stopped = await stopCameraScanner();
        var cameraSelect = document.getElementById('cameraSelect');
        if (cameraSelect) cameraSelect.disabled = false;
        if (!stopped) {
            showScanFeedback('Kamera tidak dapat dihentikan dengan normal. Tutup tab ini jika indikator kamera masih aktif.', 'error');
        }
    }

    async function onCameraBarcodeRead(decodedText) {
        if (cameraResultHandled) return;
        cameraResultHandled = true;
        cameraCloseRequested = true;
        setCameraStatus('Barcode terbaca. Menghentikan kamera…', false);
        await stopCameraScanner();
        await handleScannedBarcode(decodedText);
    }

    async function handleScannedBarcode(decodedText) {
        cameraCloseRequested = true;
        document.getElementById('modalCameraScanner').classList.add('hidden');
        if (scanInput) scanInput.value = decodedText;
        await lookupBarcodeFromScan(decodedText);
    }

    async function startCameraScanner(preferredCameraId) {
        if (cameraScannerStarting || html5Scanner) return;
        cameraScannerStarting = true;
        cameraCloseRequested = false;
        var modal = document.getElementById('modalCameraScanner');
        var reader = document.getElementById('reader');
        modal.classList.remove('hidden');
        setCameraStatus('Memeriksa kamera…', false);
        cameraResultHandled = false;

        if (!window.isSecureContext && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1') {
            setCameraStatus('Akses kamera memerlukan HTTPS atau localhost. Gunakan scanner USB atau buka aplikasi melalui HTTPS.', true);
            cameraScannerStarting = false;
            return;
        }
        if (typeof window.Html5Qrcode !== 'function' || !window.Html5QrcodeSupportedFormats) {
            setCameraStatus('Pustaka pemindai kamera tidak berhasil dimuat. Muat ulang halaman atau gunakan scanner USB.', true);
            cameraScannerStarting = false;
            return;
        }

        try {
            var cameras = await window.Html5Qrcode.getCameras();
            if (cameraCloseRequested) return;
            if (!Array.isArray(cameras) || cameras.length === 0) {
                var cameraSelect = document.getElementById('cameraSelect');
                var cameraSelectWrap = document.getElementById('cameraSelectWrap');
                if (cameraSelect) cameraSelect.disabled = true;
                if (cameraSelectWrap) cameraSelectWrap.classList.add('hidden');
                setCameraStatus('Browser tidak mendeteksi kamera. Pastikan kamera terpasang, tidak sedang digunakan aplikasi lain, dan izin kamera tersedia.', true);
                return;
            }
            var backCamera = cameras.find(function (camera) {
                return /back|rear|environment/i.test(camera.label || '');
            });
            var preferredCamera = preferredCameraId
                ? cameras.find(function (camera) { return camera.id === preferredCameraId; })
                : null;
            var selectedCameraId = preferredCamera
                ? preferredCamera.id
                : (backCamera ? backCamera.id : cameras[0].id);
            updateCameraOptions(cameras, selectedCameraId);
            reader.innerHTML = '';
            html5Scanner = createBarcodeScanner();
            setCameraStatus('Memulai kamera…', false);
            var startPromise = html5Scanner.start(
                selectedCameraId,
                { fps: 10, qrbox: { width: 280, height: 150 } },
                function (decodedText) {
                    onCameraBarcodeRead(decodedText).catch(function () {
                        setCameraStatus('Barcode terbaca, tetapi proses pemeriksaan gagal. Tutup pemindai lalu coba kembali.', true);
                    });
                },
                function () {}
            );
            scannerStartPromise = startPromise.then(function () {
                scannerRunning = true;
            });
            await scannerStartPromise;
            document.getElementById('cameraSelect').disabled = false;
            setCameraStatus('Kamera aktif. Arahkan barcode ke dalam bingkai.', false);
        } catch (error) {
            await stopCameraScanner();
            var message = error ? String(error.name || '') + ': ' + String(error.message || '') : 'Kesalahan kamera yang tidak diketahui.';
            if (/notallowed|permission|denied/i.test(message)) {
                message = 'Izin kamera ditolak oleh browser (' + message + '). Izinkan akses kamera lalu coba lagi.';
            } else if (/notfound|no camera|device/i.test(message)) {
                message = 'Browser tidak menemukan kamera yang dapat digunakan (' + message + '). Periksa koneksi kamera atau pilih kamera lain.';
            } else {
                message = 'Kamera gagal dimulai: ' + message;
            }
            document.getElementById('cameraSelect').disabled = false;
            setCameraStatus(message, true);
        } finally {
            cameraScannerStarting = false;
        }
    }

    document.getElementById('cameraSelect').addEventListener('change', async function () {
        if (cameraScannerStarting || !this.value) return;
        var selectedId = this.value;
        if (html5Scanner && scannerRunning) {
            cameraCloseRequested = true;
            await stopCameraScanner();
            cameraCloseRequested = false;
        }
        cameraResultHandled = false;
        await startCameraScanner(selectedId);
    });

    document.getElementById('barcodeImageFile').addEventListener('change', async function () {
        var file = this.files && this.files[0];
        if (!file) return;
        var imageStatus = document.getElementById('barcodeImageStatus');
        this.disabled = true;
        if (imageStatus) {
            imageStatus.textContent = 'Membaca barcode dari gambar…';
            imageStatus.classList.remove('hidden', 'text-rose-700', 'dark:text-rose-300');
        }

        try {
            if (file.type && !file.type.startsWith('image/')) {
                throw new Error('Pilih file gambar dengan format yang didukung.');
            }
            cameraCloseRequested = true;
            await stopCameraScanner();
            if (typeof window.Html5Qrcode !== 'function' || !window.Html5QrcodeSupportedFormats) {
                throw new Error('Pustaka pembaca gambar tidak berhasil dimuat. Muat ulang halaman lalu coba kembali.');
            }

            var reader = document.getElementById('reader');
            reader.innerHTML = '';
            html5Scanner = createBarcodeScanner();
            setCameraStatus('Membaca barcode pada gambar yang dipilih…', false);
            var decodedText = await html5Scanner.scanFile(file, true);
            await stopCameraScanner();
            cameraResultHandled = true;
            if (imageStatus) imageStatus.classList.add('hidden');
            await handleScannedBarcode(decodedText);
        } catch (error) {
            await stopCameraScanner();
            var detail = error && error.message ? String(error.message) : 'barcode tidak ditemukan';
            if (imageStatus) {
                imageStatus.textContent = 'Gambar tidak dapat dipindai: ' + detail;
                imageStatus.classList.remove('hidden');
                imageStatus.classList.add('text-rose-700', 'dark:text-rose-300');
            }
            setCameraStatus('Barcode tidak berhasil dibaca dari gambar. Pilih gambar yang lebih jelas atau gunakan kamera/scanner USB.', true);
        } finally {
            this.value = '';
            this.disabled = false;
        }
    });

    document.getElementById('openCameraScannerBtn').addEventListener('click', startCameraScanner);
    document.getElementById('closeCameraScannerBtn').addEventListener('click', closeCameraScanner);
    document.getElementById('modalCameraScanner').addEventListener('click', function (event) {
        if (event.target === this) closeCameraScanner();
    });
    document.addEventListener('keydown', function (event) {
        var cameraModal = document.getElementById('modalCameraScanner');
        if (event.key === 'Escape' && cameraModal && !cameraModal.classList.contains('hidden')) {
            closeCameraScanner();
        }
    });

    function openEditAlatModal(item) {
        document.getElementById('edit_id_alat').value = item.id_alat;
        document.getElementById('edit_kode_alat').value = item.kode_alat || '';
        document.getElementById('edit_barcode').value = item.barcode || '';
        document.getElementById('edit_nama_alat').value = item.nama_alat || '';
        document.getElementById('edit_id_kategori_alat').value = item.id_kategori;
        document.getElementById('edit_stok').value = item.stok_tersedia;
        document.getElementById('edit_kondisi').value = item.kondisi || 'baik';
        document.getElementById('edit_keterangan').value = item.keterangan || '';
        refreshEditBarcodePreview();
        openModal('modalEditAlat');
    }

    var liveSearch = document.getElementById('liveAlatSearch');
    if (liveSearch) {
        function filterAlatRows() {
            var term = liveSearch.value.trim().toLocaleLowerCase('id-ID');
            var visibleCount = 0;
            document.querySelectorAll('.alat-row').forEach(function (row) {
                var matches = row.dataset.search.includes(term);
                row.classList.toggle('hidden', !matches);
                if (matches) visibleCount++;
            });
            var noMatches = document.getElementById('alatNoMatches');
            if (noMatches) noMatches.classList.toggle('hidden', visibleCount !== 0);
        }
        liveSearch.addEventListener('input', filterAlatRows);
        filterAlatRows();
    }
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
