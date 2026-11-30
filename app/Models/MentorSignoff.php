<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tanda tangan pembimbing industri (DUDI) untuk satu rentang hari/minggu/bulan jurnal. */
class MentorSignoff extends Model
{
    use BelongsToSchool, HasUuids, \App\Models\Concerns\RespectsGroupAccess;

    /** Nilai singkat per rentang tanda tangan: tiga aspek, tiga pilihan. */
    public const RATING_ASPECTS = ['sikap' => 'Sikap', 'kerja' => 'Hasil kerja', 'hadir' => 'Kedisiplinan'];

    public const RATING_SCORES = ['kurang' => 65, 'baik' => 80, 'sangat_baik' => 92];

    public const RATING_LABELS = ['kurang' => 'Perlu dibina', 'baik' => 'Baik', 'sangat_baik' => 'Sangat baik'];

    /**
     * Rata-rata nilai singkat dari semua tanda tangan (skala 0-100), per aspek.
     *
     * @param  iterable<self>  $signoffs
     * @return array<string, float>
     */
    public static function averageRatings(iterable $signoffs): array
    {
        $scores = [];
        foreach ($signoffs as $signoff) {
            foreach ((array) $signoff->ratings as $aspect => $choice) {
                if (isset(self::RATING_SCORES[$choice], self::RATING_ASPECTS[$aspect])) {
                    $scores[$aspect][] = self::RATING_SCORES[$choice];
                }
            }
        }

        return array_map(fn ($list) => round(array_sum($list) / count($list), 1), $scores);
    }

    protected $fillable = [
        'school_id',
        'placement_id',
        'period_start',
        'period_end',
        'signer_name',
        'signer_title',
        'signature_path',
        'content_hash',
        'journal_ids',
        'attendance_summary',
        'ip',
        'user_agent',
        'signed_at',
        'ratings',
        'recruit_interest',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'journal_ids' => 'array',
            'attendance_summary' => 'array',
            'signed_at' => 'datetime',
            'ratings' => 'array',
            'recruit_interest' => 'boolean',
        ];
    }

    public function placement(): BelongsTo
    {
        return $this->belongsTo(Placement::class);
    }
}
