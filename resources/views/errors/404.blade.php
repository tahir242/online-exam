@extends('errors.layout')
@section('code', 'Error 404')
@section('title', 'Page not found')
@section('image', 'not-found')
@section('message'){!! e('The page may have been moved or deleted, or the link may be mistyped.') !!}@endsection
