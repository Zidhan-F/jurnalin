{{-- Kartu masuk siswa per kelas: siap cetak A4, tidak diindeks, tautan tidak bocor lewat Referer. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>Kartu masuk {{ $class->name }} | Jurnalin</title>
    @fonts
    @vite(['resources/css/app.css'])
    <style>
        .cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(15rem, 1fr)); gap: .75rem; }
        .login-card { border: 1px dashed var(--color-field); border-radius: .75rem; padding: .9rem; display: flex; gap: .8rem; align-items: center; break-inside: avoid; background: var(--color-paper); }
        .login-card svg { width: 7rem; height: 7rem; flex: none; }
        @media print {
            .no-print { display: none !important; }
            body { background: #fff; }
            .cards { grid-template-columns: repeat(2, 1fr); }
        }
    </style>
</head>
<body class="min-h-screen bg-paper text-ink antialiased">
    <a class="skip-link no-print" href="#isi-utama">Langsung ke isi utama</a>
    <main id="isi-utama" tabindex="-1" class="max-w-4xl mx-auto px-4 py-6 stack">
        <header class="no-print stack-sm">
            <h1 class="text-2xl font-bold text-ink">Kartu masuk {{ $class->name }}</h1>
            <p class="hint">{{ $cards->count() }} siswa · {{ $period->name }}. Setiap kartu hanya bisa dipakai sekali dan berlaku sampai {{ $expires->translatedFormat('j F Y') }}.</p>
            <p class="callout callout-warn text-sm">Kartu ini adalah kunci akun. Berikan langsung ke siswa yang namanya tertera, jangan difoto atau dibagikan di grup.</p>
            <div class="flex flex-wrap gap-2">
                <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">Cetak</button>
                <a class="btn btn-outline btn-sm" href="{{ route('admin.periods.show', [$period, 'tab' => 'kelas']) }}">Kembali</a>
            </div>
        </header>
        @if($cards->isEmpty())
            <p class="empty">Belum ada siswa di kelas ini.</p>
        @else
            <div class="cards">
                @foreach($cards as $card)
                    <article class="login-card">
                        <span aria-hidden="true">{!! \App\Support\Qr::svg($card['url'], 160) !!}</span>
                        <div class="stack-sm">
                            <p class="font-bold">{{ $card['name'] }}</p>
                            @if($card['nis'])<p class="text-sm tabular-nums">NIS {{ $card['nis'] }}</p>@endif
                            <p class="text-sm">Pindai dengan kamera HP untuk masuk Jurnalin. Sekali pakai, sampai {{ $expires->translatedFormat('j M Y') }}.</p>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </main>
</body>
</html>
