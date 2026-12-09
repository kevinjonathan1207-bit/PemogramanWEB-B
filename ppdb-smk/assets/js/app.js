/**
 * PPDB Online SMK Nusantara - JavaScript (vanilla)
 * - Konfirmasi aksi (hapus, seleksi, verifikasi, dll.) via atribut data-confirm
 * - Validasi ukuran & ekstensi file di sisi klien
 * - Preview berkas (gambar/PDF) di modal
 * - Tombol tampilkan/sembunyikan password
 * - Pratinjau langsung pas foto 3x4 sebelum diunggah (form biodata)
 */
(function () {
    'use strict';

    function formatBytes(bytes) {
        if (bytes >= 1048576) {
            return (bytes / 1048576).toFixed(2).replace('.', ',') + ' MB';
        }
        if (bytes >= 1024) {
            return (bytes / 1024).toFixed(1).replace('.', ',') + ' KB';
        }
        return bytes + ' B';
    }

    document.addEventListener('DOMContentLoaded', function () {
        // ------------------------------------------------------------
        // 1. Konfirmasi aksi
        //    <form data-confirm="Pesan?"> atau <a/button data-confirm="Pesan?">
        // ------------------------------------------------------------
        document.querySelectorAll('form[data-confirm]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                var message = form.getAttribute('data-confirm') || 'Lanjutkan tindakan ini?';

                // Pesan khusus untuk form seleksi agar admin melihat hasil yang dipilih
                var hasil = form.querySelector('select[name="hasil_seleksi"]');
                if (hasil) {
                    message += '\n\nHasil yang akan disimpan: ' + hasil.value.toUpperCase();
                }
                var statusVerif = form.querySelector('input[name="status_verifikasi"]:checked');
                if (statusVerif) {
                    message += '\n\nStatus baru: ' + statusVerif.value.toUpperCase();
                }

                if (!window.confirm(message)) {
                    event.preventDefault();
                    return;
                }

                // Cegah klik ganda
                var submitBtn = form.querySelector('[type="submit"]');
                if (submitBtn) {
                    window.setTimeout(function () { submitBtn.disabled = true; }, 0);
                }
            });
        });

        document.querySelectorAll('a[data-confirm], button[data-confirm]:not([type="submit"])').forEach(function (el) {
            el.addEventListener('click', function (event) {
                if (!window.confirm(el.getAttribute('data-confirm') || 'Lanjutkan tindakan ini?')) {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                }
            });
        });

        // ------------------------------------------------------------
        // 2. Validasi file upload di sisi klien
        //    <input type="file" data-max-size="2097152" data-allowed-ext="jpg,jpeg,png,pdf">
        // ------------------------------------------------------------
        function validateFileInput(input) {
            var form = input.closest('form');
            var errorBox = form ? form.querySelector('.file-error') : null;
            var maxSize = parseInt(input.getAttribute('data-max-size') || '0', 10);
            var allowed = (input.getAttribute('data-allowed-ext') || '')
                .split(',')
                .map(function (x) { return x.trim().toLowerCase(); })
                .filter(Boolean);
            var message = '';

            if (input.files && input.files.length > 0) {
                var file = input.files[0];
                var ext = file.name.indexOf('.') !== -1 ? file.name.split('.').pop().toLowerCase() : '';

                if (allowed.length && allowed.indexOf(ext) === -1) {
                    message = 'Ekstensi .' + (ext || '?') + ' tidak diizinkan. Gunakan: ' + allowed.join(', ').toUpperCase() + '.';
                } else if (maxSize > 0 && file.size > maxSize) {
                    message = 'Ukuran file ' + formatBytes(file.size) + ' melebihi batas maksimal ' + formatBytes(maxSize) + '.';
                } else if (file.size === 0) {
                    message = 'File kosong tidak dapat diunggah.';
                }
            }

            if (message) {
                input.classList.add('is-invalid');
                input.value = '';
            } else {
                input.classList.remove('is-invalid');
            }
            if (errorBox) {
                errorBox.textContent = message;
            }
            return message === '';
        }

        document.querySelectorAll('input[type="file"][data-max-size]').forEach(function (input) {
            input.addEventListener('change', function () {
                validateFileInput(input);
            });

            var form = input.closest('form');
            if (form) {
                form.addEventListener('submit', function (event) {
                    if (!input.files || input.files.length === 0) {
                        // File opsional (mis. pas foto di form biodata): biarkan form terkirim
                        if (!input.required) {
                            return;
                        }
                        event.preventDefault();
                        input.classList.add('is-invalid');
                        var errorBox = form.querySelector('.file-error');
                        if (errorBox) {
                            errorBox.textContent = 'Silakan pilih file terlebih dahulu.';
                        }
                        return;
                    }
                    if (!validateFileInput(input)) {
                        event.preventDefault();
                        return;
                    }
                    var btn = form.querySelector('[type="submit"]');
                    if (btn) {
                        window.setTimeout(function () { btn.disabled = true; }, 0);
                        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Mengunggah...';
                    }
                });
            }
        });

        // ------------------------------------------------------------
        // 2b. Pratinjau pas foto sebelum diunggah
        //     <input type="file" data-foto-preview="#wadahPreview">
        // ------------------------------------------------------------
        document.querySelectorAll('input[type="file"][data-foto-preview]').forEach(function (input) {
            var wrap = document.querySelector(input.getAttribute('data-foto-preview'));
            if (!wrap) {
                return;
            }
            var originalHtml = wrap.innerHTML;
            var objectUrl = null;

            input.addEventListener('change', function () {
                if (objectUrl) {
                    URL.revokeObjectURL(objectUrl);
                    objectUrl = null;
                }
                // Jika file ditolak validasi (input dikosongkan), kembalikan foto semula
                if (!input.files || input.files.length === 0 || !/^image\/(jpeg|png)$/.test(input.files[0].type)) {
                    wrap.innerHTML = originalHtml;
                    return;
                }
                objectUrl = URL.createObjectURL(input.files[0]);
                var img = document.createElement('img');
                img.src = objectUrl;
                img.alt = 'Pratinjau pas foto baru';
                img.width = 150;
                img.height = 200;
                img.className = 'pas-foto foto-preview';
                img.style.width = '150px';
                img.style.height = '200px';
                wrap.innerHTML = '';
                wrap.appendChild(img);

                var badge = document.createElement('span');
                badge.className = 'badge text-bg-warning foto-new-badge';
                badge.textContent = 'Belum disimpan';
                wrap.appendChild(badge);
            });
        });

        // ------------------------------------------------------------
        // 3. Preview berkas dalam modal
        //    <button data-preview="url" data-preview-type="image|pdf" data-preview-title="...">
        // ------------------------------------------------------------
        var modalEl = document.getElementById('previewModal');
        if (modalEl && window.bootstrap) {
            var modal = new window.bootstrap.Modal(modalEl);
            var body = document.getElementById('previewModalBody');
            var title = document.getElementById('previewModalLabel');
            var openLink = document.getElementById('previewModalOpen');

            document.querySelectorAll('[data-preview]').forEach(function (btn) {
                btn.addEventListener('click', function (event) {
                    event.preventDefault();
                    var url = btn.getAttribute('data-preview');
                    var type = btn.getAttribute('data-preview-type') || 'image';

                    title.textContent = btn.getAttribute('data-preview-title') || 'Preview Berkas';
                    openLink.setAttribute('href', url);
                    body.innerHTML = '';

                    if (type === 'pdf') {
                        var iframe = document.createElement('iframe');
                        iframe.src = url;
                        iframe.title = title.textContent;
                        body.appendChild(iframe);
                    } else {
                        var img = document.createElement('img');
                        img.src = url;
                        img.alt = title.textContent;
                        body.appendChild(img);
                    }
                    modal.show();
                });
            });

            modalEl.addEventListener('hidden.bs.modal', function () {
                body.innerHTML = '';
            });
        }

        // ------------------------------------------------------------
        // 4. Tampilkan / sembunyikan password
        // ------------------------------------------------------------
        document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var input = document.querySelector(btn.getAttribute('data-toggle-password'));
                if (!input) {
                    return;
                }
                var show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                btn.innerHTML = show ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
            });
        });

        // ------------------------------------------------------------
        // 5. Hanya angka untuk input NISN
        // ------------------------------------------------------------
        var nisn = document.getElementById('nisn');
        if (nisn) {
            nisn.addEventListener('input', function () {
                nisn.value = nisn.value.replace(/\D/g, '').slice(0, 10);
            });
        }

        // ------------------------------------------------------------
        // 6. Alert flash otomatis tertutup setelah 6 detik (kecuali error)
        // ------------------------------------------------------------
        document.querySelectorAll('.flash-container .alert:not(.alert-danger)').forEach(function (alertEl) {
            window.setTimeout(function () {
                if (window.bootstrap && document.body.contains(alertEl)) {
                    window.bootstrap.Alert.getOrCreateInstance(alertEl).close();
                }
            }, 6000);
        });
    });
})();
