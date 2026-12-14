@extends('errors.layout')
@section('code', 'Error 403')
@section('title', 'Access denied')
@section('image', 'lock')
@section('message'){!! e($exception?->getMessage() && $exception->getMessage() !== 'This action is unauthorized.' ? $exception->getMessage() : 'Your account does not have permission to open this page. Ask an administrator if you believe this is a mistake.') !!}@endsection
