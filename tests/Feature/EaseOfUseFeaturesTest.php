<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\JournalStatus;
use App\Models\Attendance;
use App\Models\Journal;
use App\Models\MentorSignoff;
use App\Models\PeriodClass;
use App\Models\Placement;
use App\Models\PlacementGroup;
use App\Models\PushSubscription;
use App\Models\School;
use App\Support\NationalHolidays;
use App\Support\OfflineCapture;
use App\Support\TenantContext;
use App\Support\WebPushSender;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EaseOfUseFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private const NADIA = 'siswa.nadia@smkn1par-bdg.sch.id';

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

    private function nadiaPlacement(): Placement
    {
        $nadia = $this->userByEmail(self::NADIA);

        return $this->scoped(fn () => Placement::query()->with(['pklPeriod', 'group'])->where('student_id', $nadia->student->id)->firstOrFail());
    }

    public function test_national_holidays_include_fixed_and_easter_based_dates(): void
    {
        $dates = array_column(NationalHolidays::between('2027-01-01', '2027-12-31'), 'label', 'date');
        $this->assertSame('Hari Kemerdekaan Republik Indonesia', $dates['2027-08-17']);
        $this->assertSame('Wafat Yesus Kristus', $dates['2027-03-26']);
        $this->assertArrayHasKey('2026-03-20', NationalHolidays::forYear(2026));
    }

    public function test_group_that_works_on_holidays_keeps_holidays_as_work_days(): void
    {
        $placement = $this->nadiaPlacement();
        $holiday = collect($placement->scheduledDates())->first();
        $this->assertNotNull($holiday);
        $this->scoped(fn () => $placement->pklPeriod->update(['holidays' => [['date' => $holiday, 'label' => 'Libur uji']]]));

        $fresh = fn () => $this->scoped(fn () => Placement::query()->with(['pklPeriod', 'group'])->find($placement->id));
        $this->assertFalse($fresh()->isScheduledDay(CarbonImmutable::parse($holiday)));

        $this->scoped(fn () => PlacementGroup::query()->whereKey($placement->placement_group_id)->update(['works_on_holidays' => true]));
        $this->assertTrue($fresh()->isScheduledDay(CarbonImmutable::parse($holiday)));
        $this->assertSame([], $fresh()->holidayList());
    }

    public function test_admin_can_mark_a_group_as_working_on_holidays(): void
    {
        $placement = $this->nadiaPlacement();
        $group = $this->scoped(fn () => PlacementGroup::query()->with('placements')->findOrFail($placement->placement_group_id));
        $this->actingAs($this->userByEmail('admin@smkn1par-bdg.sch.id'))->post("/admin/periods/{$group->pkl_period_id}/grup/{$group->id}", [
            'name' => $group->name, 'teacher_id' => $group->teacher_id, 'department_divisi' => $group->department_divisi,
            'work_start_time' => substr((string) $group->work_start_time, 0, 5), 'work_end_time' => substr((string) $group->work_end_time, 0, 5),
            'works_on_holidays' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertTrue($this->scoped(fn () => $group->fresh()->works_on_holidays));
    }

    public function test_offline_capture_only_accepts_recent_same_day_times(): void
    {
        $now = CarbonImmutable::parse('2026-11-19 10:00', 'Asia/Jakarta');
        $this->assertSame('09:30', OfflineCapture::time($now->subMinutes(30)->toIso8601String(), $now)?->format('H:i'));
        $this->assertNull(OfflineCapture::time($now->subHours(4)->toIso8601String(), $now));
        $this->assertNull(OfflineCapture::time($now->addMinutes(30)->toIso8601String(), $now));
        $this->assertNull(OfflineCapture::time('bukan tanggal', $now));
    }

    public function test_offline_check_in_uses_capture_time_answers_json_and_is_flagged_for_review(): void
    {
        $this->travelTo(CarbonImmutable::now('Asia/Jakarta')->setTime(10, 0));
        $nadia = $this->userByEmail(self::NADIA);
        $coords = $this->scoped(fn () => $this->nadiaPlacement()->attendancePoint());
        $captured = now()->subMinutes(40);

        $this->actingAs($nadia)->withHeaders(['X-Outbox' => '1', 'Accept' => 'application/json'])->post('/student/check-in', [
            'mode' => 'present', 'latitude' => $coords->latitude, 'longitude' => $coords->longitude, 'accuracy' => 10,
            'captured_at' => $captured->toIso8601String(),
        ])->assertOk()->assertJson(['ok' => true]);

        $attendance = $this->scoped(fn () => Attendance::query()->where('student_id', $nadia->student->id)->latest('attendance_date')->first());
        $this->assertSame($captured->format('H:i'), $attendance->check_in_at->format('H:i'));
        $this->assertContains('sent_late', $attendance->flags ?? []);
        $this->assertSame('pending', $attendance->review_status);

        $this->actingAs($nadia)->withHeaders(['X-Outbox' => '1', 'Accept' => 'application/json'])->post('/student/check-in', [
            'mode' => 'present', 'latitude' => $coords->latitude, 'longitude' => $coords->longitude,
        ])->assertStatus(422)->assertJson(['ok' => false]);
    }

    public function test_check_out_leads_to_journal_with_duration_and_a_later_option(): void
    {
        $this->travelTo(CarbonImmutable::now('Asia/Jakarta')->setTime(8, 0));
        $nadia = $this->userByEmail(self::NADIA);
        $placement = $this->nadiaPlacement();
        $coords = $this->scoped(fn () => $placement->attendancePoint());
        $this->scoped(fn () => Journal::query()->where('placement_id', $placement->id)->whereDate('journal_date', now('Asia/Jakarta')->toDateString())->delete());
        $this->actingAs($nadia)->post('/student/check-in', ['mode' => 'present', 'latitude' => $coords->latitude, 'longitude' => $coords->longitude, 'accuracy' => 10])->assertSessionHasNoErrors();

        $this->travel(8)->hours();
        $this->actingAs($nadia)->post('/student/check-out', ['latitude' => $coords->latitude, 'longitude' => $coords->longitude])
            ->assertRedirect(route('student.journals', ['durasi' => 480]));
        $this->actingAs($nadia)->get(route('student.journals', ['durasi' => 480]))->assertOk()
            ->assertSee('Isi nanti')->assertSee('Lama kerja hari ini sudah terisi');
    }

    public function test_teacher_can_approve_all_mentor_signed_journals_at_once(): void
    {
        $teacher = $this->userByEmail('guru.perhotelan@smkn1par-bdg.sch.id');
        $journal = $this->scoped(function () use ($teacher) {
            $j = Journal::query()->whereHas('placement', fn ($q) => $q->where('teacher_id', $teacher->teacher->id))->where('status', JournalStatus::Submitted)->firstOrFail();
            MentorSignoff::query()->where('placement_id', $j->placement_id)->delete();
            MentorSignoff::query()->create([
                'school_id' => $j->school_id, 'placement_id' => $j->placement_id, 'period_start' => $j->journal_date, 'period_end' => $j->journal_date,
                'signer_name' => 'Ibu Mentor', 'content_hash' => 'x', 'journal_ids' => [$j->id], 'attendance_summary' => [], 'signed_at' => now()->addMinute(),
            ]);

            return $j;
        });

        $this->actingAs($teacher)->get('/teacher/review')->assertOk()->assertSee('sudah ditandatangani pembimbing industri')->assertSee('Setujui semuanya');
        $this->actingAs($teacher)->post('/teacher/journals/bulk-approve', ['journal_ids' => [$journal->id]])->assertRedirect();
        $this->assertSame(JournalStatus::Approved, $this->scoped(fn () => $journal->fresh()->status));
    }

    public function test_admin_prints_one_time_login_cards_for_a_class(): void
    {
        $admin = $this->userByEmail('admin@smkn1par-bdg.sch.id');
        $class = $this->scoped(fn () => PeriodClass::query()->whereHas('members')->with('members.user')->firstOrFail());
        $before = DB::table('login_tokens')->count();

        $this->actingAs($admin)->post(route('admin.periods.classes.cards', [$class->pkl_period_id, $class]))->assertOk()
            ->assertSee('Kartu masuk '.$class->name)->assertSee($class->members->first()->user->name)->assertSee('<svg', false);
        $this->assertSame($before + $class->members->count(), DB::table('login_tokens')->count());

        $this->actingAs($this->userByEmail('guru.perhotelan@smkn1par-bdg.sch.id'))
            ->post(route('admin.periods.classes.cards', [$class->pkl_period_id, $class]))->assertForbidden();
    }

    public function test_guardian_weekly_summary_command_runs(): void
    {
        $placement = $this->nadiaPlacement();
        $this->scoped(fn () => DB::table('students')->where('id', $placement->student_id)->update(['guardian_link_hash' => str_repeat('a', 64), 'parent_phone' => '081234567890']));
        $this->artisan('jurnalin:ringkasan-wali')->assertSuccessful();
    }

    public function test_device_can_subscribe_and_unsubscribe_from_push(): void
    {
        $nadia = $this->userByEmail(self::NADIA);
        $body = ['endpoint' => 'https://push.example.test/abc', 'keys' => ['p256dh' => 'kunci-publik', 'auth' => 'rahasia']];
        $this->actingAs($nadia)->postJson('/push/langganan', $body)->assertOk();
        $this->assertSame(1, $this->scoped(fn () => PushSubscription::query()->where('user_id', $nadia->id)->count()));

        $this->actingAs($nadia)->postJson('/push/langganan', ['endpoint' => 'http://tidak-aman.test/x', 'keys' => $body['keys']])->assertStatus(422);
        $this->actingAs($nadia)->postJson('/push/berhenti', ['endpoint' => $body['endpoint']])->assertOk();
        $this->assertSame(0, $this->scoped(fn () => PushSubscription::query()->where('user_id', $nadia->id)->count()));

        $this->assertSame('/student/journals', WebPushSender::safeUrl('/student/journals'));
        $this->assertSame('/notifikasi', WebPushSender::safeUrl('https://jahat.test'));
        $this->assertSame('/notifikasi', WebPushSender::safeUrl('//jahat.test'));
    }

    public function test_settings_offer_three_mentor_signoff_frequencies(): void
    {
        $this->actingAs($this->userByEmail('admin@smkn1par-bdg.sch.id'))->get('/admin/settings')->assertOk()
            ->assertSee('Setiap hari')->assertSee('Seminggu sekali')->assertSee('Sebulan sekali');
    }
}
