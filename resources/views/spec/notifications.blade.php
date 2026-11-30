@extends($layout, ['title' => 'Notifikasi - Jurnalin'])

@section('content')
<div class="page-head">
    <div>
        <h1>Notifikasi</h1>
        <p>Kabar terbaru tentang jurnal, izin, dan nilai.</p>
    </div>
    @if($notifications->whereNull('read_at')->isNotEmpty())
        <form method="POST" action="{{ route('notifications.read-all') }}">@csrf<button class="btn btn-outline btn-sm">Tandai semua dibaca</button></form>
    @endif
</div>

@if(\App\Support\WebPushSender::enabled())
    <section class="card stack-sm mb-4" x-data="pushToggle(@js(config('services.webpush.public_key')), @js(csrf_token()))" x-show="supported" x-cloak>
        <h2 class="section-title">Notifikasi di HP</h2>
        <p class="hint">Pengingat presensi, jurnal, dan pemeriksaan muncul di HP walaupun Jurnalin tidak dibuka.</p>
        <button type="button" class="btn btn-outline btn-sm self-start" @click="toggle()" :disabled="busy" :aria-pressed="on"
            x-text="busy ? 'Memproses...' : (on ? 'Matikan di perangkat ini' : 'Aktifkan di perangkat ini')"></button>
        <p role="status" class="hint" x-text="note"></p>
    </section>
@endif

@if($notifications->isEmpty())
    <div class="empty">Belum ada notifikasi. Pemberitahuan baru muncul di sini saat ada jurnal, izin, atau tindak lanjut yang perlu Anda lihat.</div>
@else
    <ul class="stack-sm">
        @foreach($notifications as $n)
            <li class="card {{ $n->read_at ? '' : 'card-attention' }}">
                <a href="{{ route('notifications.open', $n) }}" class="flex flex-wrap items-start justify-between gap-2">
                    <span class="min-w-0">
                        <span class="block font-semibold text-ink">{{ $n->title }}</span>
                        @if($n->body)<span class="block hint mt-1">{{ \Illuminate\Support\Str::limit($n->body, 160) }}</span>@endif
                    </span>
                    <span class="flex items-center gap-2">
                        @unless($n->read_at)<span class="badge badge-warn">Baru</span>@endunless
                        <time class="hint tabular-nums" datetime="{{ $n->created_at->toIso8601String() }}">{{ $n->created_at->timezone(auth()->user()->school->timezone)->format('d/m H:i') }}</time>
                    </span>
                </a>
            </li>
        @endforeach
    </ul>
@endif
@endsection
