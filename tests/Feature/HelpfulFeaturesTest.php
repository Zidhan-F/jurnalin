<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\PlacementStatus;
use App\Models\MentorSignoff;
use App\Models\PeriodClass;
use App\Models\PeriodTerm;
use App\Models\Placement;
use App\Models\PlacementGroup;
use App\Models\PklPeriod;
use App\Models\School;
use App\Models\UserNotification;
use App\Support\MentorSignoffPeriods;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HelpfulFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->school = School::query()->where('npsn', '20219101')->firstOrFail();
    }

    private function scoped(\Closure $fn): mixed
    {
        return TenantContext::runInSchoolScope($this->school->id, $fn);
    }

    private function teacherPlacement(): Placement
    {
        $teacher = $this->userByEmail('guru.perhotelan@smkn1par-bdg.sch.id');

        return $this->scoped(fn () => Placement::query()->with('student.user')->where('teacher_id', $teacher->teacher->id)
            ->where('status', PlacementStatus::Active)->orderBy('id')->firstOrFail());
    }

    public function test_new_period_can_copy_terms_classes_and_groups_without_students(): void
    {
        $source = $this->scoped(fn () => PklPeriod::query()->where('name', 'PKL Kelas XII Gelombang 1')->firstOrFail());
        [$terms, $classes, $groups] = $this->scoped(fn () => [
            PeriodTerm::query()->where('pkl_period_id', $source->id)->count(),
            PeriodClass::query()->where('pkl_period_id', $source->id)->count(),
            PlacementGroup::query()->where('pkl_period_id', $source->id)->count(),
        ]);
        $this->assertGreaterThan(0, $groups);

        $this->actingAs($this->userByEmail('admin@smkn1par-bdg.sch.id'))->post('/admin/periods', [
            'name' => 'PKL Gelombang Salinan', 'academic_year' => '2027/2028',
            'start_date' => $source->start_date->addYear()->toDateString(), 'end_date' => $source->end_date->addYear()->toDateString(),
            'min_required_days' => 20, 'industry_percentage' => 70, 'school_percentage' => 20, 'attendance_percentage' => 10,
            'copy_from' => $source->id,
        ])->assertRedirect()->assertSessionHas('status');

        $copy = $this->scoped(fn () => PklPeriod::query()->where('name', 'PKL Gelombang Salinan')->firstOrFail());
        $this->scoped(function () use ($copy, $terms, $classes, $groups): void {
            $this->assertSame($terms, PeriodTerm::query()->where('pkl_period_id', $copy->id)->count());
            $this->assertSame($classes, PeriodClass::query()->where('pkl_period_id', $copy->id)->count());
            $this->assertSame($groups, PlacementGroup::query()->where('pkl_period_id', $copy->id)->count());
            $this->assertSame(0, Placement::query()->where('pkl_period_id', $copy->id)->count());
            $term = PeriodTerm::query()->where('pkl_period_id', $copy->id)->first();
            $this->assertSame($copy->start_date->toDateString(), $term->start_date->toDateString());
        });
    }

    public function test_placement_suggestion_puts_student_back_in_a_matching_group(): void
    {
        $placement = $this->teacherPlacement();
        $groupId = $placement->placement_group_id;
        $this->scoped(fn () => $placement->update(['placement_group_id' => null]));
        $admin = $this->userByEmail('admin@smkn1par-bdg.sch.id');
        $url = "/admin/periods/{$placement->pkl_period_id}";

        $this->actingAs($admin)->get($url.'?tab=grup')->assertOk()->assertSee('Saran penempatan')->assertSee('Sudah ditempatkan di tempat ini');
        $this->actingAs($admin)->post($url.'/grup-saran', ['pairs' => [$placement->student_id => $groupId]])->assertRedirect();

        $this->assertSame($groupId, $this->scoped(fn () => $placement->fresh()->placement_group_id));
    }

    public function test_guardian_link_shows_attendance_and_journals_and_can_be_revoked(): void
    {
        $placement = $this->teacherPlacement();
        $teacher = $this->userByEmail('guru.perhotelan@smkn1par-bdg.sch.id');

        $this->actingAs($teacher)->post(route('guardian.store', $placement))->assertSessionHas('guardian_link');
        $url = session('guardian_link')['url'];
        auth()->logout();

        $this->get($url)->assertOk()->assertSee($placement->student->user->name)->assertSee('Dua minggu terakhir')->assertDontSee('/media/', false);

        $this->actingAs($teacher)->post(route('guardian.destroy', $placement))->assertRedirect();
        auth()->logout();
        $this->get($url)->assertNotFound();
    }

    public function test_mentor_can_give_quick_ratings_and_recruit_interest(): void
    {
        $placement = $this->teacherPlacement();
        $teacher = $this->userByEmail('guru.perhotelan@smkn1par-bdg.sch.id');
        $this->actingAs($teacher)->post(route('mentor-link.store', $placement))->assertRedirect();
        $token = $this->scoped(fn () => $placement->fresh()->mentor_link_token);
        $period = $this->scoped(function () use ($placement) {
            MentorSignoff::query()->where('placement_id', $placement->id)->delete();
            $p = Placement::query()->with(['school', 'pklPeriod', 'group'])->find($placement->id);

            return MentorSignoffPeriods::periods($p)->first(fn ($r) => $r['signoff'] === null);
        });
        $this->assertNotNull($period);
        // Rentang baru bisa ditandatangani setelah berakhir.
        $this->travelTo($period['end']->addDay()->setTime(10, 0));
        auth()->logout();

        $this->post(route('mentor.sign', $token), [
            'period_start' => $period['start']->toDateString(), 'signer_name' => 'Ibu Mentor', 'statement' => '1', 'no_drawing' => '1',
            'ratings' => ['sikap' => 'sangat_baik', 'kerja' => 'baik', 'hadir' => 'tidak_valid'],
            'recruit_interest' => '1',
        ])->assertSessionHasErrors('ratings.hadir');

        $this->post(route('mentor.sign', $token), [
            'period_start' => $period['start']->toDateString(), 'signer_name' => 'Ibu Mentor', 'statement' => '1', 'no_drawing' => '1',
            'ratings' => ['sikap' => 'sangat_baik', 'kerja' => 'baik'], 'recruit_interest' => '1',
        ])->assertSessionHasNoErrors();

        $signoff = $this->scoped(fn () => MentorSignoff::query()->where('placement_id', $placement->id)->latest('signed_at')->first());
        $this->assertEquals(['sikap' => 'sangat_baik', 'kerja' => 'baik'], $signoff->ratings);
        $this->assertTrue($signoff->recruit_interest);
        $this->assertEquals(['sikap' => 92.0, 'kerja' => 80.0], MentorSignoff::averageRatings([$signoff]));

        $this->actingAs($teacher)->get('/teacher/assessments')->assertOk()->assertSee('Tempat PKL tertarik merekrut')->assertSee('Nilai mingguan pembimbing industri');
    }

    public function test_visit_page_suggests_where_to_go(): void
    {
        $this->actingAs($this->userByEmail('guru.perhotelan@smkn1par-bdg.sch.id'))->get(route('visits.index'))
            ->assertOk()->assertSee('Saran kunjungan');
    }

    public function test_reminder_and_weekly_digest_commands_run(): void
    {
        $this->artisan('jurnalin:pengingat-presensi')->assertSuccessful();
        $this->artisan('jurnalin:ringkasan-mingguan')->assertSuccessful();
        $this->assertTrue($this->scoped(fn () => UserNotification::query()->where('kind', 'digest.weekly')->exists()));
    }

    public function test_super_admin_dashboard_still_loads_with_health_list(): void
    {
        $this->actingAs($this->userByEmail('superadmin@jurnalin.id'))->get('/super-admin')->assertOk();
    }
}
