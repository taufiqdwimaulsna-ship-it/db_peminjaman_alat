<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role(['admin', 'petugas']);
$idPeminjaman = filter_var($_GET['id_peminjaman'] ?? '', FILTER_VALIDATE_INT);
if ($idPeminjaman === false || $idPeminjaman === null || $idPeminjaman < 1) {
    http_response_code(400);
    $receiptError = 'Nomor transaksi tidak valid.';
} else {
    $pdo = get_pdo();
    $statement = $pdo->prepare(
        'SELECT
            p.id_peminjaman, p.id_user, p.id_petugas, p.jumlah, p.tgl_pengajuan,
            p.tgl_pinjam, p.tgl_kembali_rencana, p.status, p.catatan,
            peminjam.nama_lengkap AS nama_peminjam,
            penyetuju.nama_lengkap AS nama_penyetuju,
            a.kode_alat, a.barcode, a.nama_alat, k.nama_kategori,
            pg.tgl_kembali, pg.kondisi_kembali, pg.hari_terlambat, pg.denda,
            penerima.nama_lengkap AS nama_penerima
         FROM peminjaman p
         JOIN users peminjam ON peminjam.id_user = p.id_user
         LEFT JOIN users penyetuju ON penyetuju.id_user = p.id_petugas
         JOIN alat a ON a.id_alat = p.id_alat
         JOIN kategori k ON k.id_kategori = a.id_kategori
         LEFT JOIN pengembalian pg ON pg.id_peminjaman = p.id_peminjaman
         LEFT JOIN users penerima ON penerima.id_user = pg.id_petugas
         WHERE p.id_peminjaman = ?
         LIMIT 1'
    );
    $statement->execute([$idPeminjaman]);
    $transaction = $statement->fetch();
    if (!$transaction) {
        http_response_code(404);
        $receiptError = 'Transaksi tidak ditemukan.';
    }
}

$base = url(role_home_url($user['role']));
if (!isset($transaction) || !$transaction || isset($receiptError)) {
    ?>
    <!doctype html>
    <html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <script src="https://cdn.tailwindcss.com"></script>
        <title>Struk tidak tersedia — Lab RPL</title>
    </head>
    <body class="min-h-screen bg-[#F2F4F2] p-6 text-[#1E2930]">
        <main class="mx-auto mt-16 max-w-lg rounded-2xl border border-[#DCE3DC] bg-[#FAFBF9] p-8 text-center shadow-sm">
            <h1 class="text-xl font-bold">Struk tidak tersedia</h1>
            <p class="mt-3 text-sm text-slate-600"><?= e($receiptError ?? 'Transaksi tidak ditemukan.') ?></p>
            <a href="<?= e($base) ?>" class="mt-6 inline-flex rounded-xl bg-[#0F766E] px-4 py-2 text-sm font-semibold text-[#F4FAFA]">Kembali ke aplikasi</a>
        </main>
    </body>
    </html>
    <?php
    exit;
}

$receiptNumber = 'TRX-' . str_pad((string)$transaction['id_peminjaman'], 4, '0', STR_PAD_LEFT);
$isReturned = $transaction['status'] === 'dikembalikan';
$staffName = $transaction['nama_penerima'] ?: ($transaction['nama_penyetuju'] ?: '-');
$paperValue = $_GET['ukuran'] ?? '80';
$paper = is_string($paperValue) ? $paperValue : '80';
if (!in_array($paper, ['80', '58', 'a5'], true)) {
    $paper = '80';
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script>
        window.tailwind = window.tailwind || {};
        window.tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Plus Jakarta Sans', 'ui-sans-serif', 'system-ui', 'sans-serif'],
                        mono: ['JetBrains Mono', 'ui-monospace', 'SFMono-Regular', 'monospace']
                    }
                }
            }
        };
        (function () {
            try {
                var saved = localStorage.getItem('lab_rpl_theme');
                var prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
                if (saved === 'dark' || (!saved && prefersDark)) {
                    document.documentElement.classList.add('dark');
                } else {
                    document.documentElement.classList.remove('dark');
                }
            } catch (e) {}
        })();
    </script>
    <script src="https://cdn.tailwindcss.com"></script>
    <title><?= e($receiptNumber) ?> — Struk Lab RPL</title>
    <style>
        html, body { font-family: 'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif; }
        .receipt, .font-mono { font-family: 'JetBrains Mono', ui-monospace, SFMono-Regular, monospace; }
        html { background: #F2F4F2; color-scheme: light; }
        html.dark { background: #121619; color-scheme: dark; }
        body { background: #F2F4F2; color: #1E2930; transition: background-color .2s ease, color .2s ease; }
        .dark body { background: #121619; color: #E2E7EB; }
        .receipt-toolbar { border-color: #DCE3DC !important; background: rgba(250, 251, 249, .92) !important; }
        .dark .receipt-toolbar { border-color: #293239 !important; background: rgba(27, 33, 38, .92) !important; }
        .receipt-toolbar [class*="bg-slate-100"] { background: #E8ECE8 !important; }
        .dark .receipt-toolbar [class*="dark:bg-slate-800"] { background: #21282F !important; }
        .receipt-toolbar [class*="text-slate-500"],
        .receipt-toolbar [class*="text-slate-700"] { color: #556268 !important; }
        .dark .receipt-toolbar [class*="dark:text-slate-400"],
        .dark .receipt-toolbar [class*="dark:text-slate-200"] { color: #94A3AE !important; }
        .receipt {
            width: 80mm;
            max-width: 100%;
            background: #ffffff !important;
            color: #000000 !important;
        }
        .receipt-rule { border-top: 1px dashed #334155; }
        @page { size: 80mm auto; margin: 4mm; }
        @page thermal58 { size: 58mm auto; margin: 3mm; }
        @page paperA5 { size: A5 portrait; margin: 10mm; }
        body[data-paper="58"] { page: thermal58; }
        body[data-paper="a5"] { page: paperA5; }
        body[data-paper="58"] .receipt { width: 58mm; }
        body[data-paper="a5"] .receipt { width: 100%; }
        @media print {
            html, body { background: #fff !important; color: #000 !important; }
            body { margin: 0 !important; padding: 0 !important; font-family: ui-monospace, SFMono-Regular, Menlo, monospace !important; }
            .print\:hidden { display: none !important; }
            .receipt { max-width: none !important; margin: 0 auto !important; background: #fff !important; color: #000 !important; box-shadow: none !important; }
            .receipt * { color: #000 !important; box-shadow: none !important; }
            .receipt-rule { border-color: #000 !important; }
        }
    </style>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
</head>
<body data-paper="<?= e($paper) ?>" class="min-h-screen bg-[#F2F4F2] p-4 text-[#1E2930] dark:bg-[#121619] dark:text-[#E2E7EB]">
    <div class="receipt-toolbar print:hidden mx-auto mb-5 flex max-w-3xl flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200/80 bg-white/85 p-3 shadow-sm backdrop-blur dark:border-slate-800 dark:bg-slate-900/80">
        <a href="<?= e($base) ?>" class="rounded-xl border border-[#D7DFD7] bg-[#FAFBF9] px-4 py-2.5 text-sm font-semibold text-[#556268] transition hover:bg-[#E8ECE8] dark:border-[#293239] dark:bg-[#1B2126] dark:text-[#E2E7EB] dark:hover:bg-[#21282F]">Kembali</a>
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Ukuran</span>
            <div class="inline-flex rounded-xl bg-slate-100 p-1 dark:bg-slate-800" role="group" aria-label="Ukuran kertas struk">
                <?php foreach (['80' => '80mm', '58' => '58mm', 'a5' => 'A5'] as $paperOption => $paperLabel): ?>
                    <button type="button" data-paper-value="<?= e($paperOption) ?>" aria-pressed="<?= $paper === $paperOption ? 'true' : 'false' ?>" class="paper-option rounded-lg px-3 py-1.5 text-xs font-bold transition <?= $paper === $paperOption ? 'bg-[#FAFBF9] text-[#0F766E] shadow-sm dark:bg-[#293239] dark:text-[#5EEAD4]' : 'text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white' ?>">
                        <?= e($paperLabel) ?>
                    </button>
                <?php endforeach; ?>
            </div>
            <select id="paperSize" class="sr-only" aria-label="Ukuran kertas struk">
                <option value="80" <?= $paper === '80' ? 'selected' : '' ?>>Thermal 80mm</option>
                <option value="58" <?= $paper === '58' ? 'selected' : '' ?>>Thermal 58mm</option>
                <option value="a5" <?= $paper === 'a5' ? 'selected' : '' ?>>A5</option>
            </select>
            <button type="button" id="downloadReceiptPdf" class="inline-flex items-center gap-2 rounded-xl border border-[#0F766E]/25 bg-[#FAFBF9] px-4 py-2.5 text-sm font-bold text-[#0F766E] shadow-sm transition hover:bg-[#E8ECE8] disabled:cursor-wait disabled:opacity-70 dark:border-[#2DD4BF]/25 dark:bg-[#1B2126] dark:text-[#5EEAD4] dark:hover:bg-[#21282F]" aria-busy="false">
                <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v12m0 0l-4-4m4 4l4-4M5 17v3h14v-3" />
                </svg>
                <span id="downloadReceiptPdfLabel">Download PDF</span>
            </button>
            <button type="button" onclick="window.print()" class="rounded-xl bg-[#0F766E] px-4 py-2.5 text-sm font-bold text-[#F4FAFA] shadow-sm transition hover:bg-[#115E59] dark:bg-[#0D9488] dark:hover:bg-[#0F766E]">Cetak Struk</button>
        </div>
    </div>

    <main id="areaStruk" class="receipt mx-auto mt-4 bg-white p-4 font-mono text-xs text-black shadow-[0_24px_70px_-20px_rgba(15,23,42,.35)] ring-1 ring-slate-900/5 sm:p-5">
        <header class="text-center">
            <h1 class="text-sm font-black">LAB RPL</h1>
            <p class="font-bold">SMK PGRI 2 PONOROGO</p>
            <p>Jl. Soekarno Hatta, Ponorogo</p>
            <div class="receipt-rule my-3"></div>
            <h2 class="text-sm font-bold"><?= $isReturned ? 'STRUK BUKTI PENGEMBALIAN' : 'STRUK BUKTI PEMINJAMAN' ?></h2>
        </header>

        <section class="mt-3 space-y-1">
            <div class="flex justify-between gap-3"><span>No. Struk</span><strong><?= e($receiptNumber) ?></strong></div>
            <div class="flex justify-between gap-3"><span>Waktu cetak</span><span><?= e(date('d-m-Y H:i')) ?></span></div>
            <div class="flex justify-between gap-3"><span>Peminjam</span><span class="text-right"><?= e($transaction['nama_peminjam']) ?></span></div>
            <div class="flex justify-between gap-3"><span>Petugas</span><span class="text-right"><?= e($staffName) ?></span></div>
            <div class="flex justify-between gap-3"><span>Status</span><strong><?= e(strtoupper($transaction['status'])) ?></strong></div>
        </section>

        <div class="receipt-rule my-3"></div>
        <section class="space-y-1">
            <h3 class="font-bold">DETAIL ALAT</h3>
            <p><?= e($transaction['nama_alat']) ?></p>
            <div class="flex justify-between gap-3"><span>Kode</span><span><?= e($transaction['kode_alat']) ?></span></div>
            <div class="flex justify-between gap-3"><span>Barcode</span><span><?= e($transaction['barcode'] ?: $transaction['kode_alat']) ?></span></div>
            <div class="flex justify-between gap-3"><span>Kategori</span><span><?= e($transaction['nama_kategori']) ?></span></div>
            <div class="flex justify-between gap-3"><span>Jumlah</span><span><?= (int)$transaction['jumlah'] ?> unit</span></div>
            <div class="flex justify-between gap-3"><span>Tgl pinjam</span><span><?= e(format_tanggal($transaction['tgl_pinjam'])) ?></span></div>
            <div class="flex justify-between gap-3"><span>Rencana kembali</span><span><?= e(format_tanggal($transaction['tgl_kembali_rencana'])) ?></span></div>
        </section>

        <?php if ($isReturned): ?>
            <div class="receipt-rule my-3"></div>
            <section class="space-y-1">
                <h3 class="font-bold">DETAIL PENGEMBALIAN</h3>
                <div class="flex justify-between gap-3"><span>Tgl kembali</span><span><?= e(format_tanggal($transaction['tgl_kembali'])) ?></span></div>
                <div class="flex justify-between gap-3"><span>Kondisi</span><span><?= e(ucfirst($transaction['kondisi_kembali'])) ?></span></div>
                <div class="flex justify-between gap-3"><span>Terlambat</span><span><?= (int)$transaction['hari_terlambat'] ?> hari</span></div>
                <div class="flex justify-between gap-3"><span>Tarif denda</span><span>Rp 2.000 / hari / unit</span></div>
                <div class="receipt-rule my-2"></div>
                <div class="flex justify-between gap-3 text-sm font-black"><span>TOTAL DENDA</span><span><?= e(format_rupiah($transaction['denda'])) ?></span></div>
            </section>
        <?php elseif ($transaction['status'] === 'ditolak'): ?>
            <div class="receipt-rule my-3"></div>
            <section>
                <h3 class="font-bold">CATATAN PENOLAKAN</h3>
                <p class="mt-1"><?= e($transaction['catatan'] ?: 'Tidak ada catatan.') ?></p>
            </section>
        <?php endif; ?>

        <div class="receipt-rule my-3"></div>
        <div class="text-center">
            <canvas id="barcodeStruk" class="mx-auto" data-code="<?= e($receiptNumber) ?>" aria-label="Barcode <?= e($receiptNumber) ?>"></canvas>
        </div>
        <div class="mt-6 grid grid-cols-2 gap-6 text-center">
            <div>Petugas<div class="mt-10 border-t border-dashed border-slate-700 pt-1"><?= e($staffName) ?></div></div>
            <div>Peminjam<div class="mt-10 border-t border-dashed border-slate-700 pt-1"><?= e($transaction['nama_peminjam']) ?></div></div>
        </div>
        <p class="mt-4 text-center text-[10px]">Bukti transaksi resmi Laboratorium RPL. Simpan struk ini sebagai referensi.</p>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
    <script>
        var receiptBarcode = document.getElementById('barcodeStruk');
        var receiptBarcodeReady = false;
        if (typeof window.JsBarcode === 'function') {
            try {
                JsBarcode(receiptBarcode, receiptBarcode.dataset.code, {
                    format: 'CODE128',
                    lineColor: '#000000',
                    background: '#ffffff',
                    displayValue: true,
                    height: 38,
                    width: 1.4,
                    fontSize: 12,
                    margin: 3
                });
                receiptBarcodeReady = receiptBarcode.width > 0 && receiptBarcode.height > 0;
            } catch (error) {
                receiptBarcodeReady = false;
            }
        }
        var paperSize = document.getElementById('paperSize');
        var paperOptions = document.querySelectorAll('[data-paper-value]');
        function syncPaperSelection() {
            document.body.dataset.paper = paperSize.value;
            paperOptions.forEach(function (option) {
                var selected = option.dataset.paperValue === paperSize.value;
                option.setAttribute('aria-pressed', selected ? 'true' : 'false');
                option.classList.toggle('bg-white', selected);
                option.classList.toggle('text-indigo-700', selected);
                option.classList.toggle('shadow-sm', selected);
                option.classList.toggle('dark:bg-slate-700', selected);
                option.classList.toggle('dark:text-indigo-300', selected);
                option.classList.toggle('text-slate-500', !selected);
                option.classList.toggle('dark:text-slate-400', !selected);
            });
        }
        paperOptions.forEach(function (option) {
            option.addEventListener('click', function () {
                paperSize.value = option.dataset.paperValue;
                syncPaperSelection();
            });
        });
        paperSize.addEventListener('change', syncPaperSelection);
        syncPaperSelection();

        var pdfButton = document.getElementById('downloadReceiptPdf');
        var pdfButtonLabel = document.getElementById('downloadReceiptPdfLabel');
        var areaStruk = document.getElementById('areaStruk');
        var isReturned = <?= $isReturned ? 'true' : 'false' ?>;
        var autoDownloadStarted = false;

        function waitForBarcodeRender() {
            return new Promise(function (resolve, reject) {
                function checkBarcode() {
                    if (receiptBarcodeReady && receiptBarcode.width > 0 && receiptBarcode.height > 0) {
                        resolve();
                    } else {
                        reject(new Error('Barcode struk belum berhasil dirender.'));
                    }
                }
                window.requestAnimationFrame(checkBarcode);
            });
        }

        async function downloadReceiptPdf() {
            if (!areaStruk || typeof window.html2pdf !== 'function') {
                window.alert('Fitur PDF tidak dapat dimuat. Periksa koneksi internet lalu coba lagi.');
                return;
            }

            var originalLabel = pdfButtonLabel.textContent;
            pdfButton.disabled = true;
            pdfButton.setAttribute('aria-busy', 'true');
            pdfButtonLabel.textContent = 'Membuat PDF...';

            try {
                await waitForBarcodeRender();
                var selectedPaper = paperSize.value;
                var heightMm = Math.max(100, Math.ceil(areaStruk.scrollHeight * 0.264583) + 12);
                var pdfOptions = {
                    margin: selectedPaper === 'a5' ? 8 : 2,
                    filename: (isReturned ? 'Struk_Pengembalian_' : 'Struk_Peminjaman_') + '<?= e($receiptNumber) ?>.pdf',
                    image: { type: 'jpeg', quality: 0.98 },
                    html2canvas: {
                        scale: 2.5,
                        useCORS: true,
                        backgroundColor: '#ffffff',
                        onclone: function (clonedDocument) {
                            var clonedArea = clonedDocument.getElementById('areaStruk');
                            if (!clonedArea) return;

                            clonedArea.style.setProperty('background-color', '#ffffff', 'important');
                            clonedArea.style.setProperty('color', '#000000', 'important');
                            clonedArea.style.setProperty('box-shadow', 'none', 'important');
                            clonedArea.style.setProperty('border', '0', 'important');
                            clonedArea.style.setProperty('outline', 'none', 'important');
                            clonedArea.querySelectorAll('*').forEach(function (element) {
                                element.style.setProperty('color', '#000000', 'important');
                                element.style.setProperty('box-shadow', 'none', 'important');
                            });
                        }
                    },
                    jsPDF: selectedPaper === 'a5'
                        ? { unit: 'mm', format: 'a5', orientation: 'portrait' }
                        : { unit: 'mm', format: [Number(selectedPaper), heightMm], orientation: 'portrait' }
                };
                await window.html2pdf().set(pdfOptions).from(areaStruk).save();
            } catch (error) {
                window.alert('PDF gagal dibuat. ' + (error && error.message ? error.message : 'Silakan coba lagi.'));
            } finally {
                pdfButton.disabled = false;
                pdfButton.setAttribute('aria-busy', 'false');
                pdfButtonLabel.textContent = originalLabel;
            }
        }

        pdfButton.addEventListener('click', downloadReceiptPdf);

        var downloadParameter = new URLSearchParams(window.location.search);
        if (downloadParameter.get('download') === 'pdf' && !autoDownloadStarted) {
            autoDownloadStarted = true;
            downloadReceiptPdf();
        }
    </script>
</body>
</html>
