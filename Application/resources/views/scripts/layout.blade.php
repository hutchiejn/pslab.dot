@extends('layouts.front')

@section('title')
@yield('page-title', 'Scripts')
@endsection

@section('content')
<div class="section py-5">
    <div class="container">
        <div class="row">
            <div class="col-12">
                @yield('breadcrumbs')
            </div>
        </div>
        
        <div class="row g-4 mt-2">
            <!-- Main Content -->
            <div class="col-lg-8">
                @yield('script-content')
            </div>
            
            <!-- Sidebar -->
            <div class="col-lg-4">
                @yield('sidebar')
            </div>
        </div>
    </div>
</div>
@endsection
