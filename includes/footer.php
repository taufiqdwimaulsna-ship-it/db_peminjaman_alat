<?php
declare(strict_types=1);
?>
        </main>

        <footer class="no-print border-t border-[#D7DFD7] dark:border-[#242C32] px-5 sm:px-7 py-4 text-xs text-[#738086] dark:text-[#94A3AE] transition-colors duration-200">
            <div class="w-full max-w-[1380px] mx-auto flex flex-col sm:flex-row items-center justify-between gap-2">
                <span>Sistem Peminjaman Alat Laboratorium RPL</span>
                <span>PHP 8.3 · PDO MariaDB · Tailwind CSS</span>
            </div>
        </footer>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
    <script>
        if (typeof window.JsBarcode === 'function') {
            document.querySelectorAll('svg.jsbarcode').forEach(function (barcode) {
                var options = {
                    format: 'CODE128',
                    lineColor: '#000000',
                    background: '#ffffff',
                    displayValue: true,
                    height: Number(barcode.dataset.height) || 40,
                    width: Number(barcode.dataset.width) || 1.5,
                    fontSize: Number(barcode.dataset.fontSize) || 11,
                    margin: Number(barcode.dataset.margin) || 4
                };
                JsBarcode(barcode, barcode.dataset.code || '', options);
            });
        }

        (function () {
            // Manajemen Sidebar Responsif
            var sidebar = document.getElementById('appSidebar');
            var backdrop = document.getElementById('sidebarBackdrop');
            var toggleBtn = document.getElementById('sidebarToggleBtn');
            var closeBtn = document.getElementById('sidebarCloseBtn');

            function openSidebar() {
                if (!sidebar || !backdrop) return;
                sidebar.classList.remove('-translate-x-full');
                backdrop.classList.remove('hidden');
            }

            function closeSidebar() {
                if (!sidebar || !backdrop) return;
                sidebar.classList.add('-translate-x-full');
                backdrop.classList.add('hidden');
            }

            if (toggleBtn) toggleBtn.addEventListener('click', openSidebar);
            if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
            if (backdrop) backdrop.addEventListener('click', closeSidebar);

            // Manajemen Dark / Light Mode
            var themeBtn = document.getElementById('themeToggleBtn');
            var sunIcon = document.getElementById('themeIconSun');
            var moonIcon = document.getElementById('themeIconMoon');
            var themeLabel = document.getElementById('themeToggleLabel');

            function syncThemeUI() {
                var isDark = document.documentElement.classList.contains('dark');
                if (sunIcon && moonIcon) {
                    sunIcon.classList.toggle('opacity-100', isDark);
                    sunIcon.classList.toggle('opacity-0', !isDark);
                    sunIcon.classList.toggle('rotate-0', isDark);
                    sunIcon.classList.toggle('-rotate-45', !isDark);
                    sunIcon.classList.toggle('scale-100', isDark);
                    sunIcon.classList.toggle('scale-75', !isDark);
                    moonIcon.classList.toggle('opacity-100', !isDark);
                    moonIcon.classList.toggle('opacity-0', isDark);
                    moonIcon.classList.toggle('rotate-0', !isDark);
                    moonIcon.classList.toggle('-rotate-45', isDark);
                    moonIcon.classList.toggle('scale-100', !isDark);
                    moonIcon.classList.toggle('scale-75', isDark);
                }
                if (themeLabel) {
                    themeLabel.textContent = isDark ? 'Mode Terang' : 'Mode Gelap';
                }
            }

            syncThemeUI();

            if (themeBtn) {
                themeBtn.addEventListener('click', function () {
                    var isDark = document.documentElement.classList.toggle('dark');
                    try {
                        localStorage.setItem('lab_rpl_theme', isDark ? 'dark' : 'light');
                    } catch (e) {}
                    syncThemeUI();
                });
            }

            // Tutup modal dengan tombol ESC
            document.addEventListener('keydown', function (ev) {
                if (ev.key === 'Escape') {
                    closeSidebar();
                    document.querySelectorAll('[data-modal]').forEach(function (modal) {
                        modal.classList.add('hidden');
                    });
                }
            });
        })();

        function openModal(id) {
            var el = document.getElementById(id);
            if (el) el.classList.remove('hidden');
        }

        function closeModal(id) {
            var el = document.getElementById(id);
            if (el) el.classList.add('hidden');
        }
    </script>
</body>
</html>
