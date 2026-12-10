@extends('layouts.guest')

@section('title', 'Log in')
@section('show', 'login')

@section('content')
    @include('auth.partials.login', ['active' => true])
    @include('auth.partials.signup', ['active' => false])
@endsection
