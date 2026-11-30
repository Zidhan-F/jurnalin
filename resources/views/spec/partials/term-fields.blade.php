@php
    $pStart = $period->start_date->toDateString();
    $pEnd = $period->end_date->toDateString();
    $gStart = $group?->start_date?->toDateString();
    $gEnd = $group?->end_date?->toDateString();
    if ($gStart && $gStart === $pStart && $gEnd === $pEnd) {
        $gStart = null;
    }
    $current = 'period';
    if ($gStart) {
        $current = 'custom';
        foreach ([1, 3, 6] as $m) {
            if (\App\Support\BillingTerm::endAfterMonths($gStart, $m)->toDateString() === $gEnd) { $current = (string) $m; }
        }
    }
    $months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agt', 'Sep', 'Okt', 'Nov', 'Des'];
@endphp
<fieldset class="stack-sm" x-data="{
        mode: @js(old('duration', $current)),
        start: @js(old('start_date', $gStart ?? $pStart)),
        end: @js(old('end_date', $gEnd ?? $pEnd)),
        periodEnd: @js($pEnd),
        months: @js($months),
        get finish() {
            if (this.mode === 'period') return this.periodEnd;
            if (this.mode === 'custom') return this.end;
            if (! this.start) return null;
            const [y, m, d] = this.start.split('-').map(Number);
            const target = new Date(Date.UTC(y, m - 1 + Number(this.mode), 1));
            const last = new Date(Date.UTC(target.getUTCFullYear(), target.getUTCMonth() + 1, 0)).getUTCDate();
            const end = new Date(Date.UTC(target.getUTCFullYear(), target.getUTCMonth(), Math.min(d, last)));
            end.setUTCDate(end.getUTCDate() - 1);
            return end.toISOString().slice(0, 10);
        },
        nice(v) { if (! v) return '-'; const [y, m, d] = v.split('-'); return Number(d) + ' ' + this.months[Number(m) - 1] + ' ' + y; },
    }">
    <legend class="label">Lama PKL</legend>
    <div class="flex flex-wrap gap-2">
        @foreach(['1' => '1 bulan', '3' => '3 bulan', '6' => '6 bulan', 'period' => 'Sepanjang periode', 'custom' => 'Pilih tanggal'] as $value => $label)
            <label class="btn btn-sm cursor-pointer" :class="mode === @js($value) ? 'btn-navy' : 'btn-outline'">
                <input type="radio" name="duration" value="{{ $value }}" x-model="mode" class="sr-only"> {{ $label }}
            </label>
        @endforeach
    </div>
    <div class="grid grid-cols-2 gap-2" x-show="mode !== 'period'" x-cloak>
        <div><label class="label" for="{{ $idPrefix }}-start">Mulai</label>
            <input id="{{ $idPrefix }}-start" name="start_date" type="date" class="field" x-model="start" min="{{ $pStart }}" max="{{ $pEnd }}" :disabled="mode === 'period'" :required="mode !== 'period'"></div>
        <div x-show="mode === 'custom'"><label class="label" for="{{ $idPrefix }}-end">Selesai</label>
            <input id="{{ $idPrefix }}-end" name="end_date" type="date" class="field" x-model="end" :min="start" max="{{ $pEnd }}" :disabled="mode !== 'custom'" :required="mode === 'custom'"></div>
    </div>
    <p class="text-sm" aria-live="polite">
        <span x-text="nice(mode === 'period' ? @js($pStart) : start)"></span> s.d. <strong x-text="nice(finish)"></strong>
        <span x-show="finish > periodEnd" class="field-error">Melewati akhir periode. Majukan tanggal mulai.</span>
    </p>
    @error('start_date')<p class="field-error">{{ $message }}</p>@enderror
    @error('end_date')<p class="field-error">{{ $message }}</p>@enderror
</fieldset>
