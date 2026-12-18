@extends('user.layouts.app')
@section('title', lang('Dashboard', 'dashboard'))
@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/extra/css/dashboard-trading.css') }}?v={{ filemtime(public_path('assets/extra/css/dashboard-trading.css')) }}">
@endpush
@section('content')
    @include('user.gallery.partials.activation-dashboard')
    @if (!empty($affiliatePromotion))
        @include('user.gallery.partials.affiliate-promotion')
    @endif

    {{ $generatedImages->links() }}
    <x-modal id="editImageModal" :showCloseButton="false" bodyClass="">
        <form action="#" method="POST">
            @csrf
            <div class="mb-3 text-center">
                <img src="" width="256" height="256" class="rounded-3">
            </div>
            <div class="mb-3">
                <label class="form-label">{{ lang('visibility', 'home page') }}</label>
                <select name="visibility" class="form-select form-select-md w-100" required>
                    <option value="1">
                        {{ lang('Public', 'home page') }}</option>
                    <option value="0">
                        {{ lang('Private', 'home page') }}</option>
                </select>
            </div>
            <div class="d-flex justify-content-between">
                <button type="submit"
                    class="btn btn-primary ldp-btn-gradient btn-md w-100 me-2" data-processing-submit data-processing-text="Processing...">{{ lang('Save changes', 'account') }}</button>
                <button type="button" class="btn btn-secondary btn-md w-100 ms-2"
                    data-bs-dismiss="modal">{{ lang('Close') }}</button>
            </div>
        </form>
    </x-modal>
    @push('scripts_libs')
        <script src="{{ asset('assets/vendor/libs/jquery/jquery.lazy.min.js') }}"></script>
        <script src="{{ asset('assets/vendor/libs/chartjs/chart.min.js') }}"></script>
        {{-- User bundle includes: access-management.js --}}
        @vite('resources/js/user.js')
    @endpush
@endsection

