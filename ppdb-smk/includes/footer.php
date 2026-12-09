</main>

<footer class="footer-ppdb mt-auto">
    <div class="container py-4">
        <div class="row gy-3 align-items-center">
            <div class="col-md-6">
                <div class="d-flex align-items-center gap-2">
                    <span class="brand-logo brand-logo-sm"><i class="bi bi-mortarboard-fill"></i></span>
                    <div>
                        <div class="fw-semibold"><?= e(SCHOOL_NAME) ?></div>
                        <small class="text-white-50">PPDB Online Tahun Ajaran <?= e(TAHUN_AJARAN) ?></small>
                    </div>
                </div>
            </div>
            <div class="col-md-6 text-md-end">
                <small class="text-white-50">
                    <i class="bi bi-geo-alt me-1"></i>Jl. Pendidikan No. 45, Indonesia &middot;
                    <i class="bi bi-telephone ms-1 me-1"></i>(021) 555-0123
                </small><br>
                <small class="text-white-50">&copy; <?= date('Y') ?> <?= e(SCHOOL_NAME) ?>. Hak cipta dilindungi.</small>
            </div>
        </div>
    </div>
</footer>

<!-- Modal preview berkas (dipakai oleh tombol dengan atribut data-preview) -->
<div class="modal fade" id="previewModal" tabindex="-1" aria-labelledby="previewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="previewModalLabel">Preview Berkas</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body text-center bg-body-tertiary" id="previewModalBody"></div>
            <div class="modal-footer">
                <a href="#" class="btn btn-outline-primary" id="previewModalOpen" target="_blank" rel="noopener">
                    <i class="bi bi-box-arrow-up-right me-1"></i>Buka di Tab Baru
                </a>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(asset('assets/js/app.js')) ?>"></script>
</body>
</html>
