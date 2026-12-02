<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role(['admin']);
$pdo = get_pdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf('admin/users.php');
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'create') {
            $nama = trim((string)($_POST['nama_lengkap'] ?? ''));
            $username = trim((string)($_POST['username'] ?? ''));
            $password = (string)($_POST['password'] ?? '');
            $role = (string)($_POST['role'] ?? 'peminjam');
            $noTelp = trim((string)($_POST['no_telp'] ?? ''));
            $status = (string)($_POST['status'] ?? 'aktif');

            if ($nama === '' || $username === '' || $password === '') {
                set_flash('error', 'Nama lengkap, username, dan password wajib diisi.');
            } elseif (strlen($password) < 6) {
                set_flash('error', 'Password minimal terdiri dari 6 karakter.');
            } elseif (!in_array($role, ['admin', 'petugas', 'peminjam'], true) || !in_array($status, ['aktif', 'nonaktif'], true)) {
                set_flash('error', 'Pilihan role atau status tidak valid.');
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO users (nama_lengkap, username, password, role, no_telp, status)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $nama,
                    $username,
                    hash('sha256', $password),
                    $role,
                    $noTelp !== '' ? $noTelp : null,
                    $status,
                ]);
                set_flash('success', 'User baru "' . $username . '" berhasil ditambahkan.');
            }
        } elseif ($action === 'update') {
            $idUser = (int)($_POST['id_user'] ?? 0);
            $nama = trim((string)($_POST['nama_lengkap'] ?? ''));
            $username = trim((string)($_POST['username'] ?? ''));
            $role = (string)($_POST['role'] ?? 'peminjam');
            $noTelp = trim((string)($_POST['no_telp'] ?? ''));
            $status = (string)($_POST['status'] ?? 'aktif');

            if ($idUser <= 0 || $nama === '' || $username === '') {
                set_flash('error', 'Data user tidak lengkap.');
            } elseif (!in_array($role, ['admin', 'petugas', 'peminjam'], true) || !in_array($status, ['aktif', 'nonaktif'], true)) {
                set_flash('error', 'Role atau status user tidak valid.');
            } elseif ($idUser === (int)$user['id_user'] && ($role !== 'admin' || $status !== 'aktif')) {
                set_flash('error', 'Anda tidak dapat menurunkan role atau menonaktifkan akun yang sedang Anda gunakan.');
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE users
                     SET nama_lengkap = ?, username = ?, role = ?, no_telp = ?, status = ?
                     WHERE id_user = ?'
                );
                $stmt->execute([
                    $nama,
                    $username,
                    $role,
                    $noTelp !== '' ? $noTelp : null,
                    $status,
                    $idUser,
                ]);
                set_flash('success', 'Data user "' . $username . '" berhasil diperbarui.');
            }
        } elseif ($action === 'toggle_status') {
            $idUser = (int)($_POST['id_user'] ?? 0);
            if ($idUser <= 0) {
                set_flash('error', 'User tidak ditemukan.');
            } elseif ($idUser === (int)$user['id_user']) {
                set_flash('error', 'Akun yang sedang login tidak dapat dinonaktifkan.');
            } else {
                $stmtCur = $pdo->prepare('SELECT username, status FROM users WHERE id_user = ? LIMIT 1');
                $stmtCur->execute([$idUser]);
                $target = $stmtCur->fetch();
                if (!$target) {
                    set_flash('error', 'Data user tidak ditemukan.');
                } else {
                    $newStatus = $target['status'] === 'aktif' ? 'nonaktif' : 'aktif';
                    $stmtUp = $pdo->prepare('UPDATE users SET status = ? WHERE id_user = ?');
                    $stmtUp->execute([$newStatus, $idUser]);
                    set_flash('success', 'Status user "' . $target['username'] . '" diubah menjadi ' . $newStatus . '.');
                }
            }
        } elseif ($action === 'reset_password') {
            $idUser = (int)($_POST['id_user'] ?? 0);
            $newPass = (string)($_POST['new_password'] ?? '');
            if ($idUser <= 0 || strlen($newPass) < 6) {
                set_flash('error', 'Password baru minimal 6 karakter.');
            } else {
                $stmt = $pdo->prepare('UPDATE users SET password = ? WHERE id_user = ?');
                $stmt->execute([hash('sha256', $newPass), $idUser]);
                set_flash('success', 'Password user berhasil direset.');
            }
        } elseif ($action === 'delete') {
            $idUser = (int)($_POST['id_user'] ?? 0);
            if ($idUser <= 0) {
                set_flash('error', 'User tidak ditemukan.');
            } elseif ($idUser === (int)$user['id_user']) {
                set_flash('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
            } else {
                $stmt = $pdo->prepare('DELETE FROM users WHERE id_user = ?');
                $stmt->execute([$idUser]);
                set_flash('success', 'User berhasil dihapus.');
            }
        }
    } catch (PDOException $e) {
        set_flash('error', handle_pdo_exception($e, 'Gagal memproses data user.'));
    }

    redirect('admin/users.php');
}

$q = trim((string)($_GET['q'] ?? ''));
$roleFilter = trim((string)($_GET['role'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(nama_lengkap LIKE ? OR username LIKE ? OR no_telp LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if (in_array($roleFilter, ['admin', 'petugas', 'peminjam'], true)) {
    $where[] = 'role = ?';
    $params[] = $roleFilter;
} else {
    $roleFilter = '';
}
if (in_array($statusFilter, ['aktif', 'nonaktif'], true)) {
    $where[] = 'status = ?';
    $params[] = $statusFilter;
} else {
    $statusFilter = '';
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
$stmtList = $pdo->prepare(
    "SELECT id_user, nama_lengkap, username, role, no_telp, status, created_at
     FROM users
     {$whereSql}
     ORDER BY id_user ASC"
);
$stmtList->execute($params);
$usersList = $stmtList->fetchAll();

$pageTitle = 'Manajemen Users';
$pageSubtitle = 'Kelola akun admin, petugas, dan peminjam beserta status aktifnya';
$activeMenu = 'users';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
    <form method="GET" action="<?= e(url('admin/users.php')) ?>" class="flex flex-wrap items-center gap-2.5 flex-1">
        <input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari nama, username, no. telp..." class="w-full sm:w-64 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3.5 py-2 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
        <select name="role" class="rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
            <option value="">Semua Role</option>
            <option value="admin" <?= $roleFilter === 'admin' ? 'selected' : '' ?>>Admin</option>
            <option value="petugas" <?= $roleFilter === 'petugas' ? 'selected' : '' ?>>Petugas</option>
            <option value="peminjam" <?= $roleFilter === 'peminjam' ? 'selected' : '' ?>>Peminjam</option>
        </select>
        <select name="status" class="rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
            <option value="">Semua Status</option>
            <option value="aktif" <?= $statusFilter === 'aktif' ? 'selected' : '' ?>>Aktif</option>
            <option value="nonaktif" <?= $statusFilter === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
        </select>
        <button type="submit" class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 dark:bg-slate-700 dark:hover:bg-slate-600 text-white text-sm font-semibold transition-colors">Filter</button>
        <?php if ($q !== '' || $roleFilter !== '' || $statusFilter !== ''): ?>
            <a href="<?= e(url('admin/users.php')) ?>" class="px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-300 text-sm hover:bg-slate-100 dark:hover:bg-slate-800">Reset</a>
        <?php endif; ?>
    </form>

    <button type="button" onclick="openModal('modalCreateUser')" class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold shadow-sm shrink-0 transition-colors">
        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
        <span>Tambah User</span>
    </button>
</div>

<div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xs overflow-hidden">
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-800 text-sm">
            <thead class="bg-slate-50 dark:bg-slate-800/70">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Nama Lengkap</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Username</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Role</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">No. Telp</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Status</th>
                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                <?php if (!$usersList): ?>
                    <tr>
                        <td colspan="6" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">Tidak ada user ditemukan.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($usersList as $u):
                        $isSelf = ((int)$u['id_user'] === (int)$user['id_user']);
                        $payload = htmlspecialchars(json_encode($u, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                    ?>
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900 dark:text-white">
                                    <?= e($u['nama_lengkap']) ?>
                                    <?php if ($isSelf): ?>
                                        <span class="ml-1.5 text-[11px] font-medium text-indigo-600 dark:text-indigo-400">(Anda)</span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-xs text-slate-500 dark:text-slate-400">Terdaftar <?= e(format_tanggal($u['created_at'])) ?></div>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-slate-700 dark:text-slate-300">@<?= e($u['username']) ?></td>
                            <td class="px-4 py-3"><?= role_badge($u['role']) ?></td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300"><?= e($u['no_telp'] ?: '-') ?></td>
                            <td class="px-4 py-3 text-center">
                                <?php if ($u['status'] === 'aktif'): ?>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-emerald-100 text-emerald-800 border border-emerald-200 dark:bg-emerald-900/40 dark:text-emerald-300 dark:border-emerald-800">Aktif</span>
                                <?php else: ?>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-600 border border-slate-200 dark:bg-slate-800 dark:text-slate-400 dark:border-slate-700">Nonaktif</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="inline-flex items-center justify-end gap-1.5 flex-wrap">
                                    <button type="button" onclick="openEditUserModal(<?= $payload ?>)" class="px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 text-xs font-medium text-slate-700 dark:text-slate-200">
                                        Edit
                                    </button>
                                    <button type="button" data-id="<?= (int)$u['id_user'] ?>" data-username="<?= e($u['username']) ?>" onclick="openResetPassModal(this.dataset.id, this.dataset.username)" class="px-2.5 py-1.5 rounded-lg border border-amber-200 dark:border-amber-800/70 bg-amber-50 dark:bg-amber-950/30 hover:bg-amber-100 dark:hover:bg-amber-900/50 text-xs font-medium text-amber-800 dark:text-amber-300">
                                        Reset Sandi
                                    </button>
                                    <?php if (!$isSelf): ?>
                                        <form method="POST" action="<?= e(url('admin/users.php')) ?>" class="inline">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="toggle_status">
                                            <input type="hidden" name="id_user" value="<?= (int)$u['id_user'] ?>">
                                            <button type="submit" class="px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 text-xs font-medium text-slate-700 dark:text-slate-200">
                                                <?= $u['status'] === 'aktif' ? 'Nonaktifkan' : 'Aktifkan' ?>
                                            </button>
                                        </form>
                                        <form method="POST" action="<?= e(url('admin/users.php')) ?>" class="inline" data-confirm="<?= e('Yakin ingin menghapus user @' . $u['username'] . '?') ?>" onsubmit="return confirm(this.dataset.confirm)">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id_user" value="<?= (int)$u['id_user'] ?>">
                                            <button type="submit" class="px-2.5 py-1.5 rounded-lg border border-rose-200 dark:border-rose-800/70 bg-rose-50 dark:bg-rose-950/30 hover:bg-rose-100 dark:hover:bg-rose-900/50 text-xs font-medium text-rose-700 dark:text-rose-300">
                                                Hapus
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Tambah User -->
<div id="modalCreateUser" data-modal class="hidden fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 w-full max-w-md shadow-xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
            <h3 class="text-base font-bold text-slate-900 dark:text-white">Tambah User Baru</h3>
            <button type="button" onclick="closeModal('modalCreateUser')" class="p-1 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">✕</button>
        </div>
        <form method="POST" action="<?= e(url('admin/users.php')) ?>" class="p-5 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Nama Lengkap *</label>
                <input type="text" name="nama_lengkap" required maxlength="100" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Username *</label>
                    <input type="text" name="username" required maxlength="50" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">No. Telp</label>
                    <input type="text" name="no_telp" maxlength="15" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
                </div>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Password * (min. 6 karakter)</label>
                <input type="password" name="password" required minlength="6" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Role</label>
                    <select name="role" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
                        <option value="peminjam">Peminjam</option>
                        <option value="petugas">Petugas</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Status</label>
                    <select name="status" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
                        <option value="aktif">Aktif</option>
                        <option value="nonaktif">Nonaktif</option>
                    </select>
                </div>
            </div>
            <div class="pt-2 flex justify-end gap-2">
                <button type="button" onclick="closeModal('modalCreateUser')" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-sm font-medium">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold">Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit User -->
<div id="modalEditUser" data-modal class="hidden fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 w-full max-w-md shadow-xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
            <h3 class="text-base font-bold text-slate-900 dark:text-white">Edit Data User</h3>
            <button type="button" onclick="closeModal('modalEditUser')" class="p-1 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">✕</button>
        </div>
        <form method="POST" action="<?= e(url('admin/users.php')) ?>" class="p-5 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id_user" id="edit_id_user">
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Nama Lengkap *</label>
                <input type="text" name="nama_lengkap" id="edit_nama_lengkap" required maxlength="100" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Username *</label>
                    <input type="text" name="username" id="edit_username" required maxlength="50" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">No. Telp</label>
                    <input type="text" name="no_telp" id="edit_no_telp" maxlength="15" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Role</label>
                    <select name="role" id="edit_role" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
                        <option value="peminjam">Peminjam</option>
                        <option value="petugas">Petugas</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Status</label>
                    <select name="status" id="edit_status" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
                        <option value="aktif">Aktif</option>
                        <option value="nonaktif">Nonaktif</option>
                    </select>
                </div>
            </div>
            <div class="pt-2 flex justify-end gap-2">
                <button type="button" onclick="closeModal('modalEditUser')" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-sm font-medium">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Reset Password -->
<div id="modalResetPass" data-modal class="hidden fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 w-full max-w-sm shadow-xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
            <h3 class="text-base font-bold text-slate-900 dark:text-white">Reset Password</h3>
            <button type="button" onclick="closeModal('modalResetPass')" class="p-1 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">✕</button>
        </div>
        <form method="POST" action="<?= e(url('admin/users.php')) ?>" class="p-5 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reset_password">
            <input type="hidden" name="id_user" id="reset_id_user">
            <p class="text-xs text-slate-500 dark:text-slate-400">Masukkan password baru untuk akun <strong id="reset_username_label" class="text-slate-900 dark:text-white"></strong>:</p>
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Password Baru * (min. 6 karakter)</label>
                <input type="password" name="new_password" required minlength="6" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
            </div>
            <div class="pt-2 flex justify-end gap-2">
                <button type="button" onclick="closeModal('modalResetPass')" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-sm font-medium">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-sm font-semibold">Reset Password</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openEditUserModal(u) {
        document.getElementById('edit_id_user').value = u.id_user;
        document.getElementById('edit_nama_lengkap').value = u.nama_lengkap || '';
        document.getElementById('edit_username').value = u.username || '';
        document.getElementById('edit_no_telp').value = u.no_telp || '';
        document.getElementById('edit_role').value = u.role || 'peminjam';
        document.getElementById('edit_status').value = u.status || 'aktif';
        openModal('modalEditUser');
    }

    function openResetPassModal(id, username) {
        document.getElementById('reset_id_user').value = id;
        document.getElementById('reset_username_label').textContent = '@' + username;
        openModal('modalResetPass');
    }
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
