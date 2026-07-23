        </main>
        <!-- Page Content End -->

        <!-- Footer -->
        <footer class="footer px-3 px-lg-4 py-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="text-muted x-small">
                    &copy; <?= date('Y') ?> <?= APP_NAME ?> · All rights reserved
                </span>
                <span class="text-muted x-small">
                    Version <?= APP_VERSION ?>
                </span>
            </div>
        </footer>

    </div>
    <!-- Main Wrapper End -->

</div>
<!-- App Wrapper End -->

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<!-- Font Awesome JS (for animated icons) -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/js/all.min.js" defer></script>
<!-- InvoiceFlow JS -->
<script src="<?= rtrim(APP_URL, '/') ?>/assets/js/app.js?v=<?= @filemtime(__DIR__ . '/../assets/js/app.js') ?: 1 ?>"></script>

</body>
</html>