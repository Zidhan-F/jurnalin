@extends('layouts.app', ['title' => $period->name.' | Jurnalin'])
@section('content')
@php
    $day = fn ($date) => \Carbon\Carbon::parse($date)->translatedFormat('j M Y');
    $short = fn ($t) => $t->term()->durationLabel().' · '.$day($t->start_date).' s.d. '.$day($t->end_date);
    $termName = fn ($id) => ($t = $terms->firstWhere('id', $id)) ? $short($t) : 'Sepanjang periode';
    $steps = [
        'jangka' => ['Lama PKL', $terms->isNotEmpty()],
        'kelas' => ['Kelas', $classes->isNotEmpty()],
        'grup' => ['Grup', $placementGroups->isNotEmpty()],
    ];
    $next = ['jangka' => ['kelas', 'Lanjut: pilih kelas'], 'kelas' => ['grup', 'Lanjut: buat grup']];
    $fmt = fn ($t) => substr((string) $t, 0, 5);
    $oneTerm = $terms->count() === 1 ? $terms->first() : null;
@endphp
<div class="stack">
    <header class="stack-sm">
        <a class="link text-sm" href="{{ route('admin.periods') }}">Daftar periode</a>
        <h1 class="text-2xl font-bold text-ink">{{ $period->name }}</h1>
        <p class="hint">{{ $day($period->start_date) }} s.d. {{ $day($period->end_date) }} · <a class="link" href="{{ route('admin.payments', ['period' => $period->id]) }}">Pembayaran</a> · <a class="link" href="{{ route('admin.periods.show', ['period' => $period, 'tab' => 'penempatan']) }}">Semua siswa ({{ $placements->total() }})</a></p>
    </header>

    <nav aria-label="Langkah">
        <ol class="flex flex-wrap gap-2">
            @foreach($steps as $key => [$label, $done])
                <li><a href="{{ route('admin.periods.show', ['period' => $period, 'tab' => $key]) }}" @if($tab === $key) aria-current="step" @endif
                    class="btn btn-sm {{ $tab === $key ? 'btn-navy' : 'btn-outline' }}">
                    {{ $loop->iteration }}. {{ $label }} @if($done)<x-icon name="check" class="size-4" /><span class="sr-only">(selesai)</span>@endif</a></li>
            @endforeach
        </ol>
    </nav>

    {{-- 1. LAMA PKL --}}
    @if($tab === 'jangka')
        <section class="stack-sm max-w-2xl">
            <p class="hint">Tagihan sesuai lama PKL, lalu gratis 1 bulan untuk menyelesaikan jurnal.</p>
            @foreach($terms as $t)
                <details class="card">
                    <summary class="flex flex-wrap justify-between gap-2 min-h-11 items-center">
                        <strong>{{ $short($t) }}</strong>
                        <span class="hint">{{ $t->classes_count }} kelas · {{ $termStudents[$t->id] ?? 0 }} siswa</span>
                    </summary>
                    <form method="POST" action="{{ route('admin.periods.terms.update', [$period, $t]) }}" class="stack-sm mt-3">
                        @csrf
                        @include('spec.partials.term-fields', ['period' => $period, 'group' => $t, 'idPrefix' => 'te-'.$t->id])
                        <div class="flex flex-wrap gap-3 items-center">
                            <button class="btn btn-outline btn-sm">Simpan</button>
                            @if($t->classes_count === 0 && $t->groups_count === 0)
                                <button form="del-term-{{ $t->id }}" class="link text-sm text-danger">Hapus</button>
                            @endif
                        </div>
                    </form>
                    <form id="del-term-{{ $t->id }}" method="POST" action="{{ route('admin.periods.terms.destroy', [$period, $t]) }}">@csrf</form>
                </details>
            @endforeach
            <form method="POST" action="{{ route('admin.periods.terms.store', $period) }}" class="card stack-sm">
                @csrf
                <h2 class="section-title">{{ $terms->isEmpty() ? 'Berapa lama PKL-nya?' : 'Tambah lama PKL lain' }}</h2>
                @include('spec.partials.term-fields', ['period' => $period, 'group' => null, 'idPrefix' => 't'])
                @error('duration')<p class="field-error">{{ $message }}</p>@enderror
                <button class="btn btn-primary btn-sm self-start">Simpan</button>
            </form>
        </section>
    @endif

    {{-- 2. KELAS --}}
    @if($tab === 'kelas')
        <section class="stack-sm max-w-2xl">
            @if($terms->isEmpty())
                <p class="callout callout-warn">Isi lama PKL dulu. <a class="link" href="{{ route('admin.periods.show', ['period' => $period, 'tab' => 'jangka']) }}">Isi lama PKL</a></p>
            @else
                <form method="POST" action="{{ route('admin.periods.classes.store', $period) }}" class="card stack-sm">
                    @csrf
                    <h2 class="section-title">Kelas mana yang ikut?</h2>
                    <div class="grid sm:grid-cols-2 gap-2">
                        <div><label class="label" for="class-name">Kelas</label>
                            @if($classOptions->isNotEmpty())
                                <select id="class-name" name="name" required class="field"><option value="">Pilih kelas</option>@foreach($classOptions as $c)<option @selected(old('name') === $c)>{{ $c }}</option>@endforeach</select>
                            @else
                                <input id="class-name" name="name" required maxlength="64" class="field" placeholder="Contoh: XII Perhotelan 1" value="{{ old('name') }}">
                            @endif
                            @error('name')<p class="field-error">{{ $message }}</p>@enderror</div>
                        @if($oneTerm)
                            <input type="hidden" name="period_term_id" value="{{ $oneTerm->id }}">
                            <div><span class="label">Lama PKL</span><p class="field bg-stone">{{ $short($oneTerm) }}</p></div>
                        @else
                            <div><label class="label" for="class-term">Lama PKL</label>
                                <select id="class-term" name="period_term_id" required class="field"><option value="">Pilih</option>@foreach($terms as $t)<option value="{{ $t->id }}" @selected(old('period_term_id') === $t->id)>{{ $short($t) }}</option>@endforeach</select>
                                @error('period_term_id')<p class="field-error">{{ $message }}</p>@enderror</div>
                        @endif
                    </div>
                    <p class="hint">Semua siswa di kelas itu otomatis ikut.</p>
                    <button class="btn btn-primary btn-sm self-start">Tambah kelas</button>
                </form>
            @endif

            @foreach($classes as $class)
                <details class="card">
                    <summary class="flex flex-wrap justify-between gap-2 min-h-11 items-center">
                        <span><strong>{{ $class->name }}</strong> <span class="hint">· {{ $class->members->count() }} siswa</span></span>
                        <span class="hint">{{ $termName($class->period_term_id) }}</span>
                    </summary>
                    <ul class="divide-y divide-rule mt-2">
                        @foreach($class->members->sortBy('user.name') as $s)
                            <li class="flex justify-between items-center gap-2 py-2 text-sm">
                                <span>{{ $s->user->name }}</span>
                                <form method="POST" action="{{ route('admin.periods.classes.remove-member', [$period, $class, $s]) }}">@csrf<button class="link text-sm" aria-label="Keluarkan {{ $s->user->name }} dari {{ $class->name }}">Keluarkan</button></form>
                            </li>
                        @endforeach
                    </ul>
                    <details class="mt-2">
                        <summary class="link text-sm min-h-11 flex items-center">Atur kelas ini</summary>
                        <div class="stack-sm mt-2">
                            @if($class->members->isNotEmpty())
                                <form method="POST" action="{{ route('admin.periods.classes.cards', [$period, $class]) }}" target="_blank">
                                    @csrf
                                    <button class="btn btn-outline btn-sm">Cetak kartu masuk ({{ $class->members->count() }} siswa)</button>
                                    <span class="hint block mt-1">Kartu QR untuk masuk tanpa sandi, sekali pakai, berlaku 7 hari.</span>
                                </form>
                            @endif
                            @if($unclassed->isNotEmpty())
                                <form method="POST" action="{{ route('admin.periods.classes.members', [$period, $class]) }}" class="flex flex-wrap gap-2 items-end">
                                    @csrf
                                    <div class="grow"><label class="label" for="add-{{ $class->id }}">Tambah siswa</label>
                                        <select id="add-{{ $class->id }}" name="student_ids[]" class="field" required><option value="">Pilih siswa</option>@foreach($unclassed as $s)<option value="{{ $s->id }}">{{ $s->user->name }} · {{ $s->class_name }}</option>@endforeach</select></div>
                                    <button class="btn btn-outline btn-sm">Tambah</button>
                                </form>
                            @endif
                            @if($terms->count() > 1 || ($terms->isNotEmpty() && ! $class->period_term_id))
                                <form method="POST" action="{{ route('admin.periods.classes.term', [$period, $class]) }}" class="flex flex-wrap gap-2 items-end">
                                    @csrf
                                    <div class="grow"><label class="label" for="ct-{{ $class->id }}">Lama PKL</label>
                                        <select id="ct-{{ $class->id }}" name="period_term_id" class="field">@foreach($terms as $t)<option value="{{ $t->id }}" @selected($class->period_term_id === $t->id)>{{ $short($t) }}</option>@endforeach</select></div>
                                    <button class="btn btn-outline btn-sm">Simpan</button>
                                </form>
                            @endif
                            <form method="POST" action="{{ route('admin.periods.classes.destroy', [$period, $class]) }}" onsubmit="return confirm('Hapus {{ $class->name }} dari periode ini?')">@csrf<button class="link text-sm text-danger">Hapus kelas</button></form>
                        </div>
                    </details>
                </details>
            @endforeach
        </section>
    @endif

    {{-- 3. GRUP --}}
    @if($tab === 'grup')
        <section class="stack-sm max-w-2xl">
            @if($ungrouped->isNotEmpty())
                <p class="callout callout-warn text-sm"><strong>{{ $ungrouped->count() }} siswa belum punya grup.</strong></p>
            @endif
            @if($suggestions->isNotEmpty())
                <details class="card" open>
                    <summary class="font-semibold min-h-11 flex items-center">Saran penempatan ({{ $suggestions->count() }})</summary>
                    <form method="POST" action="{{ route('admin.periods.groups.suggestions', $period) }}" class="stack-sm mt-2">
                        @csrf
                        <p class="hint">Hapus centang yang tidak sesuai, lalu terapkan.</p>
                        <ul class="divide-y divide-rule">
                            @foreach($suggestions as $sg)
                                <li class="py-2 text-sm">
                                    <label class="flex items-start gap-2">
                                        <input type="checkbox" name="pairs[{{ $sg['student_id'] }}]" value="{{ $sg['group']->id }}" checked class="mt-1">
                                        <span><strong>{{ $sg['name'] }}</strong> ke {{ $sg['group']->name }}<br><span class="hint">{{ $sg['reason'] }}</span></span>
                                    </label>
                                </li>
                            @endforeach
                        </ul>
                        <button class="btn btn-primary btn-sm self-start">Terapkan saran</button>
                    </form>
                </details>
            @endif

            @foreach($placementGroups as $g)
                <details class="card">
                    <summary class="flex flex-wrap justify-between gap-2 min-h-11 items-center">
                        <span><strong>{{ $g->name }}</strong> <span class="hint">· {{ $g->placements->count() }} siswa</span><br>
                            <span class="hint">{{ $g->teacher->user->name }} · {{ $g->period_term_id ? $termName($g->period_term_id) : $g->term()->durationLabel() }}</span></span>
                    </summary>
                    <ul class="divide-y divide-rule mt-2">
                        @forelse($g->placements->sortBy('student.user.name') as $p)
                            <li class="flex justify-between items-center gap-2 py-2 text-sm">
                                <a class="link" href="{{ route('monitor.participant', $p) }}">{{ $p->student->user->name }}</a>
                                <form method="POST" action="{{ route('admin.periods.groups.remove-member', [$period, $g, $p]) }}">@csrf<button class="link text-sm" aria-label="Keluarkan {{ $p->student->user->name }} dari grup">Keluarkan</button></form>
                            </li>
                        @empty
                            <li class="hint py-2">Belum ada siswa.</li>
                        @endforelse
                    </ul>
                    @php $addable = $ungrouped->filter(fn ($p) => ! $g->period_term_id || ! $p['term'] || $p['term'] === $g->period_term_id); @endphp
                    @if($addable->isNotEmpty())
                        <form method="POST" action="{{ route('admin.periods.groups.members', [$period, $g]) }}" class="stack-sm mt-3">
                            @csrf
                            <p class="label">Tambah siswa</p>
                            <div class="grid gap-1 max-h-48 overflow-y-auto">
                                @foreach($addable as $p)
                                    <label class="flex items-center gap-2 text-sm min-h-9"><input type="checkbox" name="student_ids[]" value="{{ $p['id'] }}"> {{ $p['name'] }} <span class="hint">· {{ $p['class'] }}</span></label>
                                @endforeach
                            </div>
                            <button class="btn btn-outline btn-sm self-start">Tambah</button>
                        </form>
                    @endif
                    <details class="mt-2">
                        <summary class="link text-sm min-h-11 flex items-center">Atur grup ini</summary>
                        <form method="POST" action="{{ route('admin.periods.groups.update', [$period, $g]) }}" class="grid sm:grid-cols-2 gap-2 mt-2">
                            @csrf
                            <div class="sm:col-span-2"><label class="label" for="e-name-{{ $g->id }}">Nama grup</label><input id="e-name-{{ $g->id }}" name="name" required maxlength="100" class="field" value="{{ $g->name }}"></div>
                            <div><label class="label" for="e-teacher-{{ $g->id }}">Guru pembimbing</label>
                                <select id="e-teacher-{{ $g->id }}" name="teacher_id" class="field">@foreach($teachers as $t)<option value="{{ $t->id }}" @selected($g->teacher_id === $t->id)>{{ $t->user->name }} ({{ $t->active_load }}/{{ $t->max_mentees }})</option>@endforeach</select></div>
                            <div><label class="label" for="e-div-{{ $g->id }}">Divisi</label><input id="e-div-{{ $g->id }}" name="department_divisi" maxlength="100" class="field" value="{{ $g->department_divisi }}"></div>
                            <div><label class="label" for="e-start-{{ $g->id }}">Jam masuk</label><input id="e-start-{{ $g->id }}" name="work_start_time" type="time" required class="field" value="{{ $fmt($g->work_start_time) }}"></div>
                            <div><label class="label" for="e-end-{{ $g->id }}">Jam pulang</label><input id="e-end-{{ $g->id }}" name="work_end_time" type="time" required class="field" value="{{ $fmt($g->work_end_time) }}"></div>
                            <label class="flex items-start gap-2 sm:col-span-2"><input type="checkbox" name="works_on_holidays" value="1" class="mt-1" @checked($g->works_on_holidays)> <span>Tetap masuk saat hari libur <span class="hint block">Untuk tempat yang tetap buka, misalnya hotel, restoran, atau rumah sakit.</span></span></label>
                            <p class="hint sm:col-span-2">Berlaku untuk semua siswa di grup ini.</p>
                            <div class="sm:col-span-2 flex flex-wrap gap-3 items-center">
                                <button class="btn btn-navy btn-sm">Simpan</button>
                                <button form="del-group-{{ $g->id }}" class="link text-sm text-danger">Hapus grup</button>
                            </div>
                        </form>
                        <form id="del-group-{{ $g->id }}" method="POST" action="{{ route('admin.periods.groups.destroy', [$period, $g]) }}" onsubmit="return confirm('Hapus grup {{ $g->name }}? Siswanya tetap PKL, hanya tanpa grup.')">@csrf</form>
                    </details>
                </details>
            @endforeach

            <form method="POST" action="{{ route('admin.periods.groups.store', $period) }}" class="card stack-sm" x-data="{ term: @js(old('period_term_id', $oneTerm?->id ?? '')) }">
                @csrf
                <h2 class="section-title">{{ $placementGroups->isEmpty() ? 'Buat grup pertama' : 'Buat grup baru' }}</h2>
                <p class="hint">Satu grup = satu tempat PKL + satu guru pembimbing.</p>
                <div class="grid sm:grid-cols-2 gap-2">
                    <div><label class="label" for="g-company">Tempat PKL</label>
                        <select id="g-company" name="company_id" required class="field"><option value="">Pilih</option>@foreach($companies as $c)<option value="{{ $c->id }}" @selected(old('company_id') === $c->id)>{{ $c->name }}</option>@endforeach</select></div>
                    <div><label class="label" for="g-teacher">Guru pembimbing</label>
                        <select id="g-teacher" name="teacher_id" required class="field"><option value="">Pilih</option>@foreach($teachers as $t)<option value="{{ $t->id }}" @selected(old('teacher_id') === $t->id)>{{ $t->user->name }} ({{ $t->active_load }}/{{ $t->max_mentees }})</option>@endforeach</select></div>
                    @if($oneTerm)
                        <input type="hidden" name="period_term_id" value="{{ $oneTerm->id }}">
                    @elseif($terms->isNotEmpty())
                        <div class="sm:col-span-2"><label class="label" for="g-term">Lama PKL</label>
                            <select id="g-term" name="period_term_id" required class="field" x-model="term"><option value="">Pilih</option>@foreach($terms as $t)<option value="{{ $t->id }}">{{ $short($t) }}</option>@endforeach</select>
                            @error('period_term_id')<p class="field-error">{{ $message }}</p>@enderror</div>
                    @endif
                </div>
                <fieldset>
                    <legend class="label">Siswa</legend>
                    <div class="grid gap-1 max-h-64 overflow-y-auto">
                        @forelse($ungrouped as $p)
                            <label class="flex items-center gap-2 text-sm min-h-9" x-show="! term || ! @js($p['term']) || term === @js($p['term'])"><input type="checkbox" name="student_ids[]" value="{{ $p['id'] }}"> {{ $p['name'] }} <span class="hint">· {{ $p['class'] }}</span></label>
                        @empty
                            <p class="hint">Semua siswa sudah punya grup.</p>
                        @endforelse
                    </div>
                </fieldset>
                <details>
                    <summary class="link text-sm min-h-11 flex items-center">Pengaturan lain (opsional)</summary>
                    <div class="grid sm:grid-cols-2 gap-2 mt-2">
                        <div class="sm:col-span-2"><label class="label" for="g-name">Nama grup</label><input id="g-name" name="name" maxlength="100" class="field" placeholder="Otomatis dari nama tempat PKL" value="{{ old('name') }}">
                            @error('name')<p class="field-error">{{ $message }}</p>@enderror</div>
                        <div class="sm:col-span-2"><label class="label" for="g-div">Divisi</label><input id="g-div" name="department_divisi" maxlength="100" class="field" placeholder="Contoh: Housekeeping" value="{{ old('department_divisi') }}"></div>
                        <div><label class="label" for="g-start">Jam masuk</label><input id="g-start" name="work_start_time" type="time" required class="field" value="{{ old('work_start_time', '08:00') }}"></div>
                        <div><label class="label" for="g-end">Jam pulang</label><input id="g-end" name="work_end_time" type="time" required class="field" value="{{ old('work_end_time', '16:00') }}"></div>
                        <label class="flex items-start gap-2 sm:col-span-2"><input type="checkbox" name="works_on_holidays" value="1" class="mt-1" @checked(old('works_on_holidays'))> <span>Tetap masuk saat hari libur <span class="hint block">Untuk tempat yang tetap buka, misalnya hotel, restoran, atau rumah sakit.</span></span></label>
                    </div>
                </details>
                <button class="btn btn-primary btn-sm self-start">Buat grup</button>
            </form>
        </section>
    @endif

    @if(isset($next[$tab]) && $steps[$tab][1])
        <a class="btn btn-navy btn-sm self-start" href="{{ route('admin.periods.show', ['period' => $period, 'tab' => $next[$tab][0]]) }}">{{ $next[$tab][1] }}</a>
    @endif

    {{-- SEMUA SISWA --}}
    @if($tab === 'penempatan')
        <section class="stack-sm max-w-2xl">
            @forelse($placements as $placement)
                <article class="card">
                    <h2 class="font-semibold"><a class="link" href="{{ route('monitor.participant', $placement) }}">{{ $placement->student->user->name }}</a></h2>
                    <p class="text-sm">{{ $placement->company->name }} · {{ $placement->teacher->user->name }}{{ $placement->group ? ' · '.$placement->group->name : '' }}</p>
                    <p class="hint">{{ $placement->attendances_count }} hadir · {{ $placement->journals_count }} jurnal · Nilai: {{ $placement->assessment?->final_score ?? '-' }}</p>
                </article>
            @empty
                <div class="empty">Belum ada siswa. <a class="link" href="{{ route('admin.periods.show', ['period' => $period, 'tab' => 'grup']) }}">Buat grup</a></div>
            @endforelse
            {{ $placements->links() }}
        </section>
    @endif
</div>
@endsection
