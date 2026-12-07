@extends('errors.layout')
@section('code', '503')
@section('title', "We'll Be Back Soon")
@section('message', 'Fresh Go is temporarily unavailable. Please try again later.')
@section('actions')
    <button type="button" onclick="window.location.reload()" class="fg-btn fg-btn-outline">Check Again</button>
@endsection
