@extends('admin.layouts.form')
@section('title', admin_lang('Create customer'))
@section('back', route('admin.settings.sales-notifications.index'))
@section('container', 'container-max-lg')
@section('content')
    <form id="vironeer-submited-form" action="{{ route('admin.settings.sales-notifications.store') }}" method="POST">
        @csrf
        @include('admin.extra.sales-notifications.partials.form')
    </form>
@endsection
