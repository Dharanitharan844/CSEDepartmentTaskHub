<?php
/**
 * CSE Department TaskHub - Reusable Footer Component
 * 
 * PHP version 8.2+
 * Closes page container, renders departmental footer, and imports Bootstrap JS & main.js
 */

declare(strict_types=1);
?>
        </div><!-- /.container -->
    </main><!-- /main -->

    <!-- Footer -->
    <footer class="footer mt-auto py-3 bg-white border-top text-body-secondary">
        <div class="container">
            <div class="row align-items-center g-2">
                <div class="col-md-6 text-center text-md-start">
                    <p class="mb-0 small">
                        <strong><?= e(APP_NAME) ?></strong> &copy; <?= date('Y') ?> &mdash; Department of Computer Science & Engineering.
                    </p>
                    <p class="text-muted mb-0 small" style="font-size: 0.75rem;">
                        Foundation Environment &bull; Built with PHP 8.2 &bull; PDO &bull; MySQL/MariaDB &bull; Bootstrap 5
                    </p>
                </div>
                <div class="col-md-6 text-center text-md-end">
                    <span class="badge bg-light text-muted border me-2">v<?= e(APP_VERSION) ?></span>
                    <a href="https://github.com" target="_blank" rel="noopener noreferrer" class="text-decoration-none text-muted small me-3">
                        <i class="bi bi-github"></i> Repository
                    </a>
                    <a href="#top" class="text-decoration-none text-muted small">
                        <i class="bi bi-arrow-up-circle"></i> Back to Top
                    </a>
                </div>
            </div>
        </div>
    </footer>

    <!-- Bootstrap 5.3.3 Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>

    <!-- Custom Department TaskHub JS -->
    <script src="<?= asset_url('js/main.js') ?>"></script>
</body>
</html>
