@extends('errors.layout')
@section('code', 'Error 500')
@section('title', 'Something went wrong')
@section('image', 'error')
@section('message'){!! e('An unexpected error occurred. It has been logged and the administrators can investigate it. Please try again shortly.') !!}@endsection
