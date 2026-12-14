@extends('errors.layout')
@section('code', 'Error 401')
@section('title', 'Please sign in')
@section('image', 'lock')
@section('message'){!! e('You need to sign in to see this page.') !!}@endsection
