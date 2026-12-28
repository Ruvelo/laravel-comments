<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') · {{ config('app.name') }}</title>
    @include('comments::partials.styles')
    @include('comments::partials.page', ['embedded' => false])
    @stack('comments-head')
</head>
<body class="ruvelo-comments">
    @include('comments::partials.chrome', ['embedded' => false])
</body>
</html>
