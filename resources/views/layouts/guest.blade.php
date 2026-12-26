<!DOCTYPE html>
<html lang="en" data-palette="{{ config('mailroute.palette') }}">
<head>
    @include('layouts.head')
</head>
<body class="min-h-screen">
    {{ $slot }}
    @livewireScripts
</body>
</html>
