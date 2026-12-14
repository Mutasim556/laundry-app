@extends('errors.layout')
@section('code', '500')
@section('title', 'Something Went Wrong')
@section('message', "We couldn't complete your request. Please try again later.")
@section('actions')
    <a href="{{ url('/') }}" class="fg-btn fg-btn-primary">Back to Home</a>
@endsection
