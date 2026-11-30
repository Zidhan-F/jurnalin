<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Support\BillingTerm;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Jangka waktu PKL di dalam periode. Kelas memilih jangka waktu; grup penempatan mengikutinya. */
class PeriodTerm extends Model
{
    use BelongsToSchool, HasUuids;

    protected $fillable = ['school_id', 'pkl_period_id', 'start_date', 'end_date'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date'];
    }

    public function term(): BillingTerm
    {
        return BillingTerm::of($this->start_date, $this->end_date);
    }

    public function label(): string
    {
        return 'PKL '.$this->term()->label();
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(PklPeriod::class, 'pkl_period_id');
    }

    public function classes(): HasMany
    {
        return $this->hasMany(PeriodClass::class);
    }

    public function groups(): HasMany
    {
        return $this->hasMany(PlacementGroup::class);
    }
}
