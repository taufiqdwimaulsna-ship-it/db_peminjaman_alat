<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role(['petugas', 'admin']);
$pdo = get_pdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf('petugas/persetujuan.php');
    $action = (string)($_POST['action'] ?? '');
    $idPeminjaman = (int)($_POST['id_peminjaman'] ?? 0);

    try {
        if ($idPeminjaman <= 0) {
            set_flash('error', 'ID peminjaman tidak valid.');
        } elseif ($action === 'approve') {
            $stmt = $pdo->prepare('CALL sp_setujui_peminjaman(?, ?)');
            $stmt->execute([$idPeminjaman, (int)$user['id_user']]);
            $res = $stmt->fetch();
            $stmt->closeCursor();

            $hasil = (string)($res['hasil'] ?? '');
            if (str_starts_with($hasil, 'BERHASIL')) {
                set_flash(
                    'success',
                    $hasil . ' (ID #' . $idPeminjaman . ')',
                    url('pages/cetak_struk.php?id_peminjaman=' . $idPeminjaman),
                    'Cetak Struk Peminjaman'
                );
            } else {
                $detailMsg = $hasil !== '' ? $hasil : 'Persetujuan gagal diproses.';
                if (stripos($detailMsg, 'stok') !== false) {
                    $stmtInfo = $pdo->prepare(
                        'SELECT p.jumlah, a.nama_alat, a.stok
                         FROM peminjaman p
                         JOIN alat a ON a.id_alat = p.id_alat
                         WHERE p.id_peminjaman = ?
                         LIMIT 1'
                    );
                    $stmtInfo->execute([$idPeminjaman]);
                    $infoRow = $stmtInfo->fetch();
                    if ($infoRow) {
                        $detailMsg .= " ({$infoRow['nama_alat']}: diminta {$infoRow['jumlah']} unit, stok tersedia {$infoRow['stok']} unit).";
                    }
                }
                set_flash('error', $detailMsg);
            }
        } elseif ($action === 'reject') {
            $catatan = trim((string)($_POST['catatan'] ?? ''));
            if ($catatan === '') {
                set_flash('error', 'Catatan penolakan wajib diisi.');
            } else {
                $stmt = $pdo->prepare('CALL sp_tolak_peminjaman(?, ?, ?)');
                $stmt->execute([$idPeminjaman, (int)$user['id_user'], $catatan]);
                $affected = $stmt->rowCount();
                $stmt->closeCursor();

                if ($affected > 0) {
                    set_flash('success', 'Pengajuan peminjaman #' . $idPeminjaman . ' telah ditolak.');
                } else {
                    set_flash('warning', 'Pengajuan #' . $idPeminjaman . ' tidak ditemukan atau statusnya bukan menunggu.');
                }
            }
        }
    } catch (PDOException $e) {
        set_flash('error', handle_pdo_exception($e, 'Gagal memproses persetujuan peminjaman.'));
    }

    redirect('petugas/persetujuan.php');
}

$pendingList = $pdo->query(
    "SELECT
        p.id_peminjaman,
        p.jumlah,
        p.tgl_pengajuan,
        p.tgl_pinjam,
        p.tgl_kembali_rencana,
        p.status,
        u.nama_lengkap AS peminjam,
        u.username,
        u.no_telp,
        a.kode_alat,
        a.nama_alat,
        a.stok AS stok_tersedia,
        k.nama_kategori
     FROM peminjaman p
     JOIN users u ON p.id_user = u.id_user
     JOIN alat a ON p.id_alat = a.id_alat
     JOIN kategori k ON a.id_kategori = k.id_kategori
     WHERE p.status = 'menunggu'
     ORDER BY p.tgl_pengajuan ASC, p.id_peminjaman ASC"
)->fetchAll();

$pageTitle = 'Persetujuan Peminjaman';
$pageSubtitle = 'Setujui atau tolak pengajuan berstatus menunggu menggunakan Stored Procedure';
$activeMenu = 'persetujuan';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xs overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between gap-2">
        <div>
            <h2 class="text-base font-bold text-slate-900 dark:text-white">Daftar Pengajuan Menunggu</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Menyetujui akan memotong stok alat secara transaksional melalui <code class="font-mono">sp_setujui_peminjaman</code>.</p>
        </div>
        <span class="px-3 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">
            <?= count($pendingList) ?> Menunggu
        </span>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-800 text-sm">
            <thead class="bg-slate-50 dark:bg-slate-800/70">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">ID</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Peminjam</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Alat</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Diminta / Stok</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Jadwal Pinjam</th>
                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                <?php if (!$pendingList): ?>
                    <tr>
                        <td colspan="6" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">
                            Tidak ada pengajuan peminjaman yang menunggu persetujuan.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($pendingList as $row):
                        $stokCukup = ((int)$row['stok_tersedia'] >= (int)$row['jumlah']);
                    ?>
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="px-4 py-3 font-mono text-xs text-slate-500 dark:text-slate-400">#<?= (int)$row['id_peminjaman'] ?></td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900 dark:text-white"><?= e($row['peminjam']) ?></div>
                                <div class="text-xs text-slate-500 dark:text-slate-400">@<?= e($row['username']) ?> · <?= e(format_datetime($row['tgl_pengajuan'])) ?></div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900 dark:text-white"><?= e($row['nama_alat']) ?></div>
                                <div class="text-xs text-slate-500 dark:text-slate-400"><?= e($row['kode_alat']) ?> · <?= e($row['nama_kategori']) ?></div>
                            </td>
                            <td class="px-4 py-3 text-center whitespace-nowrap">
                                <span class="font-bold text-slate-900 dark:text-white"><?= (int)$row['jumlah'] ?></span>
                                <span class="text-slate-400">/</span>
                                <span class="font-semibold <?= $stokCukup ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' ?>">
                                    <?= (int)$row['stok_tersedia'] ?>
                                </span>
                                <?php if (!$stokCukup): ?>
                                    <div class="text-[11px] font-semibold text-rose-600 dark:text-rose-400 mt-0.5">Stok kurang!</div>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600 dark:text-slate-300 whitespace-nowrap">
                                <div>Pinjam: <strong><?= e(format_tanggal($row['tgl_pinjam'])) ?></strong></div>
                                <div>Kembali: <strong><?= e(format_tanggal($row['tgl_kembali_rencana'])) ?></strong></div>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-2">
                                    <a href="<?= e(url('pages/cetak_struk.php?id_peminjaman=' . (int)$row['id_peminjaman'])) ?>" target="_blank" rel="noopener" class="px-3 py-1.5 rounded-lg border border-indigo-200 dark:border-indigo-800 text-xs font-semibold text-indigo-700 dark:text-indigo-300">
                                        Cetak Struk
                                    </a>
                                    <a href="<?= e(url('pages/cetak_struk.php?id_peminjaman=' . (int)$row['id_peminjaman'] . '&download=pdf')) ?>" target="_blank" rel="noopener" class="rounded-lg border border-[#0F766E]/25 bg-[#FAFBF9] px-3 py-1.5 text-xs font-semibold text-[#0F766E] transition hover:bg-[#E8ECE8] dark:border-[#2DD4BF]/25 dark:bg-[#1B2126] dark:text-[#5EEAD4] dark:hover:bg-[#21282F]">
                                        PDF
                                    </a>
                                    <form method="POST" action="<?= e(url('petugas/persetujuan.php')) ?>" class="inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="approve">
                                        <input type="hidden" name="id_peminjaman" value="<?= (int)$row['id_peminjaman'] ?>">
                                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition-colors">
                                            Setujui
                                        </button>
                                    </form>
                                    <button type="button" data-id="<?= (int)$row['id_peminjaman'] ?>" data-peminjam="<?= e($row['peminjam']) ?>" data-alat="<?= e($row['nama_alat']) ?>" onclick="openRejectModal(this.dataset.id, this.dataset.peminjam, this.dataset.alat)" class="px-3 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold transition-colors">
                                        Tolak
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

<!-- Modal Tolak Peminjaman -->
<div id="modalTolak" data-modal class="hidden fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 w-full max-w-md shadow-xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
            <h3 class="text-base font-bold text-slate-900 dark:text-white">Tolak Pengajuan Peminjaman</h3>
            <button type="button" onclick="closeModal('modalTolak')" class="p-1 text-slate-400 hover:text-slate-600">✕</button>
        </div>
        <form method="POST" action="<?= e(url('petugas/persetujuan.php')) ?>" class="p-5 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reject">
            <input type="hidden" name="id_peminjaman" id="reject_id_peminjaman">
            <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/70 text-xs text-slate-600 dark:text-slate-300">
                <div>Peminjam: <strong id="reject_peminjam" class="text-slate-900 dark:text-white"></strong></div>
                <div class="mt-0.5">Alat: <strong id="reject_alat" class="text-slate-900 dark:text-white"></strong></div>
            </div>
            <div>
                <label for="reject_catatan" class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Alasan / Catatan Penolakan *</label>
                <textarea id="reject_catatan" name="catatan" rows="3" required maxlength="255" placeholder="Contoh: Stok alat sedang digunakan untuk kelas lain / dalam perbaikan." class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm"></textarea>
            </div>
            <div class="pt-2 flex justify-end gap-2">
                <button type="button" onclick="closeModal('modalTolak')" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-sm font-medium">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-sm font-semibold">Konfirmasi Tolak</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openRejectModal(id, peminjam, alat) {
        document.getElementById('reject_id_peminjaman').value = id;
        document.getElementById('reject_peminjam').textContent = peminjam;
        document.getElementById('reject_alat').textContent = alat;
        document.getElementById('reject_catatan').value = '';
        openModal('modalTolak');
    }
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
