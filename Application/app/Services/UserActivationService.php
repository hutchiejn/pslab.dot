<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\Script;
use App\Models\Subscription;
use App\Models\TradingviewUsername;
use App\Models\User;
use App\Models\UserPlanPinescriptAccess;
use Illuminate\Support\Collection;

class UserActivationService
{
    public function __construct(
        protected ScriptAccessService $scriptAccessService,
        protected AccountSubscriptionDisplayService $accountSubscriptionDisplayService
    ) {
    }

    public function getDashboardData(User $user, ?int $selectedUsernameId = null): array
    {
        $context = $this->buildUserContext($user);
        $plan = $context['plan'];
        $includedScripts = collect();

        if ($plan && !empty($context['plan_script_ids'])) {
            $includedScripts = Script::whereIn('id', $context['plan_script_ids'])
                ->enabled()
                ->with(['category', 'market'])
                ->orderBy('name')
                ->get();

            Script::withIncludedPlans($includedScripts);
        }

        $scriptStates = $includedScripts->map(function (Script $script) use ($user, $context) {
            return [
                'script' => $script,
                'action' => $this->getScriptAccessState($script, $user, $context),
            ];
        });

        $approvedScript = $scriptStates->first(function (array $scriptState) {
            return $scriptState['action']['state'] === 'open';
        });

        $primaryAction = $this->resolvePrimaryAction($context, $approvedScript);
        $subscriptionDisplay = $context['dashboard_subscription_display'];
        if (($subscriptionDisplay['state'] ?? null) === 'cancel-scheduled' && !empty($subscriptionDisplay['action'])) {
            $primaryAction = [
                'type' => data_get($subscriptionDisplay, 'action.type', 'link'),
                'method' => data_get($subscriptionDisplay, 'action.method', 'GET'),
                'label' => data_get($subscriptionDisplay, 'action.label'),
                'url' => data_get($subscriptionDisplay, 'action.url'),
                'icon' => data_get($subscriptionDisplay, 'action.icon', 'fa-solid fa-arrow-right'),
                'confirm' => data_get($subscriptionDisplay, 'action.confirm'),
            ];
        }
        $checklist = $this->buildChecklist($context, $includedScripts);
        $approvalTimeline = $this->buildApprovalTimeline($user, $context, $approvedScript, $selectedUsernameId);
        $subscriptionDisplay = $context['dashboard_subscription_display'];

        return [
            'has_active_subscription' => $context['has_active_subscription'],
            'plan' => $plan,
            'next_billing_date' => $context['next_billing_date'],
            'subscription_display' => $subscriptionDisplay,
            'is_manual_subscription' => $context['is_manual_subscription'] ?? false,
            'pending_feature_changes_notice' => $context['pending_feature_changes_notice'] ?? null,
            'can_add_username' => $context['has_active_subscription'] ? $user->canAddUsername() : false,
            'tradingview_usernames' => $context['usernames'],
            'username_summaries' => $context['username_summaries'],
            'username_details' => $this->buildUsernameChecklistItems($context['username_summaries']),
            'included_scripts' => $includedScripts,
            'included_script_states' => $scriptStates,
            'script_access_counts' => $context['script_access_counts'],
            'checklist' => $checklist,
            'primary_action' => $primaryAction,
            'approval_timeline' => $approvalTimeline,
            'first_alert' => [
                'is_ready' => !is_null($approvedScript),
                'script' => $approvedScript['script'] ?? null,
                'action' => $approvedScript['action'] ?? null,
                'steps' => [
                    'Open your approved script in TradingView.',
                    'Add it to your chart and confirm the settings match your plan.',
                    'Create an alert using "Once Per Bar Close" for cleaner signals.',
                    'Paste your webhook or alert message before saving the alert.',
                ],
            ],
        ];
    }

    public function buildApprovalTimeline(
        ?User $user,
        ?array $context = null,
        ?array $approvedScript = null,
        ?int $selectedUsernameId = null
    ): array
    {
        if (!$user) {
            return [
                'username' => null,
                'status_label' => 'Sign in',
                'status_badge_class' => 'badge-soft',
                'subtitle' => 'Log in to submit your TradingView username and start the review.',
                'steps' => [
                    $this->makeTimelineStep(
                        'Submit username',
                        'action',
                        null,
                        'Log in and add your TradingView username to begin.'
                    ),
                    $this->makeTimelineStep(
                        'In review',
                        'upcoming',
                        null,
                        'We verify access after your submission.'
                    ),
                    $this->makeTimelineStep(
                        'Final update',
                        'upcoming',
                        null,
                        'We\'ll notify you as soon as the review is complete.'
                    ),
                ],
                'next_action' => [
                    'label' => 'Sign in to continue',
                    'description' => 'Log in before submitting your TradingView username.',
                    'button_label' => 'Sign in',
                    'url' => route('login'),
                    'icon' => 'fa-solid fa-right-to-bracket',
                ],
                'note' => 'We notify you when your status changes.',
            ];
        }

        $context = $context ?? $this->buildUserContext($user);
        $selectedUsername = null;

        if ($selectedUsernameId) {
            $selectedUsername = $context['usernames']->firstWhere('id', (int) $selectedUsernameId);
        }

        $latestUsername = $selectedUsername ?? $context['usernames']->first();
        $status = $latestUsername ? (int) $latestUsername->status : null;

        $timeline = [
            'username' => $latestUsername?->username,
            'status_label' => $latestUsername?->status_label ?? 'Not submitted',
            'status_badge_class' => $this->mapTimelineStatusBadgeClass($status, $context['has_usernames'] ?? false),
            'subtitle' => 'Track your TradingView username approval progress.',
            'selected_id' => $latestUsername?->id,
            'usernames' => $context['usernames']->map(function (TradingviewUsername $username) {
                return [
                    'id' => $username->id,
                    'username' => $username->username,
                    'status_label' => $username->status_label,
                    'status_badge_class' => $this->mapTimelineStatusBadgeClass((int) $username->status, true),
                ];
            })->values()->all(),
            'steps' => [],
            'next_action' => null,
            'note' => 'We notify you when your status changes.',
        ];

        if (!$latestUsername) {
            $timeline['steps'] = [
                $this->makeTimelineStep(
                    'Submit username',
                    'action',
                    null,
                    'Add your TradingView username to start the review.'
                ),
                $this->makeTimelineStep(
                    'In review',
                    'upcoming',
                    null,
                    'We verify access once your username is submitted.'
                ),
                $this->makeTimelineStep(
                    'Final update',
                    'upcoming',
                    null,
                    'We\'ll notify you as soon as the review is complete.'
                ),
            ];
        } else {
            $submittedAt = $latestUsername->created_at;
            $decisionAt = $this->isDecisionStatus($status) ? $latestUsername->updated_at : null;

            $timeline['steps'][] = $this->makeTimelineStep(
                'Submitted',
                'complete',
                $submittedAt,
                'We received your TradingView username.'
            );

            if ($status === TradingviewUsername::STATUS_PENDING) {
                $timeline['steps'][] = $this->makeTimelineStep(
                    'In review',
                    'current',
                    $submittedAt,
                    'We are verifying access for your username.'
                );
            } else {
                $timeline['steps'][] = $this->makeTimelineStep(
                    $status === TradingviewUsername::STATUS_PARTIAL ? 'In review' : 'Reviewed',
                    'complete',
                    $decisionAt ?? $submittedAt,
                    $status === TradingviewUsername::STATUS_PARTIAL
                        ? 'Some decisions have been made on your access.'
                        : 'Review completed.'
                );
            }

            $timeline['steps'][] = $this->makeDecisionStep($status, $decisionAt);
        }

        $timeline['next_action'] = $this->resolveTimelineNextAction($context, $approvedScript, $status);

        return $timeline;
    }

    public function getScriptAccessState(Script $script, ?User $user = null, ?array $context = null): array
    {
        $publicAdditionalUrls = $this->publicTradingviewUrls($script);

        if (is_null($user)) {
            return $this->makeState(
                state: 'guest',
                label: 'Sign in to continue',
                description: 'Log in to connect your plan, TradingView username, and script access.',
                url: route('login'),
                icon: 'fa-solid fa-right-to-bracket',
                buttonClass: 'btn btn-purple ldp-btn-gradient btn-sm w-100',
                additionalUrls: $publicAdditionalUrls
            );
        }

        $context = $context ?? $this->buildUserContext($user);

        if (!$context['has_active_subscription']) {
            return $this->makeState(
                state: 'upgrade',
                label: 'Upgrade',
                description: 'Choose an active plan to unlock this script and request TradingView access.',
                url: route('pricing'),
                icon: 'fa-solid fa-rocket',
                buttonClass: 'btn btn-purple ldp-btn-gradient btn-sm w-100',
                additionalUrls: $publicAdditionalUrls
            );
        }

        if (!$this->planIncludesScript($context['plan'], $script, $context)) {
            return $this->makeState(
                state: 'upgrade',
                label: 'Upgrade',
                description: 'This script is not included in your current subscription plan.',
                url: route('pricing'),
                icon: 'fa-solid fa-arrow-trend-up',
                buttonClass: 'btn btn-purple ldp-btn-gradient btn-sm w-100',
                additionalUrls: $publicAdditionalUrls
            );
        }

        if (!$context['has_usernames']) {
            return $this->makeState(
                state: 'username',
                label: 'Add TradingView Username',
                description: 'Add your TradingView username first so we can submit your access request.',
                url: route('user.settings.access'),
                icon: 'fa-solid fa-user-pen',
                buttonClass: 'btn btn-outline-purple ldp-btn-gradient btn-sm w-100',
                additionalUrls: $publicAdditionalUrls
            );
        }

        $scriptAccessRecords = $context['access_records_by_script']->get((int) $script->id, collect());
        $hasGrantedAccess = $scriptAccessRecords->contains('status', UserPlanPinescriptAccess::STATUS_GRANTED);
        $hasPendingAccess = $scriptAccessRecords->contains('status', UserPlanPinescriptAccess::STATUS_PENDING);

        if ($hasGrantedAccess && ($script->tradingview_script_url || $script->chart_url)) {
            $typeLabel = strtolower($script->getTypeLabel());
            $buttonType = in_array($typeLabel, ['strategy', 'indicator'], true) ? ucfirst($typeLabel) : 'Script';

            return $this->makeState(
                state: 'open',
                label: "View {$buttonType} on TradingView",
                description: 'Your access is approved. Open the strategy/indicator page on TradingView.',
                url: tradingviewAffiliateUrl($script->tradingview_script_url ?: $script->chart_url),
                icon: 'fa-solid fa-chart-line',
                buttonClass: 'btn btn-outline-purple ldp-btn-gradient btn-sm w-100 mb-2',
                target: '_blank',
                rel: 'noopener noreferrer',
                badgeClass: 'badge-soft badge-ok',
                additionalUrls: $this->grantedTradingviewUrls($script)
            );
        }

        if ($hasGrantedAccess) {
            return $this->makeState(
                state: 'included',
                label: 'Included in your plan',
                description: 'Your access is approved. Review your access page if you need to manage usernames.',
                url: route('user.settings.access'),
                icon: 'fa-solid fa-circle-check',
                buttonClass: 'btn btn-outline-purple ldp-btn-gradient btn-sm w-100',
                badgeClass: 'badge-soft badge-ok',
                additionalUrls: $this->grantedTradingviewUrls($script)
            );
        }

        if ($hasPendingAccess || $context['has_pending_or_partial_username']) {
            return $this->makeState(
                state: 'pending',
                label: 'Pending Approval',
                description: 'We have your TradingView username and your access request is currently being reviewed.',
                url: route('user.settings.access'),
                icon: 'fa-regular fa-hourglass-half',
                buttonClass: 'btn btn-outline-light ldp-btn-gradient btn-sm w-100',
                badgeClass: 'badge-soft badge-warn',
                additionalUrls: $publicAdditionalUrls
            );
        }

        return $this->makeState(
            state: 'included',
            label: 'Included in your plan',
            description: 'This script is included in your plan. Review your TradingView access status to continue.',
            url: route('user.settings.access'),
            icon: 'fa-solid fa-layer-group',
            buttonClass: 'btn btn-outline-purple ldp-btn-gradient btn-sm w-100',
            badgeClass: 'badge-soft badge-ok',
            additionalUrls: $publicAdditionalUrls
        );
    }

    public function appendScriptAccessStates(iterable $scripts, ?User $user = null): void
    {
        $context = $user ? $this->buildUserContext($user) : null;

        foreach ($scripts as $script) {
            if (!$script instanceof Script) {
                continue;
            }

            $script->script_access_state = $this->getScriptAccessState($script, $user, $context);
        }
    }

    protected function buildUserContext(User $user): array
    {
        $user->loadMissing('subscription.plan');

        $accountSubscription = $this->accountSubscriptionDisplayService->buildForUser($user);
        $subscription = $accountSubscription['subscription'];
        $plan = $subscription && $subscription->isActive() ? $subscription->plan : null;
        $dashboardSubscriptionDisplay = $accountSubscription['display'];
        $rawPlanScriptIds = $subscription && $subscription->isActive()
            ? $subscription->getEffectivePlanFeatureIds('scripts')
            : (collect($plan->scripts ?? [])
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all());
        $planScriptIds = collect($rawPlanScriptIds)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $usernames = $user->tradingview_usernames()
            ->with('scriptAccess')
            ->orderByDesc('id')
            ->get();

        $usernameSummaries = $usernames->map(function (TradingviewUsername $username) {
            return [
                'username' => $username,
                'summary' => $this->scriptAccessService->getDisplayAccessSummary($username),
            ];
        });

        $accessRecords = empty($planScriptIds)
            ? collect()
            : UserPlanPinescriptAccess::where('user_id', $user->id)
                ->whereIn('script_id', $planScriptIds)
                ->get();

        return [
            'plan' => $plan,
            'plan_script_ids' => $planScriptIds,
            'has_active_subscription' => !is_null($plan),
            'has_expired_subscription' => (bool) ($subscription && $subscription->isExpired()),
            'has_overdue_subscription' => (bool) ($subscription && $subscription->isOverdue()),
            'is_manual_subscription' => $accountSubscription['is_manual_subscription'] ?? ($subscription && $subscription->isManualSubscription()),
            'pending_feature_changes_notice' => $accountSubscription['pending_feature_changes_notice'] ?? null,
            'dashboard_subscription_display' => $dashboardSubscriptionDisplay,
            'next_billing_date' => $dashboardSubscriptionDisplay['date'] ?? null,
            'usernames' => $usernames,
            'username_summaries' => $usernameSummaries,
            'has_usernames' => $usernames->isNotEmpty(),
            'has_pending_or_partial_username' => $usernames->contains(function (TradingviewUsername $username) {
                return $username->isPending() || $username->isPartial();
            }),
            'has_approved_username' => $usernames->contains(function (TradingviewUsername $username) {
                return $username->isApproved();
            }),
            'access_records_by_script' => $accessRecords->groupBy(function (UserPlanPinescriptAccess $access) {
                return (int) $access->script_id;
            }),
            'script_access_counts' => [
                'granted' => $accessRecords->where('status', UserPlanPinescriptAccess::STATUS_GRANTED)->count(),
                'pending' => $accessRecords->where('status', UserPlanPinescriptAccess::STATUS_PENDING)->count(),
                'declined' => $accessRecords->where('status', UserPlanPinescriptAccess::STATUS_DECLINED)->count(),
                'removed' => $accessRecords->where('status', UserPlanPinescriptAccess::STATUS_REMOVED)->count(),
                'total' => $accessRecords->count(),
            ],
        ];
    }

    protected function buildChecklist(array $context, Collection $includedScripts): array
    {
        $grantedCount = $context['script_access_counts']['granted'];
        $pendingCount = $context['script_access_counts']['pending'];
        $requestCount = $context['script_access_counts']['total'];
        $nextBillingDate = $context['next_billing_date'];

        return [
            [
                'title' => 'Subscription',
                'status' => $context['dashboard_subscription_display']['card_state'],
                'headline' => $context['dashboard_subscription_display']['headline'],
                'description' => $context['dashboard_subscription_display']['description'],
            ],
            [
                'title' => 'TradingView usernames',
                'status' => $context['has_usernames'] ? 'complete' : 'action',
                'headline' => $context['has_usernames']
                    ? $context['usernames']->count() . ' username' . ($context['usernames']->count() === 1 ? '' : 's') . ' linked'
                    : 'Not added yet',
                'description' => $context['has_usernames']
                    ? 'View every linked TradingView username and its current approval status in one place.'
                    : 'Add your TradingView username so we know where to grant script access.',
                'action' => $context['has_usernames']
                    ? [
                        'label' => 'View linked usernames',
                        'modal_id' => 'activationUsernamesModal',
                    ]
                    : null,
            ],
            [
                'title' => 'Access request',
                'status' => $context['has_usernames'] ? 'complete' : 'pending',
                'headline' => $requestCount > 0
                    ? $requestCount . ' script requests tracked'
                    : ($context['has_usernames'] ? 'Username saved' : 'Waiting for your username'),
                'description' => $context['has_usernames']
                    ? 'Requests are tied to your TradingView username and move into review automatically.'
                    : 'Once you add your username, your included scripts can move into review.',
            ],
            [
                'title' => 'Approval status',
                'status' => $grantedCount > 0 ? 'complete' : ($pendingCount > 0 || $context['has_pending_or_partial_username'] ? 'pending' : 'action'),
                'headline' => $grantedCount > 0
                    ? $grantedCount . ' script' . ($grantedCount === 1 ? '' : 's') . ' approved'
                    : ($pendingCount > 0 || $context['has_pending_or_partial_username'] ? 'Pending review' : 'No approvals yet'),
                'description' => $grantedCount > 0
                    ? 'At least one script is ready to open in TradingView.'
                    : ($pendingCount > 0 || $context['has_pending_or_partial_username']
                        ? 'Your TradingView access is being reviewed by the team.'
                        : 'Approval will appear here after your access review starts.'),
            ],
            [
                'title' => 'Included scripts',
                'status' => $includedScripts->isNotEmpty() ? 'complete' : 'pending',
                'headline' => $includedScripts->count() . ' script' . ($includedScripts->count() === 1 ? '' : 's'),
                'description' => $includedScripts->isNotEmpty()
                    ? 'These are the scripts currently included in your plan.'
                    : 'No enabled scripts are currently attached to your active plan.',
            ],
            [
                'title' => $context['α2']['date_label'] ?? 'Next billing date',
                'status' => $context['dashboard_subscription_display']['date'] ? 'complete' : 'pending',
                'headline' => $context['dashboard_subscription_display']['date']
                    ? dateFormat($context['dashboard_subscription_display']['date'])
                    : 'Not available',
                'description' => $context['dashboard_subscription_display']['date_description'],
            ],
        ];
    }

protected function resolvePrimaryAction(array $context, ?array $approvedScript = null): array
    {
        if (($context['dashboard_subscription_display']['state'] ?? null) === 'action-required') {
            return [
                'label' => 'Complete billing verification',
                'url' => route('user.settings.billing'),
                'icon' => 'fa-solid fa-shield-halved',
            ];
        }

        if (($context['dashboard_subscription_display']['state'] ?? null) === 'expired') {
            return [
                'label' => 'Restore billing',
                'url' => route('user.settings.billing'),
                'icon' => 'fa-solid fa-credit-card',
            ];
        }

        if (($context['dashboard_subscription_display']['state'] ?? null) === 'overdue') {
            return [
                'label' => 'Open billing',
                'url' => route('user.settings.billing'),
                'icon' => 'fa-solid fa-credit-card',
            ];
        }

        if (($context['dashboard_subscription_display']['reason'] ?? null) === 'cancelled') {
            return [
                'label' => 'Resubscribe',
                'url' => route('user.settings.subscription.manage-billing', ['return_to' => 'dashboard']),
                'icon' => 'fa-solid fa-rocket',
            ];
        }

        if (!$context['has_active_subscription']) {
            return [
                'label' => 'View pricing',
                'url' => route('pricing'),
                'icon' => 'fa-solid fa-rocket',
            ];
        }

        if (!$context['has_usernames']) {
            return [
                'label' => 'Add TradingView username',
                'url' => route('user.settings.access'),
                'icon' => 'fa-solid fa-user-pen',
            ];
        }

        if (!is_null($approvedScript)) {
            return [
                'label' => 'My Access',
                'url' => route('user.settings.access'),
                'icon' => 'fa-solid fa-shield-halved',
            ];
        }

        return [
            'label' => 'Review access status',
            'url' => route('user.settings.access'),
            'icon' => 'fa-solid fa-eye',
        ];
    }

    protected function buildUsernameChecklistItems(Collection $usernameSummaries): array
    {
        return $usernameSummaries
            ->map(function (array $item) {
                /** @var TradingviewUsername $username */
                $username = $item['username'];

                return [
                    'name' => $username->username,
                    'status_label' => $username->status_label,
                    'status_tone' => match (true) {
                        $username->isApproved() => 'complete',
                        $username->isPending(), $username->isPartial() => 'pending',
                        $username->isExpired() => 'danger',
                        $username->isDeclined() => 'danger',
                        default => 'muted',
                    },
                    'requested_at' => $username->created_at,
                    'summary' => $this->formatUsernameAccessSummary($item['summary'] ?? []),
                ];
            })
            ->values()
            ->all();
    }

    protected function formatUsernameAccessSummary(array $summary): ?string
    {
        $segments = [];

        if (!empty($summary['granted'])) {
            $segments[] = $summary['granted'] . ' approved';
        }

        if (!empty($summary['pending'])) {
            $segments[] = $summary['pending'] . ' pending';
        }

        if (!empty($summary['declined'])) {
            $segments[] = $summary['declined'] . ' declined';
        }

        if (!empty($summary['removed'])) {
            $segments[] = $summary['removed'] . ' removed';
        }

        return empty($segments) ? null : implode(' • ', $segments);
    }

    protected function planIncludesScript(?Plan $plan, Script $script, ?array $context = null): bool
    {
        if (is_null($plan)) {
            return false;
        }

        if (!empty($context['plan_script_ids'])) {
            return in_array((int) $script->id, $context['plan_script_ids'], true);
        }

        return collect($plan->scripts ?? [])
            ->contains(fn ($scriptId) => (int) $scriptId === (int) $script->id);
    }

    protected function publicTradingviewUrls(Script $script): array
    {
        return [
            'tradingview_script_url' => tradingviewAffiliateUrl($script->tradingview_script_url),
            'chart_url' => tradingviewAffiliateUrl($script->chart_url),
        ];
    }

    protected function grantedTradingviewUrls(Script $script): array
    {
        return $this->publicTradingviewUrls($script);
    }

    protected function makeTimelineStep(string $title, string $state, $timestamp, string $description): array
    {
        return [
            'title' => $title,
            'state' => $state,
            'state_label' => $this->timelineStateLabel($state),
            'badge_class' => $this->timelineStateBadgeClass($state),
            'timestamp' => $timestamp,
            'description' => $description,
        ];
    }

    protected function makeDecisionStep(?int $status, $timestamp): array
    {
        return match ($status) {
            TradingviewUsername::STATUS_APPROVED => $this->makeTimelineStep(
                'Approved',
                'complete',
                $timestamp,
                'Access approved. Open your scripts in TradingView.'
            ),
            TradingviewUsername::STATUS_DECLINED => $this->makeTimelineStep(
                'Declined',
                'action',
                $timestamp,
                'Update your username and resubmit for review.'
            ),
            TradingviewUsername::STATUS_PARTIAL => $this->makeTimelineStep(
                'Partially approved',
                'current',
                $timestamp,
                'Some scripts approved. Review access details.'
            ),
            TradingviewUsername::STATUS_REMOVED => $this->makeTimelineStep(
                'Access removed',
                'action',
                $timestamp,
                'Access was removed. Contact support or resubmit.'
            ),
            TradingviewUsername::STATUS_EXPIRED => $this->makeTimelineStep(
                'Access expired',
                'action',
                $timestamp,
                'Billing expired and TradingView access is currently disabled until the subscription is restored.'
            ),
            default => $this->makeTimelineStep(
                'Final update',
                'upcoming',
                null,
                'We\'ll notify you as soon as the review is complete.'
            ),
        };
    }

    protected function isDecisionStatus(?int $status): bool
    {
        return in_array($status, [
            TradingviewUsername::STATUS_APPROVED,
            TradingviewUsername::STATUS_DECLINED,
            TradingviewUsername::STATUS_PARTIAL,
            TradingviewUsername::STATUS_REMOVED,
            TradingviewUsername::STATUS_EXPIRED,
        ], true);
    }

    protected function timelineStateLabel(string $state): string
    {
        return match ($state) {
            'complete' => 'Complete',
            'current' => 'In progress',
            'action' => 'Action needed',
            default => 'Waiting',
        };
    }

    protected function timelineStateBadgeClass(string $state): string
    {
        return match ($state) {
            'complete' => 'badge-soft badge-ok',
            'current', 'action' => 'badge-soft badge-warn',
            default => 'badge-soft',
        };
    }

    protected function mapTimelineStatusBadgeClass(?int $status, bool $hasUsername): string
    {
        if (!$hasUsername) {
            return 'badge-soft';
        }

        return match ($status) {
            TradingviewUsername::STATUS_APPROVED => 'badge-soft badge-ok',
            TradingviewUsername::STATUS_PENDING, TradingviewUsername::STATUS_PARTIAL => 'badge-soft badge-warn',
            TradingviewUsername::STATUS_DECLINED, TradingviewUsername::STATUS_REMOVED => 'badge-soft badge-warn',
            TradingviewUsername::STATUS_EXPIRED => 'badge-soft badge-danger',
            default => 'badge-soft',
        };
    }

    protected function resolveTimelineNextAction(array $context, ?array $approvedScript, ?int $status): array
    {
        if (!$context['has_active_subscription']) {
            return [
                'label' => 'Subscription needed',
                'description' => 'Choose a plan before submitting your TradingView username.',
                'button_label' => 'View pricing',
                'url' => route('pricing'),
                'icon' => 'fa-solid fa-rocket',
            ];
        }

        if (!$context['has_usernames']) {
            return [
                'label' => 'Submit your TradingView username',
                'description' => 'Add your TradingView username to begin the approval review.',
                'button_label' => 'Add username',
                'url' => route('user.settings.access'),
                'icon' => 'fa-solid fa-user-pen',
            ];
        }

        if ($status === TradingviewUsername::STATUS_PENDING) {
            return [
                'label' => 'Review in progress',
                'description' => 'No action needed. We will notify you when your status changes.',
            ];
        }

        if ($status === TradingviewUsername::STATUS_APPROVED) {
            if ($approvedScript) {
                return [
                    'label' => 'Access approved',
                    'description' => 'Open your approved script in TradingView to continue.',
                    'button_label' => $approvedScript['action']['label'] ?? 'Open in TradingView',
                    'url' => $approvedScript['action']['url'] ?? route('user.settings.access'),
                    'icon' => $approvedScript['action']['icon'] ?? 'fa-solid fa-chart-line',
                    'target' => $approvedScript['action']['target'] ?? null,
                    'rel' => $approvedScript['action']['rel'] ?? null,
                ];
            }

            return [
                'label' => 'Access approved',
                'description' => 'Review your access details and open scripts in TradingView.',
                'button_label' => 'Review access',
                'url' => route('user.settings.access'),
                'icon' => 'fa-solid fa-eye',
            ];
        }

        if ($status === TradingviewUsername::STATUS_DECLINED) {
            return [
                'label' => 'Action required',
                'description' => 'Update your TradingView username and resubmit for review.',
                'button_label' => 'Update username',
                'url' => route('user.settings.access'),
                'icon' => 'fa-solid fa-user-pen',
            ];
        }

        if ($status === TradingviewUsername::STATUS_PARTIAL) {
            return [
                'label' => 'Review partial access',
                'description' => 'Some scripts are approved. Review details to see what is available.',
                'button_label' => 'Review access',
                'url' => route('user.settings.access'),
                'icon' => 'fa-solid fa-eye',
            ];
        }

        if ($status === TradingviewUsername::STATUS_REMOVED) {
            return [
                'label' => 'Access removed',
                'description' => 'Contact support or resubmit your username to regain access.',
                'button_label' => 'Manage access',
                'url' => route('user.settings.access'),
                'icon' => 'fa-solid fa-user-pen',
            ];
        }

        if ($status === TradingviewUsername::STATUS_EXPIRED) {
            return [
                'label' => 'Subscription expired',
                'description' => 'Restore billing to reactivate TradingView access for this username.',
                'button_label' => 'Open billing',
                'url' => route('user.settings.billing'),
                'icon' => 'fa-solid fa-credit-card',
            ];
        }

        return [
            'label' => 'Check access status',
            'description' => 'Review your TradingView username status.',
            'button_label' => 'Review access',
            'url' => route('user.settings.access'),
            'icon' => 'fa-solid fa-eye',
        ];
    }

    protected function buildDashboardSubscriptionDisplay(?Subscription $subscription, ?Plan $plan): array
    {
        if (!$subscription) {
            return [
                'state' => 'no-plan',
                'reason' => 'missing',
                'headline' => 'No active plan',
                'description' => 'Choose a subscription plan first to unlock scripts and TradingView review.',
                'badge_label' => 'Action needed',
                'badge_class' => 'badge-soft badge-warn',
                'card_class' => 'acx-stat-card-warn',
                'card_state' => 'action',
                'date' => null,
                'date_description' => 'Activate a plan to set your next billing schedule.',
            ];
        }

        if ($subscription->isCancelScheduled()) {
            return [
                'state' => 'no-plan',
                'reason' => 'cancelled',
                'headline' => $plan?->name ?? 'No active plan',
                'description' => 'Auto-renew is off for this subscription, but your current plan stays active until the access end date shown below.',
                'badge_label' => 'Action needed',
                'badge_class' => 'badge-soft badge-warn',
                'card_class' => 'acx-stat-card-warn',
                'card_state' => 'action',
                'date' => $subscription->getEffectiveAccessEndDate(),
                'date_label' => 'Access ends on',
                'date_status' => 'action',
                'date_description' => 'There is no future renewal scheduled because recurring billing has been cancelled. Resubscribe to keep access going after this date.',
            ];
        }

        if ($subscription->isPaymentActionRequired()) {
            return [
                'state' => 'action-required',
                'reason' => 'payment_action_required',
                'headline' => 'Action required',
                'description' => 'Stripe needs additional card authentication before the latest invoice can be collected.',
                'badge_label' => 'Action required',
                'badge_class' => 'badge-soft badge-warn',
                'card_class' => 'acx-stat-card-warn',
                'card_state' => 'action',
                'date' => $subscription->getEffectiveAccessEndDate(),
                'date_description' => 'Complete the manual verification before this date to keep access uninterrupted.',
            ];
        }

        if ($subscription->isExpired()) {
            return [
                'state' => 'expired',
                'reason' => 'expired',
                'headline' => 'Expired',
                'description' => data_get($subscription, 'billing_action_required_at')
                    ? 'Billing grace ended and Stripe still needs additional card authentication before access can be restored.'
                    : 'Billing grace ended and TradingView access is currently paused until billing is restored.',
                'badge_label' => 'Expired',
                'badge_class' => 'badge-soft badge-warn',
                'card_class' => 'acx-stat-card-warn',
                'card_state' => 'action',
                'date' => $subscription->getEffectiveAccessEndDate(),
                'date_description' => 'Restore billing to reactivate TradingView access for this account.',
            ];
        }

        if ($subscription->isBillingRecoveryRequired()) {
            return [
                'state' => 'overdue',
                'reason' => 'payment_issue',
                'headline' => 'Overdue',
                'description' => 'Your payment method was declined or needs more funds. Update billing before access expires.',
                'badge_label' => 'Overdue',
                'badge_class' => 'badge-soft badge-warn',
                'card_class' => 'acx-stat-card-warn',
                'card_state' => 'action',
                'date' => $subscription->getEffectiveAccessEndDate(),
                'date_description' => 'Resolve billing before this date to avoid losing TradingView access.',
            ];
        }

        if ($plan && $subscription->isActive()) {
            return [
                'state' => 'active',
                'reason' => 'active',
                'headline' => $plan->name,
                'description' => 'Your subscription is active and ready for TradingView access.',
                'badge_label' => 'Complete',
                'badge_class' => 'badge-soft badge-ok',
                'card_class' => 'acx-stat-card-ok',
                'card_state' => 'complete',
                'date' => $subscription->expiry_at,
                'date_description' => 'Keep an eye on your renewal date so access stays uninterrupted.',
            ];
        }

        return [
            'state' => 'no-plan',
            'reason' => 'inactive',
            'headline' => 'No active plan',
            'description' => 'Choose a subscription plan first to unlock scripts and TradingView review.',
            'badge_label' => 'Action needed',
            'badge_class' => 'badge-soft badge-warn',
            'card_class' => 'acx-stat-card-warn',
            'card_state' => 'action',
            'date' => null,
            'date_description' => 'Activate a plan to set your next billing schedule.',
        ];
    }

    protected function makeState(
        string $state,
        string $label,
        string $description,
        string $url,
        string $icon,
        string $buttonClass,
        ?string $target = null,
        ?string $rel = null,
        string $badgeClass = 'badge-soft',
        array $additionalUrls = []
    ): array {
        return [
            'state' => $state,
            'label' => $label,
            'description' => $description,
            'url' => $url,
            'icon' => $icon,
            'button_class' => $buttonClass,
            'target' => $target,
            'rel' => $rel,
            'badge_class' => $badgeClass,
            'additional_urls' => $additionalUrls,
        ];
    }
}
