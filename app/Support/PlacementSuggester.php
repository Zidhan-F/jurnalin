<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\PlacementStatus;
use App\Models\Placement;
use App\Models\PlacementGroup;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Saran penempatan sederhana untuk siswa yang belum punya grup.
 * Dasar pertimbangan: jurusan pernah ditempatkan di tempat itu, bidang usaha cocok dengan jurusan,
 * sisa kuota mitra, dan beban guru. Admin tetap memutuskan; saran tidak menyimpan apa pun.
 */
final class PlacementSuggester
{
    /**
     * @param  Collection<int, array{id:string, name:string, class:?string, term:?string, placement:?Placement}>  $ungrouped
     * @param  Collection<int, PlacementGroup>  $groups
     * @return Collection<int, array{student_id:string, name:string, group:PlacementGroup, reason:string}>
     */
    public static function suggest(string $periodId, Collection $ungrouped, Collection $groups): Collection
    {
        if ($ungrouped->isEmpty() || $groups->isEmpty()) {
            return collect();
        }
        $majors = DB::table('students')->whereIn('id', $ungrouped->pluck('id'))->pluck('major', 'id');
        // Jurusan yang pernah ditempatkan di tiap tempat PKL (periode mana pun).
        $history = DB::table('placements as p')->join('students as s', 's.id', '=', 'p.student_id')
            ->whereIn('p.company_id', $groups->pluck('company_id')->unique())->whereNotNull('s.major')
            ->select('p.company_id', 's.major', DB::raw('count(*) as total'))->groupBy('p.company_id', 's.major')->get()
            ->groupBy('company_id')->map(fn ($rows) => $rows->pluck('total', 'major'));
        $quota = DB::table('partner_quotas')->where('pkl_period_id', $periodId)->whereIn('company_id', $groups->pluck('company_id')->unique())
            ->selectRaw('company_id, sum(capacity) as capacity')->groupBy('company_id')->pluck('capacity', 'company_id');
        $filled = Placement::query()->where('pkl_period_id', $periodId)->where('status', PlacementStatus::Active)
            ->selectRaw('company_id, count(*) as total')->groupBy('company_id')->pluck('total', 'company_id')->map(fn ($v) => (int) $v)->all();
        $load = Placement::query()->where('status', PlacementStatus::Active)->whereIn('teacher_id', $groups->pluck('teacher_id')->unique())
            ->selectRaw('teacher_id, count(*) as total')->groupBy('teacher_id')->pluck('total', 'teacher_id')->map(fn ($v) => (int) $v)->all();
        $members = $groups->mapWithKeys(fn ($g) => [$g->id => $g->placements->count()])->all();

        $result = collect();
        foreach ($ungrouped as $student) {
            $major = (string) ($majors[$student['id']] ?? '');
            $best = null;
            foreach ($groups as $g) {
                if ($g->period_term_id && $student['term'] && $student['term'] !== $g->period_term_id) {
                    continue;
                }
                if ($student['placement'] && $student['placement']->company_id !== $g->company_id) {
                    continue;
                }
                $isNew = $student['placement'] === null;
                if ($isNew && isset($quota[$g->company_id]) && ($filled[$g->company_id] ?? 0) >= (int) $quota[$g->company_id]) {
                    continue;
                }
                if (($load[$g->teacher_id] ?? 0) >= $g->teacher->max_mentees && $student['placement']?->teacher_id !== $g->teacher_id) {
                    continue;
                }
                $past = $major !== '' ? (int) ($history[$g->company_id][$major] ?? 0) : 0;
                $fits = $major !== '' && $g->company->industry_type && str_contains(mb_strtolower($g->company->industry_type), mb_strtolower($major));
                $score = ($student['placement'] ? 10 : 0) + min($past, 5) + ($fits ? 3 : 0) - ($members[$g->id] ?? 0) * 0.1;
                if ($best === null || $score > $best['score']) {
                    $reason = $student['placement'] ? 'Sudah ditempatkan di tempat ini'
                        : ($past > 0 ? "Jurusan {$major} pernah PKL di sini" : ($fits ? 'Bidang usaha cocok dengan jurusan' : 'Masih ada tempat'));
                    $best = ['score' => $score, 'group' => $g, 'reason' => $reason];
                }
            }
            if ($best === null) {
                continue;
            }
            $g = $best['group'];
            $members[$g->id] = ($members[$g->id] ?? 0) + 1;
            if ($student['placement'] === null) {
                $filled[$g->company_id] = ($filled[$g->company_id] ?? 0) + 1;
            }
            if ($student['placement']?->teacher_id !== $g->teacher_id) {
                $load[$g->teacher_id] = ($load[$g->teacher_id] ?? 0) + 1;
            }
            $result->push(['student_id' => $student['id'], 'name' => $student['name'], 'group' => $g, 'reason' => $best['reason']]);
        }

        return $result;
    }
}
