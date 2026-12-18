<input type="hidden" name="bot_terms_accepted" id="bot-terms-accepted" value="">
<input type="hidden" name="bot_terms_revision" value="<?php echo e(\App\Services\TradingBots\BotTermsAcceptance::currentRevision()); ?>">
<?php $__errorArgs = ['bot_terms_accepted'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-danger mt-3" role="alert"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
<?php $__errorArgs = ['bot_terms_revision'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-danger mt-3" role="alert"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>

<div class="modal fade bot-ui" id="botRiskConsentModal" tabindex="-1" aria-labelledby="botRiskConsentTitle" aria-describedby="botRiskConsentIntro" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <span class="risk-consent-eyebrow">Before you create</span>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close terms review"></button>
            </div>
            <div class="modal-body">
                <div class="risk-consent-heading">
                    <span class="risk-consent-heading-icon" aria-hidden="true"><i class="fas fa-shield-alt"></i></span>
                    <h5 class="modal-title" id="botRiskConsentTitle">Terms &amp; trading risks</h5>
                </div>
                <p id="botRiskConsentIntro" class="risk-consent-intro">Take a moment to review the risks. Your confirmation applies to this bot only.</p>
                <div class="risk-consent-section">
                    <span class="risk-consent-section-icon" aria-hidden="true"><i class="fas fa-chart-line"></i></span>
                    <div>
                        <h6>Trading losses and liquidation</h6>
                        <p>Automated and copy trading can cause substantial losses, including loss of capital. Leverage increases risk and can lead to liquidation. Profits are not guaranteed.</p>
                    </div>
                </div>
                <div class="risk-consent-section">
                    <span class="risk-consent-section-icon" aria-hidden="true"><i class="fas fa-server"></i></span>
                    <div>
                        <h6>System and exchange failures</h6>
                        <p>System failures, software errors, outages, connection problems, delayed signals, and exchange or API failures can cause missed, delayed, or incorrect trades. Stop-loss and take-profit orders may not execute as expected.</p>
                    </div>
                </div>
                <div class="risk-consent-documents">
                    <span>Read the full documents</span>
                    <div>
                        <a href="<?php echo e(route('terms')); ?>" target="_blank" rel="noopener noreferrer">Terms and Conditions <i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
                        <a href="<?php echo e(route('disclaimer')); ?>" target="_blank" rel="noopener noreferrer">Trading Risk Disclosure <i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
                    </div>
                    <small>Opens in a new tab. Your bot configuration stays here.</small>
                    <small>Tradeless may update the Terms and Conditions. The Terms explain how changes take effect.</small>
                </div>
                <div class="risk-consent-confirmation">
                    <input class="form-check-input" type="checkbox" id="bot-risk-confirmation" required disabled autocomplete="off" aria-describedby="botRiskConsentIntro">
                    <label class="form-check-label" for="bot-risk-confirmation">I have read and agree to the Terms and Conditions and acknowledge the Trading Risk Disclosure and the risks above for this bot.</label>
                </div>
                <p class="small text-muted mt-3 mb-0">We record the accepting account, time, document revision, and IP address when available. See our <a href="<?php echo e(route('privacy')); ?>" target="_blank" rel="noopener noreferrer">Privacy Policy</a>.</p>
            </div>
            <div class="modal-footer">
                <div class="risk-consent-actions">
                    <button type="button" class="btn btn-primary" id="bot-risk-agree" disabled><?php echo e($consentAction ?? 'Agree and Create Bot'); ?></button>
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                </div>
                <span class="risk-consent-footer-note"><i class="fas fa-check-double" aria-hidden="true"></i> Required for each bot</span>
            </div>
        </div>
    </div>
</div>

<?php if (! $__env->hasRenderedOnce('b0e21d2c-74d8-44aa-9710-44f935069bcd')): $__env->markAsRenderedOnce('b0e21d2c-74d8-44aa-9710-44f935069bcd'); ?>
    <?php $__env->startPush('scripts'); ?>
        <script>
            (function () {
                function initBotRiskConsent() {
                    const acceptance = document.getElementById('bot-terms-accepted');
                    const form = acceptance?.closest('form');
                    const element = document.getElementById('botRiskConsentModal');
                    if (!form || !element || !window.bootstrap?.Modal) return;

                    // Keep the modal checkbox outside the creation form's native/wizard validation.
                    document.body.appendChild(element);
                    const confirmation = document.getElementById('bot-risk-confirmation');
                    const agree = document.getElementById('bot-risk-agree');
                    const modal = window.bootstrap.Modal.getOrCreateInstance(element);
                    let submitter = null;
                    let approved = false;
                    let submitAfterClose = false;
                    confirmation.disabled = false;

                    function reset() {
                        acceptance.value = '';
                        confirmation.checked = false;
                        agree.disabled = true;
                        approved = false;
                        submitAfterClose = false;
                    }

                    // Run before the document-level AJAX and processing handlers claim a submission.
                    window.addEventListener('submit', function (event) {
                        if (event.target !== form) return;
                        if (approved) {
                            approved = false;
                            return;
                        }
                        event.preventDefault();
                        event.stopImmediatePropagation();
                        submitter = event.submitter || form.querySelector('[type="submit"]');
                        reset();
                        modal.show();
                    }, true);

                    confirmation.addEventListener('change', function () {
                        agree.disabled = !confirmation.checked;
                    });
                    agree.addEventListener('click', function () {
                        if (!confirmation.reportValidity()) return;
                        agree.disabled = true;
                        submitAfterClose = true;
                        modal.hide();
                    });
                    element.addEventListener('hidden.bs.modal', function () {
                        if (!submitAfterClose) return reset();
                        submitAfterClose = false;
                        acceptance.value = '1';
                        approved = true;
                        try {
                            // Preserve the existing native/wizard/AJAX submission owner and submitter.
                            form.requestSubmit(submitter || undefined);
                        } finally {
                            reset();
                        }
                    });
                    window.addEventListener('pageshow', function () {
                        reset();
                        modal.hide();
                    });
                    reset();
                }
                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', initBotRiskConsent, { once: true });
                } else {
                    initBotRiskConsent();
                }
            })();
        </script>
    <?php $__env->stopPush(); ?>
<?php endif; ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\bots\partials\risk-consent.blade.php ENDPATH**/ ?>