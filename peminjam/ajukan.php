<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role(['peminjam']);
$pdo = get_pdo();
$idUser = (int)$user['id_user'];

$stmtQuota = $pdo->prepare('SELECT fn_pinjam_aktif(?)');
$stmtQuota->execute([$idUser]);
$pinjamAktif = (int)$stmtQuota->fetchColumn();

$alatOptions = $pdo->query(
    'SELECT id_alat, kode_alat, nama_alat, nama_kategori, kondisi, stok_tersedia
     FROM v_inventaris_alat
     ORDER BY (stok_tersedia > 0) DESC, nama_alat ASC'
)->fetchAll();

$selectedAlatId = (int)($_GET['id_alat'] ?? 0);
$jumlahInput = '1';
$tglPinjam = date('Y-m-d');
$tglKembali = date('Y-m-d', strtotime('+3 days'));
$formError = '';

$isValidDate = static function (string $d): bool {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        return false;
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf('peminjam/ajukan.php');

    $selectedAlatId = (int)($_POST['id_alat'] ?? 0);
    $jumlahInput = trim((string)($_POST['jumlah'] ?? ''));
    $jumlahParsed = filter_var($jumlahInput, FILTER_VALIDATE_INT);
    $jumlah = $jumlahParsed !== false ? (int)$jumlahParsed : 0;
    $tglPinjam = trim((string)($_POST['tgl_pinjam'] ?? ''));
    $tglKembali = trim((string)($_POST['tgl_kembali_rencana'] ?? ''));

    if ($selectedAlatId <= 0) {
        $formError = 'Silakan pilih alat yang akan dipinjam.';
    } elseif ($jumlahParsed === false || $jumlah < 1) {
        $formError = 'Jumlah peminjaman harus berupa bilangan bulat positif (minimal 1 unit).';
    } elseif (!$isValidDate($tglPinjam) || !$isValidDate($tglKembali)) {
        $formError = 'Format tanggal pinjam atau tanggal kembali tidak valid.';
    } elseif ($tglKembali < $tglPinjam) {
        $formError = 'Tanggal rencana kembali tidak boleh lebih awal dari tanggal pinjam.';
    } else {
        $stmtAlat = $pdo->prepare(
            'SELECT id_alat, kode_alat, nama_alat, stok_tersedia
             FROM v_inventaris_alat
             WHERE id_alat = ?
             LIMIT 1'
        );
        $stmtAlat->execute([$selectedAlatId]);
        $alatDipilih = $stmtAlat->fetch();

        if (!$alatDipilih) {
            $formError = 'Alat yang dipilih tidak valid.';
        } elseif ((int)$alatDipilih['stok_tersedia'] <= 0) {
            $formError = "Stok {$alatDipilih['nama_alat']} sedang habis (0 unit) sehingga tidak dapat dipinjam.";
        } elseif ($jumlah > (int)$alatDipilih['stok_tersedia']) {
            $formError = "Jumlah pengajuan ({$jumlah} unit) melebihi stok tersedia untuk {$alatDipilih['nama_alat']} (maksimal {$alatDipilih['stok_tersedia']} unit).";
        } elseif ($pinjamAktif >= 3) {
            $formError = 'Batas maksimal 3 peminjaman aktif telah tercapai.';
        } else {
            try {
                $stmt = $pdo->prepare('CALL sp_ajukan_peminjaman(?, ?, ?, ?, ?)');
                $stmt->execute([$idUser, $selectedAlatId, $jumlah, $tglPinjam, $tglKembali]);
                $res = $stmt->fetch();
                $stmt->closeCursor();

                $newId = (int)($res['id_peminjaman_baru'] ?? 0);
                set_flash('success', 'Pengajuan peminjaman #' . $newId . ' berhasil dikirim dan sedang menunggu persetujuan petugas.');
                redirect('peminjam/riwayat.php');
            } catch (PDOException $e) {
                // Tangkap SQLSTATE '45000' (kode 1644) jika kuota aktif >= 3 atau aturan DB lainnya
                $formError = handle_pdo_exception($e, 'Gagal mengajukan peminjaman.');
            }
        }
    }
}

$pageTitle = 'Ajukan Peminjaman';
$pageSubtitle = 'Kirim permohonan peminjaman alat laboratorium melalui sp_ajukan_peminjaman';
$activeMenu = 'ajukan';

require_once __DIR__ . '/../includes/header.php';
?>

<style>
    .app-main input.input-invalid,
    .app-main input.input-invalid:focus {
        border-color: #f43f5e !important;
        box-shadow: 0 0 0 3px rgba(244, 63, 94, .18) !important;
    }
</style>

<div class="max-w-2xl mx-auto">
    <!-- Info Kuota -->
    <div class="mb-5 rounded-2xl border p-4 flex items-center justify-between gap-4 <?= $pinjamAktif >= 3 ? 'bg-rose-50 border-rose-200 text-rose-900 dark:bg-rose-950/40 dark:border-rose-800 dark:text-rose-200' : 'bg-indigo-50 border-indigo-200 text-indigo-900 dark:bg-indigo-950/40 dark:border-indigo-800 dark:text-indigo-200' ?>">
        <div class="text-sm">
            <div class="font-bold">Kuota Peminjaman Aktif Anda: <?= $pinjamAktif ?> / 3</div>
            <div class="text-xs opacity-90 mt-0.5">
                <?php if ($pinjamAktif >= 3): ?>
                    Kuota aktif Anda sudah penuh (maksimal 3 peminjaman berstatus menunggu/disetujui). Pengajuan baru dinonaktifkan hingga ada peminjaman selesai.
                <?php else: ?>
                    Anda masih dapat mengajukan hingga <?= 3 - $pinjamAktif ?> peminjaman baru.
                <?php endif; ?>
            </div>
        </div>
        <span class="px-3 py-1 rounded-full text-xs font-bold bg-white/80 dark:bg-slate-900/60 shrink-0">
            <?= $pinjamAktif ?> / 3
        </span>
    </div>

    <?php if ($formError !== ''): ?>
        <div class="mb-5 rounded-2xl border border-rose-200 bg-rose-50 text-rose-800 dark:bg-rose-950/50 dark:border-rose-800 dark:text-rose-200 px-4 py-3.5 text-sm font-medium" role="alert">
            <?= e($formError) ?>
        </div>
    <?php endif; ?>

    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-6 shadow-2xs">
        <form id="ajukanForm" method="POST" action="<?= e(url('peminjam/ajukan.php')) ?>" class="space-y-5" novalidate>
            <?= csrf_field() ?>

            <div>
                <label for="id_alat" class="block text-sm font-semibold text-slate-700 dark:text-slate-200 mb-1.5">Pilih Alat *</label>
                <select id="id_alat" name="id_alat" required class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3.5 py-2.5 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <option value="" data-stok="0" data-nama="">-- Pilih Alat Laboratorium --</option>
                    <?php foreach ($alatOptions as $al):
                        $stokAlat = (int)$al['stok_tersedia'];
                        $stokHabis = ($stokAlat <= 0);
                        $labelOpsi = $al['kode_alat'] . ' - ' . $al['nama_alat'] . ' (' . $al['nama_kategori'] . ') | '
                            . ($stokHabis ? 'Stok Habis' : 'Stok: ' . $stokAlat);
                    ?>
                        <option
                            value="<?= (int)$al['id_alat'] ?>"
                            data-stok="<?= $stokAlat ?>"
                            data-nama="<?= e($al['nama_alat']) ?>"
                            <?= $selectedAlatId === (int)$al['id_alat'] ? 'selected' : '' ?>
                            <?= $stokHabis ? 'disabled' : '' ?>
                        >
                            <?= e($labelOpsi) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p id="stokHint" class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">Pilih alat untuk melihat ketersediaan stok terkini.</p>
            </div>

            <div>
                <label for="jumlah" class="block text-sm font-semibold text-slate-700 dark:text-slate-200 mb-1.5">Jumlah Unit *</label>
                <input
                    type="number"
                    id="jumlah"
                    name="jumlah"
                    min="1"
                    step="1"
                    value="<?= e($jumlahInput) ?>"
                    required
                    class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3.5 py-2.5 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"
                >
                <p id="jumlahError" class="mt-1.5 hidden text-xs font-medium text-rose-600 dark:text-rose-400" role="alert"></p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="tgl_pinjam" class="block text-sm font-semibold text-slate-700 dark:text-slate-200 mb-1.5">Tanggal Pinjam *</label>
                    <input type="date" id="tgl_pinjam" name="tgl_pinjam" value="<?= e($tglPinjam) ?>" required class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3.5 py-2.5 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                <div>
                    <label for="tgl_kembali_rencana" class="block text-sm font-semibold text-slate-700 dark:text-slate-200 mb-1.5">Rencana Tanggal Kembali *</label>
                    <input type="date" id="tgl_kembali_rencana" name="tgl_kembali_rencana" value="<?= e($tglKembali) ?>" min="<?= e($tglPinjam) ?>" required class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3.5 py-2.5 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
            </div>
            <p id="tanggalError" class="hidden text-xs font-medium text-rose-600 dark:text-rose-400" role="alert"></p>

            <div class="p-3.5 rounded-xl bg-slate-50 dark:bg-slate-800/60 text-xs text-slate-600 dark:text-slate-300 leading-relaxed">
                Catatan: Persetujuan bergantung pada verifikasi petugas dan ketersediaan stok saat disetujui. Keterlambatan pengembalian dikenakan denda <strong>Rp 2.000 / hari / unit</strong>.
            </div>

            <div class="flex items-center justify-end gap-3 pt-2">
                <a href="<?= e(url('peminjam/katalog.php')) ?>" class="px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 text-sm font-medium hover:bg-slate-100 dark:hover:bg-slate-800">
                    Kembali ke Katalog
                </a>
                <button
                    type="submit"
                    id="submitBtn"
                    <?= $pinjamAktif >= 3 ? 'disabled' : '' ?>
                    class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold shadow-sm transition-colors <?= $pinjamAktif >= 3 ? 'opacity-50 cursor-not-allowed' : '' ?>"
                >
                    Kirim Pengajuan
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    (function () {
        var pinjamAktif = <?= (int)$pinjamAktif ?>;
        var maxKuota = 3;
        var form = document.getElementById('ajukanForm');
        var selectAlat = document.getElementById('id_alat');
        var jumlahInput = document.getElementById('jumlah');
        var stokHint = document.getElementById('stokHint');
        var jumlahError = document.getElementById('jumlahError');
        var tanggalError = document.getElementById('tanggalError');
        var tglPinjam = document.getElementById('tgl_pinjam');
        var tglKembali = document.getElementById('tgl_kembali_rencana');
        var submitBtn = document.getElementById('submitBtn');

        function setSubmitDisabled(disabled) {
            if (!submitBtn) return;
            submitBtn.disabled = disabled;
            submitBtn.classList.toggle('opacity-50', disabled);
            submitBtn.classList.toggle('cursor-not-allowed', disabled);
        }

        function setJumlahError(message) {
            if (!jumlahInput || !jumlahError) return;
            if (message) {
                jumlahError.textContent = message;
                jumlahError.classList.remove('hidden');
                jumlahInput.classList.add('border-rose-500', 'input-invalid');
                jumlahInput.setAttribute('aria-invalid', 'true');
            } else {
                jumlahError.textContent = '';
                jumlahError.classList.add('hidden');
                jumlahInput.classList.remove('border-rose-500', 'input-invalid');
                jumlahInput.removeAttribute('aria-invalid');
            }
        }

        function setTanggalError(message) {
            if (!tanggalError) return;
            if (message) {
                tanggalError.textContent = message;
                tanggalError.classList.remove('hidden');
            } else {
                tanggalError.textContent = '';
                tanggalError.classList.add('hidden');
            }
        }

        function getSelectedTool() {
            if (!selectAlat || selectAlat.selectedIndex < 0) {
                return { hasValue: false, stok: 0, nama: '' };
            }
            var opt = selectAlat.options[selectAlat.selectedIndex];
            if (!opt || !opt.value) {
                return { hasValue: false, stok: 0, nama: '' };
            }
            return {
                hasValue: true,
                stok: parseInt(opt.getAttribute('data-stok') || '0', 10),
                nama: opt.getAttribute('data-nama') || ''
            };
        }

        function syncValidation(showMissingToolError) {
            var tool = getSelectedTool();
            var rawJumlah = jumlahInput ? jumlahInput.value.trim() : '';
            var isSignedInt = /^-?\d+$/.test(rawJumlah);
            var qty = isSignedInt ? parseInt(rawJumlah, 10) : NaN;
            var hasValidQty = isSignedInt && Number.isSafeInteger(qty) && qty >= 1;

            // Update atribut max dan teks keterangan stok
            if (tool.hasValue) {
                if (tool.stok > 0) {
                    jumlahInput.setAttribute('max', String(tool.stok));
                    stokHint.textContent = 'Stok tersedia saat ini: ' + tool.stok + ' unit.';
                    stokHint.classList.remove('text-rose-600', 'dark:text-rose-400');
                } else {
                    jumlahInput.setAttribute('max', '0');
                    stokHint.textContent = 'Stok ' + tool.nama + ' sedang habis (0 unit) sehingga tidak dapat dipinjam.';
                    stokHint.classList.add('text-rose-600', 'dark:text-rose-400');
                }
            } else {
                jumlahInput.removeAttribute('max');
                stokHint.textContent = showMissingToolError
                    ? 'Silakan pilih alat yang akan dipinjam terlebih dahulu.'
                    : 'Pilih alat untuk melihat ketersediaan stok terkini.';
                stokHint.classList.toggle('text-rose-600', !!showMissingToolError);
                stokHint.classList.toggle('dark:text-rose-400', !!showMissingToolError);
            }

            // Validasi input jumlah
            var qtyInvalidMsg = '';
            if (rawJumlah === '') {
                qtyInvalidMsg = 'Jumlah unit wajib diisi (minimal 1 unit).';
            } else if (!isSignedInt) {
                qtyInvalidMsg = 'Jumlah unit harus berupa bilangan bulat positif.';
            } else if (qty < 1) {
                qtyInvalidMsg = 'Jumlah peminjaman minimal 1 unit.';
            } else if (tool.hasValue && tool.stok <= 0) {
                qtyInvalidMsg = 'Stok ' + tool.nama + ' sedang habis (0 unit). Pilih alat lain yang tersedia.';
            } else if (tool.hasValue && qty > tool.stok) {
                qtyInvalidMsg = 'Melebihi stok! Maksimal peminjaman untuk ' + tool.nama + ' adalah ' + tool.stok + ' unit.';
            }
            setJumlahError(qtyInvalidMsg);

            // Validasi tanggal
            var dateInvalidMsg = '';
            if (tglPinjam && tglKembali) {
                if (!tglPinjam.value || !tglKembali.value) {
                    dateInvalidMsg = 'Tanggal pinjam dan tanggal rencana kembali wajib diisi.';
                } else if (tglKembali.value < tglPinjam.value) {
                    dateInvalidMsg = 'Tanggal rencana kembali tidak boleh lebih awal dari tanggal pinjam.';
                }
            }
            setTanggalError(dateInvalidMsg);

            var quotaFull = pinjamAktif >= maxKuota;
            var outOfStock = tool.hasValue && tool.stok <= 0;
            var exceedsStock = tool.hasValue && hasValidQty && qty > tool.stok;
            var shouldDisable = quotaFull || outOfStock || !hasValidQty || exceedsStock || dateInvalidMsg !== '';

            setSubmitDisabled(shouldDisable);

            return !shouldDisable && tool.hasValue;
        }

        if (selectAlat) {
            selectAlat.addEventListener('change', function () {
                syncValidation(false);
            });
        }

        if (jumlahInput) {
            jumlahInput.addEventListener('input', function () {
                syncValidation(false);
            });
            jumlahInput.addEventListener('change', function () {
                syncValidation(false);
            });
        }

        if (tglPinjam && tglKembali) {
            tglPinjam.addEventListener('change', function () {
                tglKembali.min = tglPinjam.value;
                if (tglKembali.value && tglKembali.value < tglPinjam.value) {
                    tglKembali.value = tglPinjam.value;
                }
                syncValidation(false);
            });
            tglKembali.addEventListener('change', function () {
                syncValidation(false);
            });
        }

        if (form) {
            form.addEventListener('submit', function (ev) {
                var ok = syncValidation(true);
                if (!ok) {
                    ev.preventDefault();
                    var tool = getSelectedTool();
                    if (!tool.hasValue && selectAlat) {
                        selectAlat.focus();
                    } else if (jumlahInput && jumlahInput.classList.contains('input-invalid')) {
                        jumlahInput.focus();
                    }
                }
            });
        }

        syncValidation(false);
    })();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
