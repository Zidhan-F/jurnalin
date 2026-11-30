<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\BillingGroup;
use App\Models\PeriodClass;
use App\Models\PeriodTerm;
use App\Models\Placement;
use App\Models\PlacementGroup;
use App\Models\PklPeriod;
use App\Models\SchoolPayment;
use App\Models\Student;
use App\Models\User;
use App\Support\BillingTerm;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Pembayaran per jangka waktu PKL: satu periode bisa berisi siswa 1, 3, 6 bulan, atau kustom. */
class BillingTermTest extends TestCase
{
    use RefreshDatabase;

    public function test_term_math_for_presets_and_custom_ranges(): void
    {
        $this->assertSame('2026-10-31', BillingTerm::endAfterMonths('2026-08-01', 3)->toDateString());
        $this->assertSame('2026-02-27', BillingTerm::endAfterMonths('2026-01-28', 1)->toDateString());

        $three = BillingTerm::of('2026-08-01', '2026-10-31');
        $this->assertSame(3, $three->months());
        $this->assertSame('3 bulan · 01/08/2026 s.d. 31/10/2026', $three->label());
        $this->assertSame('2027-01-14', $three->accessEndsFrom(CarbonImmutable::parse('2026-10-15'))->toDateString(), 'bayar terlambat: masa aktif bergeser, panjang tetap');

        $custom = BillingTerm::of('2026-08-01', '2026-09-14');
        $this->assertSame(1, $custom->months(), 'sisa 14 hari tidak ditagih');
        $this->assertSame(2, BillingTerm::of('2026-08-01', '2026-09-15')->months(), 'sisa 15 hari dihitung sebulan');
        $this->assertSame(6, BillingTerm::of('2026-08-17', '2027-02-17')->months(), 'lebih 1 hari tetap 6 bulan');
        $this->assertSame('1 bulan', $custom->durationLabel());
        $this->assertSame('18 hari', BillingTerm::of('2026-08-01', '2026-08-18')->durationLabel());
        $this->assertSame('2026-11-30', $three->freeMonthEnd()->toDateString());
        $this->assertSame('6 bulan', BillingTerm::of('2026-08-01', '2027-01-31')->durationLabel());
    }

    public function test_order_term_then_class_then_group_drives_billing_and_schedule(): void
    {
        $this->seed();
        Storage::fake('local');
        $admin = $this->userByEmail('admin@smkn1par-bdg.sch.id');
        $super = $this->userByEmail('superadmin@jurnalin.id');
        $scoped = fn (\Closure $fn) => TenantContext::runInSchoolScope($admin->school_id, $fn);
        $period = $scoped(fn () => PklPeriod::query()->where('name', 'PKL Kelas XII Gelombang 1')->firstOrFail());
        $nadiaUser = $this->userByEmail('siswa.nadia@smkn1par-bdg.sch.id');
        $nadia = $scoped(fn () => Placement::query()->where('student_id', Student::query()->where('user_id', $nadiaUser->id)->value('id'))->firstOrFail());
        $bagasId = $scoped(fn () => Student::query()->where('user_id', $this->userByEmail('siswa.bagas@smkn1par-bdg.sch.id')->id)->value('id'));
        $scoped(fn () => PlacementGroup::query()->delete());
        $full = $scoped(fn () => PeriodTerm::query()->where('pkl_period_id', $period->id)->firstOrFail());
        $class = $scoped(fn () => PeriodClass::query()->where('name', 'XII Perhotelan 1')->firstOrFail());
        $start = $period->start_date->toDateString();

        // 1. Jangka waktu: 6 bulan dari pertengahan periode melewati akhir periode, ditolak; 3 bulan diterima.
        $late = $period->end_date->copy()->subMonths(2)->toDateString();
        $this->actingAs($admin)->post("/admin/periods/{$period->id}/jangka", ['duration' => '6', 'start_date' => $late])->assertSessionHasErrors('start_date');
        $this->actingAs($admin)->post("/admin/periods/{$period->id}/jangka", ['duration' => '3', 'start_date' => $start])->assertSessionHasNoErrors();
        $termEnd = BillingTerm::endAfterMonths($start, 3)->toDateString();
        $short = $scoped(fn () => PeriodTerm::query()->whereDate('end_date', $termEnd)->firstOrFail());

        // 2. Kelas: wajib memilih jangka waktu bila sudah ada; kelas Perhotelan 1 dipindah ke 3 bulan.
        $this->actingAs($admin)->post("/admin/periods/{$period->id}/kelas", ['name' => 'XII Baru'])->assertSessionHasErrors('period_term_id');
        $this->actingAs($admin)->post("/admin/periods/{$period->id}/kelas/{$class->id}/jangka", ['period_term_id' => $short->id])->assertSessionHasNoErrors();

        // 3. Grup: siswa dari kelas jangka waktu lain ditolak; grup 3 bulan menerima Nadia.
        $base = ['company_id' => $nadia->company_id, 'teacher_id' => $nadia->teacher_id, 'work_start_time' => '08:00', 'work_end_time' => '16:00'];
        $this->actingAs($admin)->post("/admin/periods/{$period->id}/grup", $base + ['name' => 'Salah jangka', 'period_term_id' => $full->id, 'student_ids' => [$bagasId]])
            ->assertSessionHas('import_errors', fn ($e) => str_contains($e[0] ?? '', 'jangka waktu lain'));
        $this->actingAs($admin)->post("/admin/periods/{$period->id}/grup", $base + ['name' => 'Trans - FO', 'student_ids' => [$nadia->student_id]])->assertSessionHasErrors('period_term_id');
        $this->actingAs($admin)->post("/admin/periods/{$period->id}/grup", $base + ['name' => 'Trans - FO', 'period_term_id' => $short->id, 'student_ids' => [$nadia->student_id]])->assertSessionHasNoErrors();

        $nadia = $scoped(fn () => Placement::query()->with(['group', 'pklPeriod'])->findOrFail($nadia->id));
        $this->assertSame($termEnd, $nadia->termEnd());
        $this->assertLessThan((int) $period->min_required_days, $scoped(fn () => $nadia->requiredDays()), 'target hari ikut jangka waktu');
        $this->assertSame([], array_filter($scoped(fn () => $nadia->scheduledDates()), fn ($d) => $d > $termEnd), 'tidak ada hari terjadwal setelah PKL 3 bulan selesai');

        // Pembayaran: satu baris per jangka waktu. Bagas tanpa grup ikut jangka waktu kelasnya.
        $this->actingAs($admin)->get("/admin/payments?period={$period->id}")->assertOk()->assertSee('PKL 3 bulan')->assertSee('× 3 bulan')->assertSee('gratis 1 bulan');
        $rows = $scoped(fn () => BillingGroup::query()->with('period')->withCount('members')->where('pkl_period_id', $period->id)->get());
        $this->assertCount(2, $rows);
        $shortRow = $rows->first(fn ($g) => $g->term()->months() === 3);
        $this->assertSame(2, $shortRow->members_count);
        $this->assertSame(2, $rows->first(fn ($g) => $g->term()->key() === $period->term()->key())->members_count);

        // Tagihan: tarif × 2 siswa × 3 bulan. Kuotasi seluruh periode ditolak.
        $rate = $scoped(fn () => $admin->school->fresh()->plan()->price());
        $pay = "/admin/payments/groups/{$shortRow->id}/proof";
        $this->actingAs($admin)->post($pay, ['quote' => $rate * 2 * $period->term()->months(), 'proof' => UploadedFile::fake()->image('a.png')])->assertSessionHasErrors('quote');
        $this->actingAs($admin)->post($pay, ['quote' => $rate * 2 * 3, 'proof' => UploadedFile::fake()->image('a.png')])->assertSessionHasNoErrors();
        $payment = $scoped(fn () => SchoolPayment::query()->where('status', 'pending')->firstOrFail());
        $this->assertSame(3, $payment->months);

        $this->actingAs($super)->post("/super-admin/payments/{$payment->id}/review", ['decision' => 'verified', 'version' => hash('sha256', $payment->proof_path)])->assertSessionHasNoErrors();
        $shortRow = $scoped(fn () => $shortRow->fresh());
        $from = CarbonImmutable::today($admin->school->timezone)->max(CarbonImmutable::parse($start));
        $this->assertSame($from->toDateString(), CarbonImmutable::parse($shortRow->starts_on)->toDateString());
        $this->assertSame(BillingTerm::of($start, $termEnd)->accessEndsFrom($from)->toDateString(), CarbonImmutable::parse($shortRow->paid_until)->toDateString());

        // Baris yang sudah dibayar tidak berubah walau tanggal jangka waktu diubah.
        $this->actingAs($admin)->post("/admin/periods/{$period->id}/jangka/{$short->id}", ['duration' => '1', 'start_date' => $start])->assertSessionHasNoErrors();
        $this->assertSame(BillingTerm::endAfterMonths($start, 1)->toDateString(), $scoped(fn () => PlacementGroup::query()->where('name', 'Trans - FO')->firstOrFail()->end_date->toDateString()), 'grup ikut tanggal jangka waktu');
        $this->actingAs($admin)->get("/admin/payments?period={$period->id}")->assertOk();
        $this->assertSame(2, $scoped(fn () => $shortRow->fresh()->members()->count()));
        $this->actingAs($admin)->post("/admin/periods/{$period->id}/jangka/{$short->id}/hapus")->assertSessionHasErrors('duration');
    }

    public function test_unpaid_rows_follow_term_date_changes(): void
    {
        $this->seed();
        $admin = $this->userByEmail('admin@smkn1par-bdg.sch.id');
        $scoped = fn (\Closure $fn) => TenantContext::runInSchoolScope($admin->school_id, $fn);
        $period = $scoped(fn () => PklPeriod::query()->where('name', 'PKL Kelas XII Gelombang 1')->firstOrFail());
        $term = $scoped(fn () => PeriodTerm::query()->where('pkl_period_id', $period->id)->firstOrFail());

        $this->actingAs($admin)->get("/admin/payments?period={$period->id}")->assertOk();
        $this->assertSame(1, $scoped(fn () => BillingGroup::query()->where('pkl_period_id', $period->id)->count()), 'semua siswa mengikuti periode: satu baris');

        $this->actingAs($admin)->post("/admin/periods/{$period->id}/jangka/{$term->id}", ['duration' => 'custom', 'start_date' => $period->start_date->toDateString(),
            'end_date' => $period->start_date->copy()->addMonth()->addDays(19)->toDateString()])->assertSessionHasNoErrors();
        $this->actingAs($admin)->get("/admin/payments?period={$period->id}")->assertOk()->assertSee('PKL 2 bulan');

        $rows = $scoped(fn () => BillingGroup::query()->with('period')->withCount('members')->where('pkl_period_id', $period->id)->get());
        $this->assertCount(1, $rows, 'baris lama yang belum dibayar diganti, bukan ditumpuk');
        $this->assertSame(2, $rows->first()->term()->months());
        $this->assertSame(4, $rows->first()->members_count);
    }

    public function test_old_access_keeps_working_until_the_bill_is_paid_but_stop_still_works(): void
    {
        $this->seed();
        $admin = $this->userByEmail('admin@smkn1par-bdg.sch.id');
        $student = $this->userByEmail('siswa.nadia@smkn1par-bdg.sch.id');
        $teacher = $this->userByEmail('guru.perhotelan@smkn1par-bdg.sch.id');

        // Membuka halaman Pembayaran membuat tagihan belum dibayar; akses lama demo tidak ikut terkunci.
        $this->actingAs($admin)->get('/admin/payments')->assertOk()->assertSee('Belum dibayar');
        $this->assertSame(1, TenantContext::runInSchoolScope($admin->school_id, fn () => BillingGroup::query()->count()));
        $this->actingAs($student)->get('/student')->assertOk();
        $this->actingAs($teacher)->get('/teacher')->assertOk();

        // Menonaktifkan tagihan tetap mencabut akses.
        $group = TenantContext::runInSchoolScope($admin->school_id, fn () => BillingGroup::query()->firstOrFail());
        $this->actingAs($admin)->post("/admin/payments/groups/{$group->id}/stop", ['confirm_stop' => 1])->assertSessionHasNoErrors();
        $this->actingAs($this->userByEmail('siswa.nadia@smkn1par-bdg.sch.id'))->get('/student')->assertRedirect('/login');
    }
}
