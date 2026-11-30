<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PlacementStatus;
use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Placement extends Model
{
    use BelongsToSchool, HasUuids, \App\Models\Concerns\RespectsGroupAccess;

    protected $fillable = [
        'school_id',
        'pkl_period_id',
        'student_id',
        'company_id',
        'teacher_id',
        'department_divisi',
        'industry_mentor_name',
        'industry_mentor_phone',
        'work_start_time',
        'work_end_time',
        'status',
        'mentor_link_hash',
        'mentor_link_token',
        'mentor_link_expires_at',
        'latitude',
        'longitude',
        'geofence_radius_m',
        'mentor_contact_id',
        'placement_group_id',
    ];

    protected function casts(): array
    {
        return [
            'status' => PlacementStatus::class,
            'mentor_link_token' => 'encrypted',
            'mentor_link_expires_at' => 'datetime',
            'latitude' => 'float',
            'longitude' => 'float',
            'geofence_radius_m' => 'integer',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function pklPeriod(): BelongsTo
    {
        return $this->belongsTo(PklPeriod::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function journals(): HasMany
    {
        return $this->hasMany(Journal::class);
    }

    public function mentorSignoffs(): HasMany
    {
        return $this->hasMany(MentorSignoff::class)->orderByDesc('period_start');
    }

    public function mentorContact(): BelongsTo
    {
        return $this->belongsTo(PartnerContact::class, 'mentor_contact_id');
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class)->latest();
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class)->where('kind', 'pkl')->latest('issued_at');
    }

    /** Titik presensi: koordinat penempatan bila diisi (P04), selain itu titik tempat PKL. */
    public function attendancePoint(): \App\ValueObjects\Coordinates
    {
        return $this->latitude !== null && $this->longitude !== null
            ? new \App\ValueObjects\Coordinates((float) $this->latitude, (float) $this->longitude)
            : $this->company->coordinates();
    }

    public function attendanceRadius(): int
    {
        return $this->geofence_radius_m ?? $this->company->effectiveRadiusMeters();
    }

    public function assessment(): HasOne
    {
        return $this->hasOne(Assessment::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(PlacementGroup::class, 'placement_group_id');
    }

    /** Jangka waktu PKL siswa: dari grup penempatan bila diatur, selain itu tanggal periode. */
    private ?\App\Support\BillingTerm $cachedTerm = null;

    public function term(): \App\Support\BillingTerm
    {
        return $this->cachedTerm ??= $this->resolveTerm();
    }

    private function resolveTerm(): \App\Support\BillingTerm
    {
        $group = $this->placement_group_id ? $this->group : null;
        $period = $this->pklPeriod;
        if ($group?->start_date && $group?->end_date) {
            return \App\Support\BillingTerm::of($group->start_date, $group->end_date);
        }
        $classTerm = PeriodTerm::query()->whereIn('id', PeriodClass::query()->where('pkl_period_id', $this->pkl_period_id)
            ->whereIn('id', \Illuminate\Support\Facades\DB::table('period_class_members')->where('pkl_period_id', $this->pkl_period_id)->where('student_id', $this->student_id)->select('period_class_id'))
            ->select('period_term_id'))->first();

        return $classTerm ? $classTerm->term() : \App\Support\BillingTerm::of($period->start_date, $period->end_date);
    }

    public function termStart(): string
    {
        return $this->term()->start->toDateString();
    }

    public function termEnd(): string
    {
        return $this->term()->end->toDateString();
    }

    /** Tempat PKL yang tetap buka saat libur nasional (diatur per grup). */
    public function worksOnHolidays(): bool
    {
        return (bool) $this->group?->works_on_holidays;
    }

    /** @return list<array{date:string, label:string}> libur yang berlaku untuk siswa ini. */
    public function holidayList(): array
    {
        return $this->worksOnHolidays() ? [] : $this->pklPeriod->holidayList();
    }

    public function isScheduledDay(\Carbon\CarbonInterface $date): bool
    {
        return $this->pklPeriod->isScheduledDay($date, $this->termStart(), $this->termEnd(), $this->worksOnHolidays());
    }

    /** @return list<string> */
    public function scheduledDates(?\Carbon\CarbonInterface $until = null): array
    {
        return $this->pklPeriod->scheduledDates($until, $this->termStart(), $this->termEnd(), $this->worksOnHolidays());
    }

    /** Target hari hadir, disesuaikan dengan panjang jangka waktu siswa dibanding panjang periode. */
    public function requiredDays(): int
    {
        $period = $this->pklPeriod;
        $target = max(1, (int) $period->min_required_days);
        $termDays = $this->term()->days();
        $periodDays = $period->totalDays();

        return $termDays >= $periodDays ? $target : max(1, (int) round($target * $termDays / $periodDays));
    }
}
