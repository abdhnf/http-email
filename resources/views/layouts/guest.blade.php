<!DOCTYPE html>
<html lang="en">
<head>
    @include('layouts.head')
</head>
<body class="min-h-screen">
    {{ $slot }}
    <x-ui.loading />
    <x-ui.toast />
    @livewireScripts
</body>
</html>
