
<?php
    $manualCoinSymbolChoices = $manualCoinSymbolChoices ?? [];
    $manualCoinEligibleIds = $manualCoinAccounts->pluck('id')->map(fn ($id) => (int) $id)->all();
    $manualCoinEnabledCount = $manualCoinTargets->where('enabled', true)->count();
    $manualCoinRestrictedCount = $manualCoinTargets->filter(fn ($target) => !in_array((int) $target->exchange_api_key_id, $manualCoinEligibleIds, true) || !in_array($target->symbol, $manualCoinSymbolChoices[$target->exchange_api_key_id] ?? [], true))->count();
    $manualCoinSavedPairs = $manualCoinTargets->map(fn ($t) => [(int) $t->exchange_api_key_id, $t->symbol])->values()->all();
    $manualCoinCanAdd = $manualCoinTargets->count() < \App\Services\TradingBots\BotManualCoinTargetService::MAX_TARGETS_PER_BOT && collect($manualCoinSymbolChoices)->flatten()->isNotEmpty();
?>
<section class="pslab-mc-manager" data-manual-coin-setup
         data-manual-symbol-map='<?php echo json_encode($manualCoinSymbolChoices, 15, 512) ?>'
         data-manual-saved-pairs='<?php echo json_encode($manualCoinSavedPairs, 15, 512) ?>'
         aria-label="Manual multi-coin allocation manager">
<style>
.pslab-mc-workspace .pslab-mc-back{font-size:.85rem;color:var(--bs-secondary-color,#afa9be)}
.pslab-mc-workspace .pslab-mc-back:hover{color:var(--bs-primary,#a579ff)}
.pslab-mc-manager{--mc-border:var(--bs-border-color,#302744);--mc-muted:var(--bs-secondary-color,#aaa4bb);color:inherit}
.pslab-mc-manager .mc-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.85rem;margin:1.1rem 0 1.3rem}
.pslab-mc-manager .mc-stat{padding:1rem 1.2rem;border:1px solid var(--mc-border);border-radius:6px;background:rgba(140,98,214,.055)}
.pslab-mc-manager .mc-stat strong{display:block;font-size:1.5rem;font-weight:700;line-height:1.45;font-variant-numeric:tabular-nums}
.pslab-mc-manager .mc-stat span{font-size:.82rem;color:var(--mc-muted)}
.pslab-mc-manager .mc-panel{border:1px solid var(--mc-border);border-radius:6px;padding:1.2rem;background:rgba(255,255,255,.012)}
.pslab-mc-manager .mc-panel-header{display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;margin-bottom:1.1rem}
.pslab-mc-manager .mc-muted{color:var(--mc-muted);font-size:.85rem}
.pslab-mc-manager .mc-filter-panel{padding:1rem 1.1rem;margin-bottom:1.15rem;border:1px solid var(--mc-border);border-radius:6px;background:rgba(140,98,214,.035)}
.pslab-mc-manager .mc-filter-heading{display:flex;justify-content:space-between;align-items:center;gap:.75rem;margin-bottom:.75rem;flex-wrap:wrap}
.pslab-mc-manager .mc-filter-title{font-weight:650;font-size:.88rem}
.pslab-mc-manager .mc-toolbar{display:grid;grid-template-columns:minmax(160px,1.1fr) minmax(125px,.75fr) minmax(135px,.85fr) minmax(180px,1.35fr) minmax(150px,.85fr);gap:.85rem;align-items:end}
.pslab-mc-manager .mc-toolbar>div{min-width:0}
.pslab-mc-manager .mc-toolbar .form-control,.pslab-mc-manager .mc-toolbar .form-select{width:100%;min-height:38px}
.pslab-mc-manager .mc-toolbar label,.pslab-mc-manager .mc-add-form label{display:block;font-size:.8rem;font-weight:600;margin-bottom:.4rem}
.pslab-mc-manager .mc-counter{font-size:.8rem;color:var(--mc-muted);margin-top:.85rem}
.pslab-mc-manager .mc-table-wrap{border:1px solid var(--mc-border);border-radius:6px;overflow:hidden}
.pslab-mc-manager .mc-table{width:100%;min-width:910px;border-collapse:collapse;font-size:.86rem}
.pslab-mc-manager .mc-table th{color:var(--mc-muted);background:rgba(140,98,214,.055);font-size:.74rem;letter-spacing:.025em;font-weight:650;border-bottom:1px solid var(--mc-border);padding:.9rem .9rem;white-space:nowrap}
.pslab-mc-manager .mc-table td{padding:1rem .9rem;vertical-align:middle;border-bottom:1px solid var(--mc-border)}
.pslab-mc-manager .mc-table tbody tr[data-manual-coin-row]:hover td{background:rgba(140,98,214,.035)}
.pslab-mc-manager .mc-table tr:last-child td{border-bottom:0}
.pslab-mc-manager .mc-table .mc-group-row td{padding:.66rem .9rem;background:rgba(135,98,205,.08);color:var(--bs-info,#75d2f4);font-weight:650;font-size:.79rem}
.pslab-mc-manager .mc-table tbody tr[hidden]{display:none!important}
.pslab-mc-manager .mc-table input[type=number]{width:100%;max-width:142px;min-width:84px;min-height:37px;font-variant-numeric:tabular-nums}
.pslab-mc-manager .mc-table .mc-lev{max-width:85px!important;min-width:68px!important}
.pslab-mc-manager .mc-table .mc-account{max-width:230px;overflow-wrap:anywhere;line-height:1.5}
.pslab-mc-manager .mc-table .mc-coin-name{font-weight:700;letter-spacing:.015em}
.pslab-mc-manager .mc-table .mc-status-select{min-width:125px;max-width:165px;min-height:37px}
.pslab-mc-manager .mc-table .mc-actions{display:flex;align-items:center;gap:.45rem;flex-wrap:nowrap}
.pslab-mc-manager .mc-table .mc-actions .btn{white-space:nowrap}
.pslab-mc-manager .mc-table .mc-state-warning{display:block;margin-bottom:.4rem;width:max-content}
.pslab-mc-manager .mc-empty{padding:2.5rem 1rem;text-align:center;border:1px dashed var(--mc-border);border-radius:6px}
.pslab-mc-manager .mc-safe-note{display:flex;align-items:flex-start;gap:.8rem;padding:.85rem 1rem;border:1px solid rgba(65,172,215,.3);background:rgba(42,142,190,.09);border-radius:6px;font-size:.84rem;margin-bottom:1rem}
.pslab-mc-manager .mc-modal-help{border-radius:6px;background:rgba(140,98,214,.065);padding:.85rem;font-size:.83rem;color:var(--mc-muted)}
.pslab-mc-manager .mc-coin-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.7rem;max-height:260px;overflow-y:auto;padding:.3rem .15rem .35rem}
.pslab-mc-manager .mc-coin-option{display:flex;align-items:center;gap:.8rem;min-width:0;min-height:56px;padding:.85rem 1rem;border:1px solid var(--mc-border);border-radius:6px;font-size:.88rem;line-height:1.3;cursor:pointer;background:rgba(255,255,255,.016);transition:border-color .15s ease,background .15s ease}
.pslab-mc-manager .mc-coin-option:not(.is-added):hover{border-color:var(--bs-primary,#a579ff);background:rgba(150,80,230,.07)}
.pslab-mc-manager .mc-coin-option:focus-within{outline:2px solid var(--bs-primary,#a579ff);outline-offset:2px}
.pslab-mc-manager .mc-coin-option:has(input:checked){border-color:var(--bs-primary,#a579ff);background:rgba(150,80,230,.14)}
.pslab-mc-manager .mc-coin-option.is-added{background:rgba(120,120,135,.04);cursor:not-allowed}
.pslab-mc-manager .mc-coin-option input{appearance:auto;accent-color:#9555ef;width:18px;height:18px;flex:0 0 18px;margin:0}
.pslab-mc-manager .mc-coin-name{flex:1;min-width:0;font-weight:650;overflow-wrap:anywhere}
.pslab-mc-manager .mc-coin-added{display:inline-flex;flex:0 0 auto;padding:.22rem .46rem;border:1px solid var(--mc-border);border-radius:6px;color:var(--mc-muted);font-size:.72rem;font-weight:600}
.pslab-mc-manager .mc-choice-info{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.6rem;margin:.5rem 0 .8rem}
.pslab-mc-manager .mc-choice-buttons{display:flex;gap:.5rem;flex-wrap:wrap}
.pslab-mc-manager .mc-choice-buttons .btn{font-size:.78rem;padding:.3rem .7rem}
.pslab-mc-manager .mc-coin-grid .mc-no-choices{grid-column:1/-1;padding:1rem;border:1px dashed var(--mc-border);border-radius:4px}
.pslab-mc-manager .mc-all-added{padding:.8rem 1rem;border:1px solid var(--mc-border);border-radius:4px;background:rgba(140,98,214,.05);font-size:.82rem;margin-top:.7rem}
.pslab-mc-manager .mc-modal-dialog{max-width:760px}
.pslab-mc-manager .mc-add-form .form-control,.pslab-mc-manager .mc-add-form .form-select{width:100%}
.pslab-mc-manager .mc-small-note{font-size:.78rem;color:var(--mc-muted)}

.pslab-mc-manager .mc-modal-surface{background:var(--bs-body-bg,#140e20);color:inherit;border:1px solid var(--mc-border);border-radius:6px}
@media(max-width:1150px){.pslab-mc-manager .mc-toolbar{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:767px){
 .pslab-mc-manager .mc-stats{grid-template-columns:repeat(2,minmax(0,1fr))}
 .pslab-mc-manager .mc-toolbar{grid-template-columns:repeat(2,minmax(0,1fr))}
 .pslab-mc-manager .mc-coin-grid{grid-template-columns:1fr}
 .pslab-mc-manager .mc-table-wrap{border:0;border-radius:0;overflow:visible}
 .pslab-mc-manager .mc-table colgroup{display:none}
 .pslab-mc-manager .mc-table{min-width:0}
 .pslab-mc-manager .mc-table thead{display:none}
 .pslab-mc-manager .mc-table,.pslab-mc-manager .mc-table tbody,.pslab-mc-manager .mc-table tr,.pslab-mc-manager .mc-table td{display:block;width:100%}
 .pslab-mc-manager .mc-table tbody tr[data-manual-coin-row]{padding:.9rem;border:1px solid var(--mc-border);border-radius:6px;margin-bottom:.75rem;background:rgba(140,98,214,.025)}
 .pslab-mc-manager .mc-table td{display:flex;align-items:center;justify-content:space-between;gap:.75rem;padding:.4rem .3rem;border:0}
 .pslab-mc-manager .mc-table td::before{content:attr(data-label);font-size:.77rem;color:var(--mc-muted);flex-shrink:0}
 .pslab-mc-manager .mc-table .mc-group-row td{display:block}
 .pslab-mc-manager .mc-table .mc-group-row td::before{display:none}
 .pslab-mc-manager .mc-table .mc-account{text-align:right}
 .pslab-mc-manager .mc-table .mc-actions{justify-content:flex-end}
 .pslab-mc-manager .mc-table .mc-group-row td{padding:.7rem .8rem;border-radius:4px}
 .pslab-mc-manager .mc-modal-dialog{margin:.5rem auto;max-width:calc(100% - 1rem)}
}
@media(max-width:450px){.pslab-mc-manager .mc-toolbar{grid-template-columns:1fr}.pslab-mc-manager .mc-stat{padding:.7rem}.pslab-mc-manager .mc-coin-grid{grid-template-columns:1fr}.pslab-mc-manager .mc-modal-surface .modal-body{padding:1rem}.pslab-mc-manager .mc-modal-surface .modal-footer{align-items:stretch;flex-direction:column}.pslab-mc-manager .mc-modal-surface .modal-footer .btn{flex:1}}

/* PScriptLab compact geometry: this is scoped to the Manual Multi-Coin workspace. */
.pslab-mc-workspace .bot-hero{border-radius:6px}
.pslab-mc-manager .form-control,
.pslab-mc-manager .form-select,
.pslab-mc-manager .btn{border-radius:4px}
.pslab-mc-manager .badge,
.pslab-mc-manager .mc-coin-added{border-radius:4px}
.pslab-mc-manager .modal-header{border-bottom:1px solid var(--mc-border)}
.pslab-mc-manager .modal-footer{border-top:1px solid var(--mc-border)}
/* Reserve separate columns for the checkbox, symbol, and Added status.
   Theme label/input styles must not collapse the checkbox into the symbol. */
.pslab-mc-manager label.mc-coin-option{
    display:grid;
    grid-template-columns:20px minmax(0,1fr) auto;
    align-items:center;
    column-gap:14px;
    min-width:0;
    margin:0;
    padding:.75rem .9rem;
    text-align:left;
}
.pslab-mc-manager .mc-coin-control{
    display:flex;
    align-items:center;
    justify-content:center;
    width:20px;
    height:20px;
    flex:none;
}
.pslab-mc-manager .mc-coin-control input[type="checkbox"]{
    display:block;
    position:static;
    float:none;
    transform:none;
    width:17px;
    height:17px;
    min-width:17px;
    min-height:17px;
    padding:0;
    margin:0;
    flex:none;
    box-sizing:border-box;
    vertical-align:middle;
}
.pslab-mc-manager .mc-coin-option .mc-coin-name{
    display:block;
    min-width:0;
    margin:0;
    padding:0;
    line-height:1.4;
    overflow-wrap:anywhere;
}
.pslab-mc-manager .mc-coin-option .mc-coin-added{justify-self:end;white-space:nowrap}
</style>

<div class="mc-safe-note" role="note">
    <i class="fas fa-shield-alt mt-1" aria-hidden="true"></i>
    <div><strong>Configuration only · Safe setup mode.</strong> Allocations are saved as configuration only. They do not place orders, modify positions, change TradingView webhooks, or execute copied trades. Coins must first be enabled under
        <a href="<?php echo e(route('user.exchange-accounts.index')); ?>">Exchange Accounts → Allowed Symbols</a>.
    </div>
</div>
<?php if($errors->hasAny(['exchange_api_key_id','symbol','symbols','symbols.*','margin_amount','leverage','enabled'])): ?>
    <div class="alert alert-danger" role="alert"><?php echo e($errors->first('exchange_api_key_id') ?: ($errors->first('symbol') ?: ($errors->first('symbols') ?: ($errors->first('symbols.*') ?: ($errors->first('margin_amount') ?: ($errors->first('leverage') ?: $errors->first('enabled'))))))); ?></div>
<?php endif; ?>

<div class="mc-stats" aria-label="Allocation overview">
    <div class="mc-stat"><strong><?php echo e($manualCoinTargets->unique('symbol')->count()); ?></strong><span>Unique coins</span></div>
    <div class="mc-stat"><strong><?php echo e($manualCoinTargets->count()); ?> / 50</strong><span>Saved allocations</span></div>
    <div class="mc-stat"><strong><?php echo e($manualCoinEnabledCount); ?></strong><span>Enabled configurations</span></div>
    <div class="mc-stat"><strong><?php echo e($manualCoinRestrictedCount); ?></strong><span>Need account review</span></div>
</div>

<div class="mc-panel">
    <div class="mc-panel-header">
        <div>
            <h5 class="mb-1">Configured allocations</h5>
            <p class="mc-muted mb-0">Filter and group by coin or exchange. Settings can be edited independently.</p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a href="<?php echo e(route('user.exchange-accounts.index')); ?>" class="btn btn-outline-secondary btn-sm">Manage allowed symbols</a>
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#manualCoinAddModal" <?php if(!$manualCoinCanAdd): echo 'disabled'; endif; ?>>
                <i class="fas fa-plus me-1" aria-hidden="true"></i>Add coins
            </button>
        </div>
    </div>
    <?php if($manualCoinAccounts->isEmpty()): ?>
        <div class="alert alert-warning">No eligible exchange account is linked to this bot. Review admin exchange availability and the bot's enabled execution targets.</div>
    <?php elseif(!$manualCoinCanAdd && $manualCoinTargets->count() < 50): ?>
        <div class="alert alert-warning">No account has explicitly allowed, admin-enabled coins. Update Allowed Symbols in Exchange Accounts before adding allocations.</div>
    <?php endif; ?>

    <?php if($manualCoinTargets->isNotEmpty()): ?>
        <div class="mc-filter-panel">
            <div class="mc-filter-heading">
                <span class="mc-filter-title"><i class="fas fa-filter me-2" aria-hidden="true"></i>Filter allocations</span>
                <button class="btn btn-outline-secondary btn-sm" type="button" data-manual-coin-clear-filters>Clear filters</button>
            </div>
            <div class="mc-toolbar">
            <div><label for="mcExchangeFilter">Exchange account</label><select class="form-select form-select-sm" id="mcExchangeFilter" data-manual-coin-exchange-filter>
                <option value="all">All exchanges</option>
                <?php $__currentLoopData = $manualCoinTargets->unique('exchange_api_key_id'); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $t): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <option value="<?php echo e($t->exchange_api_key_id); ?>"><?php echo e($t->exchangeApiKey?->exchange?->name ?? 'Unavailable'); ?> · #<?php echo e($t->exchange_api_key_id); ?></option>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </select></div>
            <div><label for="mcCoinFilter">Coin</label><select class="form-select form-select-sm" id="mcCoinFilter" data-manual-coin-symbol-filter><option value="all">All coins</option>
                <?php $__currentLoopData = $manualCoinTargets->unique('symbol'); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $t): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($t->symbol); ?>"><?php echo e($t->symbol); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </select></div>
            <div><label for="mcStatusFilter">Status</label><select class="form-select form-select-sm" id="mcStatusFilter" data-manual-coin-status-filter>
                <option value="all">All statuses</option><option value="enabled">Enabled</option><option value="disabled">Disabled</option><option value="restricted">Needs review</option>
            </select></div>
            <div><label for="mcSearch">Search</label><input class="form-control form-control-sm" id="mcSearch" type="search" autocomplete="off" placeholder="Search coin or account" data-manual-coin-search></div>
            <div><label for="mcGroupBy">Group by</label><select class="form-select form-select-sm" id="mcGroupBy" data-manual-coin-group>
                <option value="none">No grouping</option><option value="coin">Coin</option><option value="exchange">Exchange</option>
            </select></div>
            </div>
        </div>
        <div class="table-responsive mc-table-wrap">
            <table class="mc-table" aria-label="Saved manual coin allocations">
                <colgroup><col style="width:13%"><col style="width:22%"><col style="width:15%"><col style="width:11%"><col style="width:19%"><col style="width:20%"></colgroup>
                <thead><tr><th>Coin</th><th>Exchange account</th><th>Margin (USDT)</th><th>Leverage</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody data-manual-coin-rows>
                    <?php $__currentLoopData = $manualCoinTargets; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $target): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <?php
                            $restricted = !in_array((int) $target->exchange_api_key_id, $manualCoinEligibleIds, true)
                                || !in_array($target->symbol, $manualCoinSymbolChoices[$target->exchange_api_key_id] ?? [], true);
                            $status = $restricted ? 'restricted' : ($target->enabled ? 'enabled' : 'disabled');
                        ?>
                        <tr data-manual-coin-row
                            data-manual-coin-symbol="<?php echo e($target->symbol); ?>"
                            data-manual-coin-exchange="<?php echo e($target->exchange_api_key_id); ?>"
                            data-manual-coin-exchange-name="<?php echo e($target->exchangeApiKey?->exchange?->name ?? 'Unavailable'); ?> · #<?php echo e($target->exchange_api_key_id); ?>"
                            data-manual-coin-state="<?php echo e($status); ?>"
                            data-manual-coin-search-value="<?php echo e(strtolower($target->symbol . ' ' . ($target->exchangeApiKey?->exchange?->name ?? '') . ' ' . ($target->exchangeApiKey?->name ?? ''))); ?>">
                            <td data-label="Coin"><strong class="mc-coin-name"><?php echo e($target->symbol); ?></strong></td>
                            <td data-label="Exchange"><div class="mc-account"><?php echo e($target->exchangeApiKey?->exchange?->name ?? 'Exchange removed'); ?><small class="d-block mc-muted"><?php echo e($target->exchangeApiKey?->name ?? 'Unavailable'); ?> · #<?php echo e($target->exchange_api_key_id); ?></small></div></td>
                            <td data-label="Margin"><input form="manualCoinEdit<?php echo e($target->id); ?>" type="number" name="margin_amount" min="1" max="100000000" step="0.00000001" value="<?php echo e(rtrim(rtrim(number_format((float) $target->margin_amount, 8, '.', ''), '0'), '.')); ?>" class="form-control form-control-sm" aria-label="Margin for <?php echo e($target->symbol); ?>" required></td>
                            <td data-label="Leverage"><input form="manualCoinEdit<?php echo e($target->id); ?>" type="number" name="leverage" min="1" max="<?php echo e($target->exchangeApiKey?->exchange?->isSpotMarket() ? 1 : 125); ?>" step="1" value="<?php echo e($target->leverage); ?>" class="form-control form-control-sm mc-lev" aria-label="Leverage for <?php echo e($target->symbol); ?>" required></td>
                            <td data-label="Status">
                                <div>
                                    <?php if($restricted): ?><span class="badge text-bg-warning mc-state-warning">Needs review</span><?php endif; ?>
                                    <select form="manualCoinEdit<?php echo e($target->id); ?>" name="enabled" class="form-select form-select-sm mc-status-select" aria-label="Configuration status for <?php echo e($target->symbol); ?>">
                                        <option value="1" <?php if(!$restricted && $target->enabled): echo 'selected'; endif; ?> <?php if($restricted): echo 'disabled'; endif; ?>>Enabled</option>
                                        <option value="0" <?php if($restricted || !$target->enabled): echo 'selected'; endif; ?>>Disabled</option>
                                    </select>
                                </div>
                            </td>
                            <td data-label="Actions"><div class="mc-actions">
                                <form id="manualCoinEdit<?php echo e($target->id); ?>" method="POST" action="<?php echo e(route('user.bots.manual-coin-targets.update', [$bot, $target])); ?>"><?php echo csrf_field(); ?> <?php echo method_field('PATCH'); ?>
                                    <button class="btn btn-outline-primary btn-sm" type="submit"><i class="fas fa-check me-1" aria-hidden="true"></i>Save</button>
                                </form>
                                <form method="POST" action="<?php echo e(route('user.bots.manual-coin-targets.destroy', [$bot, $target])); ?>" onsubmit="return confirm('Remove this saved configuration? Existing positions will not be affected.');"><?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                    <button class="btn btn-outline-danger btn-sm" type="submit"><i class="fas fa-trash-alt me-1" aria-hidden="true"></i>Remove</button>
                                </form>
                            </div></td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </tbody>
            </table>
        </div>
        <p class="mc-counter mb-0" data-manual-coin-count aria-live="polite"><?php echo e($manualCoinTargets->count()); ?> shown</p>
        <div class="mc-empty mt-3" data-manual-coin-empty hidden>No allocations match these filters. Try clearing the search or filters.</div>
    <?php else: ?>
        <div class="mc-empty">
            <i class="fas fa-coins fa-2x mb-3" aria-hidden="true"></i>
            <h6>No coin allocations yet</h6>
            <p class="mc-muted mb-0">Choose Add coins to configure one or several allowed coins for an exchange account. No trade will be placed.</p>
        </div>
    <?php endif; ?>
    <p class="mc-small-note mt-3 mb-0">Configurations are limited to 50 per bot. Manual multi-coin execution and symbol-matched copier propagation remain disabled until isolation testing is complete.</p>
</div>

<div class="modal fade" id="manualCoinAddModal" tabindex="-1" aria-labelledby="manualCoinAddTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable mc-modal-dialog">
        <div class="modal-content mc-modal-surface">
            <form method="POST" action="<?php echo e(route('user.bots.manual-coin-targets.bulk', $bot)); ?>" class="mc-add-form" data-manual-coin-bulk-form>
                <?php echo csrf_field(); ?>
                <div class="modal-header">
                    <div><h5 class="modal-title" id="manualCoinAddTitle">Add coin allocations</h5><small class="mc-muted">One or multiple allowed coins for a selected account</small></div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <label for="manualCoinBulkAccount">Exchange account</label>
                    <select id="manualCoinBulkAccount" name="exchange_api_key_id" class="form-select mb-3" data-manual-coin-account required>
                        <option value="">Select an account</option>
                        <?php $__currentLoopData = $manualCoinAccounts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $account): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($account->id); ?>" data-market="<?php echo e($account->exchange?->isSpotMarket() ? 'spot' : 'futures'); ?>" <?php if(empty($manualCoinSymbolChoices[$account->id])): echo 'disabled'; endif; ?>>
                                <?php echo e($account->exchange?->displayLabel() ?? $account->exchange?->name ?? 'Exchange'); ?> · <?php echo e($account->name); ?> (#<?php echo e($account->id); ?>) · <?php echo e($account->is_live ? 'LIVE' : 'DEMO/Testnet'); ?><?php echo e(empty($manualCoinSymbolChoices[$account->id]) ? ' — no permitted coins' : ''); ?>

                            </option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                    <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-2">
                        <label for="mcCoinSearch" class="mb-0">Select coins</label><small class="mc-muted" data-manual-coin-selected-count aria-live="polite">0 selected</small>
                    </div>
                    <input id="mcCoinSearch" class="form-control mb-2" type="search" placeholder="Search allowed coins" autocomplete="off" data-manual-coin-choice-search aria-label="Search allowed coins">
                    <div class="mc-choice-info">
                        <span class="mc-small-note" data-manual-coin-hint aria-live="polite">Select an account to view its allowed coins.</span>
                        <div class="mc-choice-buttons">
                            <button type="button" class="btn btn-outline-secondary btn-sm" data-manual-coin-select-visible>Select visible</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" data-manual-coin-clear-selection>Clear selection</button>
                        </div>
                    </div>
                    <div class="mc-coin-grid" data-manual-coin-options aria-label="Choose permitted coins"></div>
                    <div class="mc-all-added" data-manual-coin-all-added hidden>
                        <i class="fas fa-info-circle me-1" aria-hidden="true"></i> All permitted coins on this account already have allocations.
                        <a href="<?php echo e(route('user.exchange-accounts.index')); ?>">Manage allowed symbols</a> to add more choices.
                    </div>
                    <div class="row g-3 mt-1">
                        <div class="col-sm-6"><label for="manualCoinBulkMargin">Margin per coin (USDT)</label>
                            <input id="manualCoinBulkMargin" type="number" name="margin_amount" min="1" max="100000000" step="0.00000001" value="<?php echo e(old('margin_amount', 25)); ?>" class="form-control" required></div>
                        <div class="col-sm-6"><label for="manualCoinBulkLeverage">Leverage</label>
                            <input id="manualCoinBulkLeverage" name="leverage" type="number" min="1" max="125" value="<?php echo e(old('leverage', 1)); ?>" class="form-control" data-manual-coin-leverage required></div>
                    </div>
                    <div class="mc-modal-help mt-3">These values are initial defaults for every selected coin. You can edit each saved allocation separately. Duplicates and unapproved coins are blocked.</div>
                </div>
                <div class="modal-footer d-flex justify-content-between gap-2">
                    <small class="mc-muted" data-manual-coin-remaining><?php echo e(50 - $manualCoinTargets->count()); ?> allocation slots left</small>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" data-manual-coin-save disabled>Save selected coins</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
(() => {
    const root = document.querySelector('[data-manual-coin-setup]');
    if (!root || root.dataset.manualCoinInitialized) return;
    root.dataset.manualCoinInitialized = '1';
    const symbols = JSON.parse(root.dataset.manualSymbolMap || '{}');
    const savedPairs = JSON.parse(root.dataset.manualSavedPairs || '[]');
    const saved = new Set(savedPairs.map(([account, coin]) => String(account) + ':' + coin));
    const remaining = Math.max(0, 50 - savedPairs.length);
    const form = root.querySelector('[data-manual-coin-bulk-form]');
    const account = form?.querySelector('[data-manual-coin-account]');
    const searchChoices = form?.querySelector('[data-manual-coin-choice-search]');
    const options = form?.querySelector('[data-manual-coin-options]');
    const count = form?.querySelector('[data-manual-coin-selected-count]');
    const save = form?.querySelector('[data-manual-coin-save]');
    const hint = form?.querySelector('[data-manual-coin-hint]');
    const allAdded = form?.querySelector('[data-manual-coin-all-added]');
    const selectVisible = form?.querySelector('[data-manual-coin-select-visible]');
    const clearSelection = form?.querySelector('[data-manual-coin-clear-selection]');
    const leverage = form?.querySelector('[data-manual-coin-leverage]');
    const chosen = new Set();
    const drawChoices = () => {
        if (!options || !account) return;
        const list = symbols[account.value] || [];
        const query = (searchChoices?.value || '').trim().toUpperCase();
        options.replaceChildren();
        let visible = 0;
        list.forEach(coin => {
            if (!coin.includes(query)) return;
            visible++;
            const label = document.createElement('label');
            label.className = 'mc-coin-option';
            const input = document.createElement('input');
            input.type = 'checkbox'; input.name = 'symbols[]'; input.value = coin;
            input.checked = chosen.has(coin);
            input.disabled = saved.has(String(account.value) + ':' + coin);
            input.setAttribute('aria-label', 'Select ' + coin);
            if (input.disabled) label.classList.add('is-added');
            const checkboxSlot = document.createElement('span');
            checkboxSlot.className = 'mc-coin-control';
            checkboxSlot.append(input);
            const text = document.createElement('span');
            text.className = 'mc-coin-name';
            text.textContent = coin;
            label.append(checkboxSlot, text);
            if (input.disabled) {
                const status = document.createElement('span');
                status.className = 'mc-coin-added';
                status.textContent = 'Added';
                label.append(status);
            }
            options.append(label);
        });
        if (!visible) {
            const message = document.createElement('p');
            message.className = 'mc-muted mb-0 mc-no-choices';
            message.textContent = account.value ? 'No matching allowed coins for this account.' : 'Choose an exchange account first.';
            options.append(message);
        }
        const already = list.filter(coin => saved.has(String(account.value) + ':' + coin)).length;
        if (hint) hint.textContent = list.length ? (list.length - already) + ' available · ' + already + ' already added' : 'No permitted coins for this account.';
        if (allAdded) allAdded.hidden = !(list.length && already === list.length);
        if (selectVisible) selectVisible.disabled = !account.value || !list.length || already === list.length || remaining === 0;
        if (clearSelection) clearSelection.disabled = chosen.size === 0;
        refreshCount();
    };
    const refreshCount = () => {
        if (count) count.textContent = chosen.size + ' selected';
        if (clearSelection) clearSelection.disabled = chosen.size === 0;
        if (save) { save.disabled = !account?.value || chosen.size === 0 || chosen.size > remaining; save.textContent = chosen.size ? 'Save ' + chosen.size + ' allocation(s)' : 'Save selected coins'; }
    };
    options?.addEventListener('change', event => {
        const input = event.target;
        if (!input.matches('input[type=checkbox]')) return;
        if (input.checked) chosen.add(input.value); else chosen.delete(input.value);
        refreshCount();
    });
    account?.addEventListener('change', () => {
        chosen.clear(); if (searchChoices) searchChoices.value = '';
        if (leverage) {
            const spot = account.selectedOptions[0]?.dataset.market === 'spot';
            leverage.max = spot ? '1' : '125';
            if (spot) leverage.value = '1';
        }
        drawChoices();
    });
    searchChoices?.addEventListener('input', drawChoices);
    selectVisible?.addEventListener('click', () => {
        if (!account?.value) return;
        for (const coin of (symbols[account.value] || [])) {
            if (searchChoices?.value && !coin.includes(searchChoices.value.trim().toUpperCase())) continue;
            if (saved.has(String(account.value) + ':' + coin)) continue;
            if (chosen.size >= remaining) break;
            chosen.add(coin);
        }
        drawChoices();
    });
    clearSelection?.addEventListener('click', () => {
        chosen.clear();
        drawChoices();
    });
    form?.addEventListener('submit', event => {
        // Make filtered-out selections part of the submitted validated bulk payload.
        form.querySelectorAll('[data-mc-hidden-coin]').forEach(el => el.remove());
        if (!chosen.size || chosen.size > remaining || !account?.value) { event.preventDefault(); return; }
        const present = new Set([...options.querySelectorAll('input[type=checkbox]:checked')].map(el => el.value));
        chosen.forEach(coin => {
            if (present.has(coin)) return;
            const input = document.createElement('input');
            input.type = 'hidden'; input.name = 'symbols[]'; input.value = coin;
            input.dataset.mcHiddenCoin = '1'; form.append(input);
        });
    });
    drawChoices();

    const exchangeFilter = root.querySelector('[data-manual-coin-exchange-filter]');
    const coinFilter = root.querySelector('[data-manual-coin-symbol-filter]');
    const statusFilter = root.querySelector('[data-manual-coin-status-filter]');
    const textFilter = root.querySelector('[data-manual-coin-search]');
    const group = root.querySelector('[data-manual-coin-group]');
    const rows = [...root.querySelectorAll('[data-manual-coin-row]')];
    const tbody = root.querySelector('[data-manual-coin-rows]');
    const rowCount = root.querySelector('[data-manual-coin-count]');
    const empty = root.querySelector('[data-manual-coin-empty]');
    const render = () => {
        if (!tbody) return;
        const matching = rows.filter(row =>
            (!exchangeFilter || exchangeFilter.value === 'all' || exchangeFilter.value === row.dataset.manualCoinExchange)
            && (!coinFilter || coinFilter.value === 'all' || coinFilter.value === row.dataset.manualCoinSymbol)
            && (!statusFilter || statusFilter.value === 'all' || statusFilter.value === row.dataset.manualCoinState)
            && (!textFilter || row.dataset.manualCoinSearchValue.includes(textFilter.value.trim().toLowerCase())));
        const mode = group?.value || 'none';
        const keyFor = row => mode === 'exchange' ? row.dataset.manualCoinExchangeName : row.dataset.manualCoinSymbol;
        matching.sort((a,b) => {
            if (mode === 'none') return a.dataset.manualCoinSymbol.localeCompare(b.dataset.manualCoinSymbol)
                || a.dataset.manualCoinExchangeName.localeCompare(b.dataset.manualCoinExchangeName);
            return keyFor(a).localeCompare(keyFor(b)) || a.dataset.manualCoinSymbol.localeCompare(b.dataset.manualCoinSymbol);
        });
        const counts = new Map();
        if (mode !== 'none') matching.forEach(row => counts.set(keyFor(row), (counts.get(keyFor(row)) || 0) + 1));
        tbody.replaceChildren();
        let previous = null;
        matching.forEach(row => {
            const key = mode === 'none' ? null : keyFor(row);
            // A group heading is useful only for two or more allocations.
            if (key !== null && key !== previous && counts.get(key) > 1) {
                const title = document.createElement('tr'); title.className = 'mc-group-row';
                const cell = document.createElement('td'); cell.colSpan = 6;
                cell.textContent = (mode === 'exchange' ? 'Exchange · ' : 'Coin · ') + key + ' (' + counts.get(key) + ')';
                title.append(cell); tbody.append(title);
            }
            previous = key;
            row.hidden = false; tbody.append(row);
        });
        if (rowCount) rowCount.textContent = matching.length + ' of ' + rows.length + ' shown';
        if (empty) empty.hidden = matching.length > 0;
    };
    [exchangeFilter,coinFilter,statusFilter,group].forEach(el => el?.addEventListener('change', render));
    textFilter?.addEventListener('input', render);
    root.querySelector('[data-manual-coin-clear-filters]')?.addEventListener('click', () => {
        [exchangeFilter,coinFilter,statusFilter].forEach(el => { if (el) el.value = 'all'; });
        if (group) group.value = 'none';
        if (textFilter) textFilter.value = '';
        render();
    });
    render();
    <?php if($errors->hasAny(['exchange_api_key_id','symbols','symbols.*','margin_amount','leverage'])): ?>
        const modal = root.querySelector('#manualCoinAddModal');
        if (modal && window.bootstrap?.Modal) window.bootstrap.Modal.getOrCreateInstance(modal).show();
    <?php endif; ?>
})();
</script>
</section>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\bots\partials\manual-coin-targets.blade.php ENDPATH**/ ?>