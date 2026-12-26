<!DOCTYPE html>
<html lang="id" data-palette="{{ config('mailroute.palette') }}">
<head>
    @include('layouts.head', ['title' => 'Berhenti berlangganan'])
</head>
<body class="min-h-screen bg-canvas text-ink antialiased">
    <main class="grid min-h-screen place-items-center px-4 py-10">
        <div class="w-full max-w-md">
            <div class="mb-6 flex items-center justify-center gap-2 text-[17px] font-bold tracking-tight">
                <x-ui.logo class="size-7" /> mailroute
            </div>

            <x-ui.card>
                <x-ui.icon name="check" class="size-6 text-ok" />
                <h1 class="mt-3 text-[20px] font-semibold leading-tight">
                    {{ $already ? 'Alamat ini sudah berhenti berlangganan' : 'Berhasil berhenti berlangganan' }}
                </h1>
                <p class="mt-2 text-[14px] leading-relaxed text-muted">
                    <span class="font-medium text-ink">{{ $contact->email }}</span> tidak akan menerima email kampanye
                    berikutnya dari pengirim ini.
                </p>
            </x-ui.card>
        </div>
    </main>
</body>
</html>
