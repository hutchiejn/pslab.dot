<div id="bot-execution-rules" class="bot-execution-rules">
    <div class="bot-rule-grid">
        <div>
            <label class="form-label" for="botSavedTradingMode">Trading Mode</label>
            <input id="botSavedTradingMode" class="form-control form-control-sm" value="{{ ucfirst($bot->bot_type) }}" readonly>
        </div>
        <div>
            <label class="form-label" for="botSavedMarginMode">Margin Mode</label>
            <input id="botSavedMarginMode" class="form-control form-control-sm" value="{{ $isSpotBot ? 'Not applicable (Spot)' : ($hasReviewedMarginMode ? $marginModeLabel : 'Needs review') }}" readonly>
        </div>
    </div>
    @unless ($bot->is_child_bot)
        <p class="bot-rule-help">Change trading or margin mode in <a href="{{ route('user.bots.edit', $bot) }}">Edit Bot</a> using the existing position and exchange checks.</p>
    @endunless
    @if (!$isSpotBot && !$bot->is_child_bot)
    <form id="bot-entry-direction" method="POST" @if ($executionSettingsEditable) action="{{ route('user.bots.entry-direction.update', $bot) }}" @endif class="bot-rule-form">
        @csrf
        @method('PATCH')
        <label class="form-label" for="botEntryDirection">Entry Direction Allowed</label>
        <select id="botEntryDirection" name="entry_direction" class="form-select form-select-sm" aria-describedby="botEntryDirectionHelp" @disabled(!$executionSettingsEditable)>
            @foreach (\App\Models\Bot::ENTRY_DIRECTIONS as $value => $label)
                <option value="{{ $value }}" @selected(old('entry_direction', $bot->entry_direction ?? 'both') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <p id="botEntryDirectionHelp" class="bot-rule-help">Applies to new entry alerts. Existing positions can still close.</p>
        @error('entry_direction')<p class="text-danger small">{{ $message }}</p>@enderror
        @if ($executionSettingsEditable)
            <button type="submit" class="btn btn-primary btn-sm">Save Entry Direction</button>
        @endif
    </form>
    @else
    <div id="bot-entry-direction">
        <label class="form-label" for="botEntryDirection">Entry Direction Allowed</label>
        <input id="botEntryDirection" class="form-control form-control-sm" value="{{ $isSpotBot ? 'Long only (Spot)' : 'Managed by parent bot' }}" readonly>
    </div>
    @endif
    <div class="bot-rule-grid">
        <form id="bot-execution-end-date" method="POST" @if ($executionSettingsEditable) action="{{ route('user.bots.execution-end-date.update', $bot) }}" @endif class="bot-rule-form">
            @csrf
            @method('PATCH')
            <label class="form-label" for="botExecutionEndDate">Execution Cutoff Date</label>
            <input id="botExecutionEndDate" type="date" name="execution_end_date" class="form-control form-control-sm" value="{{ old('execution_end_date', $bot->execution_end_date) }}" aria-describedby="botExecutionEndDateHelp" @disabled(!$executionSettingsEditable)>
            @error('execution_end_date')<p class="text-danger small">{{ $message }}</p>@enderror
            @if ($executionSettingsEditable)
                <button type="submit" class="btn btn-primary btn-sm">Save Cutoff Date</button>
            @endif
        </form>
        <form id="bot-entry-execution-limit" method="POST" @if ($executionSettingsEditable) action="{{ route('user.bots.entry-execution-limit.update', $bot) }}" @endif class="bot-rule-form">
            @csrf
            @method('PATCH')
            <label class="form-label" for="botEntryExecutionLimit">Max Entry Limit</label>
            <input id="botEntryExecutionLimit" type="number" name="entry_execution_limit" min="1" max="1000000" step="1" class="form-control form-control-sm" value="{{ old('entry_execution_limit', $bot->entry_execution_limit) }}" placeholder="Unlimited" aria-describedby="botEntryExecutionLimitHelp" @disabled(!$executionSettingsEditable)>
            @error('entry_execution_limit')<p class="text-danger small">{{ $message }}</p>@enderror
            @if ($executionSettingsEditable)
                <button type="submit" class="btn btn-primary btn-sm">Save Entry Limit</button>
            @endif
        </form>
    </div>
    <div class="bot-rule-notes"><h6 class="bot-rule-heading">Cutoff &amp; limit details</h6>
        <p id="botExecutionEndDateHelp" class="bot-rule-help">Cutoff includes this date in {{ $bot->execution_end_timezone ?? $botTimezoneService->resolveForUser(authUser()) }}. Clear it to remove the cutoff.</p>
        <p id="botEntryExecutionLimitHelp" class="bot-rule-help">Counts one successful entry signal across all accounts. Clear for unlimited entries; the existing count is retained.</p>
    </div>
    @if ($bot->entry_execution_tracking_started_at)
        <p class="bot-rule-help">{{ $entryExecutionUsage['completed'] }} successful @if ($bot->entry_execution_limit !== null) / {{ $bot->entry_execution_limit }} @endif · {{ max(0, $entryExecutionUsage['occupied'] - $entryExecutionUsage['completed']) }} reserved</p>
    @endif
    @if ($executionCutoffRestriction ?? null)<p class="text-warning small">{{ $executionCutoffRestriction }}</p>@endif
    @if ($entryExecutionLimitRestriction ?? null)<p class="text-warning small">{{ $entryExecutionLimitRestriction }}</p>@endif
    @if (!$executionSettingsEditable)
        <p class="bot-rule-help mb-0">Execution settings are currently read-only.</p>
    @endif
</div>
