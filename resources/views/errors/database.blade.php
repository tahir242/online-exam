@extends('errors.layout')
@section('code', 'Service unavailable')
@section('title', 'We cannot reach the database')
@section('image', 'maintenance')
@section('message')The examination system is temporarily unable to connect to its database. Answers already saved are safe. Please try again in a minute; if the problem continues, contact the examination office.@endsection
@section('actions')<a href="{{ url()->current() }}" class="btn-primary">Try again</a>@endsection
