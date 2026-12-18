
<?php $__env->startPush('modals'); ?>
    <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'botMultiExchangeEditSafetyModal','theme' => 'dark','footerAlign' => 'end']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'botMultiExchangeEditSafetyModal','theme' => 'dark','footerAlign' => 'end']); ?>
         <?php $__env->slot('header', null, []); ?> 
            <h5 class="modal-title text-white">Before editing this multi-exchange bot</h5>
         <?php $__env->endSlot(); ?>
        <p class="bot-muted mb-3">You are editing <strong class="text-white" data-multi-exchange-edit-name>this bot</strong>. One shared strategy can operate on several independent exchange accounts. Changing allocation settings while positions or operations are unsettled may lead to inconsistent risk and accounting.</p>
        <div class="alert alert-warning small" role="note">
            <strong>Safety reminder:</strong> The checklist permits navigation only. Saving allocation changes still requires the backend to independently verify that the bot is paused, all execution targets are flat and synchronized, and no orders are unresolved. If any check fails, no allocation changes are saved. This checklist does <strong>not</strong> verify any exchange is flat.
        </div>
        <p class="small text-white fw-semibold mb-2">Please acknowledge before opening Edit Bot:</p>
        <div data-multi-exchange-edit-checks>
            <div class="form-check mb-2">
                <input class="form-check-input" type="checkbox" id="multiExchangeEditUnderstandPause" data-multi-exchange-edit-check>
                <label class="form-check-label" for="multiExchangeEditUnderstandPause">Allocation changes require a paused bot and no open positions for this bot's symbol on <strong>every</strong> target. Pausing a bot can itself close positions; inspect them first.</label>
            </div>
            <div class="form-check mb-2">
                <input class="form-check-input" type="checkbox" id="multiExchangeEditUnderstandSync" data-multi-exchange-edit-check>
                <label class="form-check-label" for="multiExchangeEditUnderstandSync">All targets must be fully synchronized. Unresolved order/close/scale-in records or incomplete exchange-side position checks will block allocation changes.</label>
            </div>
            <div class="form-check mb-2">
                <input class="form-check-input" type="checkbox" id="multiExchangeEditUnderstandScope" data-multi-exchange-edit-check>
                <label class="form-check-label" for="multiExchangeEditUnderstandScope">Account membership and the symbol stay locked. Changing a saved allocation affects future trades; it does not resize or close an existing exchange position.</label>
            </div>
        </div>
        <p class="bot-muted small mt-3 mb-0">Shared bot settings can still be edited. Allocation changes are accepted only after every server-side safety check passes. Opening Edit Bot does not place an order.</p>
        
        <form id="botMultiExchangeEditNavigateForm" action="#" method="GET" class="d-none" data-multi-exchange-edit-form></form>
         <?php $__env->slot('footer', null, []); ?> 
            <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" form="botMultiExchangeEditNavigateForm" class="btn btn-primary btn-sm px-4"
                data-multi-exchange-edit-continue data-processing-submit data-processing-text="Opening editor..." disabled>
                I understand — Continue to Edit
            </button>
         <?php $__env->endSlot(); ?>
     <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $attributes = $__attributesOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__attributesOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $component = $__componentOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__componentOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
<?php $__env->stopPush(); ?>

<?php $__env->startPush('scripts'); ?>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var modal = document.getElementById('botMultiExchangeEditSafetyModal');
            if (!modal) return;
            var checks = Array.from(modal.querySelectorAll('[data-multi-exchange-edit-check]'));
            var proceed = modal.querySelector('[data-multi-exchange-edit-continue]');
            var navigateForm = modal.querySelector('[data-multi-exchange-edit-form]');
            var botName = modal.querySelector('[data-multi-exchange-edit-name]');
            var idleText = proceed.textContent.trim();

            function allAcknowledged() {
                return checks.length === 3 && checks.every(function (check) { return check.checked; });
            }
            function updateContinue() {
                proceed.disabled = !allAcknowledged() || navigateForm.getAttribute('action') === '#';
            }
            function resetProcessing() {
                // The shared processing-submit handler retains submitted forms in a
                // WeakSet. Release a GET-navigation form on browser back/forward.
                if (window.pslProcessingPendingForms) {
                    window.pslProcessingPendingForms.delete(navigateForm);
                }
                delete navigateForm.dataset.isSubmitting;
                proceed.removeAttribute('aria-busy');
                proceed.textContent = idleText;
                updateContinue();
            }
            checks.forEach(function (check) { check.addEventListener('change', updateContinue); });
            modal.addEventListener('show.bs.modal', function (event) {
                var link = event.relatedTarget;
                if (!link || !link.matches('[data-multi-exchange-edit]')) {
                    event.preventDefault();
                    return;
                }
                // The URL is taken from the authorized, server-rendered Edit link.
                navigateForm.action = link.href;
                botName.textContent = link.getAttribute('data-bot-name') || 'this bot';
                checks.forEach(function (check) { check.checked = false; });
                resetProcessing();
            });
            navigateForm.addEventListener('submit', function (event) {
                if (!allAcknowledged() || !navigateForm.action || navigateForm.getAttribute('action') === '#') {
                    event.preventDefault();
                }
            });
            window.addEventListener('pageshow', resetProcessing);
        });
    </script>
<?php $__env->stopPush(); ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\bots\partials\multi-exchange-edit-safety-modal.blade.php ENDPATH**/ ?>