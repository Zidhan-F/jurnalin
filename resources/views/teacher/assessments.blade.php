@extends('layouts.app', ['title' => 'Nilai PKL - Jurnalin'])

@section('content')
<div class="stack max-w-3xl">
    <header>
        <h1 class="text-2xl font-bold text-ink">Nilai PKL</h1>
        <p class="hint">Isi nilai dari pembimbing industri dan nilai Anda, lalu finalkan.</p>
    </header>

    @if($placements->isEmpty())
        <div class="empty">Belum ada siswa yang bisa dinilai.</div>
    @else
        @foreach($placements as $placement)
            @php
                $rubric = $placement->pklPeriod->rubric();
                $assessment = $placement->assessment;
                $indScores = $assessment?->industry_scores['scores'] ?? [];
                $schScores = $assessment?->school_scores['scores'] ?? [];
                $final = (bool) $assessment?->finalized_at;
                $linkActive = $placement->mentor_link_token && $placement->mentor_link_expires_at?->isFuture();
                $mentorUrl = $linkActive ? route('mentor.show', $placement->mentor_link_token) : null;
                $waText = $mentorUrl ? 'Yth. '.($placement->industry_mentor_name ?: 'Bapak/Ibu pembimbing').', mohon tanda tangan jurnal PKL '.$placement->student->user->name.' lewat tautan berikut: '.$mentorUrl : '';
                $waPhone = preg_replace('/\D+/', '', (string) $placement->industry_mentor_phone);
                $waPhone = str_starts_with($waPhone, '0') ? '62'.substr($waPhone, 1) : $waPhone;
                $lastSign = $placement->mentorSignoffs->first();
                $mentorEval = $mentorEvaluations[$placement->id] ?? null;
                $pid = $placement->id;
            @endphp
            <details class="card" @if($errors->any() || $placements->count() === 1) open @endif>
                <summary class="flex flex-wrap items-center justify-between gap-2 min-h-11">
                    <span><strong>{{ $placement->student->user->name }}</strong><span class="hint block">{{ $placement->company->name }}</span></span>
                    @if($final)
                        <span class="badge badge-ok tabular-nums">Final {{ number_format($assessment->final_score, 2) }} ({{ $assessment->predicate }})</span>
                    @elseif($assessment)
                        <span class="badge badge-warn tabular-nums">Draf {{ number_format($assessment->final_score, 2) }}</span>
                    @else
                        <span class="badge">Belum dinilai</span>
                    @endif
                </summary>

                <div class="stack-sm mt-3">
                    <p class="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                        <a href="/reports/placements/{{ $pid }}/logbook.pdf" class="link">PDF jurnal &amp; nilai</a>
                        <a href="{{ route('reports.industry-form', $placement) }}" class="link">Formulir nilai industri</a>
                        <a href="{{ route('monitor.participant', $placement) }}" class="link">Pantau siswa</a>
                    </p>

                    <details class="card-muted">
                        <summary class="font-semibold min-h-11 flex items-center">Tanda tangan pembimbing industri <span class="hint ml-2">· {{ $placement->mentorSignoffs->count() }} kali @if($lastSign)(terakhir {{ $lastSign->signed_at->timezone($school->timezone)->translatedFormat('j M') }})@endif</span></summary>
                        <div class="stack-sm mt-2">
                            @if($mentorUrl)
                                <label for="mentor-url-{{ $pid }}" class="hint">Tautan berlaku sampai {{ $placement->mentor_link_expires_at->timezone($school->timezone)->translatedFormat('j M Y') }}</label>
                                <input id="mentor-url-{{ $pid }}" type="text" readonly value="{{ $mentorUrl }}" onfocus="this.select()" class="field">
                                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                                    <a class="link" target="_blank" rel="noopener" href="https://wa.me/{{ $waPhone }}?text={{ rawurlencode($waText) }}">Kirim via WA</a>
                                    <button type="button" class="link" onclick="navigator.clipboard.writeText(document.getElementById('mentor-url-{{ $pid }}').value).then(() => { this.textContent = 'Disalin'; })">Salin</button>
                                    <form method="POST" action="{{ route('mentor-link.store', $placement) }}" onsubmit="return confirm('Buat tautan baru? Tautan lama tidak berlaku lagi.')">@csrf<button class="link">Tautan baru</button></form>
                                    <form method="POST" action="{{ route('mentor-link.destroy', $placement) }}" onsubmit="return confirm('Cabut tautan?')">@csrf<button class="link text-danger">Cabut</button></form>
                                </div>
                            @else
                                <p class="text-sm">Pembimbing cukup buka tautan di HP, tanpa akun. Jadwal tanda tangan: {{ \App\Support\MentorSignoffPeriods::FREQUENCY_LABELS[$school->mentor_signoff_frequency] ?? 'seminggu sekali' }} (diatur admin sekolah).</p>
                                <form method="POST" action="{{ route('mentor-link.store', $placement) }}">@csrf<button class="btn btn-outline btn-sm">Buat tautan tanda tangan</button></form>
                            @endif
                        </div>
                    </details>

                    @php $quick = \App\Models\MentorSignoff::averageRatings($placement->mentorSignoffs); @endphp
                    @if($quick || $placement->mentorSignoffs->contains('recruit_interest', true))
                        <p class="callout text-sm">
                            @if($quick)<strong>Nilai mingguan pembimbing industri:</strong> @foreach($quick as $aspect => $avg){{ \App\Models\MentorSignoff::RATING_ASPECTS[$aspect] }} {{ number_format($avg, 0) }}@if(! $loop->last), @endif @endforeach. @endif
                            @if($placement->mentorSignoffs->contains('recruit_interest', true))<span class="badge badge-ok">Tempat PKL tertarik merekrut</span>@endif
                        </p>
                    @endif
                    @if($mentorEval && ! $final)
                        <div class="callout callout-ok stack-sm">
                            <p><strong>Nilai dari {{ $mentorEval->contact->name }}</strong> sudah masuk ({{ $mentorEval->finalized_at->translatedFormat('j M') }}): @foreach($mentorEval->scores as $code => $score){{ $code }} {{ $score === 'NA' ? '-' : $score }}@if(! $loop->last), @endif @endforeach</p>
                            <button type="button" class="btn btn-outline btn-sm self-start" onclick="@foreach($mentorEval->scores as $code => $score) @if($score !== 'NA') (document.getElementById('ind-{{ $pid }}-{{ $code }}') || {}).value = {{ (int) $score }}; @endif @endforeach document.getElementById('src-{{ $pid }}').value = 'mentor_access';">Pakai nilai ini</button>
                        </div>
                    @endif

                    @if($assessment?->revision_reason && ! $final)<p class="callout callout-warn">Revisi: {{ $assessment->revision_reason }}</p>@endif

                    <form method="POST" action="/teacher/assessments/{{ $pid }}" enctype="multipart/form-data" class="stack-sm">
                        @csrf
                        <input type="hidden" id="src-{{ $pid }}" name="industry_source" value="{{ old('industry_source', $assessment?->industry_source ?? 'manual_form') }}">
                        <fieldset class="grid sm:grid-cols-2 gap-2" @disabled($final)>
                            <legend class="label">Nilai industri <span class="font-normal text-muted">({{ $rubric->weights['industry_percentage'] }}%)</span></legend>
                            @foreach($rubric->industryAspects as $aspect)
                                <div><label class="text-sm" for="ind-{{ $pid }}-{{ $aspect['code'] }}">{{ $aspect['label'] }}</label>
                                    <input id="ind-{{ $pid }}-{{ $aspect['code'] }}" type="number" inputmode="decimal" step="0.01" min="0" max="100" required name="industry_scores[{{ $aspect['code'] }}]" value="{{ old("industry_scores.{$aspect['code']}", $indScores[$aspect['code']] ?? '') }}" class="field tabular-nums"></div>
                            @endforeach
                        </fieldset>
                        <fieldset class="grid sm:grid-cols-2 gap-2" @disabled($final)>
                            <legend class="label">Nilai guru <span class="font-normal text-muted">({{ $rubric->weights['school_percentage'] }}%)</span></legend>
                            @foreach($rubric->schoolAspects as $aspect)
                                <div><label class="text-sm" for="sch-{{ $pid }}-{{ $aspect['code'] }}">{{ $aspect['label'] }}</label>
                                    <input id="sch-{{ $pid }}-{{ $aspect['code'] }}" type="number" inputmode="decimal" step="0.01" min="0" max="100" required name="school_scores[{{ $aspect['code'] }}]" value="{{ old("school_scores.{$aspect['code']}", $schScores[$aspect['code']] ?? '') }}" class="field tabular-nums"></div>
                            @endforeach
                        </fieldset>
                        <p class="hint">Kehadiran ({{ $rubric->weights['attendance_percentage'] }}%) dihitung otomatis{{ $assessment ? ': '.number_format($assessment->attendance_score, 2) : '' }}.</p>

                        <details @if($school->require_industry_form_photo && ! $assessment?->industry_form_photo_path) open @endif>
                            <summary class="link text-sm min-h-11 flex items-center">Detail lain (opsional)</summary>
                            <fieldset class="grid sm:grid-cols-2 gap-2 mt-2" @disabled($final)>
                                <div><label class="text-sm" for="signed_by_name-{{ $pid }}">Penanda tangan dari industri</label>
                                    <input type="text" id="signed_by_name-{{ $pid }}" name="signed_by_name" value="{{ old('signed_by_name', $assessment?->industry_scores['signed_by_name'] ?? $placement->industry_mentor_name) }}" class="field"></div>
                                <div><label class="text-sm" for="certificate_number-{{ $pid }}">Nomor sertifikat dari industri</label>
                                    <input type="text" id="certificate_number-{{ $pid }}" name="certificate_number" value="{{ old('certificate_number', $assessment?->certificate_number) }}" class="field"></div>
                                <div class="sm:col-span-2"><label class="text-sm" for="industry_form_photo-{{ $pid }}">Foto formulir nilai dari industri @if($school->require_industry_form_photo)<span class="text-danger">(wajib untuk final)</span>@endif</label>
                                    @if($assessment?->industry_form_photo_path)
                                        <a href="/media/{{ $assessment->industry_form_photo_path }}" target="_blank" class="block mb-1"><img src="/media/{{ $assessment->industry_form_photo_path }}" alt="Foto formulir nilai industri" width="120" height="80" loading="lazy" decoding="async" class="h-20 w-auto rounded-md border border-field"></a>
                                    @endif
                                    <input type="file" id="industry_form_photo-{{ $pid }}" name="industry_form_photo" accept="image/*" class="field"></div>
                                <div><label class="text-sm" for="industry_notes-{{ $pid }}">Catatan industri</label>
                                    <textarea id="industry_notes-{{ $pid }}" name="industry_notes" rows="2" class="field">{{ old('industry_notes', $assessment?->industry_notes) }}</textarea></div>
                                <div><label class="text-sm" for="teacher_notes-{{ $pid }}">Catatan guru</label>
                                    <textarea id="teacher_notes-{{ $pid }}" name="teacher_notes" rows="2" class="field">{{ old('teacher_notes', $assessment?->teacher_notes) }}</textarea></div>
                            </fieldset>
                        </details>

                        @if($assessment?->achievement_description)<p class="text-sm"><strong>Deskripsi capaian:</strong> {{ $assessment->achievement_description }}</p>@endif

                        @if($final)
                            <p class="text-sm font-semibold text-emerald-strong">Nilai final terkunci (versi {{ $assessment->version }}).</p>
                        @else
                            <div class="flex flex-wrap gap-2">
                                <button name="finalize" value="1" class="btn btn-primary btn-sm">Finalkan nilai</button>
                                <button name="finalize" value="0" class="btn btn-outline btn-sm">Simpan draf</button>
                            </div>
                        @endif
                    </form>

                    @if($final)
                        <details>
                            <summary class="link text-sm min-h-11 flex items-center">Ubah nilai final</summary>
                            <form method="POST" action="{{ route('teacher.assessments.revision', $placement) }}" class="flex flex-wrap gap-2 mt-2 items-end">
                                @csrf
                                <div class="grow"><label class="label" for="rev-{{ $pid }}">Alasan</label><input id="rev-{{ $pid }}" name="reason" class="field" required minlength="10"></div>
                                <button class="btn btn-warn btn-sm">Buka revisi</button>
                            </form>
                        </details>
                    @endif
                    @if($assessment && $assessment->versions->isNotEmpty())
                        <details>
                            <summary class="link text-sm min-h-11 flex items-center">Riwayat nilai ({{ $assessment->versions->count() }})</summary>
                            <ul class="timeline mt-2">
                                @foreach($assessment->versions as $v)<li><time>{{ $v->created_at->translatedFormat('j M Y H:i') }}</time> Versi {{ $v->version }}: {{ number_format($v->snapshot['final_score'] ?? 0, 2) }} ({{ $v->snapshot['predicate'] ?? '-' }}) · {{ $v->reason }}</li>@endforeach
                            </ul>
                        </details>
                    @endif
                </div>
            </details>
        @endforeach
    @endif
</div>
@endsection
