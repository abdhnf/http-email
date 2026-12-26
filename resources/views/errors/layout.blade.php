{{-- Shared by the error pages. Uses no session, user or database, because any of them may be what failed. --}}
<!DOCTYPE html>
<html lang="{{ $lang ?? 'en' }}" data-palette="{{ config('mailroute.palette') }}">
<head>
    @include('layouts.head', ['title' => $title])
</head>
<body class="min-h-screen bg-canvas text-ink">
    <main class="grid min-h-screen place-items-center px-4 py-10">
        <div class="w-full max-w-md">
            <div class="mb-6 flex items-center gap-2 text-[17px] font-bold tracking-tight"><x-ui.logo class="size-7" /> mailroute</div>
            <h1 class="text-[26px] font-semibold leading-tight">{{ $title }}</h1>
            <p class="mt-2 text-[15px] leading-relaxed text-muted">{{ $message }}</p>
            @unless (request()->is('u/*')) {{-- unsubscribe links are opened by recipients, who have no account --}}
            <div class="mt-6 flex flex-wrap gap-2">
                <a href="{{ url('/dashboard/start') }}" class="btn btn-primary">Back to the dashboard</a>
                @isset($retry)<a href="" class="btn btn-outline-secondary">Reload this page</a>@endisset
            </div>
            @endunless
            <p class="mt-8 text-[13px] text-muted">Error {{ $code }}</p>
        </div>
    </main>
</body>
</html>
