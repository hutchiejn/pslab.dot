<?php $__env->startSection('title', 'Invalid Copy Trade Link'); ?>

<?php $__env->startSection('content'); ?>
    <?php
        $errorMessage = trim((string) ($error ?? 'This copy trading invite link is invalid, expired, or has reached its maximum number of copiers.'));
        $normalizedError = strtolower($errorMessage);

        $state = [
            'eyebrow' => 'Copy trading invite unavailable',
            'headline' => 'Invalid or Expired Link',
            'summary' => $errorMessage !== ''
                ? $errorMessage
                : 'This copy trading invite link is invalid, expired, or has reached its maximum number of copiers.',
            'icon' => 'fa-link-slash',
            'tone' => 'danger',
            'reason' => 'We could not verify this invite link or its current sharing status.',
            'guidance' => 'Ask the trader for a fresh invite link, or browse other strategies that are currently available.',
            'tips' => [
                'Invite links can expire, be disabled, or become unavailable after plan or bot changes.',
                'If the trader recently updated the bot, they may need to send you a new link.',
                'No copy trade was started and no exchange action was taken on your account.',
            ],
            'statusLabel' => 'Link unavailable',
        ];

        if (str_contains($normalizedError, 'maximum number of copiers')) {
            $state = array_merge($state, [
                'eyebrow' => 'Copy trading invite is full',
                'headline' => 'This invite has reached capacity',
                'icon' => 'fa-user-group',
                'reason' => 'The trader has already reached the maximum number of allowed copiers for this invite.',
                'guidance' => 'Ask the trader to create a new invite or increase capacity if their plan allows it.',
                'statusLabel' => 'Capacity reached',
            ]);
        } elseif (str_contains($normalizedError, 'parent bot is not active')) {
            $state = array_merge($state, [
                'eyebrow' => 'Parent bot unavailable',
                'headline' => 'This copy source is currently inactive',
                'icon' => 'fa-circle-pause',
                'reason' => 'The trader\'s parent bot is not active right now, so new copiers cannot join from this link.',
                'guidance' => 'The trader may have paused, archived, or disabled the bot. Ask them to reactivate it or send a new share link when it becomes available again.',
                'statusLabel' => 'Bot inactive',
            ]);
        } elseif (str_contains($normalizedError, 'owner plan does not include bot sharing')) {
            $state = array_merge($state, [
                'eyebrow' => 'Sharing not available',
                'headline' => 'This invite can no longer be used',
                'icon' => 'fa-ban',
                'reason' => 'The trader\'s current plan no longer allows this bot to be shared.',
                'guidance' => 'Ask the trader whether they will restore sharing or publish a different strategy you can follow.',
                'statusLabel' => 'Sharing disabled',
            ]);
        } elseif (str_contains($normalizedError, 'expired') || str_contains($normalizedError, 'disabled')) {
            $state = array_merge($state, [
                'eyebrow' => 'Invite expired or disabled',
                'headline' => 'This invite link is no longer active',
                'icon' => 'fa-clock-rotate-left',
                'reason' => 'The invite was revoked, expired, or manually disabled by the trader.',
                'guidance' => 'Request a fresh link from the trader or choose another available copy trading opportunity.',
                'statusLabel' => 'Invite inactive',
            ]);
        }
    ?>

    <style>
        .copy-trade-invalid-page .copy-invalid-shell {
            border-top-width: 4px;
        }

        .copy-trade-invalid-page .copy-invalid-state {
            border-radius: 18px;
            background:
                radial-gradient(circle at top, rgba(255, 110, 110, 0.10), transparent 48%),
                linear-gradient(180deg, rgba(255, 255, 255, 0.02), rgba(255, 255, 255, 0));
        }

        .copy-trade-invalid-page .copy-invalid-status {
            margin-bottom: 1rem;
        }

        .copy-trade-invalid-page .copy-invalid-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.35rem;
            padding: 0.5rem 0.9rem;
            border-radius: 999px;
            border: 1px solid rgba(244, 114, 182, 0.28);
            background: rgba(244, 114, 182, 0.08);
            color: #fbcfe8;
            font-size: 0.8rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }

        .copy-trade-invalid-page .copy-invalid-icon {
            box-shadow: 0 20px 50px rgba(239, 68, 68, 0.16);
        }

        .copy-trade-invalid-page .copy-invalid-eyebrow {
            color: #fca5a5;
            font-size: 0.82rem;
            font-weight: 700;
            letter-spacing: 0.14em;
            text-transform: uppercase;
        }

        .copy-trade-invalid-page .copy-invalid-title {
            font-size: 1.55rem;
        }

        .copy-trade-invalid-page .copy-invalid-summary {
            max-width: 620px;
        }

        .copy-trade-invalid-page .copy-invalid-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 1rem;
            width: 100%;
            max-width: 860px;
            margin-left: auto;
            margin-right: auto;
        }

        .copy-trade-invalid-page .copy-invalid-card,
        .copy-trade-invalid-page .copy-invalid-tips {
            border: 1px solid rgba(255, 255, 255, 0.08);
            background: rgba(15, 23, 42, 0.22);
            border-radius: 14px;
            padding: 1rem 1rem 1rem 0.95rem;
        }

        .copy-trade-invalid-page .copy-invalid-card {
            display: flex;
            gap: 0.9rem;
            align-items: flex-start;
        }

        .copy-trade-invalid-page .copy-invalid-card-icon {
            width: 2.5rem;
            height: 2.5rem;
            border-radius: 12px;
            background: rgba(139, 92, 246, 0.18);
            border: 1px solid rgba(139, 92, 246, 0.25);
            color: #ddd6fe;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .copy-trade-invalid-page .copy-invalid-card-title,
        .copy-trade-invalid-page .copy-invalid-tips-title {
            color: #ffffff;
            font-size: 0.98rem;
            font-weight: 700;
            margin-bottom: 0.35rem;
        }

        .copy-trade-invalid-page .copy-invalid-card-text,
        .copy-trade-invalid-page .copy-invalid-tips-list {
            color: rgba(226, 232, 240, 0.88);
            font-size: 0.95rem;
            line-height: 1.65;
        }

        .copy-trade-invalid-page .copy-invalid-tips {
            max-width: 860px;
            margin-left: auto;
            margin-right: auto;
        }

        .copy-trade-invalid-page .copy-invalid-tips-list {
            padding-left: 1.1rem;
        }

        .copy-trade-invalid-page .copy-invalid-tips-list li + li {
            margin-top: 0.4rem;
        }

        @media (max-width: 767.98px) {
            .copy-trade-invalid-page .copy-invalid-grid {
                grid-template-columns: 1fr;
            }

            .copy-trade-invalid-page .copy-invalid-title {
                font-size: 1.35rem;
            }

            .copy-trade-invalid-page .copy-invalid-card,
            .copy-trade-invalid-page .copy-invalid-tips {
                padding: 0.95rem;
            }
        }
    </style>

    <div class="container bot-ui mt-4 copy-trade-invalid-page">
        <div class="row justify-content-center">
            <div class="col-xl-8 col-lg-9 col-md-10 col-12">
                <div class="bot-panel bot-panel-danger shadow-sm copy-invalid-shell">
                    <div class="bot-panel-body">
                        <div class="bot-empty bot-empty-danger copy-invalid-state">
                            <div class="copy-invalid-status">
                                <span class="copy-invalid-badge">
                                    <i class="fas fa-circle-info me-2"></i><?php echo e($state['statusLabel']); ?>

                                </span>
                            </div>

                            <span class="bot-empty-icon bot-empty-icon-danger copy-invalid-icon" aria-hidden="true">
                                <i class="fas <?php echo e($state['icon']); ?>"></i>
                            </span>

                            <p class="copy-invalid-eyebrow mb-2"><?php echo e($state['eyebrow']); ?></p>
                            <h4 class="bot-empty-title copy-invalid-title mb-2"><?php echo e($state['headline']); ?></h4>
                            <p class="bot-empty-message copy-invalid-summary mb-0"><?php echo e($state['summary']); ?></p>

                            <div class="copy-invalid-grid mt-4 text-start">
                                <div class="copy-invalid-card">
                                    <div class="copy-invalid-card-icon">
                                        <i class="fas fa-triangle-exclamation"></i>
                                    </div>
                                    <div>
                                        <h5 class="copy-invalid-card-title">What happened?</h5>
                                        <p class="copy-invalid-card-text mb-0"><?php echo e($state['reason']); ?></p>
                                    </div>
                                </div>
                                <div class="copy-invalid-card">
                                    <div class="copy-invalid-card-icon">
                                        <i class="fas fa-compass"></i>
                                    </div>
                                    <div>
                                        <h5 class="copy-invalid-card-title">What can you do next?</h5>
                                        <p class="copy-invalid-card-text mb-0"><?php echo e($state['guidance']); ?></p>
                                    </div>
                                </div>
                            </div>

                            <div class="copy-invalid-tips mt-4 text-start">
                                <h5 class="copy-invalid-tips-title">Helpful notes</h5>
                                <ul class="copy-invalid-tips-list mb-0">
                                    <?php $__currentLoopData = $state['tips']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $tip): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                        <li><?php echo e($tip); ?></li>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                </ul>
                            </div>

                            <div class="d-flex flex-wrap justify-content-center gap-2 mt-4">
                                <a href="<?php echo e(route('home')); ?>" class="btn btn-primary px-4">
                                    <i class="fas fa-home me-2"></i>Go Home
                                </a>
                                <a href="<?php echo e(route('copy-trading')); ?>" class="btn btn-outline-purple px-4">
                                    <i class="fas fa-clone me-2"></i>Learn About Copy Trading
                                </a>
                                <a href="<?php echo e(route('pricing')); ?>" class="btn btn-outline-purple px-4">
                                    <i class="fas fa-tag me-2"></i>View Plans
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="copy-invalid-footer text-center mt-3">
                    <p class="mb-1 small bot-muted">Need help? Contact support if you received this link directly from a trader.</p>
                    <p class="mb-0 small bot-muted">This page only explains the invite status. It does not place trades or connect any exchange account.</p>
                </div>
            </div>
        </div>
    </div>
<?php $__env->stopSection(); ?>

    

<?php echo $__env->make('user.bots.partials.ui-styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

<?php echo $__env->make('layouts.front', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\copy-trade\invalid.blade.php ENDPATH**/ ?>