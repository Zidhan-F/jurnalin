<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Journal;
use App\Models\Placement;
use App\Models\School;
use App\Support\CsvSafe;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_page_sends_security_headers(): void
    {
        $response = $this->get('/login')->assertOk();
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertStringContainsString("frame-ancestors 'none'", (string) $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('microphone=(self)', (string) $response->headers->get('Permissions-Policy'));
    }

    public function test_csv_cells_cannot_run_as_formulas(): void
    {
        $this->assertSame("'=HYPERLINK(\"x\")", CsvSafe::cell('=HYPERLINK("x")'));
        $this->assertSame("'@SUM(A1)", CsvSafe::cell('@SUM(A1)'));
        $this->assertSame('-12', CsvSafe::cell('-12'));
        $this->assertSame('Hotel Mawar', CsvSafe::cell('Hotel Mawar'));
        $this->assertSame(5, CsvSafe::cell(5));
    }

    public function test_journal_photo_is_only_visible_to_its_student_teacher_and_admin(): void
    {
        $this->seed();
        Storage::fake('local');
        $school = School::query()->where('npsn', '20219101')->firstOrFail();
        $bagas = $this->userByEmail('siswa.bagas@smkn1par-bdg.sch.id');
        $path = "schools/{$school->id}/journals/uji-akses.png";
        Storage::disk('local')->put($path, UploadedFile::fake()->image('a.png', 20, 20)->get());
        $teacherId = TenantContext::runInSchoolScope($school->id, function () use ($bagas, $path) {
            $journal = Journal::query()->where('student_id', $bagas->student->id)->firstOrFail();
            $journal->forceFill(['photo_path' => $path])->save();

            return Placement::query()->find($journal->placement_id)->teacher_id;
        });

        $this->actingAs($bagas)->get('/media/'.$path)->assertOk();
        $this->actingAs($this->userByEmail('siswa.nadia@smkn1par-bdg.sch.id'))->get('/media/'.$path)->assertNotFound();
        $this->actingAs($this->userByEmail('admin@smkn1par-bdg.sch.id'))->get('/media/'.$path)->assertOk();
        $other = $this->userByEmail('guru.kuliner@smkn1par-bdg.sch.id');
        $otherTeacherId = TenantContext::runInSchoolScope($school->id, fn () => $other->teacher()->value('id'));
        if ($otherTeacherId !== $teacherId) {
            $this->actingAs($other)->get('/media/'.$path)->assertNotFound();
        }
    }
}
