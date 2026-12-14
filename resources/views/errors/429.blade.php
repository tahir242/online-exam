@extends('errors.layout')
@section('code', 'Error 429')
@section('title', 'Too many requests')
@section('image', 'clock')
@section('message'){!! e('Please wait a moment before trying again.') !!}@endsection
