<?php
/**
 * LaundryCrafty - Layout Footer
 * Variabel opsional sebelum include:
 *   $extraScripts (array) URL script tambahan yang dimuat sebelum assets/js/app.js
 */

defined('APP_INIT') or exit('Akses langsung tidak diizinkan.');

$extraScripts = $extraScripts ?? [];
?>
        </main>

        <footer class="app-footer d-print-none">
            <div class="container-fluid px-3 px-lg-4 d-flex flex-column flex-sm-row justify-content-between gap-1">
                <span>&copy; <?= date('Y') ?> <strong><?= e(APP_NAME) ?></strong> &mdash; <?= e(APP_TAGLINE) ?></span>
                <span class="text-secondary">PHP <?= e(PHP_VERSION) ?> &bull; Bootstrap 5.3</span>
            </div>
        </footer>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php foreach ($extraScripts as $script): ?>
<script src="<?= e($script) ?>"></script>
<?php endforeach; ?>
<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
