<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\SchoolStatus;
use App\Models\School;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sekolah aktif yang perlu disapa tim platform: belum memakai Jurnalin, atau pemakaiannya turun tajam.
 * Hanya hitungan agregat per sekolah; tidak membuka data siswa.
 */
final class SchoolHealth
{
    /**
     * @param  Collection<int, School>  $schools
     * @return Collection<int, array{school: School, reason: string}>
     */
    public static function atRisk(Collection $schools): Collection
    {
        $active = $schools->where('status', SchoolStatus::Active);
        if ($active->isEmpty()) {
            return collect();
        }
        $ids = $active->pluck('id');
        $journals = DB::table('journals')->whereIn('school_id', $ids)->where('created_at', '>=', now()->subDays(14))
            ->selectRaw('school_id, sum(case when created_at >= ? then 1 else 0 end) as recent, sum(case when created_at < ? then 1 else 0 end) as previous', [now()->subDays(7), now()->subDays(7)])
            ->groupBy('school_id')->get()->keyBy('school_id');
        $placements = DB::table('placements')->whereIn('school_id', $ids)->where('status', 'active')
            ->selectRaw('school_id, count(*) as total')->groupBy('school_id')->pluck('total', 'school_id');

        return $active->map(function (School $school) use ($journals, $placements): ?array {
            $recent = (int) ($journals[$school->id]->recent ?? 0);
            $previous = (int) ($journals[$school->id]->previous ?? 0);
            $students = (int) ($placements[$school->id] ?? 0);
            $reason = match (true) {
                $students === 0 && ($school->verified_at ?? $school->created_at)?->lt(now()->subDays(14)) => 'Belum ada siswa PKL aktif sejak diaktifkan',
                $students > 0 && $recent === 0 => 'Tidak ada jurnal dalam 7 hari terakhir',
                $previous >= 5 && $recent < $previous / 2 => "Jurnal turun dari {$previous} ke {$recent} per minggu",
                default => null,
            };

            return $reason ? ['school' => $school, 'reason' => $reason] : null;
        })->filter()->values();
    }
}
