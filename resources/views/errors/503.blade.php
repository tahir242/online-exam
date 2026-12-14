@extends('errors.layout')
@section('code', 'Error 503')
@section('title', 'Temporarily unavailable')
@section('image', 'maintenance')
@section('message'){!! e($exception?->getMessage() ?: 'The system is undergoing maintenance. Please try again in a few minutes.') !!}@endsection
