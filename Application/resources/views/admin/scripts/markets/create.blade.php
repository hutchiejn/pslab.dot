@extends('admin.layouts.form')
@section('section', admin_lang('Script'))
@section('title', admin_lang('Create market'))
@section('container', 'container-max-lg')
@section('back', route('admin.scripts.markets.index'))
@section('content')
    <form id="vironeer-submited-form" action="{{ route('admin.scripts.markets.store') }}" method="POST">
        @csrf
        <div class="card p-2 mb-3">
            <div class="card-body">
                <div class="row">
                    <div class="col-lg-12">
                        <div class="mb-3">
                            <label class="form-label">{{ admin_lang('Market name') }} : <span
                                    class="red">*</span></label>
                            <input type="text" name="name" id="create_slug" class="form-control"
                                value="{{ old('name') }}" required autofocus />
                        </div>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">{{ admin_lang('Slug') }} : <span class="red">*</span></label>
                    <div class="input-group vironeer-input-group">
                        <div class="input-group-prepend">
                            <span class="input-group-text">{{ url('scripts') }}?market=</span>
                        </div>
                        <input type="text" name="slug" id="show_slug" class="form-control" value="{{ old('slug') }}"
                            required />
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">{{ admin_lang('Description') }} :</label>
                    <textarea name="description" class="form-control" rows="4">{{ old('description') }}</textarea>
                    <small class="form-text text-muted">{{ admin_lang('Optional description for the market') }}</small>
                </div>
            </div>
        </div>
    </form>
    @push('top_scripts')
        <script>
            "use strict";
            let GET_SLUG_URL = "{{ route('admin.scripts.markets.slug') }}";
        </script>
    @endpush
@endsection
