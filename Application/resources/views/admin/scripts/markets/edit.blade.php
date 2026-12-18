@extends('admin.layouts.form')
@section('section', admin_lang('Script'))
@section('title', $market->name)
@section('container', 'container-max-lg')
@section('back', route('admin.scripts.markets.index'))
@section('content')
    <form id="vironeer-submited-form" action="{{ route('admin.scripts.markets.update', $market->id) }}" method="POST">
        @csrf
        @method('PUT')
        <div class="card p-2 mb-3">
            <div class="card-body">
                <div class="row">
                    <div class="col-lg-12">
                        <div class="mb-3">
                            <label class="form-label">{{ admin_lang('Market name') }} : <span
                                    class="red">*</span></label>
                            <input type="text" name="name" class="form-control" value="{{ $market->name }}"
                                required />
                        </div>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">{{ admin_lang('Slug') }} : <span class="red">*</span></label>
                    <div class="input-group vironeer-input-group">
                        <div class="input-group-prepend">
                            <span class="input-group-text">{{ url('scripts') }}?market=</span>
                        </div>
                        <input type="text" name="slug" class="form-control" value="{{ $market->slug }}" required />
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">{{ admin_lang('Description') }} :</label>
                    <textarea name="description" class="form-control" rows="4">{{ $market->description }}</textarea>
                    <small class="form-text text-muted">{{ admin_lang('Optional description for the market') }}</small>
                </div>
            </div>
        </div>
    </form>
@endsection
