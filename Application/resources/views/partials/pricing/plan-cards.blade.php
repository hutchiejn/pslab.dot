@once
    <x-modal id="planActionConfirmModal" theme="dark" footerAlign="end">
        <p class="bot-muted mb-0" id="planActionConfirmModalText"></p>

        <x-slot:footer>
            <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary ldp-btn-gradient btn-sm px-4" id="planActionConfirmSubmit" data-processing-submit data-processing-text="Processing...">Continue</button>
        </x-slot:footer>
    </x-modal>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const modal = document.getElementById('planActionConfirmModal');
                const title = document.getElementById('planActionConfirmModalLabel');
                const text = document.getElementById('planActionConfirmModalText');
                const submit = document.getElementById('planActionConfirmSubmit');
                let trigger = null;
                let planActionFormSequence = 0;

                document.body.appendChild(modal);

                modal.addEventListener('show.bs.modal', function (event) {
                    trigger = event.relatedTarget;
                    const action = trigger.textContent.trim() || 'Continue';
                    const plan = trigger.dataset.planName || 'selected';
                    const form = trigger.closest('form');
                    const trialDays = Number(trigger.dataset.planTrialDays);

                    title.textContent = trialDays > 0 ? action : 'Confirm plan selection';
                    text.textContent = trialDays > 0
                        ? 'Continue with the ' + plan + ' trial. Stripe requires a card. Review your trial and billing terms at checkout.'
                        : 'Continue with the ' + plan + ' plan? You can review the payment details before completing this change.';
                    submit.textContent = action;

                    if (form) {
                        if (!form.id) {
                            planActionFormSequence += 1;
                            form.id = 'planActionConfirmForm-' + planActionFormSequence;
                        }

                        submit.setAttribute('form', form.id);
                    } else {
                        submit.removeAttribute('form');
                    }
                });

                modal.addEventListener('hidden.bs.modal', function () {
                    trigger = null;
                });

                submit.addEventListener('click', function () {
                    if (!trigger) {
                        return;
                    }

                    const eventName = trigger.dataset.metaPixelEvent;
                    const payload = trigger.dataset.metaPixelPayload;
                    if (eventName && typeof window.trackMetaPixelEvent === 'function') {
                        try {
                            window.trackMetaPixelEvent(eventName, payload ? JSON.parse(payload) : {});
                        } catch (error) {
                            window.trackMetaPixelEvent(eventName, {});
                        }
                    }
                });
            });
        </script>
    @endpush
@endonce

@php
    $pricingUser = authUser();
    $pricingTrials = app(\App\Services\PlanDisplayService::class)->getPricingTrialDays($planGroups, $pricingUser);
@endphp
<div class="plans">
    @foreach ($planGroups as $group)
        @php
            $currencySymbol = settings('currency')->symbol ?? '$';
            $currencyIsLeading = (int) (settings('currency')->position ?? 1) === 1;
            $metaPixelPlanViewPayload = [
                'content_ids' => $group['plans']->pluck('id')->map(fn ($id) => (string) $id)->values()->all(),
                'content_name' => isset($group['label']) ? $group['label'] . ' subscription plans' : 'Subscription plans',
                'content_type' => 'product',
                'currency' => strtoupper((string) (settings('currency')->code ?? '')),
            ];
        @endphp
        <div class="plans-item {{ $loop->first ? 'active' : '' }}" data-meta-pixel-view-content='@json($metaPixelPlanViewPayload)'>
            <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 justify-content-center align-items-stretch g-3">
                @foreach ($group['plans'] as $plan)
                    @php
                        $yearlySaving = $plan->isYearly()
                            ? ($planSavings['by_plan_id'][(int) $plan->getKey()] ?? null)
                            : null;
                        $displayPrice = $yearlySaving['monthly_equivalent'] ?? $plan->price;
                        $formattedPrice = $plan->isFree() ? null : price($displayPrice);
                        $priceParts = $formattedPrice ? explode('.', $formattedPrice, 2) : [null, null];
                        $priceWhole = $priceParts[0] ?? null;
                        $priceCents = $priceParts[1] ?? '00';
                        $billingUnit = $plan->interval_unit;
                        $trialDays = $pricingTrials->get($plan->id, 0);
                        $billingPrice = preg_replace('/\.00$/', '', price($plan->price));
                        $billingAmount = $currencyIsLeading ? $currencySymbol . $billingPrice : $billingPrice . $currencySymbol;
                        $description = trim((string) $plan->short_description);
                        if ($plan->isDaily() && ($description === '' || strcasecmp(rtrim($description, '.'), 'Full access to all features, billed daily') === 0)) {
                            $description = 'Powerful trading automation with flexible daily billing.';
                        }
                        $exchangesByMarket = collect($plan->getAllowedExchangeDisplayItems())->groupBy('market_types');
                        $exchangeAccountsPerBot = $plan->maxExchangeTargetsPerBot();
                        $supportsMultiExchange = $exchangeAccountsPerBot > 1;

                        $formattedBotLimit = str_replace(
                            ['Unlimited Active Bots', ' Active Bots', ' Active Bot'],
                            ['Unlimited Active Trading Bots', ' Active Trading Bots', ' Active Trading Bot'],
                            $plan->getFormattedBotLimit()
                        );
                    @endphp
                    <div class="col">
                        <div class="plan-outer {{ $plan->isFeatured() ? 'has-popular-badge' : '' }}">
                            @if ($plan->isFeatured())
                                <span class="plan-popular-badge">Most Popular</span>
                            @endif
                            <div class="plan {{ $plan->isFeatured() ? 'pro is-featured' : '' }}">
                                <div class="plan-header">
                                    <div class="plan-title-row">
                                        <h3 class="pricing-plan-title">{{ $plan->name }}</h3>
                                        @if ($trialDays > 0)
                                            <span class="plan-trial-badge">
                                                <i class="fa-regular fa-clock" aria-hidden="true"></i>
                                                {{ $trialDays }}-day free trial
                                            </span>
                                        @endif
                                    </div>
                                    <p class="plan-subtitle">{{ $description ?: 'Trading automation with plan-based bot and exchange access.' }}</p>
                                </div>
                                <div class="plan-body">
                                    <div class="plan-price">
                                        <div class="plan-price-main">
                                            @if ($plan->isFree())
                                                <p class="mb-0 plan-price-free">{{ lang('Free', 'plans') }}</p>
                                            @else
                                                <p class="mb-0">
                                                    @if ($currencyIsLeading)
                                                        <span class="plan-price-currency">{{ $currencySymbol }}</span>
                                                    @endif
                                                    <span class="plan-price-amount">
                                                            <span class="plan-price-whole">{{ $priceWhole }}</span>@if ($priceCents !== '00')<span class="plan-price-cents">.{{ $priceCents }}</span>@endif
                                                    </span>
                                                    @unless ($currencyIsLeading)
                                                        <span class="plan-price-currency plan-price-currency-trailing">{{ $currencySymbol }}</span>
                                                    @endunless
                                                </p>
                                                <span class="plan-price-period">/ {{ $yearlySaving ? 'month' : $billingUnit }}</span>
                                            @endif
                                        </div>
                                        @unless ($plan->isFree())
                                            @if ($yearlySaving)
                                                <div
                                                    class="plan-yearly-summary"
                                                    role="group"
                                                    aria-label="Yearly billing summary"
                                                >
                                                    <span class="plan-yearly-charge">
                                                        Billed annually:
                                                        <strong>{{ priceSymbol($yearlySaving['annual_price']) }}/year</strong>
                                                    </span>
                                                    <span class="plan-yearly-saving">
                                                        <strong class="plan-yearly-percentage">Save {{ $yearlySaving['percentage'] }}%</strong>
                                                        <span aria-hidden="true">·</span>
                                                        <span class="plan-yearly-amount">You save {{ priceSymbol($yearlySaving['annual_savings']) }}/year</span>
                                                    </span>
                                                </div>
                                            @endif
                                        @endunless
                                    </div>

                                    <div class="plan-script-list-shell plan-feature-list-shell">
                                        <div class="plan-script-list-title">Plan includes</div>
                                        <ul class="plan-script-list plan-feature-list mb-0">
                                            @if (!$plan->advertisements)
                                                <li class="plan-script-item plan-feature-item">
                                                    <i class="fa fa-check-circle"></i>
                                                    <span class="plan-script-name">{{ lang('Ad-free experience', 'plans') }}</span>
                                                </li>
                                            @endif
                                            <li class="plan-script-item plan-feature-item">
                                                <i class="fa fa-check-circle"></i>
                                                <span class="plan-script-name">{{ $formattedBotLimit }}</span>
                                            </li>
                                            <li class="plan-script-item plan-feature-item">
                                                <i class="fa fa-check-circle"></i>
                                                <span class="plan-script-name">{{ $plan->getFormattedBotMarginLimit() }}</span>
                                            </li>
                                            @if ($supportsMultiExchange)
                                                <li class="plan-script-item plan-feature-item align-items-center">
                                                    <i class="fa fa-check-circle" aria-hidden="true"></i>
                                                    <span class="d-flex flex-grow-1 flex-wrap align-items-center justify-content-between gap-1">
                                                        <span class="fw-bold">Multi-Exchange Bots</span>
                                                        <span class="plan-exchange-limit">
                                                            Up to {{ $exchangeAccountsPerBot }} accounts per bot
                                                        </span>
                                                    </span>
                                                </li>
                                            @endif
                                            @if ($plan->allowsBotSharing())
                                                <li class="plan-script-item plan-feature-item">
                                                    <i class="fa fa-check-circle"></i>
                                                    <span class="plan-script-name">Share Bots with Users</span>
                                                    <span
                                                        class="ms-1"
                                                        role="img"
                                                        aria-label="Allows you to share selected trading bots with other {{ $settings->general->site_name ?? 'Tradeless' }} users."
                                                        title="Allows you to share selected trading bots with other {{ $settings->general->site_name ?? 'Tradeless' }} users."
                                                    >
                                                        <i class="fa fa-info-circle"></i>
                                                    </span>
                                                </li>
                                            @endif
                                            @if ($plan->custom_features)
                                                @foreach ($plan->custom_features as $customFeature)
                                                    <li class="plan-script-item plan-feature-item">
                                                        <i class="fa fa-check-circle"></i>
                                                        <span class="plan-script-name">{{ is_object($customFeature) ? $customFeature->name : $customFeature }}</span>
                                                    </li>
                                                @endforeach
                                            @endif
                                        </ul>
                                    </div>
                                    @unless ($supportsMultiExchange)
                                        <div class="plan-limitations">
                                            <i class="fa fa-info-circle" aria-hidden="true"></i>
                                            <div>
                                                <strong>Plan limitations</strong>
                                                <div>One exchange account per bot. Multi-exchange bots are unavailable.</div>
                                            </div>
                                        </div>
                                    @endunless
                                    <div class="plan-script-list-shell plan-exchange-access-shell">
                                        <div class="plan-exchange-heading">
                                            <div class="plan-script-list-title">Supported exchanges</div>
                                        </div>
                                        @if ($exchangesByMarket->isNotEmpty())
                                            @foreach (['spot' => 'Spot', 'futures' => 'Futures'] as $market => $label)
                                                @if ($exchanges = $exchangesByMarket->get($market))
                                                    <div class="plan-exchange-group">
                                                        <span class="plan-exchange-market">{{ $label }}</span>
                                                        <ul class="plan-exchange-list mb-0" aria-label="{{ $label }} exchanges">
                                                            @foreach ($exchanges as $exchange)
                                                                <li class="plan-exchange-item">
                                                                    <span class="plan-exchange-chip" aria-hidden="true">
                                                                        @if (!empty($exchange['logo_url']))
                                                                            <img src="{{ $exchange['logo_url'] }}" alt="">
                                                                        @else
                                                                            <span>{{ substr($exchange['label'], 0, 1) }}</span>
                                                                        @endif
                                                                    </span>
                                                                    <span class="plan-exchange-name">{{ $exchange['label'] }}</span>
                                                                </li>
                                                            @endforeach
                                                        </ul>
                                                    </div>
                                                @endif
                                            @endforeach
                                        @else
                                            <span class="plan-exchange-summary">No exchanges listed</span>
                                        @endif
                                    </div>
                                </div>
                                <div class="plan-footer">
                                    {!! planButton($plan, $trialDays) !!}
                                    @if ($trialDays > 0)
                                        <p class="plan-billing-note">
                                            @unless ($pricingUser) For eligible subscribers. @endunless
                                            Card required. {{ $billingAmount }} per {{ $billingUnit }} plus applicable tax after the trial unless you cancel before it ends.
                                        </p>
                                    @elseif (!$plan->isFree())
                                        <p class="plan-billing-note">Billed per {{ $billingUnit }}. Applicable taxes are shown at checkout.</p>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach
</div>
