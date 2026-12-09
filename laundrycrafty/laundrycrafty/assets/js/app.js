/**
 * LaundryCrafty - JavaScript aplikasi
 * - Validasi form sisi klien (Bootstrap)
 * - Hitung otomatis total_harga = berat x harga_per_kg
 * - Validasi rentang tanggal (selesai >= masuk)
 * - Dialog konfirmasi (hapus / ubah status / logout)
 * - Grafik pendapatan (Chart.js) di dashboard
 * - Tombol cetak (window.print)
 */
(function () {
    'use strict';

    var rupiahFormatter = new Intl.NumberFormat('id-ID', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 2
    });

    function formatRupiah(value) {
        var number = Number(value);
        if (!isFinite(number)) {
            number = 0;
        }
        return 'Rp ' + rupiahFormatter.format(number);
    }

    function parseNumber(value) {
        if (typeof value !== 'string') {
            value = String(value || '');
        }
        var number = parseFloat(value.replace(',', '.'));
        return isFinite(number) ? number : 0;
    }

    /* ------------------------------------------------------------
     * 1. Validasi form Bootstrap (class .needs-validation)
     * ---------------------------------------------------------- */
    function initFormValidation() {
        var forms = document.querySelectorAll('form.needs-validation');
        Array.prototype.forEach.call(forms, function (form) {
            form.addEventListener('submit', function (event) {
                // Bersihkan spasi di awal/akhir input teks sebelum validasi
                Array.prototype.forEach.call(form.querySelectorAll('input[type="text"], input[type="tel"], input[type="search"], textarea'), function (input) {
                    input.value = input.value.trim();
                });

                updateDateRanges(form);

                if (!form.checkValidity()) {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    var firstInvalid = form.querySelector(':invalid');
                    if (firstInvalid) {
                        firstInvalid.focus();
                    }
                }
                form.classList.add('was-validated');
            });
        });
    }

    /* ------------------------------------------------------------
     * 2. Validasi rentang tanggal: input[data-min-from="idInputAwal"]
     * ---------------------------------------------------------- */
    function updateDateRanges(scope) {
        var root = scope || document;
        var ends = root.querySelectorAll('input[data-min-from]');
        Array.prototype.forEach.call(ends, function (endInput) {
            var startInput = document.getElementById(endInput.getAttribute('data-min-from'));
            if (!startInput) {
                return;
            }
            endInput.min = startInput.value || '';
            if (startInput.value && endInput.value && endInput.value < startInput.value) {
                endInput.setCustomValidity('Tanggal akhir tidak boleh sebelum tanggal awal.');
            } else {
                endInput.setCustomValidity('');
            }
        });
    }

    function initDateRanges() {
        var ends = document.querySelectorAll('input[data-min-from]');
        Array.prototype.forEach.call(ends, function (endInput) {
            var startInput = document.getElementById(endInput.getAttribute('data-min-from'));
            if (!startInput) {
                return;
            }
            var handler = function () {
                updateDateRanges(document);
            };
            startInput.addEventListener('change', handler);
            startInput.addEventListener('input', handler);
            endInput.addEventListener('change', handler);
            endInput.addEventListener('input', handler);
        });
        updateDateRanges(document);
    }

    /* ------------------------------------------------------------
     * 3. Hitung otomatis total harga transaksi
     * ---------------------------------------------------------- */
    function initTotalCalculator() {
        var layananSelect = document.getElementById('id_layanan');
        var beratInput = document.getElementById('berat');
        var totalDisplay = document.getElementById('total_harga_display');
        var hargaDisplay = document.getElementById('harga_per_kg_display');

        if (!layananSelect || !beratInput || !totalDisplay) {
            return;
        }

        function calculate() {
            var selected = layananSelect.options[layananSelect.selectedIndex];
            var harga = selected ? parseNumber(selected.getAttribute('data-harga')) : 0;
            var berat = parseNumber(beratInput.value);
            var total = Math.round(berat * harga * 100) / 100;

            if (hargaDisplay) {
                hargaDisplay.textContent = formatRupiah(harga) + ' / kg';
            }
            totalDisplay.textContent = formatRupiah(total);
            totalDisplay.classList.toggle('is-filled', total > 0);
        }

        layananSelect.addEventListener('change', calculate);
        beratInput.addEventListener('input', calculate);
        beratInput.addEventListener('change', calculate);
        calculate();
    }

    /* ------------------------------------------------------------
     * 4. Dialog konfirmasi: data-confirm pada <form> atau tombol submit
     * ---------------------------------------------------------- */
    function initConfirmDialogs() {
        document.addEventListener('submit', function (event) {
            var form = event.target;
            var submitter = event.submitter || null;
            var message = (submitter && submitter.getAttribute('data-confirm')) || form.getAttribute('data-confirm');

            if (message && !window.confirm(message)) {
                event.preventDefault();
                return;
            }

            // Cegah klik ganda: nonaktifkan tombol setelah form dikirim
            if (!event.defaultPrevented) {
                window.setTimeout(function () {
                    Array.prototype.forEach.call(form.querySelectorAll('button[type="submit"]'), function (btn) {
                        btn.disabled = true;
                    });
                }, 0);
            }
        });
    }

    /* ------------------------------------------------------------
     * 5. Tombol cetak & tampilkan password
     * ---------------------------------------------------------- */
    function initActions() {
        document.addEventListener('click', function (event) {
            var printBtn = event.target.closest('[data-action="print"]');
            if (printBtn) {
                event.preventDefault();
                window.print();
                return;
            }

            var toggleBtn = event.target.closest('[data-toggle-password]');
            if (toggleBtn) {
                var input = document.querySelector(toggleBtn.getAttribute('data-toggle-password'));
                if (input) {
                    var show = input.type === 'password';
                    input.type = show ? 'text' : 'password';
                    var icon = toggleBtn.querySelector('i');
                    if (icon) {
                        icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
                    }
                }
            }
        });
    }

    /* ------------------------------------------------------------
     * 6. Filter laporan: ubah periode ke "kustom" saat tanggal diubah
     * ---------------------------------------------------------- */
    function initLaporanFilter() {
        var periode = document.getElementById('periode');
        var dari = document.getElementById('tanggal_dari');
        var sampai = document.getElementById('tanggal_sampai');
        if (!periode || !dari || !sampai) {
            return;
        }

        function toggleRange() {
            var isCustom = periode.value === 'kustom';
            Array.prototype.forEach.call(document.querySelectorAll('.custom-range'), function (el) {
                el.classList.toggle('range-inactive', !isCustom);
            });
        }

        [dari, sampai].forEach(function (input) {
            input.addEventListener('change', function () {
                periode.value = 'kustom';
                toggleRange();
            });
        });
        periode.addEventListener('change', toggleRange);
        toggleRange();
    }

    /* ------------------------------------------------------------
     * 7. Grafik pendapatan 7 hari terakhir (Chart.js)
     * ---------------------------------------------------------- */
    function initRevenueChart() {
        var canvas = document.getElementById('revenueChart');
        if (!canvas) {
            return;
        }
        if (typeof window.Chart === 'undefined') {
            canvas.parentElement.innerHTML = '<div class="text-center text-secondary py-5">'
                + '<i class="bi bi-wifi-off fs-3 d-block mb-2"></i>Grafik tidak dapat dimuat (Chart.js membutuhkan koneksi internet).</div>';
            return;
        }

        var labels = JSON.parse(canvas.getAttribute('data-labels') || '[]');
        var values = JSON.parse(canvas.getAttribute('data-values') || '[]');
        var counts = JSON.parse(canvas.getAttribute('data-counts') || '[]');

        new window.Chart(canvas, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [
                    {
                        type: 'bar',
                        label: 'Pendapatan',
                        data: values,
                        backgroundColor: 'rgba(13, 110, 253, 0.75)',
                        hoverBackgroundColor: 'rgba(13, 110, 253, 0.95)',
                        borderRadius: 8,
                        maxBarThickness: 42,
                        order: 2
                    },
                    {
                        type: 'line',
                        label: 'Tren',
                        data: values,
                        borderColor: 'rgba(25, 135, 84, 0.9)',
                        backgroundColor: 'rgba(25, 135, 84, 0.9)',
                        borderWidth: 2,
                        pointRadius: 3,
                        tension: 0.35,
                        order: 1
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                if (ctx.dataset.type === 'line') {
                                    return 'Transaksi: ' + (counts[ctx.dataIndex] || 0);
                                }
                                return 'Pendapatan: ' + formatRupiah(ctx.parsed.y);
                            }
                        }
                    }
                },
                scales: {
                    x: { grid: { display: false } },
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function (value) {
                                if (value >= 1000000) {
                                    return 'Rp ' + (value / 1000000).toLocaleString('id-ID') + ' jt';
                                }
                                if (value >= 1000) {
                                    return 'Rp ' + (value / 1000).toLocaleString('id-ID') + ' rb';
                                }
                                return 'Rp ' + value;
                            }
                        }
                    }
                }
            }
        });
    }

    /* ------------------------------------------------------------
     * 8. Tutup otomatis alert sukses/info setelah beberapa detik
     * ---------------------------------------------------------- */
    function initAutoDismissAlerts() {
        if (typeof window.bootstrap === 'undefined') {
            return;
        }
        var alerts = document.querySelectorAll('.flash-container .alert-success, .flash-container .alert-info');
        Array.prototype.forEach.call(alerts, function (el) {
            if (el.querySelector('a')) {
                return; // biarkan tetap tampil jika ada tautan (misal: Cetak nota)
            }
            window.setTimeout(function () {
                window.bootstrap.Alert.getOrCreateInstance(el).close();
            }, 6000);
        });
    }

    // Aktifkan kembali tombol jika halaman dibuka lagi lewat tombol Back browser
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) {
            Array.prototype.forEach.call(document.querySelectorAll('button[type="submit"][disabled]:not(.active)'), function (btn) {
                btn.disabled = false;
            });
        }
    });

    document.addEventListener('DOMContentLoaded', function () {
        initFormValidation();
        initDateRanges();
        initTotalCalculator();
        initConfirmDialogs();
        initActions();
        initLaporanFilter();
        initRevenueChart();
        initAutoDismissAlerts();
    });
})();
