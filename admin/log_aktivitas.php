<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role(['admin']);
$pdo = get_pdo();

$aktivitasTypes = $pdo->query('SELECT DISTINCT aktivitas FROM log_aktivitas ORDER BY aktivitas ASC')->fetchAll(PDO::FETCH_COLUMN);

$aktivitasFilter = trim((string)($_GET['aktivitas'] ?? ''));
$q = trim((string)($_GET['q'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;

$where = [];
$params = [];

if ($aktivitasFilter !== '') {
    $where[] = 'l.aktivitas = ?';
    $params[] = $aktivitasFilter;
}
if ($q !== '') {
    $where[] = '(l.aktivitas LIKE ? OR l.keterangan LIKE ? OR u.nama_lengkap LIKE ? OR u.username LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$stmtCount = $pdo->prepare(
    "SELECT COUNT(*)
     FROM log_aktivitas l
     LEFT JOIN users u ON l.id_user = u.id_user
     {$whereSql}"
);
$stmtCount->execute($params);
$totalRows = (int)$stmtCount->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$stmtLogs = $pdo->prepare(
    "SELECT l.id_log, l.id_user, l.aktivitas, l.keterangan, l.waktu, u.nama_lengkap, u.username, u.role
     FROM log_aktivitas l
     LEFT JOIN users u ON l.id_user = u.id_user
     {$whereSql}
     ORDER BY l.waktu DESC, l.id_log DESC
     LIMIT ? OFFSET ?"
);
$idx = 1;
foreach ($params as $paramVal) {
    $stmtLogs->bindValue($idx++, $paramVal, PDO::PARAM_STR);
}
$stmtLogs->bindValue($idx++, $perPage, PDO::PARAM_INT);
$stmtLogs->bindValue($idx, $offset, PDO::PARAM_INT);
$stmtLogs->execute();
$logs = $stmtLogs->fetchAll();

$pageTitle = 'Log Aktivitas';
$pageSubtitle = 'Riwayat audit otomatis transaksi peminjaman dan perubahan status';
$activeMenu = 'log';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-4 sm:p-5 mb-6 shadow-2xs">
    <form method="GET" action="<?= e(url('admin/log_aktivitas.php')) ?>" class="flex flex-col sm:flex-row gap-3 items-stretch sm:items-end">
        <div class="sm:w-64">
            <label for="filter_aktivitas" class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1.5">Jenis Aktivitas</label>
            <select id="filter_aktivitas" name="aktivitas" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
                <option value="">Semua Aktivitas</option>
                <?php foreach ($aktivitasTypes as $type): ?>
                    <option value="<?= e($type) ?>" <?= $aktivitasFilter === $type ? 'selected' : '' ?>><?= e($type) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="flex-1">
            <label for="search_log" class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1.5">Cari Keterangan / Aktor</label>
            <input type="text" id="search_log" name="q" value="<?= e($q) ?>" placeholder="Cari keterangan, nama user, atau aktivitas..." class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3.5 py-2 text-sm">
        </div>

        <div class="flex items-center gap-2">
            <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold">Filter</button>
            <?php if ($aktivitasFilter !== '' || $q !== ''): ?>
                <a href="<?= e(url('admin/log_aktivitas.php')) ?>" class="px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-sm">Reset</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xs overflow-hidden">
    <div class="px-5 py-3.5 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between text-xs text-slate-500 dark:text-slate-400">
        <span>Menampilkan <?= count($logs) ?> dari <?= $totalRows ?> catatan log</span>
        <span>Halaman <?= $page ?> / <?= $totalPages ?></span>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-800 text-sm">
            <thead class="bg-slate-50 dark:bg-slate-800/70">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">ID</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Waktu</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">User</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Aktivitas</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Keterangan</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                <?php if (!$logs): ?>
                    <tr>
                        <td colspan="5" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">Tidak ada log aktivitas yang cocok.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="px-4 py-3 font-mono text-xs text-slate-500 dark:text-slate-400">#<?= (int)$log['id_log'] ?></td>
                            <td class="px-4 py-3 text-xs text-slate-600 dark:text-slate-300 whitespace-nowrap"><?= e(format_datetime($log['waktu'])) ?></td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <?php if (!empty($log['nama_lengkap'])): ?>
                                    <div class="font-medium text-slate-900 dark:text-white"><?= e($log['nama_lengkap']) ?></div>
                                    <div class="text-xs text-slate-500 dark:text-slate-400">@<?= e($log['username']) ?></div>
                                <?php else: ?>
                                    <span class="text-xs italic text-slate-400">Sistem / Dihapus</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200 dark:bg-indigo-950/50 dark:text-indigo-300 dark:border-indigo-800">
                                    <?= e($log['aktivitas']) ?>
                                </span>
                            </td>
                            <td class="px-4 py-3 text-slate-700 dark:text-slate-300"><?= e($log['keterangan'] ?: '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
        <div class="px-5 py-3.5 border-t border-slate-200 dark:border-slate-800 flex items-center justify-between gap-2">
            <?php
                $buildPageUrl = static function (int $p) use ($aktivitasFilter, $q): string {
                    return url('admin/log_aktivitas.php?' . http_build_query([
                        'aktivitas' => $aktivitasFilter,
                        'q' => $q,
                        'page' => $p,
                    ]));
                };
            ?>
            <a href="<?= e($page > 1 ? $buildPageUrl($page - 1) : '#') ?>" class="px-3 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700 text-xs font-semibold <?= $page <= 1 ? 'opacity-40 pointer-events-none' : 'hover:bg-slate-100 dark:hover:bg-slate-800' ?>">
                Sebelumnya
            </a>
            <span class="text-xs text-slate-500 dark:text-slate-400">Halaman <?= $page ?> dari <?= $totalPages ?></span>
            <a href="<?= e($page < $totalPages ? $buildPageUrl($page + 1) : '#') ?>" class="px-3 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700 text-xs font-semibold <?= $page >= $totalPages ? 'opacity-40 pointer-events-none' : 'hover:bg-slate-100 dark:hover:bg-slate-800' ?>">
                Berikutnya
            </a>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
