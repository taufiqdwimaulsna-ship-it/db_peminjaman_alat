<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role(['admin']);
$pdo = get_pdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf('admin/kategori.php');
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'create') {
            $nama = trim((string)($_POST['nama_kategori'] ?? ''));
            $deskripsi = trim((string)($_POST['deskripsi'] ?? ''));
            if ($nama === '') {
                set_flash('error', 'Nama kategori wajib diisi.');
            } else {
                $stmt = $pdo->prepare('INSERT INTO kategori (nama_kategori, deskripsi) VALUES (?, ?)');
                $stmt->execute([$nama, $deskripsi !== '' ? $deskripsi : null]);
                set_flash('success', 'Kategori "' . $nama . '" berhasil ditambahkan.');
            }
        } elseif ($action === 'update') {
            $idKat = (int)($_POST['id_kategori'] ?? 0);
            $nama = trim((string)($_POST['nama_kategori'] ?? ''));
            $deskripsi = trim((string)($_POST['deskripsi'] ?? ''));
            if ($idKat <= 0 || $nama === '') {
                set_flash('error', 'Data kategori tidak lengkap.');
            } else {
                $stmt = $pdo->prepare('UPDATE kategori SET nama_kategori = ?, deskripsi = ? WHERE id_kategori = ?');
                $stmt->execute([$nama, $deskripsi !== '' ? $deskripsi : null, $idKat]);
                set_flash('success', 'Kategori "' . $nama . '" berhasil diperbarui.');
            }
        } elseif ($action === 'delete') {
            $idKat = (int)($_POST['id_kategori'] ?? 0);
            if ($idKat <= 0) {
                set_flash('error', 'Kategori tidak ditemukan.');
            } else {
                $stmt = $pdo->prepare('DELETE FROM kategori WHERE id_kategori = ?');
                $stmt->execute([$idKat]);
                set_flash('success', 'Kategori berhasil dihapus.');
            }
        }
    } catch (PDOException $e) {
        set_flash('error', handle_pdo_exception($e, 'Gagal memproses data kategori.'));
    }

    redirect('admin/kategori.php');
}

$q = trim((string)($_GET['q'] ?? ''));
$params = [];
$whereSql = '';
if ($q !== '') {
    $whereSql = 'WHERE k.nama_kategori LIKE ? OR k.deskripsi LIKE ?';
    $like = '%' . $q . '%';
    $params = [$like, $like];
}

$stmt = $pdo->prepare(
    "SELECT k.id_kategori, k.nama_kategori, k.deskripsi, COUNT(a.id_alat) AS jumlah_alat
     FROM kategori k
     LEFT JOIN alat a ON k.id_kategori = a.id_kategori
     {$whereSql}
     GROUP BY k.id_kategori, k.nama_kategori, k.deskripsi
     ORDER BY k.nama_kategori ASC"
);
$stmt->execute($params);
$kategoriList = $stmt->fetchAll();

$pageTitle = 'Kategori Alat';
$pageSubtitle = 'Kelola pengelompokan alat laboratorium';
$activeMenu = 'kategori';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
    <form method="GET" action="<?= e(url('admin/kategori.php')) ?>" class="flex items-center gap-2.5 flex-1">
        <input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari nama atau deskripsi kategori..." class="w-full sm:w-72 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3.5 py-2 text-sm">
        <button type="submit" class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 dark:bg-slate-700 dark:hover:bg-slate-600 text-white text-sm font-semibold">Cari</button>
        <?php if ($q !== ''): ?>
            <a href="<?= e(url('admin/kategori.php')) ?>" class="px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-sm">Reset</a>
        <?php endif; ?>
    </form>

    <button type="button" onclick="openModal('modalCreateKategori')" class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold shadow-sm shrink-0">
        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
        <span>Tambah Kategori</span>
    </button>
</div>

<div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xs overflow-hidden">
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-800 text-sm">
            <thead class="bg-slate-50 dark:bg-slate-800/70">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Nama Kategori</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Deskripsi</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Jumlah Jenis Alat</th>
                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                <?php if (!$kategoriList): ?>
                    <tr>
                        <td colspan="4" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">Belum ada data kategori.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($kategoriList as $kat):
                        $payload = htmlspecialchars(json_encode($kat, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                    ?>
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="px-4 py-3 font-semibold text-slate-900 dark:text-white"><?= e($kat['nama_kategori']) ?></td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300"><?= e($kat['deskripsi'] ?: '-') ?></td>
                            <td class="px-4 py-3 text-center">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-indigo-50 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300">
                                    <?= (int)$kat['jumlah_alat'] ?> alat
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <button type="button" onclick="openEditKatModal(<?= $payload ?>)" class="px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 text-xs font-medium text-slate-700 dark:text-slate-200">
                                        Edit
                                    </button>
                                    <form method="POST" action="<?= e(url('admin/kategori.php')) ?>" class="inline" data-confirm="<?= e('Hapus kategori ' . $kat['nama_kategori'] . '?') ?>" onsubmit="return confirm(this.dataset.confirm)">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id_kategori" value="<?= (int)$kat['id_kategori'] ?>">
                                        <button type="submit" class="px-2.5 py-1.5 rounded-lg border border-rose-200 dark:border-rose-800/70 bg-rose-50 dark:bg-rose-950/30 hover:bg-rose-100 dark:hover:bg-rose-900/50 text-xs font-medium text-rose-700 dark:text-rose-300">
                                            Hapus
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Tambah Kategori -->
<div id="modalCreateKategori" data-modal class="hidden fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 w-full max-w-md shadow-xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
            <h3 class="text-base font-bold text-slate-900 dark:text-white">Tambah Kategori Baru</h3>
            <button type="button" onclick="closeModal('modalCreateKategori')" class="p-1 text-slate-400 hover:text-slate-600">✕</button>
        </div>
        <form method="POST" action="<?= e(url('admin/kategori.php')) ?>" class="p-5 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Nama Kategori *</label>
                <input type="text" name="nama_kategori" required maxlength="50" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Deskripsi</label>
                <textarea name="deskripsi" rows="3" maxlength="255" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm"></textarea>
            </div>
            <div class="pt-2 flex justify-end gap-2">
                <button type="button" onclick="closeModal('modalCreateKategori')" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-sm font-medium">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold">Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Kategori -->
<div id="modalEditKategori" data-modal class="hidden fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 w-full max-w-md shadow-xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
            <h3 class="text-base font-bold text-slate-900 dark:text-white">Edit Kategori</h3>
            <button type="button" onclick="closeModal('modalEditKategori')" class="p-1 text-slate-400 hover:text-slate-600">✕</button>
        </div>
        <form method="POST" action="<?= e(url('admin/kategori.php')) ?>" class="p-5 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id_kategori" id="edit_id_kategori">
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Nama Kategori *</label>
                <input type="text" name="nama_kategori" id="edit_nama_kategori" required maxlength="50" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Deskripsi</label>
                <textarea name="deskripsi" id="edit_deskripsi_kategori" rows="3" maxlength="255" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm"></textarea>
            </div>
            <div class="pt-2 flex justify-end gap-2">
                <button type="button" onclick="closeModal('modalEditKategori')" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-sm font-medium">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openEditKatModal(kat) {
        document.getElementById('edit_id_kategori').value = kat.id_kategori;
        document.getElementById('edit_nama_kategori').value = kat.nama_kategori || '';
        document.getElementById('edit_deskripsi_kategori').value = kat.deskripsi || '';
        openModal('modalEditKategori');
    }
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
