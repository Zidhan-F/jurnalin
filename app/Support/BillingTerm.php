<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Jangka waktu yang ditagih dan dijalani: tanggal mulai dan selesai (inklusif).
 * Satu bulan tagihan = satu siklus bulan kalender dari tanggal mulai; sisa hari dibulatkan ke atas.
 */
final class BillingTerm
{
    public const PRESETS = [1 => '1 bulan', 3 => '3 bulan', 6 => '6 bulan'];

    public function __construct(public readonly CarbonImmutable $start, public readonly CarbonImmutable $end) {}

    public static function of(mixed $start, mixed $end): self
    {
        return new self(CarbonImmutable::parse(self::date($start)), CarbonImmutable::parse(self::date($end)));
    }

    /** Tanggal selesai untuk durasi N bulan dari tanggal mulai. */
    public static function endAfterMonths(mixed $start, int $months): CarbonImmutable
    {
        return CarbonImmutable::parse(self::date($start))->addMonthsNoOverflow($months)->subDay();
    }

    /** @return array<int, array{from:string, until:string}> */
    public function cycles(): array
    {
        $cycles = [];
        for ($month = 0; ($from = $this->start->addMonthsNoOverflow($month)) <= $this->end; $month++) {
            $until = $this->start->addMonthsNoOverflow($month + 1)->subDay()->min($this->end);
            $cycles[$month + 1] = ['from' => $from->toDateString(), 'until' => $until->toDateString()];
        }

        return $cycles;
    }

    /**
     * Jumlah bulan yang ditagih: sesuai jangka waktu. Bulan penuh dihitung, sisa kurang dari 15 hari
     * tidak ditagih, 15 hari atau lebih dihitung satu bulan. Minimal 1 bulan.
     */
    public function months(): int
    {
        $full = 0;
        while (self::endAfterMonths($this->start, $full + 1) <= $this->end) {
            $full++;
        }
        $leftover = (int) $this->start->addMonthsNoOverflow($full)->diffInDays($this->end->addDay());

        return max(1, $full + ($leftover >= 15 ? 1 : 0));
    }

    public function days(): int
    {
        return (int) $this->start->diffInDays($this->end) + 1;
    }

    /** Akhir akses penuh bila akses dimulai pada $from (pembayaran terlambat menggeser masa aktif, panjangnya tetap). */
    public function accessEndsFrom(CarbonImmutable $from): CarbonImmutable
    {
        $months = count($this->cycles());
        $exclusiveEnd = $this->end->addDay();
        if ($this->start->addMonthsNoOverflow($months)->equalTo($exclusiveEnd)) {
            return $from->addMonthsNoOverflow($months)->subDay();
        }
        $lastCycle = $this->start->addMonthsNoOverflow($months - 1);
        $remainingDays = (int) $lastCycle->diffInDays($exclusiveEnd);

        return $from->addMonthsNoOverflow($months - 1)->addDays($remainingDays)->subDay();
    }

    /** "3 bulan", "1 tahun", atau "18 hari" bila kurang dari sebulan. Sama dengan jumlah bulan yang ditagih. */
    public function durationLabel(): string
    {
        if ($this->days() < 28) {
            return $this->days().' hari';
        }
        $m = $this->months();

        return $m % 12 === 0 ? ($m / 12).' tahun' : $m.' bulan';
    }

    /** Akhir bulan gratis untuk menyelesaikan jurnal setelah jangka waktu selesai. */
    public function freeMonthEnd(): CarbonImmutable
    {
        return $this->end->addDay()->addMonthNoOverflow()->subDay();
    }

    public function label(): string
    {
        return $this->durationLabel().' · '.$this->start->format('d/m/Y').' s.d. '.$this->end->format('d/m/Y');
    }

    public function key(): string
    {
        return $this->start->toDateString().'|'.$this->end->toDateString();
    }

    public function equals(self $other): bool
    {
        return $this->key() === $other->key();
    }

    private static function date(mixed $value): string
    {
        return $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : substr((string) $value, 0, 10);
    }
}
