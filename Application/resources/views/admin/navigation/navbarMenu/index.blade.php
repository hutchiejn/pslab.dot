@extends('admin.layouts.form')
@section('title', $active . ' ' . admin_lang('Navbar Menu'))
@section('container', 'container-max-lg')
@section('link', route('admin.navbarMenu.create'))
@section('language', true)
@if ($navbarMenuLinks->count() == 0)
    @section('btn_action', 'disabled')
@endif
@section('content')
    <div class="card mb-3">
        <div class="card-body">
            <h5 class="mb-2">{{ admin_lang('Shared public and user navigation') }}</h5>
            <p class="mb-2 text-muted">{{ admin_lang('Drag links to reorder or group them, then save. Edit each link to choose its placement and audience.') }}</p>
            <p class="mb-0 small">{{ admin_lang('Automatic preserves the standard layout. Primary promotes a link in saved tree order; More keeps it in secondary navigation. Group visibility applies to its children. Move or remove child links before deleting a group. Fixed workspace and account controls remain protected.') }}</p>
        </div>
    </div>
    @if ($navbarMenuLinks->count() > 0)
        <form id="vironeer-submited-form" action="{{ route('admin.navbarMenu.nestable') }}" method="POST">
            @csrf
            <input name="ids" id="ids" type="hidden" value="{{ json_encode($menuTree) }}">
            <input type="hidden" name="lang" value="{{ $activeLanguageCode }}">
        </form>
        <div class="card border-0">
            <div class="dd nestable">
                <ol class="dd-list">
                    @foreach ($navbarMenuLinks as $navbarMenuLink)
                        <li class="dd-item" data-id="{{ $navbarMenuLink->id }}">
                            <div class="dd-handle">
                                <span class="drag-indicator"></span>
                                <span class="dd-title">{{ $navbarMenuLink->name }}</span>
                                @include('admin.navigation.navbarMenu.presentation-badges', ['menu' => $navbarMenuLink])
                                <div class="dd-nodrag ms-auto">
                                    <a href="{{ route('admin.navbarMenu.edit', $navbarMenuLink->id) }}"
                                        class="btn btn-sm btn-blue me-2"><i class="fa fa-edit"></i></a>
                                    <form class="d-inline"
                                        action="{{ route('admin.navbarMenu.destroy', $navbarMenuLink->id) }}"
                                        method="POST">
                                        @method('DELETE')
                                        @csrf
                                        <button class="vironeer-able-to-delete btn btn-sm btn-danger"><i
                                                class="far fa-trash-alt"></i></button>
                                    </form>
                                </div>
                            </div>
                            @if (count($navbarMenuLink->children))
                                <ol class="dd-list">
                                    @foreach ($navbarMenuLink->children as $child)
                                        <li class="dd-item" data-id="{{ $child->id }}">
                                            <div class="dd-handle">
                                                <span class="drag-indicator"></span>
                                                <span class="dd-title">{{ $child->name }}</span>
                                                @include('admin.navigation.navbarMenu.presentation-badges', ['menu' => $child])
                                                <div class="dd-nodrag ms-auto">
                                                    <a href="{{ route('admin.navbarMenu.edit', $child->id) }}"
                                                        class="btn btn-sm btn-blue me-2"><i class="fa fa-edit"></i></a>
                                                    <form class="d-inline"
                                                        action="{{ route('admin.navbarMenu.destroy', $child->id) }}"
                                                        method="POST">
                                                        @method('DELETE')
                                                        @csrf
                                                        <button class="vironeer-able-to-delete btn btn-sm btn-danger"><i
                                                                class="far fa-trash-alt"></i></button>
                                                    </form>
                                                </div>
                                            </div>
                                        </li>
                                    @endforeach
                                </ol>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </div>
        </div>
    @else
        <div class="card">
            <div class="card-body">
                @include('admin.includes.empty')
            </div>
        </div>
    @endif
    @if ($navbarMenuLinks->count() > 0)
        @push('styles_libs')
            <link rel="stylesheet" href="{{ asset('assets/vendor/libs/jquery/nestable/jquery.nestable.min.css') }}">
        @endpush
        @push('scripts_libs')
            <script src="{{ asset('assets/vendor/libs/jquery/nestable/jquery.nestable.min.js') }}"></script>
        @endpush
    @endif
@endsection
