<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Anggaran halaman: setiap halaman utama per peran harus terbuka, jumlah query tetap kecil,
 * dan tidak ada query yang sama diulang per siswa (pola N+1 yang melambat saat sekolah besar).
 */
class PageBudgetTest extends TestCase
{
    use RefreshDatabase;

    private const MAX_QUERIES = 45;

    private const PAGES = [
        'siswa.nadia@smkn1par-bdg.sch.id' => ['/student', '/student/journals', '/student/presensi', '/student/kalender', '/student/izin', '/student/profile', '/student/belajar', '/student/laporan', '/student/paspor', '/notifikasi'],
        'guru.perhotelan@smkn1par-bdg.sch.id' => ['/teacher', '/teacher/review', '/teacher/assessments', '/kunjungan', '/pantau/peringatan', '/laporan-siswa', '/akses-mentor', '/cari?q=a'],
        'admin@smkn1par-bdg.sch.id' => ['/admin', '/admin/periods', '/admin/placements', '/admin/students', '/admin/teachers', '/admin/companies', '/admin/payments', '/admin/settings', '/admin/activity', '/admin/jurnal-tertunda', '/admin/hubin/pusat', '/kunjungan', '/pantau/peringatan'],
        'superadmin@jurnalin.id' => ['/super-admin', '/super-admin/operasional', '/super-admin/payments'],
    ];

    public function test_main_pages_open_with_few_queries_and_no_repeated_queries(): void
    {
        $this->seed();
        $sqls = [];
        Event::listen(QueryExecuted::class, function (QueryExecuted $q) use (&$sqls): void {
            $sqls[] = $q->sql;
        });

        foreach (self::PAGES as $email => $urls) {
            $user = $this->userByEmail($email);
            foreach ($urls as $url) {
                $sqls = [];
                $this->actingAs($user)->get($url)->assertOk();

                $this->assertLessThanOrEqual(self::MAX_QUERIES, count($sqls), "{$url} menjalankan ".count($sqls).' query.');
                $repeated = collect(array_count_values($sqls))
                    ->reject(fn ($n, $sql) => str_contains($sql, 'set_config') || str_starts_with(strtolower($sql), 'insert'))
                    ->filter(fn ($n) => $n >= 3);
                $this->assertTrue($repeated->isEmpty(), "{$url} mengulang query: ".$repeated->keys()->map(fn ($s) => substr($s, 0, 120))->implode(' | '));
            }
        }
        DB::flushQueryLog();
    }
}
