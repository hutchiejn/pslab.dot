
<div class="ldp-mobile-cta d-md-none fixed-bottom">
  <div class="container py-3">
    <?php if(auth()->guard()->check()): ?>
      <a href="<?php echo e(route('user.dashboard.index')); ?>" class="ldp-btn-gradient ldp-btn-gradient w-100 btn-lg text-center">
        Go to Dashboard
      </a>
    <?php else: ?>
      <a href="<?php echo e(route('register')); ?>" class="ldp-btn-gradient ldp-btn-gradient w-100 btn-lg text-center">
        Get Started Now
      </a>
    <?php endif; ?>
  </div>
</div>

<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\landing\partials\mobile-cta.blade.php ENDPATH**/ ?>