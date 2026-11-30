<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Waktu pengambilan dari kiriman offline (kotak keluar di HP siswa).
 * Hanya dipakai bila masih hari yang sama, tidak di masa depan, dan paling lama 3 jam lalu.
 * Selain itu diabaikan dan waktu server yang dipakai, supaya jam presensi tidak bisa dimundurkan bebas.
 */
final class OfflineCapture
{
    public const MAX_AGE_MINUTES = 180;

    public const REVIEW_AFTER_MINUTES = 10;

    public static function time(?string $capturedAt, CarbonImmutable $nowLocal): ?CarbonImmutable
    {
        if ($capturedAt === null || $capturedAt === '') {
            return null;
        }
        try {
            $captured = CarbonImmutable::parse($capturedAt)->setTimezone($nowLocal->timezone);
        } catch (Throwable) {
            return null;
        }
        if ($captured->greaterThan($nowLocal->addMinutes(2)) || $captured->lessThan($nowLocal->subMinutes(self::MAX_AGE_MINUTES))
            || $captured->toDateString() !== $nowLocal->toDateString()) {
            return null;
        }

        return $captured->min($nowLocal);
    }
}
