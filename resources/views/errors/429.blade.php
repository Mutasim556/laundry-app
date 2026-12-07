@extends('errors.layout')
@section('code', '429')
@section('title', 'Too Many Requests')
@section('message', "You've made too many requests. Please try again later.")
@section('actions')
    <a href="{{ url('/') }}" class="fg-btn fg-btn-primary">Back to Home</a>
@endsection
