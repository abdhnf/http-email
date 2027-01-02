{{-- Shared by the error pages. Uses no session, user or database, because any of them may be what failed. --}}
<!DOCTYPE html>
<html lang="{{ $lang ?? 'en' }}">
<head>
    @include('layouts.head', ['title' => $title])
</head>
<body class="min-h-screen">
    <main class="grid min-h-screen place-items-center px-4 py-10">
        <div class="w-full max-w-md">
            <div class="mb-6 flex items-center gap-2 text-base"><x-ui.logo class="size-7" /> mailroute</div>
            <h1 class="text-2xl leading-tight">{{ $title }}</h1>
            <p class="mt-2 text-base text-muted-foreground">{{ $message }}</p>
            @unless (request()->is('u/*')) {{-- unsubscribe links are opened by recipients, who have no account --}}
            <div class="mt-6 flex flex-wrap gap-2">
                @if (request()->is('miniapp/*'))
                    <a href="{{ url('/miniapp/inbox') }}" class="ui-btn ui-btn--primary">Open the inbox</a>
                @else
                    <a href="{{ url('/dashboard/start') }}" class="ui-btn ui-btn--primary">Back to the dashboard</a>
                @endif
                @isset($retry)<a href="" class="ui-btn ui-btn--secondary">Reload this page</a>@endisset
            </div>
            @endunless
            <p class="mt-8 text-sm text-muted-foreground">Error {{ $code }}</p>
        </div>
    </main>
</body>
</html>
