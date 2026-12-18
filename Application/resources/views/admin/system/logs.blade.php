@extends('admin.layouts.application')
@section('title', admin_lang('Application Logs'))
@section('container', 'container-fluid')

@php
    $selectedMetadata = collect($files)->firstWhere('name', $selectedFile);
    $formatBytes = static function (int $bytes): string {
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 2) . ' GB';
        }

        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1) . ' MB';
        }

        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1) . ' KB';
        }

        return $bytes . ' B';
    };
@endphp

@section('content')
    <div class="log-viewer">
        <section class="log-viewer__masthead" aria-labelledby="log-viewer-title">
            <div>
                <p class="log-viewer__kicker">{{ admin_lang('Production diagnostics') }}</p>
                <h1 id="log-viewer-title">{{ admin_lang('Application Logs') }}</h1>
                <p>{{ admin_lang('Inspect Laravel and worker logs without enabling application debug mode.') }}</p>
            </div>
            @if ($selectedFile)
                <div class="log-viewer__actions">
                    <a class="btn btn-outline-secondary"
                        href="{{ route('admin.system.logs.download', ['file' => $selectedFile]) }}">
                        <i class="fas fa-download me-2" aria-hidden="true"></i>{{ admin_lang('Download') }}
                    </a>
                    <form method="POST" action="{{ route('admin.system.logs.clear') }}" data-clear-log
                        data-confirm-message="{{ admin_lang('Clear this log file? This cannot be undone.') }}">
                        @csrf
                        <input type="hidden" name="file" value="{{ $selectedFile }}">
                        <button type="submit" class="btn btn-outline-danger">
                            <i class="fas fa-trash-alt me-2" aria-hidden="true"></i>{{ admin_lang('Clear log') }}
                        </button>
                    </form>
                </div>
            @endif
        </section>

        @if ($selectedMetadata)
            <div class="log-file-strip" aria-label="{{ admin_lang('Selected log details') }}">
                <span><i class="far fa-file-alt" aria-hidden="true"></i><strong>{{ $selectedMetadata['name'] }}</strong></span>
                <span>{{ $formatBytes($selectedMetadata['size']) }}</span>
                <span>{{ admin_lang('Updated') }} {{ date('Y-m-d H:i:s', $selectedMetadata['modified_at']) }}</span>
                <span>{{ admin_lang('Newest entries first') }}</span>
            </div>
        @endif

        @if ($readError)
            <div class="alert alert-danger" role="alert">
                <i class="fas fa-exclamation-triangle me-2" aria-hidden="true"></i>{{ $readError }}
            </div>
        @endif

        <form class="log-filters" method="GET" action="{{ route('admin.system.logs.index') }}"
            data-log-filter-form>
            <div class="log-filter log-filter--file">
                <label for="log-file">{{ admin_lang('Log file') }}</label>
                <select id="log-file" name="file" class="form-select" data-auto-submit>
                    @forelse ($files as $file)
                        <option value="{{ $file['name'] }}" @selected($selectedFile === $file['name'])>
                            {{ $file['name'] }} ({{ $formatBytes($file['size']) }})
                        </option>
                    @empty
                        <option value="">{{ admin_lang('No log files found') }}</option>
                    @endforelse
                </select>
            </div>
            <div class="log-filter log-filter--search">
                <label for="log-query">{{ admin_lang('Search message and context') }}</label>
                <div class="log-search-control">
                    <i class="fas fa-search" aria-hidden="true"></i>
                    <input id="log-query" name="q" type="search" class="form-control"
                        value="{{ request('q') }}" maxlength="200"
                        placeholder="{{ admin_lang('Exception, request ID, bot ID...') }}"
                        autocomplete="off" data-log-search>
                </div>
            </div>
            <div class="log-filter">
                <label for="log-level">{{ admin_lang('Level') }}</label>
                <select id="log-level" name="level" class="form-select" data-auto-submit>
                    <option value="">{{ admin_lang('All levels') }}</option>
                    @foreach ($levels as $level)
                        <option value="{{ $level }}" @selected(request('level') === $level)>{{ $level }}</option>
                    @endforeach
                </select>
            </div>
            <div class="log-filter">
                <label for="log-environment">{{ admin_lang('Environment') }}</label>
                <input id="log-environment" name="environment" class="form-control"
                    value="{{ request('environment') }}" maxlength="50" placeholder="production">
            </div>
            <div class="log-filter">
                <label for="log-from">{{ admin_lang('From') }}</label>
                <input id="log-from" name="from" type="date" class="form-control" value="{{ request('from') }}">
            </div>
            <div class="log-filter">
                <label for="log-to">{{ admin_lang('To') }}</label>
                <input id="log-to" name="to" type="date" class="form-control" value="{{ request('to') }}">
            </div>
            <div class="log-filter">
                <label for="log-per-page">{{ admin_lang('Results') }}</label>
                <select id="log-per-page" name="per_page" class="form-select" data-auto-submit>
                    @foreach ([25, 50, 100] as $amount)
                        <option value="{{ $amount }}" @selected((int) request('per_page', 50) === $amount)>{{ $amount }}</option>
                    @endforeach
                </select>
            </div>
            <div class="log-filters__buttons">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-filter me-2" aria-hidden="true"></i>{{ admin_lang('Apply') }}
                </button>
                <a href="{{ route('admin.system.logs.index', ['file' => $selectedFile]) }}" class="btn btn-light">
                    {{ admin_lang('Reset') }}
                </a>
            </div>
        </form>

        <div class="log-results-bar">
            <div>
                <strong>{{ count($entries) }}</strong> {{ admin_lang('matching entries') }}
                <span>{{ admin_lang('Scanned') }} {{ $formatBytes($bytesScanned) }}</span>
            </div>
            @if ($scanLimitReached)
                <p><i class="fas fa-info-circle" aria-hidden="true"></i>
                    {{ admin_lang('Search paused at the safe scan limit. Continue to older results to search deeper.') }}
                </p>
            @endif
        </div>

        <section class="log-stream" aria-live="polite">
            @forelse ($entries as $entry)
                @php
                    $messageParts = explode("\n", $entry['message'], 2);
                    $preview = $messageParts[0] !== '' ? $messageParts[0] : admin_lang('Empty log message');
                @endphp
                <details class="log-entry log-entry--{{ strtolower($entry['level']) }}">
                    <summary>
                        <span class="log-level">{{ $entry['level'] }}</span>
                        <time>{{ $entry['timestamp'] ?? admin_lang('No timestamp') }}</time>
                        <span class="log-environment">{{ $entry['environment'] }}</span>
                        <span class="log-preview">{{ $preview }}</span>
                        <i class="fas fa-chevron-down log-entry__chevron" aria-hidden="true"></i>
                    </summary>
                    <div class="log-entry__body">
                        <button type="button" class="log-copy" data-copy-log>
                            <i class="far fa-copy" aria-hidden="true"></i><span>{{ admin_lang('Copy') }}</span>
                        </button>
                        <pre>{{ $entry['message'] }}</pre>
                    </div>
                </details>
            @empty
                <div class="log-empty">
                    <i class="far fa-folder-open" aria-hidden="true"></i>
                    <h2>{{ admin_lang('No matching log entries') }}</h2>
                    <p>{{ admin_lang('Adjust the filters, choose another file, or continue into older results.') }}</p>
                </div>
            @endforelse
        </section>

        @if ($selectedFile)
            <nav class="log-pagination" aria-label="{{ admin_lang('Log pagination') }}">
                @if (request()->filled('cursor'))
                    <a class="btn btn-light" href="{{ route('admin.system.logs.index', array_merge(request()->except('cursor'), ['file' => $selectedFile])) }}">
                        <i class="fas fa-angle-double-up me-2" aria-hidden="true"></i>{{ admin_lang('Back to newest') }}
                    </a>
                @endif
                @if ($nextCursor)
                    <a class="btn btn-dark" href="{{ route('admin.system.logs.index', array_merge(request()->except('cursor'), ['file' => $selectedFile, 'cursor' => $nextCursor])) }}">
                        {{ admin_lang('Older results') }}<i class="fas fa-arrow-right ms-2" aria-hidden="true"></i>
                    </a>
                @endif
            </nav>
        @endif
    </div>
@endsection

@push('scripts')
    <script>
        (() => {
            const form = document.querySelector('[data-log-filter-form]');
            if (!form) return;

            let searchTimer;
            const search = form.querySelector('[data-log-search]');
            search?.addEventListener('input', () => {
                window.clearTimeout(searchTimer);
                searchTimer = window.setTimeout(() => form.requestSubmit(), 450);
            });

            form.querySelectorAll('[data-auto-submit]').forEach((control) => {
                control.addEventListener('change', () => form.requestSubmit());
            });

            document.querySelectorAll('[data-clear-log]').forEach((clearForm) => {
                clearForm.addEventListener('submit', (event) => {
                    if (!window.confirm(clearForm.dataset.confirmMessage)) event.preventDefault();
                });
            });

            document.querySelectorAll('[data-copy-log]').forEach((button) => {
                button.addEventListener('click', async () => {
                    const text = button.closest('.log-entry__body')?.querySelector('pre')?.textContent || '';
                    if (!navigator.clipboard) return;

                    try {
                        await navigator.clipboard.writeText(text);
                    } catch (error) {
                        return;
                    }

                    const label = button.querySelector('span');
                    const original = label.textContent;
                    label.textContent = '{{ admin_lang('Copied') }}';
                    window.setTimeout(() => label.textContent = original, 1200);
                });
            });
        })();
    </script>
@endpush
