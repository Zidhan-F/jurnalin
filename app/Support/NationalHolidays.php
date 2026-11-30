<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Daftar libur nasional untuk mengisi kebijakan periode dengan satu tombol.
 * - Tanggal tetap (Tahun Baru, Hari Buruh, Pancasila, Kemerdekaan, Natal) dan hari raya yang mengikuti Paskah
 *   dihitung otomatis untuk tahun mana pun.
 * - Hari raya berdasarkan kalender bulan/lunisolar hanya tersedia untuk tahun yang tercantum di KNOWN dan
 *   tetap perlu dicocokkan dengan SKB 3 Menteri. Admin selalu meninjau hasilnya sebelum menyimpan.
 */
final class NationalHolidays
{
    /** @var array<int, array<string, string>> */
    private const KNOWN = [
        2026 => [
            '2026-01-16' => "Isra Mi'raj Nabi Muhammad SAW",
            '2026-02-17' => 'Tahun Baru Imlek',
            '2026-03-19' => 'Hari Suci Nyepi',
            '2026-03-20' => 'Idul Fitri',
            '2026-03-21' => 'Idul Fitri',
            '2026-05-27' => 'Idul Adha',
            '2026-05-31' => 'Hari Raya Waisak',
            '2026-06-16' => 'Tahun Baru Islam',
            '2026-08-25' => 'Maulid Nabi Muhammad SAW',
        ],
    ];

    /** @return list<array{date:string, label:string}> urut tanggal, hanya di dalam rentang. */
    public static function between(string $from, string $to): array
    {
        $start = CarbonImmutable::parse($from);
        $end = CarbonImmutable::parse($to);
        $all = [];
        for ($year = $start->year; $year <= $end->year; $year++) {
            $all += self::forYear($year);
        }
        ksort($all);

        return collect($all)->filter(fn ($label, $date) => $date >= $start->toDateString() && $date <= $end->toDateString())
            ->map(fn ($label, $date) => ['date' => $date, 'label' => $label])->values()->all();
    }

    /** @return array<string, string> */
    public static function forYear(int $year): array
    {
        $easter = self::easter($year);
        $fixed = [
            "{$year}-01-01" => 'Tahun Baru Masehi',
            $easter->subDays(2)->toDateString() => 'Wafat Yesus Kristus',
            $easter->toDateString() => 'Kebangkitan Yesus Kristus (Paskah)',
            "{$year}-05-01" => 'Hari Buruh Internasional',
            $easter->addDays(39)->toDateString() => 'Kenaikan Yesus Kristus',
            "{$year}-06-01" => 'Hari Lahir Pancasila',
            "{$year}-08-17" => 'Hari Kemerdekaan Republik Indonesia',
            "{$year}-12-25" => 'Hari Raya Natal',
        ];

        return $fixed + (self::KNOWN[$year] ?? []);
    }

    /** Paskah (kalender Gregorian, algoritma Meeus/Jones/Butcher), tanpa ekstensi calendar PHP. */
    private static function easter(int $y): CarbonImmutable
    {
        $a = $y % 19;
        $b = intdiv($y, 100);
        $c = $y % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return CarbonImmutable::create($y, $month, $day)->startOfDay();
    }

    public static function hasReligiousDates(int $year): bool
    {
        return isset(self::KNOWN[$year]);
    }
}
