@extends('errors.layout')
@section('code', '405')
@section('title', 'Method Not Allowed')
@section('message', 'This action is not supported for the requested address.')
@section('actions')
    <a href="{{ url('/') }}" class="fg-btn fg-btn-primary">Back to Home</a>
@endsection
