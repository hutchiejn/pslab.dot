<footer class="ldp-footer-container">
    <div class="container">
        <div class="ldp-footer-divider"></div>
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-center gap-3 ldp-footer-text">
            <div>© <span id="year"></span> <?php echo e($settings->general->site_name ?? 'Tradeless'); ?></div>
            <div class="d-flex flex-wrap gap-3 align-items-center">
                <a href="<?php echo e(route('about')); ?>" class="ldp-footer-link">About Us</a>
                <span class="ldp-footer-separator">|</span>
                <a href="<?php echo e(route('affiliates')); ?>" class="ldp-footer-link">Affiliates</a>
                <?php if(settings('actions')->contact_page): ?>
                    <span class="ldp-footer-separator">|</span>
                    <a href="<?php echo e(route('contact')); ?>" class="ldp-footer-link">Contact Us</a>
                <?php endif; ?>
                <span class="ldp-footer-separator">|</span>
                <a href="<?php echo e(route('terms')); ?>" class="ldp-footer-link">Terms of Service</a>
                <span class="ldp-footer-separator">|</span>
                <a href="<?php echo e(route('privacy')); ?>" class="ldp-footer-link">Privacy Policy</a>
                <span class="ldp-footer-separator">|</span>
                <a href="<?php echo e(route('refund')); ?>" class="ldp-footer-link">Refund Policy</a>
                <span class="ldp-footer-separator">|</span>
                <a href="<?php echo e(route('disclaimer')); ?>" class="ldp-footer-link">Disclaimer</a>
            </div>
        </div>
    </div>
</footer>


<script>
    document.addEventListener('DOMContentLoaded', function() {
        const yearEl = document.getElementById('year');
        if (yearEl) {
            yearEl.textContent = new Date().getFullYear();
        }
    });
</script>

<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\landing\partials\footer.blade.php ENDPATH**/ ?>