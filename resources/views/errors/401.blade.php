@extends('errors.layout')
@section('code', '401')
@section('title', 'Authentication Required')
@section('message', 'Please sign in to continue.')
@section('actions')
    @php
        $loginUrl = url('/login');
        if (request()->is('admin') || request()->is('admin/*')) $loginUrl = url('/admin/login');
        elseif (request()->is('store') || request()->is('store/*')) $loginUrl = url('/store/login');
        elseif (request()->is('delivery-person') || request()->is('delivery-person/*')) $loginUrl = url('/delivery-person/login');
    @endphp
    <a href="{{ $loginUrl }}" class="fg-btn fg-btn-primary">Sign In</a>
    <a href="{{ url('/') }}" class="fg-btn fg-btn-outline">Back to Home</a>
@endsection
