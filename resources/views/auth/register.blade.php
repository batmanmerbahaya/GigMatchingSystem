@extends('layouts.guest')

@section('title', 'Sign up')
@section('show', 'signup')

@section('content')
    @include('auth.partials.login', ['active' => false])
    @include('auth.partials.signup', ['active' => true])
@endsection
