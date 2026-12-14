@extends('errors.layout')
@section('code', '404')
@section('title', 'Oops! Page Not Found')
@section('message', "The page you're looking for doesn't exist or is no longer available.")
@section('actions')
    <a href="{{ url('/') }}" class="fg-btn fg-btn-primary">Back to Home</a>
    <button type="button" onclick="history.back()" class="fg-btn fg-btn-outline">Go Back</button>
@endsection
