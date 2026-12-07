@extends('errors.layout')
@section('code', '419')
@section('title', 'Your Session Has Expired')
@section('message', 'For security, please refresh the page and try again.')
@section('actions')
    <button type="button" onclick="window.location.reload()" class="fg-btn fg-btn-primary">Refresh Page</button>
    <a href="{{ url('/') }}" class="fg-btn fg-btn-outline">Back to Home</a>
@endsection
