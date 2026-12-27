<!DOCTYPE html>
<html lang="id">
<head>
    @include('layouts.head', ['title' => 'Berhenti berlangganan'])
</head>
<body class="min-h-screen">
    <main class="grid min-h-screen place-items-center px-4 py-10">
        <div class="w-full max-w-md">
            <div class="mb-6 flex items-center justify-center gap-2 text-base">
                <x-ui.logo class="size-7" /> mailroute
            </div>

            <x-ui.card>
                <x-ui.icon name="mail" class="size-6 text-muted-foreground" />
                <h1 class="mt-3 text-lg leading-tight">Berhenti berlangganan?</h1>
                <p class="mt-2 text-sm text-muted-foreground">
                    Alamat <span class="text-foreground">{{ $contact->email }}</span> akan berhenti menerima email
                    kampanye dari pengirim ini. Email transaksi seperti reset password tidak terpengaruh.
                </p>

                <form method="POST" action="{{ route('unsubscribe.confirm', $token) }}" class="mt-6">
                    @csrf
                    <button type="submit" class="ui-btn ui-btn--primary ui-btn--lg w-full">
                        Ya, berhenti berlangganan
                    </button>
                </form>

                <p class="mt-3 text-center text-sm text-muted-foreground">
                    Berubah pikiran? Cukup tutup halaman ini, tidak ada yang berubah.
                </p>
            </x-ui.card>
        </div>
    </main>
</body>
</html>
