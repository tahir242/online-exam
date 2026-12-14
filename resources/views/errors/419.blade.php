@extends('errors.layout')
@section('code', 'Error 419')
@section('title', 'Your session expired')
@section('image', 'clock')
@section('message'){!! e('For your security the page timed out. Go back, refresh the page and try again.') !!}@endsection
