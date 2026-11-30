<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\ValueObjects\AssessmentRubric;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PklPeriod extends Model
{
    use BelongsToSchool, HasUuids;

    protected $fillable = [
        'school_id',
        'name',
        'academic_year',
        'start_date',
        'end_date',
        'min_required_days',
        'assessment_template',
        'is_active',
        'status',
        'work_days',
        'holidays',
        'late_tolerance_minutes',
        'require_location',
        'require_selfie',
        'backdate_days',
    ];

    /** Jangka waktu "seluruh periode" (tanggal sama dengan periode) ikut bergeser bila tanggal periode diubah. */
    protected static function booted(): void
    {
        static::updating(function (self $period): void {
            if (! $period->isDirty(['start_date', 'end_date'])) {
                return;
            }
            $oldStart = substr((string) $period->getRawOriginal('start_date'), 0, 10);
            $oldEnd = substr((string) $period->getRawOriginal('end_date'), 0, 10);
            $new = ['start_date' => $period->start_date->toDateString(), 'end_date' => $period->end_date->toDateString()];
            PeriodTerm::query()->where('pkl_period_id', $period->id)->whereDate('start_date', $oldStart)->whereDate('end_date', $oldEnd)->update($new);
            PlacementGroup::query()->where('pkl_period_id', $period->id)->whereDate('start_date', $oldStart)->whereDate('end_date', $oldEnd)->update($new);
        });
    }

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'min_required_days' => 'integer',
            'assessment_template' => 'array',
            'is_active' => 'boolean',
            'work_days' => 'array',
            'holidays' => 'array',
            'late_tolerance_minutes' => 'integer',
            'require_location' => 'boolean',
            'require_selfie' => 'boolean',
            'backdate_days' => 'integer',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function placements(): HasMany
    {
        return $this->hasMany(Placement::class);
    }

    /** Jumlah hari kalender dari tanggal mulai sampai selesai (inklusif). */
    public function totalDays(): int
    {
        return (int) $this->start_date->diffInDays($this->end_date) + 1;
    }

    public function term(): \App\Support\BillingTerm
    {
        return \App\Support\BillingTerm::of($this->start_date, $this->end_date);
    }

    public function billingCycles(): array
    {
        return $this->term()->cycles();
    }

    public function accessEndsFrom(\Carbon\CarbonImmutable $start): \Carbon\CarbonImmutable
    {
        return $this->term()->accessEndsFrom($start);
    }

    /** Label durasi untuk tampilan, misalnya "1 bulan", "6 bulan", "1 tahun", atau "18 hari". */
    public function durationLabel(): string
    {
        $months = (int) round($this->start_date->diffInMonths($this->end_date->copy()->addDay()));

        if ($months < 1) {
            return $this->totalDays().' hari';
        }

        return $months % 12 === 0 ? ($months / 12).' tahun' : $months.' bulan';
    }

    /** Hari kerja ISO (1 = Senin sampai 7 = Minggu). Default Senin sampai Jumat. */
    public function workDays(): array
    {
        return array_map('intval', $this->work_days ?: [1, 2, 3, 4, 5]);
    }

    /** @return list<array{date:string, label:string}> */
    public function holidayList(): array
    {
        return array_values(array_filter($this->holidays ?? [], fn ($h) => ! empty($h['date'])));
    }

    public function isHoliday(string $date): bool
    {
        return in_array($date, array_column($this->holidayList(), 'date'), true);
    }

    /** Hari terjadwal: dalam rentang (bawaan rentang periode), termasuk hari kerja, dan bukan hari libur (P03). */
    public function isScheduledDay(\Carbon\CarbonInterface $date, ?string $from = null, ?string $to = null, bool $ignoreHolidays = false): bool
    {
        $d = $date->toDateString();

        return $d >= ($from ?? $this->start_date->toDateString()) && $d <= ($to ?? $this->end_date->toDateString())
            && in_array($date->dayOfWeekIso, $this->workDays(), true) && ($ignoreHolidays || ! $this->isHoliday($d));
    }

    /** @return list<string> tanggal terjadwal sampai batas (inklusif), di dalam rentang (bawaan rentang periode). */
    public function scheduledDates(?\Carbon\CarbonInterface $until = null, ?string $from = null, ?string $to = null, bool $ignoreHolidays = false): array
    {
        $dates = [];
        $end = \Carbon\CarbonImmutable::parse($to ?? $this->end_date->toDateString());
        if ($until !== null && $until->toDateString() < $end->toDateString()) {
            $end = \Carbon\CarbonImmutable::parse($until->toDateString());
        }
        for ($d = \Carbon\CarbonImmutable::parse($from ?? $this->start_date->toDateString()); $d <= $end; $d = $d->addDay()) {
            if ($this->isScheduledDay($d, $from, $to, $ignoreHolidays)) {
                $dates[] = $d->toDateString();
            }
        }

        return $dates;
    }

    public function lateToleranceMinutes(): int
    {
        return $this->late_tolerance_minutes ?? $this->school->late_tolerance_minutes;
    }

    public function selfieRequired(): bool
    {
        return $this->require_selfie ?? $this->school->require_attendance_photo;
    }

    public const STATUS_LABELS = ['draft' => 'Draf', 'scheduled' => 'Terjadwal', 'active' => 'Aktif', 'completed' => 'Selesai', 'cancelled' => 'Batal'];

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? (string) $this->status;
    }

    public function rubric(): AssessmentRubric
    {
        return AssessmentRubric::fromArray($this->assessment_template ?? AssessmentRubric::defaultTemplate());
    }

    public function terms(): HasMany
    {
        return $this->hasMany(PeriodTerm::class)->orderBy('start_date')->orderBy('end_date');
    }

    public function classes(): HasMany
    {
        return $this->hasMany(PeriodClass::class);
    }

    public function placementGroups(): HasMany
    {
        return $this->hasMany(PlacementGroup::class);
    }

    /** Tanggal pengarsipan otomatis: 1 tahun sejak tanggal mulai (atau setelah tanggal selesai jika durasi penuh 1 tahun). */
    public function autoArchiveDate(): \Carbon\CarbonImmutable
    {
        return $this->start_date->toImmutable()->addYear()->max($this->end_date->toImmutable()->addDay());
    }

    /** Arsipkan otomatis seluruh periode aktif yang sudah melewati masa 1 tahun. */
    public static function archiveExpired(?\Carbon\CarbonInterface $today = null): int
    {
        $now = $today ? \Carbon\CarbonImmutable::parse($today->toDateString()) : \Carbon\CarbonImmutable::today();
        $archived = 0;

        self::query()
            ->where('is_active', true)
            ->whereDate('start_date', '<=', $now->subYear()->toDateString())
            ->whereDate('end_date', '<', $now->toDateString())
            ->get()
            ->each(function (self $period) use (&$archived): void {
                $period->update(['is_active' => false, 'status' => 'completed']);
                AuditLog::record('period.archived', $period, ['reason' => 'Otomatis diarsipkan setelah 1 tahun']);
                $archived++;
            });

        return $archived;
    }
}
