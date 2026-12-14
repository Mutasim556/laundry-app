@extends('errors.layout')
@section('code', '400')
@section('title', 'Bad Request')
@section('message', 'The request could not be understood. Please check your link and try again.')
@section('actions')
    <a href="{{ url('/') }}" class="fg-btn fg-btn-primary">Back to Home</a>
@endsection
