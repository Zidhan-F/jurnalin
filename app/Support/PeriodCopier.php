<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\PeriodClass;
use App\Models\PeriodTerm;
use App\Models\PklPeriod;
use App\Models\PlacementGroup;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Salin susunan periode lama ke periode baru: jangka waktu (digeser mengikuti tanggal mulai baru),
 * kelas, dan grup (tempat PKL + guru). Siswa tidak ikut disalin karena berganti tiap tahun.
 */
final class PeriodCopier
{
    /** @return array{terms:int, classes:int, groups:int} */
    public static function copy(PklPeriod $from, PklPeriod $to): array
    {
        return DB::transaction(function () use ($from, $to): array {
            $shift = (int) CarbonImmutable::parse($from->start_date)->diffInDays(CarbonImmutable::parse($to->start_date), false);
            $newEnd = CarbonImmutable::parse($to->end_date);
            $termMap = [];
            foreach (PeriodTerm::query()->where('pkl_period_id', $from->id)->orderBy('start_date')->get() as $term) {
                $start = CarbonImmutable::parse($term->start_date)->addDays($shift);
                $end = CarbonImmutable::parse($term->end_date)->addDays($shift)->min($newEnd);
                if ($start->greaterThan($newEnd)) {
                    continue;
                }
                $termMap[$term->id] = PeriodTerm::query()->firstOrCreate(
                    ['pkl_period_id' => $to->id, 'start_date' => $start->toDateString(), 'end_date' => $end->toDateString()],
                    ['school_id' => $to->school_id],
                );
            }

            $classes = 0;
            foreach (PeriodClass::query()->where('pkl_period_id', $from->id)->get() as $class) {
                PeriodClass::query()->create([
                    'school_id' => $to->school_id, 'pkl_period_id' => $to->id, 'name' => $class->name, 'major' => $class->major,
                    'period_term_id' => $termMap[$class->period_term_id]?->id ?? null,
                ]);
                $classes++;
            }

            $groups = 0;
            foreach (PlacementGroup::query()->where('pkl_period_id', $from->id)->get() as $group) {
                $term = $group->period_term_id ? ($termMap[$group->period_term_id] ?? null) : null;
                PlacementGroup::query()->create([
                    'school_id' => $to->school_id, 'pkl_period_id' => $to->id, 'name' => $group->name,
                    'company_id' => $group->company_id, 'teacher_id' => $group->teacher_id, 'department_divisi' => $group->department_divisi,
                    'work_start_time' => $group->work_start_time, 'work_end_time' => $group->work_end_time,
                    'period_term_id' => $term?->id, 'works_on_holidays' => $group->works_on_holidays,
                    'start_date' => $term?->start_date, 'end_date' => $term?->end_date,
                ]);
                $groups++;
            }

            return ['terms' => count($termMap), 'classes' => $classes, 'groups' => $groups];
        });
    }
}
