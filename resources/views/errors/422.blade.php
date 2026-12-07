@extends('errors.layout')
@section('code', '422')
@section('title', 'Unprocessable Request')
@section('message', 'Some submitted information was invalid. Please review your input and try again.')
@section('actions')
    <button type="button" onclick="history.back()" class="fg-btn fg-btn-primary">Go Back</button>
    <a href="{{ url('/') }}" class="fg-btn fg-btn-outline">Back to Home</a>
@endsection
