<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Grup penempatan: sekumpulan siswa di satu tempat PKL dengan satu guru pembimbing. */
class PlacementGroup extends Model
{
    use BelongsToSchool, HasUuids;

    protected $fillable = ['school_id', 'pkl_period_id', 'name', 'company_id', 'teacher_id', 'department_divisi', 'work_start_time', 'work_end_time', 'start_date', 'end_date', 'period_term_id', 'works_on_holidays'];

    public function periodTerm(): BelongsTo
    {
        return $this->belongsTo(PeriodTerm::class);
    }

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'works_on_holidays' => 'boolean'];
    }

    public function term(): \App\Support\BillingTerm
    {
        $period = $this->period;

        return \App\Support\BillingTerm::of($this->start_date ?? $period->start_date, $this->end_date ?? $period->end_date);
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(PklPeriod::class, 'pkl_period_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function placements(): HasMany
    {
        return $this->hasMany(Placement::class);
    }
}
