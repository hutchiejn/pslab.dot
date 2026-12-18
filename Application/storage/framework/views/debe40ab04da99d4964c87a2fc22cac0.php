<?php $__env->startSection('title', 'Shares & Copiers - ' . $bot->name); ?>

<?php $__env->startSection('content'); ?>
    <div class="bot-ui">
        <div class="bot-hero">
            <div>
                <span class="bot-eyebrow"><i class="fas fa-share-nodes"></i> Copy Trading</span>
                <h5 class="mb-2"><?php echo e($bot->name); ?> - Shares &amp; Copiers</h5>
                <p class="mb-0">Manage share links and review active copiers for this bot.</p>
            </div>
            <div class="bot-card-actions">
                <a href="<?php echo e(route('user.bots.show', $bot)); ?>" class="btn btn-light btn-sm">
                    <i class="fas fa-arrow-left me-1"></i>Back to Bot
                </a>
                <?php if($canShareBots ?? false): ?>
                    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createShareModal">
                        <i class="fas fa-plus me-1"></i>Create Share Link
                    </button>
                <?php else: ?>
                    <button class="btn btn-secondary btn-sm" disabled>
                        <i class="fas fa-lock me-1"></i>Upgrade to Share
                    </button>
                <?php endif; ?>
            </div>
        </div>
        <?php if(!($canShareBots ?? false)): ?>
            <div class="alert alert-warning">Your current plan does not include bot sharing. Upgrade your plan to invite copiers.</div>
        <?php endif; ?>

        <div class="bot-panel bot-panel-with-actions">
            <div class="bot-panel-header">
                <div>
                    <h6 class="bot-panel-title mb-1">Share Links</h6>
                    <p class="bot-panel-subtitle mb-0">Links that allow others to copy this bot's trades.</p>
                </div>
            </div>
            <div class="table-responsive bot-list-table-wrapper">
                <table class="table bot-table align-middle mb-0" style="table-layout: fixed; width: 100%;">
                    <thead>
                        <tr>
                            <th>Share Code</th>
                            <th>Invited Email</th>
                            <th>Copiers</th>
                            <th>Max Copiers</th>
                            <th>Expires</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $__empty_1 = true; $__currentLoopData = $shares; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $share): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                            <tr>
                                            <td>
                                                <code class="text-info"><?php echo e($share->share_code); ?></code>
                                            </td>
                                            <td><?php echo e($share->email ? \App\Models\User::maskEmail($share->email) : 'Anyone with link'); ?></td>
                                            <td><?php echo e($share->active_copiers_count ?? 0); ?></td>
                                            <td><?php echo e($share->max_copiers ?? 'Unlimited'); ?></td>
                                            <td><?php echo e($share->expires_at ? $share->expires_at->format('Y-m-d H:i') : 'Never'); ?></td>
                                            <td>
                                                <?php if($share->isExpired()): ?>
                                                    <span class="bot-badge bot-badge-draft">Expired</span>
                                                <?php else: ?>
                                                    <span class="bot-badge bot-badge-active">Active</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end">
                                                <div class="dropdown d-inline-block">
                                                    <button class="btn btn-sm btn-bot-details dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport" aria-expanded="false">
                                                        Actions
                                                    </button>
                                                    <ul class="dropdown-menu dropdown-menu-dark dropdown-menu-end shadow-lg">
                                                        <?php if($canShareBots ?? false): ?>
                                                            <li>
                                                                <button type="button" class="dropdown-item py-2" onclick="copyShareLink('<?php echo e(route('copy-trade.show', $share->share_code)); ?>', this)">
                                                                    <i class="fas fa-copy me-2 text-info"></i>Copy Link
                                                                </button>
                                                            </li>
                                                        <?php endif; ?>
                                                        <li>
                                                            <button type="button" class="dropdown-item py-2"
                                                                data-share-delete="<?php echo e($share->id); ?>" data-share-delete-url="<?php echo e(route('user.bots.shares.destroy', [$bot, $share])); ?>"
                                                                data-share-email="<?php echo e($share->email ? \App\Models\User::maskEmail($share->email) : 'this link'); ?>"
                                                                data-bs-toggle="modal"
                                                                data-bs-target="#shareDeleteModal">
                                                                <i class="fas fa-trash-alt me-2 text-danger</i>Delete
                                                           </button>
                                                       </li>
                                                    </ul>
                                                </div>
                                            </td>
                            </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                            <tr>
                                <td colspan="7" class="text-center bot-muted py-4">No share links created yet.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bot-panel bot-panel-with-actions mt-3">
            <div class="bot-panel-header">
                <div>
                    <h6 class="bot-panel-title mb-1">Active Copiers (<?php echo e($activeCopiersCount ?? $copiers->total()); ?>)</h6>
                    <p class="bot-panel-subtitle mb-0">Users currently copying this bot's trades.</p>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table bot-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Bot</th>
                            <th>Margin / Profit</th>
                            <th>Market / Lev</th>
                            <th>Started / Days</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $__empty_1 = true; $__currentLoopData = $copiers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $entry): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                            <tr>
                                <td class="text-break">
                                    <?php if(!empty($entry['copier_name'])): ?>
                                        <div class="fw-semibold"><?php echo e($entry['copier_name']); ?></div>
                                    <?php endif; ?>
                                    <small class="text-muted"><?php echo e(\App\Models\User::maskEmail($entry['copier_email'])); ?></small>
                                </td>
                                <td class="text-break">
                                    <?php if($entry['child_bot_hash']): ?>
                                        <span class="text-info"><?php echo e($entry['child_bot_name'] ?? 'Bot #' . $entry['child_bot_id']); ?></span>
                                    <?php else: ?>
                                        <span class="bot-muted">N/A</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div><?php echo e(number_format($entry['investment_value'] ?? 0, 2)); ?> USDT</div>
                                    <small class="text-muted"><?php echo e(number_format($entry['total_copied_pnl'] ?? 0, 2)); ?> USDT</small>
                                </td>
                                <td>
                                    <div><?php echo e(!empty($entry['is_spot']) ? 'Spot' : 'Futures'); ?></div>
                                    <small class="text-muted"><?php echo e($entry['leverage'] ?? 1); ?>x</small>
                                </td>
                                <td>
                                    <div><?php echo e($entry['started_at'] ? $entry['started_at']->format('Y-m-d H:i') : 'N/A'); ?></div>
                                    <small class="text-muted"><?php echo e($entry['days_copied'] ?? 0); ?> days</small>
                                </td>
                                <td>
                                    <?php if(($entry['status'] ?? '') === 'active'): ?>
                                        <span class="bot-badge bot-badge-active">Active</span>
                                    <?php elseif(($entry['status'] ?? '') === 'paused'): ?>
                                        <span class="bot-badge bot-badge-paused">Disabled</span>
                                    <?php else: ?>
                                        <span class="bot-badge bot-badge-draft"><?php echo e(ucfirst($entry['status'] ?? 'inactive')); ?></span>
                                    <?php endif; ?>
                                    <?php if(!empty($entry['copy_execution_summary'])): ?>
                                        <div class="bot-row-meta mt-1">Last copy: <?php echo e(ucfirst($entry['copy_execution_summary']['completion_status'])); ?> (<?php echo e($entry['copy_execution_summary']['successful_target_count']); ?>/<?php echo e($entry['copy_execution_summary']['target_count']); ?>)</div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <div class="dropdown d-inline-block">
                                        <button class="btn btn-sm btn-bot-details dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport" aria-expanded="false">
                                            Actions
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-dark dropdown-menu-end shadow-lg">
                                            <?php if(($entry['status'] ?? '') !== 'stopped'): ?>
                                                <li>
                                                    <button type="button" class="dropdown-item py-2"
                                                        data-copier-toggle="<?php echo e($entry['id']); ?>" data-copier-toggle-url="<?php echo e(route('user.bots.shares.copier.toggle', [$bot, $entry['id']])); ?>"
                                                        data-copier-email="<?php echo e(\App\Models\User::maskEmail($entry['copier_email'])); ?>"
                                                        data-copier-status="<?php echo e($entry['status'] ?? 'active'); ?>"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#copierToggleModal">
                                                        <i class="fas <?php echo e(($entry['status'] ?? '') === 'active' ? 'fa-ban me-2 text-danger' : 'fa-check-circle me-2 text-success'); ?>"></i><?php echo e(($entry['status'] ?? '') === 'active' ? 'Disable' : 'Enable'); ?>

                                                    </button>
                                                </li>
                                            <?php endif; ?>
                                            <li>
                                                <button type="button" class="dropdown-item py-2" data-bs-toggle="modal" data-bs-target="#copierDetailModal<?php echo e($entry['id']); ?>">
                                                    <i class="fas fa-info-circle me-2 text-info"></i>Details
                                                </button>
                                            </li>
                                        </ul>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                            <tr>
                                <td colspan="7" class="text-center bot-muted py-4">No copiers yet.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php $__currentLoopData = $copiers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $entry): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'copierDetailModal'.e($entry['id']).'','theme' => 'dark']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'copierDetailModal'.e($entry['id']).'','theme' => 'dark']); ?>
                    <div class="row g-3">
                        <div class="col-sm-6"><small class="text-muted d-block">Copier</small><span class="bot-row-value"><?php echo e(!empty($entry['copier_name']) ? $entry['copier_name'] : \App\Models\User::maskEmail($entry['copier_email'])); ?></span><br><small class="text-muted"><?php echo e(\App\Models\User::maskEmail($entry['copier_email'])); ?></small></div>
                        <div class="col-sm-6"><small class="text-muted d-block">Child Bot</small><span class="bot-row-value"><?php echo e($entry['child_bot_name'] ?? 'N/A'); ?></span></div>
                        <div class="col-sm-6"><small class="text-muted d-block">Margin</small><span class="bot-row-value"><?php echo e(number_format($entry['investment_value'] ?? 0, 2)); ?> USDT</span></div>
                        <div class="col-sm-6"><small class="text-muted d-block">Realized Profit</small><span class="text-success"><?php echo e(number_format(max((float) ($entry['total_copied_pnl'] ?? 0), 0), 2)); ?> USDT</span></div>
                        <div class="col-sm-6"><small class="text-muted d-block">Loss</small><span class="text-danger"><?php echo e(number_format(abs(min((float) ($entry['total_copied_pnl'] ?? 0), 0)), 2)); ?> USDT</span></div>
                        <div class="col-sm-6"><small class="text-muted d-block">Market</small><span class="bot-row-value"><?php echo e(!empty($entry['is_spot']) ? 'Spot' : 'Futures'); ?></span></div>
                        <div class="col-sm-6"><small class="text-muted d-block">Leverage</small><span class="bot-row-value"><?php echo e($entry['leverage'] ?? 1); ?>x</span></div>
                        <div class="col-sm-6"><small class="text-muted d-block">Status</small><span class="bot-row-value"><?php echo e(ucfirst($entry['status'] ?? 'inactive')); ?></span></div>
                        <div class="col-sm-6"><small class="text-muted d-block">Days Copied</small><span class="bot-row-value"><?php echo e($entry['days_copied'] ?? 0); ?></span></div>
                        <div class="col-12"><small class="text-muted d-block">Started</small><span class="bot-row-value"><?php echo e($entry['started_at'] ? $entry['started_at']->format('Y-m-d H:i') : 'N/A'); ?></span></div>
                        <div class="col-12"><?php echo $__env->make('user.bots.partials.copy-execution-coverage', ['coverage' => $entry['copy_execution_summary'] ?? null], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?></div>
                    </div>

                     <?php $__env->slot('footer', null, []); ?> 
                        <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Close</button>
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
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
    </div>

    <form id="copierToggleForm" action="" method="POST" class="d-none" data-ajax-submit>
        <?php echo csrf_field(); ?>
    </form>

    <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'copierToggleModal','theme' => 'dark','footerAlign' => 'end']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'copierToggleModal','theme' => 'dark','footerAlign' => 'end']); ?>
        <h5 class="text-white mb-0" id="copierToggleTitle">Disable Copier?</h5>
        <p class="bot-muted mb-0 mt-2" id="copierToggleBody">Are you sure you want to disable copying for this copier?</p>

         <?php $__env->slot('footer', null, []); ?> 
            <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" form="copierToggleForm"
                    class="btn btn-primary btn-sm px-4"
                    id="copierToggleSubmit"
                    data-processing-submit
                    data-processing-text="Processing...">
                Disable Copier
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

    <form id="shareDeleteForm" action="" method="POST" class="d-none" data-ajax-submit>
        <?php echo csrf_field(); ?>
        <?php echo method_field('DELETE'); ?>
   </form>

    <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'shareDeleteModal','theme' => 'dark','footerAlign' => 'end']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'shareDeleteModal','theme' => 'dark','footerAlign' => 'end']); ?>
        <h5 class="text-white mb-0" id="shareDeleteTitle">Delete Share Link</h5>
        <p class="bot-muted mb-0 mt-2" id="shareDeleteBody">Delete this share link? Future copied trades will stop for copiers linked to it. This does not close positions already open on copier accounts.</p>

         <?php $__env->slot('footer', null, []); ?> 
            <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" form="shareDeleteForm"
                    class="btn btn-primary btn-sm px-4"
                    id="shareDeleteSubmit"
                    data-processing-submit
                    data-processing-text="Deleting...">
                Delete Link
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

    <?php if($canShareBots ?? false): ?>
    <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'createShareModal','theme' => 'dark','footerAlign' => 'end']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'createShareModal','theme' => 'dark','footerAlign' => 'end']); ?>
        <form action="<?php echo e(route('user.bots.shares.store', $bot)); ?>" method="POST" data-ajax-submit>
            <?php echo csrf_field(); ?>
            <div class="mb-3">
                <label class="form-label">Invite by Email (optional)</label>
                <input type="email" name="email" class="form-control" placeholder="copier@example.com">
                <small class="text-muted">Leave empty to allow anyone with the link to copy.</small>
            </div>
            <div class="mb-3">
                <label class="form-label">Max Copiers (optional)</label>
                <input type="number" name="max_copiers" class="form-control" placeholder="e.g. 10" min="1">
                <small class="text-muted">Maximum number of copiers allowed. Leave empty for unlimited.</small>
            </div>
            <div class="mb-3">
                <label class="form-label">Expires In (days, optional)</label>
                <input type="number" name="expires_in_days" class="form-control" placeholder="e.g. 30" min="1" max="365">
                <small class="text-muted">Link will expire after this many days. Leave empty for no expiry.</small>
            </div>
            <div class="form-check mb-3">
                <input type="hidden" name="allow_copier_multi_exchange" value="0">
                <input class="form-check-input" type="checkbox" name="allow_copier_multi_exchange" value="1" id="allowCopierMultiExchange"
                    <?php if($bot->allow_copier_multi_exchange): echo 'checked'; endif; ?>>
                <label class="form-check-label" for="allowCopierMultiExchange">Allow copiers to use multiple exchanges</label>
                <small class="text-muted d-block">The copier's own plan still controls its maximum. Existing copier targets are not removed when disabled.</small>
            </div>
            <div class="d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm px-4" data-processing-submit>Create Link</button>
            </div>
        </form>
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
    <?php endif; ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('user.bots.partials.ui-styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

<?php $__env->startPush('scripts'); ?>
    <script>
        function copyShareLink(url, btn) {
            var input = document.createElement('input');
            input.value = url;
            input.style.position = 'fixed';
            input.style.opacity = '0';
            document.body.appendChild(input);
            input.select();
            input.setSelectionRange(0, 99999);
            try { document.execCommand('copy'); } catch (e) {}
            document.body.removeChild(input);
            var original = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-check"></i>';
            setTimeout(function () { btn.innerHTML = original; }, 2000);
        }

        document.addEventListener('DOMContentLoaded', function () {
            var toggleForm = document.getElementById('copierToggleForm');
            var toggleTitle = document.getElementById('copierToggleTitle');
            var toggleBody = document.getElementById('copierToggleBody');
            var toggleSubmit = document.getElementById('copierToggleSubmit');

            document.querySelectorAll('[data-copier-toggle]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var email = btn.getAttribute('data-copier-email');
                    var status = btn.getAttribute('data-copier-status');
                    var isPause = status === 'active';

                    toggleForm.action = btn.getAttribute('data-copier-toggle-url') || '';
                    toggleTitle.textContent = isPause ? 'Disable Copier?' : 'Enable Copier?';
                    toggleBody.textContent = isPause
                        ? 'Are you sure you want to disable copying for ' + email + '? Trades will stop being copied until you re-enable.'
                        : 'Enable copying trades for ' + email + '? Re-enabling can be blocked if this share has reached its Max Copiers limit.';
                    toggleSubmit.textContent = isPause ? 'Disable Copier' : 'Enable Copier';
                });
            });

            var deleteForm = document.getElementById('shareDeleteForm');
            var deleteBody = document.getElementById('shareDeleteBody');

            document.querySelectorAll('[data-share-delete]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var email = btn.getAttribute('data-share-email');

                    deleteForm.action = btn.getAttribute('data-share-delete-url') || '';
                    deleteBody.textContent = 'Delete the share link for ' + email + '? Future copied trades will stop for copiers linked to it. This does not close positions already open on copier accounts.';
                });
            });
        });
    </script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('user.layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\bots\shares.blade.php ENDPATH**/ ?>