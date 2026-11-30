<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Semua karakter dari Jurnalin UI Asset Kit (WebP) di public/images/characters: kartu peran, ikon KPI,
 * avatar siswa (192 px), dan maskot sapaan beranda siswa (288 px).
 * Karakter siswa mengikuti students.gender: L siswa, P siswi, kosong gambar siswa dan siswi berdua
 * (juga dipakai untuk peran "siswa" umum seperti Peserta PKL).
 */
final class Mascot
{
    public const ROLES = ['student', 'teacher', 'admin', 'mentor', 'intern_teacher', 'examiner', 'alumni', 'superadmin'];

    private const CHARACTERS = '/images/characters/';

    public static function forStudent(?string $gender): string
    {
        return self::CHARACTERS.match (self::gender($gender)) {
            'L' => 'student-male.webp',
            'P' => 'student-female.webp',
            default => 'student.webp',
        };
    }

    /** Karakter siswa ukuran besar untuk sapaan beranda siswa. */
    public static function fullBody(?string $gender): string
    {
        return self::CHARACTERS.match (self::gender($gender)) {
            'L' => 'student-hero-male.webp',
            'P' => 'student-hero-female.webp',
            default => 'student-hero.webp',
        };
    }

    private static function gender(?string $gender): string
    {
        return strtoupper(trim((string) $gender));
    }

    public static function teacher(): string
    {
        return self::role('teacher');
    }

    public static function role(string $key): string
    {
        if (! in_array($key, self::ROLES, true)) {
            throw new \InvalidArgumentException("Peran ilustrasi tidak dikenal: {$key}");
        }

        return self::CHARACTERS.$key.'.webp';
    }

    /** Maksimal dua huruf kapital dari nama, mengabaikan gelar setelah koma dan keterangan dalam tanda kurung. */
    public static function initials(string $name): string
    {
        $cleaned = preg_replace('/\([^)]*\)/u', '', explode(',', $name)[0]) ?? '';
        $words = preg_split('/\s+/u', trim($cleaned)) ?: [];
        $letters = [];
        foreach ($words as $word) {
            $trimmed = preg_replace('/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/u', '', $word) ?? '';
            if ($trimmed !== '') {
                $letters[] = mb_strtoupper(mb_substr($trimmed, 0, 1));
            }
        }

        return implode('', array_slice($letters, 0, 2));
    }
}
