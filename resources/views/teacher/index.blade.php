@extends('layouts.app', ['title' => 'Hari ini - Jurnalin'])

@section('content')
@php
    $journalOnly = request()->attributes->get('grace_placements') && ! request()->attributes->get('full_placements');
    $overdueCount = $missingToday->where('is_overdue', true)->count();
    $tasks = collect($journalOnly ? [
        ['#jurnal-masuk', $pendingJournals->count(), 'Jurnal perlu diperiksa', false],
    ] : [
        ['#peringatan', $alerts->count(), 'Siswa perlu dicek', $alerts->contains('urgency', 'tinggi')],
        ['#izin', $pendingLeaves->count(), 'Izin dan sakit', false],
        ['#belum-absen', $missingToday->count(), 'Belum absen hari ini', $overdueCount > 0],
        ['#jurnal-masuk', $pendingJournals->count(), 'Jurnal perlu diperiksa', false],
        ['#pengecualian', $pendingExceptions->count(), 'Absen di luar lokasi', false],
    ])->filter(fn ($t) => $t[1] > 0)->values();
    $shownJournals = $pendingJournals->take(5);
@endphp
<div class="stack max-w-3xl">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div class="flex items-center gap-3">
            <x-role-character role="teacher" :user="auth()->user()" />
            <div>
            <h1 class="text-2xl font-bold text-ink">{{ $journalOnly ? 'Periksa jurnal' : 'Halo, '.\Illuminate\Support\Str::of(auth()->user()->name)->before(',') }}</h1>
            <p class="hint">@if($journalOnly)Bulan tambahan untuk memeriksa jurnal.@else{{ $todayFormatted }} · {{ $placements->count() }} siswa @endif</p>
            </div>
        </div>
        @unless($journalOnly)<a href="/teacher/assessments" class="btn btn-navy btn-sm">Nilai siswa</a>@endunless
    </header>

    @if(! $journalOnly && $placements->isEmpty())
        <div class="empty">Belum ada siswa bimbingan aktif. Hubungi koordinator PKL sekolah.</div>
    @else
        <section class="card" aria-labelledby="judul-tugas">
            <h2 id="judul-tugas" class="section-title">Yang perlu dikerjakan</h2>
            @if($tasks->isEmpty())
                <p class="mt-1 text-sm text-emerald-ink font-medium" role="status">Semua beres. Semua siswa sudah absen dan jurnal sudah diperiksa.</p>
            @else
                <div class="task-list mt-2">
                    @foreach($tasks as [$href, $count, $label, $danger])
                        <a href="{{ $href }}"><span>{{ $label }}</span><span @class(['task-count', 'is-danger' => $danger])>{{ $count }}</span></a>
                    @endforeach
                </div>
            @endif
        </section>
    @endif

    @unless($journalOnly)
        @if($alerts->isNotEmpty())
            <section id="peringatan" class="stack-sm scroll-mt-4" aria-labelledby="judul-peringatan">
                <h2 id="judul-peringatan" class="section-title">Siswa perlu dicek ({{ $alerts->count() }})</h2>
                <ul class="card divide-y divide-rule">
                    @foreach($alerts as $a)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                            <span><strong>{{ $a['placement']->student->user->name }}</strong>@if($a['urgency'] === 'tinggi') <span class="badge badge-danger">Segera</span>@endif<span class="hint block">{{ $a['message'] }}</span></span>
                            <a href="{{ route('monitor.participant', $a['placement']) }}" class="link text-sm">Buka</a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if($pendingLeaves->isNotEmpty())
            <section id="izin" class="stack-sm scroll-mt-4" aria-labelledby="judul-izin">
                <h2 id="judul-izin" class="section-title">Izin dan sakit ({{ $pendingLeaves->count() }})</h2>
                @foreach($pendingLeaves as $leave)
                    <article class="card stack-sm">
                        <p><strong>{{ $leave->student->user->name }}</strong> · {{ $leave->type === 'sick' ? 'Sakit' : 'Izin' }}
                            <span class="hint">· {{ $leave->start_date->translatedFormat('j M') }}@if(! $leave->start_date->equalTo($leave->end_date)) s.d. {{ $leave->end_date->translatedFormat('j M') }}@endif</span>
                            @if($leave->attachment_path) · <a href="/media/{{ $leave->attachment_path }}" target="_blank" class="link text-sm">Lampiran</a>@endif</p>
                        <p class="text-sm">{{ $leave->reason }}</p>
                        <form method="POST" action="{{ route('teacher.leaves.decide', $leave) }}" class="flex flex-wrap gap-2 items-end" x-data="{ d: 'approved' }">
                            @csrf
                            <label class="sr-only" for="ln-{{ $leave->id }}">Catatan (wajib bila ditolak)</label>
                            <input id="ln-{{ $leave->id }}" name="decision_note" class="field grow" placeholder="Catatan (wajib bila ditolak)" :required="d === 'rejected'">
                            <button name="decision" value="approved" @click="d = 'approved'" class="btn btn-primary btn-sm">Setujui</button>
                            <button name="decision" value="rejected" @click="d = 'rejected'" class="btn btn-danger btn-sm">Tolak</button>
                        </form>
                    </article>
                @endforeach
            </section>
        @endif

        @if($missingToday->isNotEmpty())
            <section id="belum-absen" class="stack-sm scroll-mt-4" aria-labelledby="judul-absen">
                <h2 id="judul-absen" class="section-title">Belum absen hari ini ({{ $missingToday->count() }})</h2>
                <ul class="card divide-y divide-rule">
                    @foreach($missingToday as $item)
                        @php
                            $p = $item['placement'];
                            $waLink = $p->student->user->whatsappUrl("Halo {$p->student->user->name}, silakan absen PKL hari ini di Jurnalin.");
                        @endphp
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                            <span><strong>{{ $p->student->user->name }}</strong>
                                <span class="hint block">{{ $p->company->name }} · masuk {{ $item['deadline_time'] }}@if($item['is_overdue']) · <span class="text-danger font-semibold">terlambat</span>@endif</span></span>
                            @if($waLink)<a href="{{ $waLink }}" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm">Ingatkan via WA</a>@endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    @endunless

    <section id="jurnal-masuk" class="stack-sm scroll-mt-4" aria-labelledby="judul-jurnal">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="judul-jurnal" class="section-title">Jurnal perlu diperiksa ({{ $pendingJournals->count() }})</h2>
            @if($pendingJournals->count() > $shownJournals->count())<a href="{{ route('teacher.review') }}" class="link text-sm">Lihat semua</a>@endif
        </div>
        @forelse($shownJournals as $journal)
            <article class="card stack-sm" x-data="{ showRevision: false }">
                <div>
                    <p class="hint">{{ $journal->student->user->name }} · {{ $journal->journal_date->translatedFormat('j M') }}</p>
                    <h3 class="font-bold text-ink">{{ $journal->activity_title }}</h3>
                </div>
                <p class="text-sm">{{ $journal->activity_description }}</p>
                @if($journal->obstacles)<p class="text-sm"><strong>Kendala:</strong> {{ $journal->obstacles }}</p>@endif
                @if($journal->mentor_note)<p class="text-sm"><strong>Catatan pembimbing industri:</strong> {{ $journal->mentor_note }}</p>@endif
                @if($journal->photos())
                    <div class="flex flex-wrap gap-2">
                        @foreach($journal->photos() as $photo)
                            <a href="/media/{{ $photo }}" target="_blank"><img src="/media/{{ $photo }}" alt="Foto kegiatan {{ $loop->iteration }}" width="112" height="112" loading="lazy" decoding="async" class="size-28 rounded-lg border border-border object-cover"></a>
                        @endforeach
                    </div>
                @endif
                <div class="flex flex-wrap gap-2">
                    <form method="POST" action="/teacher/journals/{{ $journal->id }}/approve">@csrf<button class="btn btn-primary btn-sm">Setujui</button></form>
                    <button type="button" x-ref="revisionToggle" :aria-expanded="showRevision" aria-controls="revision-{{ $journal->id }}" @click="showRevision = ! showRevision" class="btn btn-outline btn-sm">Minta revisi</button>
                </div>
                <form id="revision-{{ $journal->id }}" @keydown.escape="showRevision = false; $refs.revisionToggle.focus()" x-show="showRevision" x-cloak method="POST" action="/teacher/journals/{{ $journal->id }}/revision" class="stack-sm">
                    @csrf
                    <label class="label" for="feedback-{{ $journal->id }}">Apa yang perlu diperbaiki?</label>
                    <textarea id="feedback-{{ $journal->id }}" name="teacher_feedback" rows="2" required class="field" placeholder="Contoh: Tulis langkah kerjanya lebih rinci."></textarea>
                    <button class="btn btn-sm btn-navy self-start">Kirim revisi</button>
                </form>
            </article>
        @empty
            <p class="hint">Tidak ada jurnal yang menunggu.</p>
        @endforelse
    </section>

    @if($pendingExceptions->isNotEmpty())
        <section id="pengecualian" class="stack-sm scroll-mt-4" aria-labelledby="judul-luar">
            <h2 id="judul-luar" class="section-title">Absen di luar lokasi ({{ $pendingExceptions->count() }})</h2>
            @foreach($pendingExceptions as $att)
                <article class="card stack-sm">
                    <p><strong>{{ $att->student->user->name }}</strong> · <span class="hint">{{ $att->attendance_date->translatedFormat('j M') }} · {{ $att->is_within_radius ? $att->status->label() : $att->check_in_distance_m.' m dari lokasi' }}</span>
                        @if($att->check_in_photo_path) · <a href="/media/{{ $att->check_in_photo_path }}" target="_blank" class="link text-sm">Foto</a>@endif</p>
                    @if($att->exception_reason)<p class="text-sm">Alasan: {{ $att->exception_reason }}</p>@endif
                    <form method="POST" action="{{ route('teacher.attendances.review', $att) }}" class="flex flex-wrap items-end gap-2" x-data="{ d: 'confirmed' }">
                        @csrf
                        <label class="sr-only" for="rn-{{ $att->id }}">Alasan bila tidak diakui</label>
                        <input id="rn-{{ $att->id }}" name="review_note" class="field grow" placeholder="Alasan bila tidak diakui" :required="d === 'rejected'">
                        <button name="decision" value="confirmed" @click="d = 'confirmed'" class="btn btn-primary btn-sm">Terima</button>
                        <button name="decision" value="rejected" @click="d = 'rejected'" class="btn btn-danger btn-sm">Tolak</button>
                    </form>
                </article>
            @endforeach
        </section>
    @endif
</div>
@endsection
