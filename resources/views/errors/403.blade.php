@extends('errors.layout')
@section('code', '403')
@section('title', 'Access Denied')
@section('message', "You don't have permission to access this page.")
@section('actions')
    @if(auth('admin')->check())
        <a href="{{ url('/admin/dashboard') }}" class="fg-btn fg-btn-primary">Back to Admin Dashboard</a>
    @elseif(auth('store')->check())
        <a href="{{ url('/store/dashboard') }}" class="fg-btn fg-btn-primary">Back to Store Dashboard</a>
    @elseif(auth('delivery_person')->check())
        <a href="{{ url('/delivery-person/dashboard') }}" class="fg-btn fg-btn-primary">Back to Delivery Dashboard</a>
    @endif
    <a href="{{ url('/') }}" class="fg-btn fg-btn-outline">Back to Home</a>
@endsection
