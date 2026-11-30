@extends('layouts.app', ['title' => 'Pembayaran | Jurnalin'])

@section('content')
@php
    $rupiah = fn ($amount) => 'Rp'.number_format($amount, 0, ',', '.');
    $day = fn ($date) => \Carbon\Carbon::parse($date)->translatedFormat('j M Y');
    $badge = ['Belum aktif' => ['Belum dibayar', 'badge-warn'], 'Terjadwal' => ['Terjadwal', 'badge-navy'], 'Aktif' => ['Aktif', 'badge-ok'],
        'Khusus jurnal' => ['Bulan gratis', 'badge-ok'], 'Akses berakhir' => ['Selesai', ''], 'Dinonaktifkan' => ['Dinonaktifkan', '']];
@endphp
<div class="mx-auto max-w-3xl stack">
    <header class="stack-sm">
        <h1 class="text-2xl font-bold text-ink">Pembayaran</h1>
        @if($periods->isNotEmpty())
            <form method="GET" class="flex flex-wrap items-center gap-2">
                <label class="sr-only" for="pay-period">Periode</label>
                <select id="pay-period" name="period" class="field max-w-full w-auto" onchange="this.form.submit()">
                    @foreach($periods as $item)<option value="{{ $item->id }}" @selected($period->is($item))>{{ $item->name }}</option>@endforeach
                </select>
                <noscript><button class="btn btn-outline btn-sm">Lihat</button></noscript>
            </form>
        @endif
    </header>

    @if($periods->isEmpty())
        <div class="empty">Belum ada periode PKL. <a href="{{ route('admin.periods') }}" class="link">Buat periode</a></div>
    @else
        <section class="stack-sm" aria-labelledby="tagihan">
            <h2 id="tagihan" class="section-title">Tagihan</h2>
            @if($school->plan()->price() === 0)
                <p class="callout">Sekolah masih uji coba gratis (maksimal 35 siswa). Tidak ada tagihan.</p>
            @else
                <p class="hint">Bayar sesuai lama PKL, lalu gratis 1 bulan untuk menyelesaikan jurnal. Lama PKL diatur di <a class="link" href="{{ route('admin.periods.show', ['period' => $period, 'tab' => 'jangka']) }}">halaman periode</a>.</p>
            @endif

            @forelse($groups as $group)
                @php
                    $pending = $payments->where('billing_group_id', $group->id)->firstWhere('status', 'pending');
                    $label = $group->statusLabel($today);
                    [$shown, $tone] = $badge[$label] ?? [$label, ''];
                    $term = $group->term();
                    $rowMonths = $term->months();
                    $total = $rowMonths * $group->members_count * $school->plan()->price();
                    $canPay = ! $pending && $total > 0 && ! in_array($label, ['Aktif', 'Terjadwal']);
                @endphp
                <article class="card stack-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="text-lg font-bold">PKL {{ $term->durationLabel() }} <span class="font-normal text-muted text-base">· {{ $group->members_count }} siswa</span></h3>
                        <span class="badge {{ $pending ? 'badge-navy' : $tone }}">{{ $pending ? 'Sedang diperiksa' : $shown }}</span>
                    </div>
                    <p class="hint">{{ $day($term->start) }} s.d. {{ $day($term->end) }}</p>

                    @if($group->starts_on && ! $group->stopped)
                        <p class="text-sm">Aktif sampai {{ $day($group->paid_until) }}, gratis sampai {{ $day($group->journal_until) }}.</p>
                    @endif
                    @if($pending)
                        <p class="text-sm">Bukti sudah dikirim. Kami kabari setelah diperiksa.</p>
                    @endif

                    @if($canPay)
                        <div class="rounded-lg bg-stone p-4">
                            <p class="text-2xl font-bold tabular-nums">{{ $rupiah($total) }}</p>
                            <p class="text-sm tabular-nums">{{ $group->members_count }} siswa × {{ $rupiah($school->plan()->price()) }} × {{ $rowMonths }} bulan</p>
                            <p class="hint">Plus gratis 1 bulan sampai {{ $day($term->freeMonthEnd()) }}.</p>
                        </div>
                        <form method="POST" enctype="multipart/form-data" action="{{ route('admin.payments.submit', $group) }}" class="stack-sm">
                            @csrf
                            <input type="hidden" name="quote" value="{{ $total }}">
                            <p class="text-sm whitespace-pre-line">{{ config('jurnalin.payment_instructions') ?: 'Transfer ke rekening yang diberikan admin Jurnalin, lalu kirim buktinya di sini.' }}</p>
                            <label class="label" for="proof-{{ $group->id }}">Bukti transfer <span class="font-normal text-muted">(foto atau PDF, maks. 4 MB)</span></label>
                            <input id="proof-{{ $group->id }}" class="field" type="file" name="proof" accept="application/pdf,image/jpeg,image/png" required>
                            @error('proof')<p class="field-error">{{ $message }}</p>@enderror
                            @error('quote')<p class="field-error">{{ $message }}</p>@enderror
                            <button class="btn btn-primary self-start">Kirim bukti</button>
                        </form>
                    @endif

                    @if($pending || in_array($label, ['Aktif', 'Terjadwal', 'Khusus jurnal']))
                        @include('admin.group-stop', ['target' => $group, 'stopUrl' => route('admin.payments.groups.stop', $group)])
                    @endif
                </article>
            @empty
                <div class="empty">Belum ada siswa di periode ini. <a class="link" href="{{ route('admin.periods.show', $period) }}">Susun PKL</a></div>
            @endforelse
        </section>

        @if($payments->isNotEmpty())
            <details class="card">
                <summary class="font-semibold min-h-11 flex items-center">Riwayat pembayaran ({{ $payments->count() }})</summary>
                <ul class="divide-y divide-rule mt-2">@foreach($payments as $payment)
                    <li class="py-3 text-sm">
                        <p class="font-semibold">{{ $payment->title() }} · {{ $rupiah($payment->amount()) }}</p>
                        <p class="hint">{{ $day($payment->created_at) }} · {{ $payment->statusLabel() }}</p>
                        @if($payment->review_note)<p>{{ $payment->review_note }}</p>@endif
                        <a class="link" href="{{ route('admin.payments.proof', $payment) }}">Unduh bukti</a>
                    </li>
                @endforeach</ul>
            </details>
        @endif
    @endif

    @include('admin.plan-box')
    @include('admin.group-stop', ['target' => null, 'stopUrl' => route('admin.payments.stop-school')])
</div>
@endsection
