@extends('admin.layouts.application')

@section('title', admin_lang('Edit Public Bot'))

@section('content')
    <div class="mb-4">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">{{ admin_lang('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('admin.trading-bots.public') }}">{{ admin_lang('Public Marketplace') }}</a></li>
                <li class="breadcrumb-item active">{{ $bot->name }}</li>
            </ol>
        </nav>
    </div>

    <form action="{{ route('admin.trading-bots.public.update', $bot, false) }}" method="POST" enctype="multipart/form-data">
        @csrf

        <div class="row g-4">
            <div class="col-lg-8">
                <div class="card custom-card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">{{ admin_lang('Marketplace Details') }}</h5>
                    </div>
                    <div class="card-body">
                        @if ($errors->any())
                            <div class="alert alert-danger">
                                <ul class="mb-0">
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <div class="form-check form-switch mb-3">
                            <input type="checkbox" name="is_public" value="1" class="form-check-input" id="isPublic" {{ old('is_public', $bot->is_public) ? 'checked' : '' }}>
                            <label for="isPublic" class="form-check-label">{{ admin_lang('List this parent bot publicly') }}</label>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">{{ admin_lang('Public Title') }}</label>
                            <input type="text" name="public_title" class="form-control" value="{{ old('public_title', $bot->public_title ?: $bot->name) }}" maxlength="160">
                        </div>

                        <div class="mb-3">
                            <label class="form-label">{{ admin_lang('Public Slug') }}</label>
                            <input type="text" name="public_slug" class="form-control" value="{{ old('public_slug', $bot->public_slug) }}" placeholder="{{ admin_lang('Auto-generated if blank') }}" maxlength="180">
                        </div>

                        <div class="mb-3">
                            <label class="form-label">{{ admin_lang('Public Short Description') }}</label>
                            <textarea
                                name="public_short_description"
                                rows="3"
                                class="form-control"
                                maxlength="200"
                                placeholder="{{ admin_lang('Recommended: 50-160 characters for search and social previews') }}">{{ old('public_short_description', $bot->public_short_description) }}</textarea>
                            <small class="text-muted">
                                {{ admin_lang('Used for Marketplace cards, meta description, Open Graph and Twitter previews. The full Public Description is used as a fallback.') }}
                            </small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">{{ admin_lang('SEO Keywords') }}</label>
                            <input
                                type="text"
                                name="public_seo_keywords"
                                class="form-control"
                                value="{{ old('public_seo_keywords', $bot->public_seo_keywords) }}"
                                maxlength="500"
                                placeholder="{{ admin_lang('e.g. BTC trading bot, automated trading, copy trading') }}">
                            <small class="text-muted">
                                {{ admin_lang('Optional comma-separated phrases for the site keywords meta tag. Major search engines may ignore meta-keywords, so title, description and structured data remain the primary SEO signals.') }}
                            </small>
                        </div>

                        <div class="ckeditor-lg mb-4">
                            <label class="form-label">{{ admin_lang('Public Description') }}</label>
                            <textarea name="public_description" rows="10" class="form-control ckeditor">{{ old('public_description', $bot->public_description ?: $bot->description) }}</textarea>
                        </div>

                        <div class="card mb-4">
                            <div class="card-header">
                                <div class="d-flex flex-column flex-sm-row gap-2 justify-content-sm-between align-items-sm-center">
                                    <h5 class="mb-0">{{ admin_lang('Features') }}</h5>
                                    <button type="button" id="addScriptCustomFeature" class="btn btn-dark">
                                        <i class="fa fa-plus me-2"></i>{{ admin_lang('Add feature') }}
                                    </button>
                                </div>
                            </div>
                            <div class="card-body">
                                <div id="scriptFeaturesError" class="alert alert-danger d-none mb-2"></div>
                                <div id="scriptFeaturesWrap"
                                     class="d-grid gap-2"
                                     data-old='@json(old("features", $bot->public_features ?? []))'></div>

                                <template id="scriptFeatureRowTemplate">
                                    <div class="feature-row">
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="flex-grow-1 position-relative">
                                                <input type="text"
                                                       name="features[]"
                                                       class="form-control script-feature-name"
                                                       placeholder="{{ admin_lang('Feature name') }}"
                                                       autocomplete="off">
                                            </div>
                                            <button type="button"
                                                    class="btn btn-danger btn-sm feature-remove"
                                                    aria-label="{{ admin_lang('Remove feature') }}"
                                                    title="{{ admin_lang('Remove') }}">
                                                <i class="fa fa-trash"></i>
                                            </button>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>

                        {{-- Public Bot Plan Access --}}
                        @php
                            $publicAccessPlanIds = collect(
                                old('public_access_plan_ids', $bot->getPublicAccessPlanIds())
                            )
                                ->map(fn ($id) => (int) $id)
                                ->values()
                                ->all();

                            $publicAccessScope = old(
                                'public_access_scope',
                                $bot->isPublicAccessAvailableToAllPlans() ? 'all' : 'selected'
                            );
                        @endphp

                        <div class="mb-4 border rounded p-3">
                            <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-2">
                                <div>
                                    <label class="form-label fw-semibold mb-1">
                                        {{ admin_lang('Plan Access') }}
                                    </label>
                                    <p class="text-muted small mb-0">
                                        {{ admin_lang('Selected-plan Marketplace bots are visible and copyable only to users with an active selected plan.') }}
                                    </p>
                                </div>
                            </div>

                            <div class="form-check mb-2">
                                <input
                                    class="form-check-input"
                                    type="radio"
                                    name="public_access_scope"
                                    id="publicAccessAllPlans"
                                    value="all"
                                    @checked($publicAccessScope === 'all')>
                                <label class="form-check-label" for="publicAccessAllPlans">
                                    <strong>{{ admin_lang('All Plans') }}</strong>
                                    <span class="text-muted small d-block">
                                        {{ admin_lang('Every active subscription plan can view and copy this bot.') }}
                                    </span>
                                </label>
                            </div>

                            <div class="form-check mb-3">
                                <input
                                    class="form-check-input"
                                    type="radio"
                                    name="public_access_scope"
                                    id="publicAccessSelectedPlans"
                                    value="selected"
                                    @checked($publicAccessScope === 'selected')>
                                <label class="form-check-label" for="publicAccessSelectedPlans">
                                    <strong>{{ admin_lang('Selected Plans Only') }}</strong>
                                    <span class="text-muted small d-block">
                                        {{ admin_lang('Only the checked active plans below can view and copy this bot.') }}
                                    </span>
                                </label>
                            </div>

                            <div class="row g-2">
                                @forelse ($plans as $plan)
                                    <div class="col-md-6">
                                        <label class="border rounded p-2 d-flex align-items-start gap-2 w-100 h-100">
                                            <input
                                                type="checkbox"
                                                class="form-check-input mt-1"
                                                name="public_access_plan_ids[]"
                                                value="{{ $plan->id }}"
                                                @checked(in_array((int) $plan->id, $publicAccessPlanIds, true))>

                                            <span>
                                                <strong class="d-block">{{ $plan->name }}</strong>
                                                <small class="text-muted">
                                                    {{ $plan->interval_label }}
                                                    &middot;
                                                    {{ $plan->isFree() ? admin_lang('Free') : number_format((float) $plan->price, 2) }}
                                                </small>
                                            </span>
                                        </label>
                                    </div>
                                @empty
                                    <div class="col-12">
                                        <div class="alert alert-warning mb-0">
                                            {{ admin_lang('No subscription plans are currently configured.') }}
                                        </div>
                                    </div>
                                @endforelse
                            </div>

                            @error('public_access_plan_ids')
                                <div class="text-danger small mt-2">{{ $message }}</div>
                            @enderror
                        </div>
                        <div id="upload-files-box" class="mb-4">
                            <label class="form-label">{{ admin_lang('Files') }}</label>
                            <div class="uploaded-files mb-3">
                                @foreach ($uploadedFiles as $uploadedFile)
                                    <div class="uploaded-file uploaded-file-{{ $uploadedFile->id }}">
                                        <div class="uploaded-file-icon">
                                            @if ($uploadedFile->isImage())
                                                <img src="{{ $uploadedFile->getFileLink() }}" alt="{{ $uploadedFile->name }}" />
                                            @else
                                                <span class="vi vi-file" data-type="{{ $uploadedFile->extension }}"></span>
                                            @endif
                                        </div>
                                        <div class="uploaded-file-info">
                                            <h6 class="uploaded-file-name"><span class="success-mark"><i class="far fa-check-circle"></i></span>{{ $uploadedFile->getShortName() }}
                                                <small class="ms-1">({{ $uploadedFile->getSize() }})</small>
                                            </h6>
                                            <p class="uploaded-file-time">{{ $uploadedFile->created_at->diffforhumans() }}</p>
                                        </div>
                                        <button type="button" class="uploaded-file-remove" data-id="{{ $uploadedFile->id }}"
                                            data-delete-link="{{ route('admin.scripts.files.delete', [$uploadedFile->category_id, $uploadedFile->id]) }}">
                                            <i class="fa fa-trash-alt"></i>
                                        </button>
                                    </div>
                                @endforeach
                            </div>

                            @if ($categoryId)
                                <div id="dropzone-wrapper" class="dropzone-container">
                                    <div class="dropzone-box">
                                        <div class="dropzone-box-cont">
                                            <div class="dropzone-files">
                                                <div class="dropzone-files-container">
                                                    <div id="dropzone" class="dropzone"></div>
                                                </div>
                                                <div id="upload-previews">
                                                    <div class="dz-preview dz-file-preview">
                                                        <div class="dz-fileicon">
                                                            <img data-dz-thumbnail />
                                                            <span class="vi vi-file" data-dz-extension></span>
                                                        </div>
                                                        <div class="dz-preview-content">
                                                            <div class="dz-details">
                                                                <div class="dz-details-info">
                                                                    <div class="dz-filename">
                                                                        <div class="dz-success-mark"><span><i class="far fa-check-circle"></i></span></div>
                                                                        <div class="dz-error-mark"><span><i class="far fa-times-circle"></i></span></div>
                                                                        <span data-dz-name></span>
                                                                        <div class="dz-size ms-1"></div>
                                                                    </div>
                                                                    <div class="dz-upload-percentage"></div>
                                                                </div>
                                                                <a class="dz-remove" data-dz-remove><i class="fas fa-times fa-lg"></i></a>
                                                            </div>
                                                            <div class="dz-progress">
                                                                <span class="dz-upload" data-dz-uploadprogress></span>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="dropzone-wrapper">
                                        <div class="dropzone-drag" data-dz-click>
                                            <div class="dropzone-drag-inner">
                                                <div class="dropzone-drag-icon"><i class="fas fa-plus fa-lg"></i></div>
                                                <div>
                                                    <h6 class="dropzone-drag-title">{{ admin_lang('Drop files here to upload') }}</h6>
                                                    <p class="text-muted mb-0 small">{{ admin_lang('Drag and drop or click here to upload. JPG or PNG images use the same upload flow as scripts.') }}</p>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endif
                        </div>

                        <div class="mb-4">
                            <label class="form-label">{{ admin_lang('Preview Image') }}</label>
                            <select name="preview_image" class="form-select item-files-select">
                                <option value="">{{ admin_lang('Choose') }}</option>
                                @if ($bot->preview_image)
                                    <option value="current" selected>{{ admin_lang('Current File') }} ({{ basename($bot->preview_image) }})</option>
                                @endif
                                @foreach ($uploadedFiles as $uploadedFile)
                                    <option value="{{ $uploadedFile->id }}" @selected(old('preview_image') == $uploadedFile->id)>
                                        {{ $uploadedFile->getShortName() }}
                                    </option>
                                @endforeach
                            </select>
                            @if ($bot->getPreviewImageUrl())
                                <div class="mt-2">
                                    <img src="{{ $bot->getPreviewImageUrl() }}" alt="{{ $bot->public_title ?: $bot->name }}" class="img-thumbnail" style="max-height: 180px;">
                                    <div class="form-check mt-2">
                                        <input type="checkbox" name="remove_preview_image" value="1" class="form-check-input" id="removePreviewImage">
                                        <label for="removePreviewImage" class="form-check-label">{{ admin_lang('Remove preview image') }}</label>
                                    </div>
                                </div>
                            @endif
                        </div>

                        <div class="mb-0">
                            <label class="form-label">{{ admin_lang('Screenshots') }}</label>
                            <select name="screenshots[]" class="form-select item-files-select" multiple>
                                @if ($bot->hasScreenshots())
                                    @foreach ($bot->screenshots as $index => $screenshot)
                                        <option value="current_{{ $index }}" selected>{{ admin_lang('Current Screenshot') }} {{ $index + 1 }} ({{ basename($screenshot) }})</option>
                                    @endforeach
                                @endif
                                @foreach ($uploadedFiles as $uploadedFile)
                                    <option value="{{ $uploadedFile->id }}" @selected(old('screenshots') ? in_array($uploadedFile->id, old('screenshots')) : false)>
                                        {{ $uploadedFile->getShortName() }}
                                    </option>
                                @endforeach
                            </select>
                            @if ($bot->hasScreenshots())
                                <div class="row g-2 mt-2">
                                    @foreach ($bot->getScreenshotUrls() as $screenshot)
                                        <div class="col-6 col-md-4">
                                            <img src="{{ $screenshot }}" alt="{{ admin_lang('Bot screenshot') }}" class="img-thumbnail" style="height: 110px; width: 100%; object-fit: cover;">
                                        </div>
                                    @endforeach
                                </div>
                                <div class="form-check mt-2">
                                    <input type="checkbox" name="remove_screenshots" value="1" class="form-check-input" id="removeScreenshots">
                                    <label for="removeScreenshots" class="form-check-label">{{ admin_lang('Remove existing screenshots') }}</label>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card custom-card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">{{ admin_lang('Source Bot') }}</h5>
                    </div>
                    <div class="card-body">
                        <p class="mb-1"><strong>{{ $bot->name }}</strong></p>
                        <p class="text-muted small mb-3">{{ $bot->symbol }} &middot; {{ ucfirst($bot->bot_type) }}</p>
                        <p class="mb-1">{{ admin_lang('Owner') }}: {{ $bot->user?->email ?: '-' }}</p>
                        <p class="mb-1">{{ admin_lang('Exchange') }}: {{ $bot->exchangeApiKey?->exchange?->displayLabel() ?: '-' }}</p>
                        <p class="mb-0">{{ admin_lang('Status') }}: {{ $bot->status ? admin_lang('Enabled') : admin_lang('Disabled') }}</p>
                    </div>
                </div>

                <div class="mt-3 d-flex gap-2">
                    <button class="btn btn-primary">{{ admin_lang('Save') }}</button>
                    <a href="{{ route('admin.trading-bots.public') }}" class="btn btn-secondary">{{ admin_lang('Cancel') }}</a>
                </div>
            </div>
        </div>
    </form>

    <div class="row g-4 mt-1">
        <div class="col-lg-8">
            <div class="card custom-card">
                <div class="card-header">
                    <h5 class="card-title mb-0">{{ admin_lang('TradingView Historical Performance') }}</h5>
                </div>
                <div class="card-body">
                    <p class="text-muted small">
                        {{ admin_lang('Upload the TradingView Strategy Tester workbook for this bot. The importer reads the "List of trades" sheet, pairs Entry/Exit rows by Trade #, and uses the data only as historical public performance. Uploading another workbook replaces the previous TradingView history.') }}
                    </p>

                    @error('tradingview_history')
                        <div class="alert alert-danger">{{ $message }}</div>
                    @enderror

                    <form
                        action="{{ route('admin.trading-bots.public.tradingview-history.import', $bot) }}"
                        method="POST"
                        enctype="multipart/form-data">
                        @csrf

                        <div class="mb-3">
                            <label class="form-label">{{ admin_lang('TradingView workbook') }}</label>
                            <input
                                type="file"
                                name="tradingview_history"
                                class="form-control"
                                accept=".xlsx,.xls,.csv"
                                required>
                            <div class="form-text">
                                {{ admin_lang('Accepted: XLSX, XLS, CSV. Maximum 15 MB. The workbook symbol must match the bot symbol. Trades at or after the first real Tradeless position are excluded automatically. Historical money values are recalculated using the parent bot original margin and leverage, not the workbook account size.') }}
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-file-import me-1"></i>
                            {{ ($tradingViewHistory['count'] ?? 0) > 0
                                ? admin_lang('Replace TradingView History')
                                : admin_lang('Import TradingView History') }}
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card custom-card">
                <div class="card-header">
                    <h5 class="card-title mb-0">{{ admin_lang('Imported History') }}</h5>
                </div>
                <div class="card-body">
                    @if (($tradingViewHistory['count'] ?? 0) > 0)
                        <p class="mb-1">
                            <strong>{{ admin_lang('Trades') }}:</strong>
                            {{ $tradingViewHistory['count'] }}
                        </p>
                        <p class="mb-1">
                            <strong>{{ admin_lang('Range') }}:</strong><br>
                            {{ $tradingViewHistory['first_exit_at']?->format('M d, Y H:i') ?: '-' }}
                            &rarr;
                            {{ $tradingViewHistory['last_exit_at']?->format('M d, Y H:i') ?: '-' }}
                        </p>
                        <p class="mb-1">
                            <strong>{{ admin_lang('Source symbol') }}:</strong>
                            {{ $tradingViewHistory['source_symbol'] ?: '-' }}
                        </p>
                        <p class="mb-1 text-break">
                            <strong>{{ admin_lang('File') }}:</strong>
                            {{ $tradingViewHistory['source_file_name'] ?: '-' }}
                        </p>
                        <p class="text-muted small mb-3 text-break">
                            SHA-256:
                            {{ $tradingViewHistory['source_file_hash']
                                ? substr($tradingViewHistory['source_file_hash'], 0, 16) . '...'
                                : '-' }}
                        </p>

                        <form
                            action="{{ route('admin.trading-bots.public.tradingview-history.clear', $bot) }}"
                            method="POST"
                            onsubmit="return confirm('{{ admin_lang('Clear imported TradingView history and its synthetic copiers? Real Tradeless positions will not be deleted.') }}');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-outline-danger btn-sm">
                                <i class="fas fa-trash-alt me-1"></i>
                                {{ admin_lang('Clear Imported History') }}
                            </button>
                        </form>
                    @else
                        <p class="text-muted mb-0">
                            {{ admin_lang('No TradingView historical trades imported yet.') }}
                        </p>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4 mt-1">
        <div class="col-lg-8">
            <div class="card custom-card">
                <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <h5 class="card-title mb-0">{{ admin_lang('Synthetic Marketplace Copiers') }}</h5>
                    <button
                        type="button"
                        class="btn btn-outline-primary btn-sm"
                        data-bs-toggle="modal"
                        data-bs-target="#randomSyntheticCopiersModal"
                        @disabled($syntheticCopierAvailableStartCount < 1 || $syntheticCopierExchanges->isEmpty())>
                        <i class="fas fa-users me-1"></i>
                        {{ admin_lang('Generate Random Copiers') }}
                    </button>
                </div>
                <div class="card-body">
                    <p class="text-muted small">
                        {{ admin_lang('Add a Marketplace-only copier profile. It never creates a child bot or places orders. The copying date comes from the selected TradingView entry, and PNL is recalculated only from that trade onward using this margin and leverage.') }}
                    </p>

                    @if ($syntheticCopierStartTrades->isEmpty())
                        <div class="alert alert-warning mb-0">
                            {{ admin_lang('Import TradingView history before adding synthetic copiers.') }}
                        </div>
                    @elseif ($syntheticCopierExchanges->isEmpty())
                        <div class="alert alert-warning mb-0">
                            {{ admin_lang('No visible exchange is available for a synthetic copier.') }}
                        </div>
                    @else
                        <form
                            action="{{ route('admin.trading-bots.public.synthetic-copiers.store', $bot) }}"
                            method="POST">
                            @csrf

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="syntheticCopierFirstName" class="form-label">{{ admin_lang('First Name') }}</label>
                                    <input
                                        id="syntheticCopierFirstName"
                                        type="text"
                                        name="first_name"
                                        class="form-control @error('first_name') is-invalid @enderror"
                                        value="{{ old('first_name') }}"
                                        maxlength="100"
                                        required>
                                    @error('first_name')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="col-md-6">
                                    <label for="syntheticCopierEmail" class="form-label">{{ admin_lang('Email') }}</label>
                                    <input
                                        id="syntheticCopierEmail"
                                        type="email"
                                        name="email"
                                        class="form-control @error('email') is-invalid @enderror"
                                        value="{{ old('email') }}"
                                        placeholder="copier@example.com"
                                        maxlength="255"
                                        required>
                                    @error('email')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="col-md-6">
                                    <label for="syntheticCopierExchange" class="form-label">{{ admin_lang('Exchange') }}</label>
                                    <select
                                        id="syntheticCopierExchange"
                                        name="exchange_id"
                                        class="form-select @error('exchange_id') is-invalid @enderror"
                                        required>
                                        @foreach ($syntheticCopierExchanges as $exchange)
                                            <option
                                                value="{{ $exchange->id }}"
                                                @selected((int) old('exchange_id', $bot->exchangeApiKey?->exchange_id) === (int) $exchange->id)>
                                                {{ $exchange->displayLabel() }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('exchange_id')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="col-md-3">
                                    <label for="syntheticCopierMargin" class="form-label">{{ admin_lang('Initial Margin') }}</label>
                                    <div class="input-group">
                                        <input
                                            id="syntheticCopierMargin"
                                            type="number"
                                            name="initial_margin"
                                            class="form-control @error('initial_margin') is-invalid @enderror"
                                            value="{{ old('initial_margin', number_format((float) $bot->order_size / max(1, (int) $bot->leverage), 2, '.', '')) }}"
                                            min="0.01"
                                            step="0.01"
                                            required>
                                        <span class="input-group-text">USDT</span>
                                        @error('initial_margin')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>

                                <div class="col-md-3">
                                    <label for="syntheticCopierLeverage" class="form-label">{{ admin_lang('Leverage') }}</label>
                                    <div class="input-group">
                                        <input
                                            id="syntheticCopierLeverage"
                                            type="number"
                                            name="leverage"
                                            class="form-control @error('leverage') is-invalid @enderror"
                                            value="{{ old('leverage', max(1, (int) $bot->leverage)) }}"
                                            min="1"
                                            max="125"
                                            required>
                                        <span class="input-group-text">x</span>
                                        @error('leverage')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>

                                <div class="col-12">
                                    <label for="syntheticCopierStartTrade" class="form-label">{{ admin_lang('Start Copying At TradingView Trade') }}</label>
                                    <select
                                        id="syntheticCopierStartTrade"
                                        name="start_source_trade_number"
                                        class="form-select @error('start_source_trade_number') is-invalid @enderror"
                                        required>
                                        <option value="">{{ admin_lang('Select a distinct start trade') }}</option>
                                        @foreach ($syntheticCopierStartTrades as $trade)
                                            <option
                                                value="{{ $trade['source_trade_number'] }}"
                                                @selected((string) old('start_source_trade_number') === (string) $trade['source_trade_number'])>
                                                {{ admin_lang('Trade') }} #{{ $trade['source_trade_number'] }}
                                                &mdash; {{ $trade['entry_at']?->format('M d, Y H:i') ?: '-' }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <div class="form-text">
                                        {{ admin_lang('A copied trade is included only when its entry is at or after this selected entry. Start dates cannot be shared by two synthetic copiers.') }}
                                    </div>
                                    @error('start_source_trade_number')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary mt-3">
                                <i class="fas fa-user-plus me-1"></i>
                                {{ admin_lang('Add Synthetic Copier') }}
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card custom-card">
                <div class="card-header">
                    <h5 class="card-title mb-0">
                        {{ admin_lang('Configured Copiers') }}
                        <span class="badge bg-primary ms-1">{{ $syntheticCopiers->count() }}</span>
                    </h5>
                </div>
                <div class="card-body">
                    @forelse ($syntheticCopiers as $row)
                        @php($copier = $row['model'])
                        <div class="border rounded p-3 {{ !$loop->last ? 'mb-3' : '' }}">
                            <div class="d-flex justify-content-between gap-2">
                                <div>
                                    <strong>{{ $copier->first_name }}</strong>
                                    <small class="text-muted d-block">{{ $copier->email }}</small>
                                </div>
                                <form
                                    action="{{ route('admin.trading-bots.public.synthetic-copiers.destroy', [$bot, $copier]) }}"
                                    method="POST"
                                    onsubmit="return confirm('{{ admin_lang('Remove this synthetic Marketplace copier?') }}');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-outline-danger btn-sm" aria-label="{{ admin_lang('Remove synthetic copier') }}">
                                        <i class="fas fa-trash-alt"></i>
                                    </button>
                                </form>
                            </div>
                            <div class="small mt-2">
                                <span class="d-block">{{ $row['exchange_label'] }}</span>
                                <span class="d-block">
                                    {{ number_format((float) $copier->initial_margin, 2) }} USDT
                                    &middot; {{ $copier->leverage }}x
                                </span>
                                <span class="d-block">
                                    {{ admin_lang('Since') }} {{ $copier->started_at?->format('M d, Y H:i') ?: '-' }}
                                </span>
                                <strong class="d-block mt-1 {{ $row['total_copied_pnl'] >= 0 ? 'text-success' : 'text-danger' }}">
                                    {{ $row['total_copied_pnl'] > 0 ? '+' : '' }}{{ number_format((float) $row['total_copied_pnl'], 2) }} USDT PNL
                                </strong>
                            </div>
                        </div>
                    @empty
                        <p class="text-muted mb-0">{{ admin_lang('No synthetic copiers configured.') }}</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <div
        class="modal fade"
        id="randomSyntheticCopiersModal"
        tabindex="-1"
        aria-labelledby="randomSyntheticCopiersModalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form
                    action="{{ route('admin.trading-bots.public.synthetic-copiers.random', $bot) }}"
                    method="POST">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title" id="randomSyntheticCopiersModalLabel">
                            {{ admin_lang('Generate Random Synthetic Copiers') }}
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ admin_lang('Close') }}"></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted small">
                            {{ admin_lang('Creates sample Marketplace-only copier profiles with random names, branded email providers, visible exchanges, margins, leverage, and unused TradingView start dates. It never creates child bots or places orders.') }}
                        </p>

                        <label for="randomSyntheticCopierCount" class="form-label">
                            {{ admin_lang('Number of Copiers') }}
                        </label>
                        <input
                            id="randomSyntheticCopierCount"
                            type="number"
                            name="copier_count"
                            class="form-control @error('copier_count') is-invalid @enderror"
                            value="{{ old('copier_count', min(50, max(1, $syntheticCopierAvailableStartCount))) }}"
                            min="1"
                            max="{{ min(250, max(1, $syntheticCopierAvailableStartCount)) }}"
                            required>
                        @error('copier_count')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                        <div class="form-text">
                            {{ admin_lang('Unused distinct TradingView start dates available:') }}
                            <strong>{{ $syntheticCopierAvailableStartCount }}</strong>
                        </div>

                        <label for="randomSyntheticCopierStartYear" class="form-label mt-3">
                            {{ admin_lang('Start Year (Optional)') }}
                        </label>
                        <select
                            id="randomSyntheticCopierStartYear"
                            name="start_year"
                            class="form-select @error('start_year') is-invalid @enderror">
                            <option value="">{{ admin_lang('Random across all available years') }}</option>
                            @foreach ($syntheticCopierAvailableStartYearCounts as $year => $availableCount)
                                <option value="{{ $year }}" @selected((string) old('start_year') === (string) $year)>
                                    {{ $year }} ({{ $availableCount }} {{ admin_lang('available') }})
                                </option>
                            @endforeach
                        </select>
                        @error('start_year')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                        <div class="form-text">
                            {{ admin_lang('Choose a year to use only its imported TradingView start dates, or leave blank to randomize across all available years.') }}
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                            {{ admin_lang('Cancel') }}
                        </button>
                        <button
                            type="submit"
                            class="btn btn-primary"
                            @disabled($syntheticCopierAvailableStartCount < 1 || $syntheticCopierExchanges->isEmpty())>
                            <i class="fas fa-users me-1"></i>
                            {{ admin_lang('Generate Copiers') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- TradingView imported-history verification metrics --}}
    @include('admin.bots.partials.tradingview-import-performance', [
        'tradingViewPerformance' => $tradingViewPerformance,
    ])
    @if ($categoryId)
        @push('top_scripts')
            @include('admin.partials.dropzone-options')
            <script>
                "use strict";
                const uploadConfig = {!! json_encode([
                    'upload_url' => route('admin.scripts.upload', $categoryId),
                    'load_files_route' => route('admin.scripts.files.load', $categoryId),
                    'translates' => [
                        'format_bytes' => [admin_lang('B'), admin_lang('KB'), admin_lang('MB'), admin_lang('GB'), admin_lang('TB')],
                        'errors' => [
                            'file_duplicate' => admin_lang('You cannot attach the same file twice'),
                            'file_empty' => admin_lang('Empty files cannot be uploaded'),
                        ],
                    ],
                ]) !!};
            </script>
        @endpush
        @push('styles_libs')
            <link rel="stylesheet" href="{{ asset('assets/vendor/libs/vironeer/vironeer-icons.min.css') }}">
            <link rel="stylesheet" href="{{ asset('assets/vendor/libs/dropzone/dropzone.min.css') }}">
        @endpush
        @push('scripts_libs')
            <script src="{{ asset('assets/vendor/libs/dropzone/dropzone.min.js') }}"></script>
            <script src="{{ asset('assets/vendor/admin/js/script.js') }}"></script>
        @endpush
    @endif
    @include('admin.partials.ckeditor')
@endsection

@if ($errors->has('copier_count'))
    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const modalElement = document.getElementById('randomSyntheticCopiersModal');

                if (modalElement && window.bootstrap && window.bootstrap.Modal) {
                    window.bootstrap.Modal.getOrCreateInstance(modalElement).show();
                }
            });
        </script>
    @endpush
@endif
