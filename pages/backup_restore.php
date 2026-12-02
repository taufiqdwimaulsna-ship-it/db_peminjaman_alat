<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role(['admin']);
$pdo = get_pdo();

function backup_restore_find_binary(string $name): ?string
{
    if (!in_array($name, ['mysqldump', 'mysql'], true)) {
        throw new InvalidArgumentException('Nama binary database tidak valid.');
    }

    $fileName = $name . '.exe';
    $knownLocations = [
        'C:\\xampp\\mysql\\bin\\' . $fileName,
        'C:\\xampp2\\mysql\\bin\\' . $fileName,
    ];

    foreach ($knownLocations as $location) {
        if (is_file($location)) {
            return $location;
        }
    }

    $pathEnvironment = getenv('PATH');
    if (!is_string($pathEnvironment) || $pathEnvironment === '') {
        return null;
    }

    foreach (explode(PATH_SEPARATOR, $pathEnvironment) as $directory) {
        $directory = trim($directory, " \t\n\r\0\x0B\"");
        if ($directory === '') {
            continue;
        }

        foreach ([$fileName, $name] as $candidateName) {
            $candidate = rtrim($directory, "\\/") . DIRECTORY_SEPARATOR . $candidateName;
            if (is_file($candidate)) {
                return $candidate;
            }
        }
    }

    return null;
}

function backup_restore_shell_command(string $binary, array $arguments): string
{
    $parts = [escapeshellarg($binary)];
    foreach ($arguments as $argument) {
        $parts[] = escapeshellarg((string)$argument);
    }
    return implode(' ', $parts);
}

function backup_restore_with_password(callable $callback): mixed
{
    $previousPassword = getenv('MYSQL_PWD');
    if (DB_PASS !== '') {
        putenv('MYSQL_PWD=' . DB_PASS);
    } else {
        putenv('MYSQL_PWD');
    }

    try {
        return $callback();
    } finally {
        if ($previousPassword === false) {
            putenv('MYSQL_PWD');
        } else {
            putenv('MYSQL_PWD=' . $previousPassword);
        }
    }
}

function backup_restore_open_process(string $command, array $descriptors, array &$pipes): mixed
{
    return backup_restore_with_password(
        static function () use ($command, $descriptors, &$pipes) {
            return @proc_open($command, $descriptors, $pipes);
        }
    );
}

function backup_restore_connection_arguments(): array
{
    $arguments = [];
    if (DB_HOST !== '') {
        $arguments[] = '--host=' . DB_HOST;
    }
    if (DB_PORT !== '') {
        $arguments[] = '--port=' . DB_PORT;
    }
    if (DB_USER !== '') {
        $arguments[] = '--user=' . DB_USER;
    }
    return $arguments;
}

function backup_restore_temp_file(string $prefix): string
{
    $path = tempnam(sys_get_temp_dir(), $prefix);
    if ($path === false) {
        throw new RuntimeException('Tidak dapat membuat file sementara untuk proses database.');
    }
    return $path;
}

function backup_restore_run_dump(string $binary, string $dumpPath, string $stderrPath): array
{
    $arguments = array_merge(
        backup_restore_connection_arguments(),
        [
            '--default-character-set=utf8mb4',
            '--routines',
            '--triggers',
            '--single-transaction',
            '--add-drop-table',
            DB_NAME,
        ]
    );
    $command = backup_restore_shell_command($binary, $arguments);
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['file', $dumpPath, 'w'],
        2 => ['file', $stderrPath, 'w'],
    ];

    $pipes = [];
    $process = backup_restore_open_process($command, $descriptors, $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('mysqldump tidak dapat dijalankan. Periksa instalasi dan izin binary.');
    }

    fclose($pipes[0]);
    $exitCode = proc_close($process);
    $stderr = file_get_contents($stderrPath);
    if ($stderr === false) {
        throw new RuntimeException('Tidak dapat membaca keluaran error mysqldump.');
    }

    return ['exit_code' => $exitCode, 'stderr' => trim($stderr)];
}

function backup_restore_run_import(string $binary, string $inputPath, string $stderrPath): array
{
    $arguments = array_merge(
        backup_restore_connection_arguments(),
        ['--default-character-set=utf8mb4', DB_NAME]
    );
    $command = backup_restore_shell_command($binary, $arguments);
    $nullDevice = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['file', $nullDevice, 'w'],
        2 => ['file', $stderrPath, 'w'],
    ];

    $input = fopen($inputPath, 'rb');
    if ($input === false) {
        throw new RuntimeException('File backup sementara tidak dapat dibaca.');
    }

    $pipes = [];
    $process = backup_restore_open_process($command, $descriptors, $pipes);
    if (!is_resource($process)) {
        fclose($input);
        throw new RuntimeException('mysql tidak dapat dijalankan. Periksa instalasi dan izin binary.');
    }

    $writeFailed = false;
    $readFailed = false;
    try {
        while (!feof($input)) {
            $chunk = fread($input, 65536);
            if ($chunk === false) {
                $readFailed = true;
                break;
            }
            if ($chunk === '') {
                continue;
            }

            $offset = 0;
            $chunkLength = strlen($chunk);
            while ($offset < $chunkLength) {
                $written = @fwrite($pipes[0], substr($chunk, $offset));
                if ($written === false || $written === 0) {
                    $writeFailed = true;
                    break 2;
                }
                $offset += $written;
            }
        }
    } finally {
        fclose($input);
        fclose($pipes[0]);
    }

    $exitCode = proc_close($process);
    $stderr = file_get_contents($stderrPath);
    if ($stderr === false) {
        throw new RuntimeException('Tidak dapat membaca keluaran error mysql.');
    }
    if ($readFailed) {
        throw new RuntimeException('Terjadi kesalahan saat membaca file backup yang diunggah.');
    }

    return [
        'exit_code' => $exitCode,
        'stderr' => trim($stderr),
        'write_failed' => $writeFailed,
    ];
}

function backup_restore_error_summary(string $stderr, int $exitCode, string $clientName): string
{
    $summary = trim($stderr);
    if ($summary === '') {
        return $clientName . ' gagal dengan exit code ' . $exitCode . '.';
    }
    return substr($summary, 0, 2000);
}

function backup_restore_write_activity(PDO $pdo, int $idUser, string $activity, string $details): void
{
    $statement = $pdo->prepare(
        'INSERT INTO log_aktivitas (id_user, aktivitas, keterangan, waktu)
         VALUES (?, ?, ?, NOW())'
    );
    $statement->execute([$idUser, $activity, $details]);
}

$mysqldumpBinary = backup_restore_find_binary('mysqldump');
$mysqlBinary = backup_restore_find_binary('mysql');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf('pages/backup_restore.php');
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'backup') {
        if ($mysqldumpBinary === null) {
            set_flash('error', 'Binary mysqldump.exe tidak ditemukan. Periksa lokasi XAMPP atau PATH sistem.');
            redirect('pages/backup_restore.php');
        }

        $dumpPath = null;
        $stderrPath = null;
        $download = null;
        try {
            $dumpPath = backup_restore_temp_file('lab_dump_');
            $stderrPath = backup_restore_temp_file('lab_dump_err_');
            $result = backup_restore_run_dump($mysqldumpBinary, $dumpPath, $stderrPath);
            if ($result['exit_code'] !== 0) {
                throw new RuntimeException(
                    backup_restore_error_summary($result['stderr'], (int)$result['exit_code'], 'mysqldump')
                );
            }

            $fileSize = filesize($dumpPath);
            if ($fileSize === false || $fileSize === 0) {
                throw new RuntimeException('Hasil backup kosong; file tidak dapat diunduh.');
            }

            $filename = 'db_peminjaman_alat_' . date('Ymd_His') . '.sql';
            $download = fopen($dumpPath, 'rb');
            if ($download === false) {
                throw new RuntimeException('File backup tidak dapat dibuka untuk diunduh.');
            }

            backup_restore_write_activity(
                $pdo,
                (int)$user['id_user'],
                'BACKUP DATABASE',
                'File backup: ' . $filename
            );

            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            header('Content-Type: application/sql; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . (string)$fileSize);
            fpassthru($download);
            fclose($download);
            @unlink($dumpPath);
            @unlink($stderrPath);
            exit;
        } catch (Throwable $exception) {
            if (is_string($dumpPath) && is_file($dumpPath)) {
                @unlink($dumpPath);
            }
            if (is_string($stderrPath) && is_file($stderrPath)) {
                @unlink($stderrPath);
            }
            if (is_resource($download)) {
                fclose($download);
            }
            set_flash('error', 'Backup database gagal: ' . $exception->getMessage());
            redirect('pages/backup_restore.php');
        }
    }

    if ($action === 'restore') {
        $upload = $_FILES['backup_file'] ?? null;
        $restoreError = '';

        if (($_POST['confirm_restore'] ?? '') !== '1') {
            $restoreError = 'Konfirmasi restore wajib dicentang.';
        } elseif ($mysqlBinary === null) {
            $restoreError = 'Binary mysql.exe tidak ditemukan. Periksa lokasi XAMPP atau PATH sistem.';
        } elseif (!is_array($upload)) {
            $restoreError = 'Pilih file backup SQL yang akan dipulihkan.';
        } elseif (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $restoreError = match ((int)($upload['error'] ?? UPLOAD_ERR_NO_FILE)) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ukuran file melebihi batas upload server.',
                UPLOAD_ERR_PARTIAL => 'File backup hanya terunggah sebagian. Silakan coba kembali.',
                UPLOAD_ERR_NO_FILE => 'Pilih file backup SQL yang akan dipulihkan.',
                default => 'Upload file backup gagal (kode ' . (int)$upload['error'] . ').',
            };
        } elseif (strtolower(pathinfo((string)($upload['name'] ?? ''), PATHINFO_EXTENSION)) !== 'sql') {
            $restoreError = 'Format file tidak valid. Pilih file dengan ekstensi .sql.';
        } elseif (
            !isset($upload['tmp_name'])
            || !is_string($upload['tmp_name'])
            || !is_uploaded_file($upload['tmp_name'])
        ) {
            $restoreError = 'File upload tidak valid atau tidak berasal dari proses upload yang sah.';
        } else {
            $uploadSize = filesize($upload['tmp_name']);
            if ($uploadSize === false || $uploadSize === 0) {
                $restoreError = 'File backup kosong atau tidak dapat dibaca.';
            } elseif ($uploadSize > 10 * 1024 * 1024) {
                $restoreError = 'Ukuran file backup maksimal 10 MB.';
            }
        }

        if ($restoreError !== '') {
            set_flash('error', $restoreError);
            redirect('pages/backup_restore.php');
        }

        $stderrPath = null;
        $databaseRestored = false;
        try {
            $stderrPath = backup_restore_temp_file('lab_restore_err_');
            $result = backup_restore_run_import($mysqlBinary, $upload['tmp_name'], $stderrPath);
            if ($result['exit_code'] !== 0 || $result['write_failed']) {
                throw new RuntimeException(
                    backup_restore_error_summary($result['stderr'], (int)$result['exit_code'], 'mysql')
                );
            }

            $uploadedName = basename((string)$upload['name']);
            $databaseRestored = true;
            backup_restore_write_activity(
                $pdo,
                (int)$user['id_user'],
                'RESTORE DATABASE',
                'Restore dari file: ' . substr($uploadedName, 0, 180)
            );

            set_flash('success', 'Database berhasil dipulihkan dari file "' . $uploadedName . '".');
        } catch (Throwable $exception) {
            $prefix = $databaseRestored
                ? 'Database berhasil dipulihkan, tetapi pencatatan log gagal: '
                : 'Restore database gagal: ';
            set_flash('error', $prefix . $exception->getMessage());
        } finally {
            if (is_string($stderrPath) && is_file($stderrPath)) {
                @unlink($stderrPath);
            }
        }

        redirect('pages/backup_restore.php');
    }

    set_flash('error', 'Aksi backup/restore tidak valid.');
    redirect('pages/backup_restore.php');
}

$objectCounts = [
    'tables' => null,
    'views' => null,
    'functions' => null,
    'procedures' => null,
    'triggers' => null,
];
$metadataError = '';

try {
    $statement = $pdo->prepare(
        "SELECT COUNT(*)
         FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'"
    );
    $statement->execute([DB_NAME]);
    $objectCounts['tables'] = (int)$statement->fetchColumn();

    $statement = $pdo->prepare(
        "SELECT COUNT(*)
         FROM information_schema.VIEWS
         WHERE TABLE_SCHEMA = ?"
    );
    $statement->execute([DB_NAME]);
    $objectCounts['views'] = (int)$statement->fetchColumn();

    $statement = $pdo->prepare(
        "SELECT ROUTINE_TYPE, COUNT(*) AS total
         FROM information_schema.ROUTINES
         WHERE ROUTINE_SCHEMA = ?
         GROUP BY ROUTINE_TYPE"
    );
    $statement->execute([DB_NAME]);
    foreach ($statement->fetchAll() as $routine) {
        if ($routine['ROUTINE_TYPE'] === 'FUNCTION') {
            $objectCounts['functions'] = (int)$routine['total'];
        } elseif ($routine['ROUTINE_TYPE'] === 'PROCEDURE') {
            $objectCounts['procedures'] = (int)$routine['total'];
        }
    }
    $objectCounts['functions'] ??= 0;
    $objectCounts['procedures'] ??= 0;

    $statement = $pdo->prepare(
        'SELECT COUNT(*)
         FROM information_schema.TRIGGERS
         WHERE TRIGGER_SCHEMA = ?'
    );
    $statement->execute([DB_NAME]);
    $objectCounts['triggers'] = (int)$statement->fetchColumn();
} catch (PDOException $exception) {
    $metadataError = 'Informasi objek database tidak dapat dibaca: ' . $exception->getMessage();
}

$pageTitle = 'Backup & Restore Database';
$pageSubtitle = 'Cadangkan dan pulihkan tabel, data, view, routine, serta trigger database';
$activeMenu = 'backup';

require_once __DIR__ . '/../includes/header.php';
?>

<section class="mb-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900/80">
    <div class="flex flex-col gap-4 border-b border-slate-200 p-5 dark:border-slate-800 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="text-base font-bold text-slate-900 dark:text-white">Status Database</h2>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Objek dihitung langsung dari INFORMATION_SCHEMA · <?= e(DB_NAME) ?></p>
        </div>
        <div class="flex flex-wrap gap-2">
            <?php foreach ([
                ['name' => 'mysqldump.exe', 'path' => $mysqldumpBinary],
                ['name' => 'mysql.exe', 'path' => $mysqlBinary],
            ] as $binaryStatus): ?>
                <span class="inline-flex items-center gap-2 rounded-full border px-3 py-1.5 text-xs font-semibold <?= $binaryStatus['path'] !== null ? 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300' : 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-300' ?>">
                    <span class="h-1.5 w-1.5 rounded-full <?= $binaryStatus['path'] !== null ? 'bg-emerald-500' : 'bg-amber-500' ?>"></span>
                    <?= e($binaryStatus['name']) ?> <?= $binaryStatus['path'] !== null ? 'tersedia' : 'tidak ditemukan' ?>
                </span>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="grid grid-cols-2 divide-x divide-y divide-slate-100 dark:divide-slate-800 sm:grid-cols-5 sm:divide-y-0">
        <?php foreach ([
            ['key' => 'tables', 'label' => 'Tabel'],
            ['key' => 'views', 'label' => 'VIEW'],
            ['key' => 'functions', 'label' => 'Function'],
            ['key' => 'procedures', 'label' => 'Stored Procedure'],
            ['key' => 'triggers', 'label' => 'Trigger'],
        ] as $object): ?>
            <div class="p-4 text-center">
                <div class="font-mono text-2xl font-bold text-slate-900 dark:text-white">
                    <?= $objectCounts[$object['key']] === null ? '—' : (int)$objectCounts[$object['key']] ?>
                </div>
                <div class="mt-1 text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400"><?= e($object['label']) ?></div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php if ($metadataError !== ''): ?>
        <p class="border-t border-amber-200 bg-amber-50 px-5 py-3 text-xs text-amber-800 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-300"><?= e($metadataError) ?></p>
    <?php endif; ?>
</section>

<div class="grid grid-cols-1 gap-5 xl:grid-cols-2">
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900/80 sm:p-6">
        <div class="flex items-start gap-3">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600 dark:bg-indigo-950/60 dark:text-indigo-300">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 16V4m0 0L7 9m5-5l5 5M5 14v4a2 2 0 002 2h10a2 2 0 002-2v-4" /></svg>
            </span>
            <div>
                <h2 class="text-lg font-bold text-slate-900 dark:text-white">Backup Database</h2>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Unduh dump SQL lengkap sebagai arsip pemulihan database.</p>
            </div>
        </div>

        <ul class="mt-6 space-y-3">
            <?php foreach ([
                'Struktur tabel dan seluruh data',
                'VIEW',
                'Function dan Stored Procedure',
                'Trigger',
            ] as $component): ?>
                <li class="flex items-center gap-2.5 text-sm text-slate-700 dark:text-slate-300">
                    <span class="flex h-5 w-5 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">
                        <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 12l4 4L19 6" /></svg>
                    </span>
                    <?= e($component) ?>
                </li>
            <?php endforeach; ?>
        </ul>

        <div class="mt-6 rounded-xl border border-slate-200 bg-slate-50 p-3.5 text-xs leading-5 text-slate-600 dark:border-slate-800 dark:bg-slate-950/50 dark:text-slate-400">
            Backup mencakup routines, triggers, view, struktur, dan data. Simpan file SQL di lokasi aman.
        </div>
        <form method="POST" action="<?= e(url('pages/backup_restore.php')) ?>" class="mt-5">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="backup">
            <button type="submit" <?= $mysqldumpBinary === null ? 'disabled' : '' ?> class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-indigo-600 to-violet-600 px-4 py-3 text-sm font-bold text-white shadow-lg shadow-indigo-600/20 transition hover:-translate-y-0.5 disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:translate-y-0 sm:w-auto">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 16V4m0 0L7 9m5-5l5 5M5 14v4a2 2 0 002 2h10a2 2 0 002-2v-4" /></svg>
                Download Backup (.sql)
            </button>
        </form>
    </section>

    <section class="rounded-2xl border border-rose-200 bg-white p-5 shadow-sm dark:border-rose-900/70 dark:bg-slate-900/80 sm:p-6">
        <div class="flex items-start gap-3">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-600 dark:bg-rose-950/50 dark:text-rose-300">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" /></svg>
            </span>
            <div>
                <h2 class="text-lg font-bold text-slate-900 dark:text-white">Restore Database</h2>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Pulihkan database dari file dump SQL yang sudah tersedia.</p>
            </div>
        </div>

        <div class="mt-5 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm leading-6 text-amber-900 dark:border-amber-800 dark:bg-amber-950/35 dark:text-amber-200" role="alert">
            Restore dapat menimpa data dan objek database saat ini. Jika file SQL gagal diproses di tengah jalan, perubahan parsial mungkin sudah terjadi. Unggah hanya file backup tepercaya dan pastikan Anda memiliki backup terbaru sebelum melanjutkan.
        </div>

        <form id="restoreForm" method="POST" action="<?= e(url('pages/backup_restore.php')) ?>" enctype="multipart/form-data" class="mt-5 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="restore">
            <label for="backupFile" class="block text-sm font-semibold text-slate-700 dark:text-slate-200">File backup SQL</label>
            <label for="backupFile" class="flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-slate-300 bg-slate-50 px-5 py-7 text-center transition hover:border-indigo-400 hover:bg-indigo-50/50 dark:border-slate-700 dark:bg-slate-950/40 dark:hover:border-indigo-600 dark:hover:bg-indigo-950/20">
                <svg class="mb-2 h-7 w-7 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M12 16V4m0 0L7 9m5-5l5 5M5 14v4a2 2 0 002 2h10a2 2 0 002-2v-4" /></svg>
                <span class="text-sm font-semibold text-slate-700 dark:text-slate-200">Pilih file .sql</span>
                <span class="mt-1 text-xs text-slate-500 dark:text-slate-400">Maksimal ukuran file 10 MB</span>
                <input id="backupFile" name="backup_file" type="file" accept=".sql,application/sql" required class="sr-only">
            </label>
            <p id="backupFileInfo" class="hidden rounded-lg bg-slate-100 px-3 py-2 text-xs text-slate-600 dark:bg-slate-800 dark:text-slate-300" aria-live="polite"></p>

            <label class="flex items-start gap-2.5 rounded-xl border border-rose-200 bg-rose-50/70 p-3.5 text-sm text-rose-900 dark:border-rose-900/70 dark:bg-rose-950/20 dark:text-rose-200">
                <input id="confirmRestore" name="confirm_restore" type="checkbox" value="1" required class="mt-0.5 rounded border-rose-300 text-rose-600 focus:ring-rose-500">
                <span>Saya memahami bahwa proses restore akan menimpa data database saat ini.</span>
            </label>

            <button id="restoreSubmit" type="submit" <?= $mysqlBinary === null ? 'disabled' : '' ?> class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-rose-600 to-orange-500 px-4 py-3 text-sm font-bold text-white shadow-lg shadow-rose-600/15 transition hover:-translate-y-0.5 disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:translate-y-0">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7v5h5M20 17v-5h-5M5.64 18.36A8 8 0 0018.36 5.64L20 7M4 17l1.64 1.36" /></svg>
                Restore Database
            </button>
        </form>
    </section>
</div>

<div id="restoreConfirmModal" data-modal class="hidden fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="restoreModalTitle">
    <div class="w-full max-w-md overflow-hidden rounded-2xl border border-rose-200 bg-white shadow-2xl dark:border-rose-900 dark:bg-slate-900">
        <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
            <h2 id="restoreModalTitle" class="font-bold text-slate-900 dark:text-white">Konfirmasi Restore Database</h2>
        </div>
        <div class="p-5">
            <p class="text-sm leading-6 text-slate-600 dark:text-slate-300">Proses ini akan menjalankan file SQL terhadap database <strong class="font-mono"><?= e(DB_NAME) ?></strong> dan dapat menimpa data yang ada. Lanjutkan hanya jika file dan target database sudah benar.</p>
            <div class="mt-5 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <button type="button" id="cancelRestore" class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">Batalkan</button>
                <button type="button" id="confirmRestoreSubmit" class="rounded-xl bg-gradient-to-r from-rose-600 to-orange-500 px-4 py-2.5 text-sm font-bold text-white shadow-sm">Ya, Restore Database</button>
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        var fileInput = document.getElementById('backupFile');
        var fileInfo = document.getElementById('backupFileInfo');
        var confirmCheckbox = document.getElementById('confirmRestore');
        var restoreForm = document.getElementById('restoreForm');
        var restoreButton = document.getElementById('restoreSubmit');
        var modal = document.getElementById('restoreConfirmModal');
        var cancelButton = document.getElementById('cancelRestore');
        var confirmButton = document.getElementById('confirmRestoreSubmit');
        var binaryAvailable = <?= $mysqlBinary !== null ? 'true' : 'false' ?>;
        var confirmed = false;

        function updateRestoreState() {
            var fileSelected = fileInput.files && fileInput.files.length > 0;
            restoreButton.disabled = !binaryAvailable || !fileSelected || !confirmCheckbox.checked;
            if (!fileSelected) {
                fileInfo.textContent = '';
                fileInfo.classList.add('hidden');
                return;
            }

            var file = fileInput.files[0];
            var sizeInMb = (file.size / (1024 * 1024)).toFixed(2);
            fileInfo.textContent = file.name + ' · ' + sizeInMb + ' MB';
            fileInfo.classList.remove('hidden');
        }

        fileInput.addEventListener('change', updateRestoreState);
        confirmCheckbox.addEventListener('change', updateRestoreState);

        restoreForm.addEventListener('submit', function (event) {
            if (confirmed) {
                return;
            }
            event.preventDefault();
            if (!restoreForm.reportValidity()) {
                return;
            }
            modal.classList.remove('hidden');
        });

        cancelButton.addEventListener('click', function () {
            modal.classList.add('hidden');
        });

        confirmButton.addEventListener('click', function () {
            confirmed = true;
            modal.classList.add('hidden');
            restoreForm.submit();
        });

        updateRestoreState();
    })();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
