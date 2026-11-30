<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Mascot;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MascotTest extends TestCase
{
    public static function genders(): array
    {
        return [
            'L' => ['L', 'student-male.webp'],
            'l kecil' => ['l', 'student-male.webp'],
            'P' => ['P', 'student-female.webp'],
            'p kecil' => ['p', 'student-female.webp'],
            'kosong' => [null, 'student.webp'],
            'string kosong' => ['', 'student.webp'],
        ];
    }

    #[DataProvider('genders')]
    public function test_student_mascot_follows_gender(?string $gender, string $file): void
    {
        $this->assertStringEndsWith($file, Mascot::forStudent($gender));
    }

    #[DataProvider('fullBody')]
    public function test_full_body_mascot_follows_gender(?string $gender, string $file): void
    {
        $this->assertStringEndsWith($file, Mascot::fullBody($gender));
    }

    public static function fullBody(): array
    {
        return [['L', 'student-hero-male.webp'], ['p', 'student-hero-female.webp'], [null, 'student-hero.webp']];
    }

    public function test_initials_skip_academic_titles(): void
    {
        $this->assertSame('BP', Mascot::initials('Budi Prasetyo, S.ST.Par'));
        $this->assertSame('N', Mascot::initials('Nadia'));
        $this->assertSame('RK', Mascot::initials('Rina Kartika Sari'));
        $this->assertSame('Z', Mascot::initials('Zidhan (Admin Jurnalin)'));
    }

    public function test_every_role_illustration_file_exists(): void
    {
        $paths = [Mascot::forStudent('L'), Mascot::forStudent('P'), Mascot::forStudent(null), Mascot::teacher(),
            Mascot::fullBody('L'), Mascot::fullBody('P'), Mascot::fullBody(null)];
        foreach (Mascot::ROLES as $role) {
            $paths[] = Mascot::role($role);
        }
        $public = dirname(__DIR__, 2).'/public/';
        foreach ($paths as $path) {
            $this->assertFileExists($public.ltrim($path, '/'));
            $this->assertLessThanOrEqual(15 * 1024, filesize($public.ltrim($path, '/')), $path.' melebihi 15 KB');
        }
    }
}
