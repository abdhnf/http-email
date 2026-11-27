<!DOCTYPE html>
<html lang="id">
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
                <x-ui.icon name="mail" class="size-6 text-muted" />
                <h1 class="mt-3 text-[20px] font-semibold leading-tight">Berhenti berlangganan?</h1>
                <p class="mt-2 text-[14px] leading-relaxed text-muted">
                    Alamat <span class="font-medium text-ink">{{ $contact->email }}</span> akan berhenti menerima email
                    kampanye dari pengirim ini. Email transaksi seperti reset password tidak terpengaruh.
                </p>

                <form method="POST" action="{{ route('unsubscribe.confirm', $token) }}" class="mt-6">
                    @csrf
                    <button type="submit" class="inline-flex h-10 w-full items-center justify-center rounded-[4px] bg-accent px-4 text-[15px] font-medium text-white transition-colors hover:bg-accent-hover">
                        Ya, berhenti berlangganan
                    </button>
                </form>

                <p class="mt-3 text-center text-[12.5px] text-muted">
                    Berubah pikiran? Cukup tutup halaman ini, tidak ada yang berubah.
                </p>
            </x-ui.card>
        </div>
    </main>
</body>
</html>
