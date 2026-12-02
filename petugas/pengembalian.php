<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role(['petugas', 'admin']);
$pdo = get_pdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf('petugas/pengembalian.php');
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'process_return') {
        $idPeminjaman = (int)($_POST['id_peminjaman'] ?? 0);
        $tglKembali = trim((string)($_POST['tgl_kembali'] ?? date('Y-m-d')));
        $kondisi = (string)($_POST['kondisi_kembali'] ?? 'baik');

        $dt = DateTimeImmutable::createFromFormat('Y-m-d', $tglKembali);
        $validDate = ($dt !== false && $dt->format('Y-m-d') === $tglKembali);

        if ($idPeminjaman <= 0 || !$validDate) {
            set_flash('error', 'Data peminjaman atau tanggal kembali tidak valid.');
        } elseif (!in_array($kondisi, ['baik', 'rusak ringan', 'rusak berat'], true)) {
            set_flash('error', 'Pilihan kondisi pengembalian tidak valid.');
        } else {
            try {
                $stmt = $pdo->prepare('CALL sp_proses_pengembalian(?, ?, ?, ?)');
                $stmt->execute([$idPeminjaman, (int)$user['id_user'], $tglKembali, $kondisi]);
                $res = $stmt->fetch();
                $stmt->closeCursor();

                if (isset($res['hasil'])) {
                    set_flash('error', (string)$res['hasil']);
                } elseif ($res) {
                    $hari = (int)($res['hari_terlambat'] ?? 0);
                    $denda = (float)($res['denda'] ?? 0);
                    set_flash(
                        'success',
                        'Pengembalian #' . $idPeminjaman . ' berhasil diproses. Keterlambatan: '
                        . $hari . ' hari | Denda: ' . format_rupiah($denda) . '.',
                        url('pages/cetak_struk.php?id_peminjaman=' . $idPeminjaman),
                        'Cetak Struk Pengembalian',
                        [[
                            'url' => url('pages/cetak_struk.php?id_peminjaman=' . $idPeminjaman . '&download=pdf'),
                            'label' => 'PDF',
                        ]]
                    );
                } else {
                    set_flash('error', 'Gagal memproses pengembalian.');
                }
            } catch (PDOException $e) {
                set_flash('error', handle_pdo_exception($e, 'Terjadi kesalahan saat memproses pengembalian.'));
            }
        }
    }

    redirect('petugas/pengembalian.php');
}

// Daftar pinjaman aktif (status disetujui) + estimasi denda hari ini
$activeLoans = $pdo->query(
    "SELECT
        p.id_peminjaman,
        p.jumlah,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        u.nama_lengkap AS peminjam,
        u.username,
        u.no_telp,
        a.kode_alat,
        a.nama_alat,
        k.nama_kategori,
        DATEDIFF(CURDATE(), p.tgl_kembali_rencana) AS selisih_hari,
        fn_hitung_denda(p.tgl_kembali_rencana, CURDATE(), p.jumlah) AS estimasi_denda
     FROM peminjaman p
     JOIN users u ON p.id_user = u.id_user
     JOIN alat a ON p.id_alat = a.id_alat
     JOIN kategori k ON a.id_kategori = k.id_kategori
     WHERE p.status = 'disetujui'
     ORDER BY p.tgl_kembali_rencana ASC, p.id_peminjaman ASC"
)->fetchAll();

// Riwayat pengembalian terbaru untuk referensi
$recentReturns = $pdo->query(
    "SELECT
        pg.id_pengembalian,
        pg.id_peminjaman,
        pg.tgl_kembali,
        pg.kondisi_kembali,
        pg.hari_terlambat,
        pg.denda,
        u.nama_lengkap AS peminjam,
        a.nama_alat,
        p.jumlah
     FROM pengembalian pg
     JOIN peminjaman p ON pg.id_peminjaman = p.id_peminjaman
     JOIN users u ON p.id_user = u.id_user
     JOIN alat a ON p.id_alat = a.id_alat
     ORDER BY pg.id_pengembalian DESC
     LIMIT 10"
)->fetchAll();

$todayStr = date('Y-m-d');
$pageTitle = 'Pengembalian Alat';
$pageSubtitle = 'Proses pengembalian pinjaman aktif dan hitung denda otomatis melalui Stored Procedure';
$activeMenu = 'pengembalian';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xs overflow-hidden mb-6">
    <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between gap-2">
        <div>
            <h2 class="text-base font-bold text-slate-900 dark:text-white">Pinjaman Aktif (Status Disetujui)</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Estimasi denda hari ini dihitung menggunakan <code class="font-mono">fn_hitung_denda</code> (Rp 2.000/hari/unit).</p>
        </div>
        <span class="px-3 py-1 rounded-full text-xs font-semibold bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-300">
            <?= count($activeLoans) ?> Aktif
        </span>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-800 text-sm">
            <thead class="bg-slate-50 dark:bg-slate-800/70">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">ID</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Peminjam</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Alat & Jumlah</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Jatuh Tempo</th>
                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Estimasi Denda Hari Ini</th>
                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                <?php if (!$activeLoans): ?>
                    <tr>
                        <td colspan="6" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">
                            Tidak ada peminjaman aktif yang perlu dikembalikan.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($activeLoans as $row):
                        $isLate = ((int)$row['selisih_hari'] > 0);
                        $payload = htmlspecialchars(json_encode([
                            'id_peminjaman' => (int)$row['id_peminjaman'],
                            'peminjam' => $row['peminjam'],
                            'nama_alat' => $row['nama_alat'],
                            'jumlah' => (int)$row['jumlah'],
                            'tgl_kembali_rencana' => $row['tgl_kembali_rencana'],
                        ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                    ?>
                        <tr class="<?= $isLate ? 'bg-rose-50/40 dark:bg-rose-950/15' : 'hover:bg-slate-50/70 dark:hover:bg-slate-800/40' ?>">
                            <td class="px-4 py-3 font-mono text-xs text-slate-500 dark:text-slate-400">#<?= (int)$row['id_peminjaman'] ?></td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900 dark:text-white"><?= e($row['peminjam']) ?></div>
                                <div class="text-xs text-slate-500 dark:text-slate-400"><?= e($row['no_telp'] ?: '-') ?></div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900 dark:text-white"><?= e($row['nama_alat']) ?> (<?= (int)$row['jumlah'] ?> unit)</div>
                                <div class="text-xs text-slate-500 dark:text-slate-400"><?= e($row['kode_alat']) ?> · <?= e($row['nama_kategori']) ?></div>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="text-slate-700 dark:text-slate-300 font-medium"><?= e(format_tanggal($row['tgl_kembali_rencana'])) ?></div>
                                <?php if ($isLate): ?>
                                    <span class="inline-block mt-0.5 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-rose-100 text-rose-700 dark:bg-rose-900/50 dark:text-rose-300">
                                        Terlambat <?= (int)$row['selisih_hari'] ?> hari
                                    </span>
                                <?php else: ?>
                                    <span class="inline-block mt-0.5 px-2 py-0.5 rounded-full text-[11px] font-medium bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">
                                        Dalam batas waktu
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-right font-mono font-bold whitespace-nowrap <?= $isLate ? 'text-rose-600 dark:text-rose-400' : 'text-slate-600 dark:text-slate-400' ?>">
                                <?= e(format_rupiah($row['estimasi_denda'])) ?>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-2">
                                    <a href="<?= e(url('pages/cetak_struk.php?id_peminjaman=' . (int)$row['id_peminjaman'])) ?>" target="_blank" rel="noopener" class="px-2.5 py-1.5 rounded-lg border border-indigo-200 dark:border-indigo-800 text-xs font-semibold text-indigo-700 dark:text-indigo-300">Cetak Struk</a>
                                    <a href="<?= e(url('pages/cetak_struk.php?id_peminjaman=' . (int)$row['id_peminjaman'] . '&download=pdf')) ?>" target="_blank" rel="noopener" class="rounded-lg border border-[#0F766E]/25 bg-[#FAFBF9] px-2.5 py-1.5 text-xs font-semibold text-[#0F766E] transition hover:bg-[#E8ECE8] dark:border-[#2DD4BF]/25 dark:bg-[#1B2126] dark:text-[#5EEAD4] dark:hover:bg-[#21282F]">PDF</a>
                                    <button type="button" onclick="openReturnModal(<?= $payload ?>)" class="px-3.5 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold transition-colors">
                                        Proses Pengembalian
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Riwayat Pengembalian Terbaru -->
<div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xs overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-800">
        <h2 class="text-base font-bold text-slate-900 dark:text-white">Riwayat Pengembalian Terbaru</h2>
    </div>
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-800 text-sm">
            <thead class="bg-slate-50 dark:bg-slate-800/70">
                <tr>
                    <th class="px-4 py-2.5 text-left text-xs font-semibold text-slate-500 dark:text-slate-400">ID Pinjam</th>
                    <th class="px-4 py-2.5 text-left text-xs font-semibold text-slate-500 dark:text-slate-400">Peminjam</th>
                    <th class="px-4 py-2.5 text-left text-xs font-semibold text-slate-500 dark:text-slate-400">Alat</th>
                    <th class="px-4 py-2.5 text-left text-xs font-semibold text-slate-500 dark:text-slate-400">Tgl Kembali</th>
                    <th class="px-4 py-2.5 text-center text-xs font-semibold text-slate-500 dark:text-slate-400">Kondisi</th>
                    <th class="px-4 py-2.5 text-center text-xs font-semibold text-slate-500 dark:text-slate-400">Terlambat</th>
                    <th class="px-4 py-2.5 text-right text-xs font-semibold text-slate-500 dark:text-slate-400">Denda</th>
                    <th class="px-4 py-2.5 text-right text-xs font-semibold text-slate-500 dark:text-slate-400">Struk</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                <?php if (!$recentReturns): ?>
                    <tr>
                        <td colspan="8" class="px-4 py-8 text-center text-slate-500 dark:text-slate-400">Belum ada riwayat pengembalian.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($recentReturns as $ret): ?>
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="px-4 py-3 font-mono text-xs text-slate-500 dark:text-slate-400">#<?= (int)$ret['id_peminjaman'] ?></td>
                            <td class="px-4 py-3 font-medium text-slate-900 dark:text-white"><?= e($ret['peminjam']) ?></td>
                            <td class="px-4 py-3 text-slate-700 dark:text-slate-300"><?= e($ret['nama_alat']) ?> (<?= (int)$ret['jumlah'] ?>)</td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300 whitespace-nowrap"><?= e(format_tanggal($ret['tgl_kembali'])) ?></td>
                            <td class="px-4 py-3 text-center whitespace-nowrap"><?= kondisi_badge($ret['kondisi_kembali']) ?></td>
                            <td class="px-4 py-3 text-center text-xs font-semibold text-slate-700 dark:text-slate-300"><?= (int)$ret['hari_terlambat'] ?> hari</td>
                            <td class="px-4 py-3 text-right font-mono font-semibold whitespace-nowrap <?= (float)$ret['denda'] > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-600 dark:text-slate-400' ?>">
                                <?= e(format_rupiah($ret['denda'])) ?>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-2">
                                    <a href="<?= e(url('pages/cetak_struk.php?id_peminjaman=' . (int)$ret['id_peminjaman'])) ?>" target="_blank" rel="noopener" class="px-2.5 py-1.5 rounded-lg border border-indigo-200 dark:border-indigo-800 text-xs font-semibold text-indigo-700 dark:text-indigo-300">Cetak Struk</a>
                                    <a href="<?= e(url('pages/cetak_struk.php?id_peminjaman=' . (int)$ret['id_peminjaman'] . '&download=pdf')) ?>" target="_blank" rel="noopener" class="rounded-lg border border-[#0F766E]/25 bg-[#FAFBF9] px-2.5 py-1.5 text-xs font-semibold text-[#0F766E] transition hover:bg-[#E8ECE8] dark:border-[#2DD4BF]/25 dark:bg-[#1B2126] dark:text-[#5EEAD4] dark:hover:bg-[#21282F]">PDF</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Proses Pengembalian -->
<div id="modalReturn" data-modal class="hidden fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 w-full max-w-md shadow-xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
            <h3 class="text-base font-bold text-slate-900 dark:text-white">Proses Pengembalian Alat</h3>
            <button type="button" onclick="closeModal('modalReturn')" class="p-1 text-slate-400 hover:text-slate-600">✕</button>
        </div>
        <form method="POST" action="<?= e(url('petugas/pengembalian.php')) ?>" class="p-5 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="process_return">
            <input type="hidden" name="id_peminjaman" id="ret_id_peminjaman">

            <div class="p-3.5 rounded-xl bg-slate-50 dark:bg-slate-800/70 text-xs space-y-1 text-slate-600 dark:text-slate-300">
                <div>Peminjam: <strong id="ret_peminjam" class="text-slate-900 dark:text-white"></strong></div>
                <div>Alat: <strong id="ret_alat" class="text-slate-900 dark:text-white"></strong></div>
                <div>Rencana Kembali: <strong id="ret_rencana_label" class="text-slate-900 dark:text-white"></strong></div>
            </div>

            <div>
                <label for="ret_tgl_kembali" class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Tanggal Kembali *</label>
                <input type="date" id="ret_tgl_kembali" name="tgl_kembali" value="<?= e($todayStr) ?>" required class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
            </div>

            <div>
                <label for="ret_kondisi" class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Kondisi Alat Saat Dikembalikan *</label>
                <select id="ret_kondisi" name="kondisi_kembali" required class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
                    <option value="baik">Baik</option>
                    <option value="rusak ringan">Rusak Ringan</option>
                    <option value="rusak berat">Rusak Berat</option>
                </select>
            </div>

            <div class="p-3 rounded-xl border border-indigo-200 dark:border-indigo-900/60 bg-indigo-50/70 dark:bg-indigo-950/30 text-xs flex items-center justify-between">
                <span class="text-indigo-800 dark:text-indigo-200 font-medium">Perkiraan Terlambat & Denda:</span>
                <span id="ret_preview" class="font-mono font-bold text-indigo-700 dark:text-indigo-300">0 hari · Rp 0</span>
            </div>

            <div class="pt-2 flex justify-end gap-2">
                <button type="button" onclick="closeModal('modalReturn')" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-sm font-medium">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold">Proses Pengembalian</button>
            </div>
        </form>
    </div>
</div>

<script>
    var activeReturnMeta = { rencana: '', jumlah: 1 };

    function updateReturnPreview() {
        var tglInput = document.getElementById('ret_tgl_kembali').value;
        var previewEl = document.getElementById('ret_preview');
        if (!tglInput || !activeReturnMeta.rencana) {
            previewEl.textContent = '0 hari · Rp 0';
            return;
        }
        var dRencana = new Date(activeReturnMeta.rencana + 'T00:00:00');
        var dKembali = new Date(tglInput + 'T00:00:00');
        var diffDays = Math.max(0, Math.round((dKembali - dRencana) / 86400000));
        var denda = diffDays * activeReturnMeta.jumlah * 2000;
        previewEl.textContent = diffDays + ' hari · Rp ' + denda.toLocaleString('id-ID');
    }

    function openReturnModal(item) {
        activeReturnMeta.rencana = item.tgl_kembali_rencana;
        activeReturnMeta.jumlah = parseInt(item.jumlah, 10) || 1;

        document.getElementById('ret_id_peminjaman').value = item.id_peminjaman;
        document.getElementById('ret_peminjam').textContent = item.peminjam;
        document.getElementById('ret_alat').textContent = item.nama_alat + ' (' + activeReturnMeta.jumlah + ' unit)';
        document.getElementById('ret_rencana_label').textContent = item.tgl_kembali_rencana;
        document.getElementById('ret_tgl_kembali').value = '<?= e($todayStr) ?>';
        document.getElementById('ret_kondisi').value = 'baik';
        updateReturnPreview();
        openModal('modalReturn');
    }

    document.getElementById('ret_tgl_kembali').addEventListener('change', updateReturnPreview);
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
