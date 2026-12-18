@extends('admin.layouts.form')
@section('title', admin_lang('Edit customer') . ' | ' . $customer->subscribed_plan)
@section('back', route('admin.settings.sales-notifications.index'))
@section('container', 'container-max-lg')
@section('content')
    <form id="vironeer-submited-form" action="{{ route('admin.settings.sales-notifications.update', $customer->id) }}"
        method="POST">
        @csrf
        @method('PUT')
        @include('admin.extra.sales-notifications.partials.form')
    </form>
@endsection
