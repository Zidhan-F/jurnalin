@extends('mentor.layout')
@section('title', 'Pantau PKL '.$student->user->name)
@section('subtitle', 'Pantau PKL untuk orang tua')

@section('content')
    <h1 class="text-2xl font-bold text-navy">{{ $student->user->name }}</h1>
    @if(! $placement)
        <p class="text-muted mt-3">Belum ada penempatan PKL aktif.</p>
    @else
        <p class="text-muted mt-1">{{ $placement->company->name }} · {{ \Carbon\Carbon::parse($placement->termStart())->translatedFormat('j M Y') }} s.d. {{ \Carbon\Carbon::parse($placement->termEnd())->translatedFormat('j M Y') }}</p>

        <section class="mt-6">
            <h2 class="font-semibold">Hari ini, {{ $today->translatedFormat('l j F') }}</h2>
            @if($todayAttendance)
                <p class="mt-1">{{ in_array($todayAttendance->status->value, ['sick', 'permission'], true) ? 'Izin atau sakit.' : 'Sudah presensi pukul '.($todayAttendance->check_in_at?->timezone($student->school->timezone)->format('H:i') ?? '-').'.' }}</p>
            @elseif($placement->isScheduledDay($today))
                <p class="mt-1">Belum presensi.</p>
            @else
                <p class="mt-1 text-muted">Hari ini bukan hari kerja PKL.</p>
            @endif
        </section>

        <section class="mt-6">
            <h2 class="font-semibold">Dua minggu terakhir</h2>
            <p class="mt-1">Hadir {{ $present }} hari · Izin/sakit {{ $excused }} hari · Tidak tercatat {{ $missing }} hari</p>
        </section>

        <section class="mt-6">
            <h2 class="font-semibold">Kegiatan terakhir</h2>
            <ul class="mt-2 divide-y divide-rule">
                @forelse($journals as $j)
                    <li class="py-2"><span class="text-muted tabular-nums">{{ $j->journal_date->translatedFormat('j M') }}</span> · {{ $j->activity_title }}</li>
                @empty
                    <li class="py-2 text-muted">Belum ada jurnal.</li>
                @endforelse
            </ul>
        </section>

        @if($placement->teacher)
            <section class="mt-6">
                <h2 class="font-semibold">Guru pembimbing</h2>
                <p class="mt-1">{{ $placement->teacher->user->name }}
                    @if($placement->teacher->user->phone)
                        · <a class="document-link" target="_blank" rel="noopener" href="{{ \App\Support\Notify::waShare($placement->teacher->user->phone, 'Selamat siang, saya orang tua/wali '.$student->user->name.'.') }}">Hubungi via WA</a>
                    @endif
                </p>
            </section>
        @endif
    @endif
@endsection
