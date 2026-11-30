<?php

use App\Enums\PlacementStatus;
use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\Journal;
use App\Models\LeaveRequest;
use App\Models\PartnerAgreement;
use App\Models\Placement;
use App\Models\School;
use App\Models\User;
use App\Support\MediaStorage;
use App\Support\Notify;
use App\Support\TenantContext;
use App\Support\WhatsAppGateway;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schedule;

/*
| Tugas terjadwal (php artisan schedule:work). Setiap sekolah diproses di konteks tenant-nya sendiri.
*/

// P15/P42: ringkasan harian guru dan pengingat jurnal siswa. Tidak aktif pada hari libur atau izin yang disahkan.
Artisan::command('jurnalin:ringkasan-harian', function (): void {
    $schools = TenantContext::runAsSuperAdmin(fn () => School::query()->where('status', 'active')->get());
    foreach ($schools as $school) {
        TenantContext::runInSchoolScope($school->id, function () use ($school): void {
            $today = CarbonImmutable::now($school->timezone);
            $placements = Placement::query()->with(['student.user', 'teacher.user', 'pklPeriod'])->where('status', PlacementStatus::Active)->get()
                ->filter(fn ($p) => $p->isScheduledDay($today));
            foreach ($placements->groupBy('teacher_id') as $items) {
                $teacher = $items->first()->teacher->user;
                $ids = $items->pluck('id');
                $journalDay = \App\Support\ReviewSchedule::forTeacher($items->first()->teacher, $today)['due'];
                $vars = [
                    'pending_attendance' => $items->count() - Attendance::query()->whereIn('placement_id', $ids)->whereDate('attendance_date', $today->toDateString())->count(),
                    'pending_journals' => $journalDay ? Journal::query()->whereIn('placement_id', $ids)->where('status', 'submitted')->count() : 0,
                    'pending_leaves' => LeaveRequest::query()->whereIn('placement_id', $ids)->where('status', 'submitted')->count(),
                ];
                $journalText = $journalDay ? ", {$vars['pending_journals']} jurnal menunggu (jadwal periksa hari ini)" : '';
                Notify::user($teacher, 'digest.daily', "Ringkasan hari ini: {$vars['pending_attendance']} belum presensi{$journalText}, {$vars['pending_leaves']} izin menunggu", null, $journalDay ? '/teacher/review' : '/teacher');
                WhatsAppGateway::send($school, $teacher, $teacher->phone, 'teacher_daily_digest', $vars);
            }
            foreach ($placements as $p) {
                $onLeave = Attendance::query()->where('placement_id', $p->id)->whereDate('attendance_date', $today->toDateString())->whereIn('status', ['sick', 'permission'])->exists();
                $hasJournal = Journal::query()->where('placement_id', $p->id)->whereDate('journal_date', $today->toDateString())->exists();
                if (! $onLeave && ! $hasJournal) {
                    Notify::user($p->student->user, 'reminder.journal', 'Jangan lupa menulis jurnal kegiatan hari ini', null, '/student/journals');
                    WhatsAppGateway::send($school, $p->student->user, $p->student->user->phone, 'student_journal_reminder');
                }
            }
        });
    }
    $this->info('Ringkasan harian selesai untuk '.$schools->count().' sekolah.');
})->purpose('Kirim ringkasan harian guru dan pengingat jurnal siswa');

// Pengingat presensi pagi untuk siswa yang belum absen setelah batas terlambat.
// Orang tua yang sudah diberi tautan pantau ikut menerima WA singkat.
Artisan::command('jurnalin:pengingat-presensi', function (): void {
    $sent = 0;
    foreach (TenantContext::runAsSuperAdmin(fn () => School::query()->where('status', 'active')->get()) as $school) {
        $sent += TenantContext::runInSchoolScope($school->id, function () use ($school): int {
            $now = CarbonImmutable::now($school->timezone);
            $count = 0;
            $placements = Placement::query()->with(['student.user', 'pklPeriod', 'group'])->where('status', PlacementStatus::Active)->get()
                ->filter(fn ($p) => $p->isScheduledDay($now));
            foreach ($placements as $p) {
                $deadline = CarbonImmutable::parse($now->toDateString().' '.$p->work_start_time, $school->timezone)->addMinutes($school->late_tolerance_minutes);
                if ($now->lessThan($deadline) || Attendance::query()->where('placement_id', $p->id)->whereDate('attendance_date', $now->toDateString())->exists()) {
                    continue;
                }
                Notify::user($p->student->user, 'reminder.attendance', 'Anda belum presensi hari ini', null, '/student');
                WhatsAppGateway::send($school, $p->student->user, $p->student->user->phone, 'student_attendance_reminder');
                if ($p->student->guardian_link_hash && $p->student->parent_phone) {
                    WhatsAppGateway::send($school, null, $p->student->parent_phone, 'guardian_absent_alert', ['name' => $p->student->user->name]);
                }
                $count++;
            }

            return $count;
        });
    }
    $this->info("Pengingat presensi terkirim ke {$sent} siswa.");
})->purpose('Ingatkan siswa yang belum presensi, kabari orang tua');

// Ringkasan mingguan guru setiap Senin pagi: siswa yang perlu perhatian dan pekerjaan yang menunggu.
Artisan::command('jurnalin:ringkasan-mingguan', function (): void {
    foreach (TenantContext::runAsSuperAdmin(fn () => School::query()->where('status', 'active')->get()) as $school) {
        TenantContext::runInSchoolScope($school->id, function () use ($school): void {
            $today = CarbonImmutable::now($school->timezone)->toDateString();
            $placements = Placement::query()->with(['student.user', 'teacher.user', 'pklPeriod', 'group'])->where('status', PlacementStatus::Active)->get();
            foreach ($placements->groupBy('teacher_id') as $items) {
                $teacher = $items->first()->teacher->user;
                $ids = $items->pluck('id');
                $vars = [
                    'attention' => \App\Support\PklMonitor::alerts($items, $today)->pluck('placement.id')->unique()->count(),
                    'pending_journals' => Journal::query()->whereIn('placement_id', $ids)->where('status', 'submitted')->count(),
                    'pending_leaves' => LeaveRequest::query()->whereIn('placement_id', $ids)->where('status', 'submitted')->count(),
                ];
                Notify::user($teacher, 'digest.weekly', "Minggu ini: {$vars['attention']} siswa perlu perhatian, {$vars['pending_journals']} jurnal dan {$vars['pending_leaves']} izin menunggu", null, '/teacher');
                WhatsAppGateway::send($school, $teacher, $teacher->phone, 'teacher_weekly_digest', $vars);
            }
        });
    }
    $this->info('Ringkasan mingguan selesai.');
})->purpose('Ringkasan mingguan untuk guru pembimbing');

// Ringkasan mingguan untuk orang tua yang sudah diberi tautan pantau (Jumat sore).
Artisan::command('jurnalin:ringkasan-wali', function (): void {
    $sent = 0;
    foreach (TenantContext::runAsSuperAdmin(fn () => School::query()->where('status', 'active')->get()) as $school) {
        $sent += TenantContext::runInSchoolScope($school->id, function () use ($school): int {
            $today = CarbonImmutable::now($school->timezone);
            $monday = $today->startOfWeek()->toDateString();
            $count = 0;
            $placements = Placement::query()->with(['student.user', 'pklPeriod', 'group'])->where('status', PlacementStatus::Active)
                ->whereHas('student', fn ($q) => $q->whereNotNull('guardian_link_hash')->whereNotNull('parent_phone'))->get();
            foreach ($placements as $p) {
                $days = array_values(array_filter($p->scheduledDates($today), fn ($d) => $d >= $monday));
                if ($days === []) {
                    continue;
                }
                $vars = [
                    'name' => $p->student->user->name,
                    'present' => Attendance::query()->where('placement_id', $p->id)->whereDate('attendance_date', '>=', $monday)->whereNotIn('status', ['sick', 'permission'])->count(),
                    'days' => count($days),
                    'journals' => Journal::query()->where('placement_id', $p->id)->whereDate('journal_date', '>=', $monday)->count(),
                ];
                WhatsAppGateway::send($school, null, $p->student->parent_phone, 'guardian_weekly_summary', $vars);
                $count++;
            }

            return $count;
        });
    }
    $this->info("Ringkasan mingguan orang tua: {$sent} pesan.");
})->purpose('Ringkasan mingguan kehadiran dan jurnal untuk orang tua');

// Buat pasangan kunci VAPID untuk notifikasi push (tempel hasilnya ke .env).
Artisan::command('jurnalin:vapid', function (): void {
    $keys = \Minishlink\WebPush\VAPID::createVapidKeys();
    $this->line('VAPID_PUBLIC_KEY='.$keys['publicKey']);
    $this->line('VAPID_PRIVATE_KEY='.$keys['privateKey']);
    $this->comment('Simpan kunci privat hanya di .env server. Di Windows/XAMPP set OPENSSL_CONF ke openssl.cnf bila gagal.');
})->purpose('Buat kunci VAPID untuk notifikasi push');

// S08/10.5: hapus swafoto presensi yang melewati masa simpan sekolah & arsipkan periode yang sudah lewat 1 tahun.
Artisan::command('jurnalin:retensi', function (): void {
    $total = 0;
    $archivedPeriods = 0;
    foreach (TenantContext::runAsSuperAdmin(fn () => School::query()->get()) as $school) {
        $total += TenantContext::runInSchoolScope($school->id, function () use ($school, &$archivedPeriods): int {
            $archivedPeriods += \App\Models\PklPeriod::archiveExpired(CarbonImmutable::now($school->timezone));
            $cutoff = now()->subDays($school->selfie_retention_days)->toDateString();
            $count = 0;
            // Swafoto bertanda yang belum ditinjau guru disimpan dulu; surat izin/sakit tidak dihapus.
            Attendance::query()->whereDate('attendance_date', '<', $cutoff)->where(fn ($q) => $q->whereNotNull('check_in_photo_path')->orWhereNotNull('check_out_photo_path'))
                ->whereNull('leave_request_id')->whereNotIn('status', ['sick', 'permission'])
                ->where(fn ($q) => $q->whereNull('review_status')->orWhere('review_status', '!=', 'pending'))
                ->each(function (Attendance $a) use (&$count): void {
                    MediaStorage::discard($a->check_in_photo_path);
                    MediaStorage::discard($a->check_out_photo_path);
                    $a->forceFill(['check_in_photo_path' => null, 'check_out_photo_path' => null])->saveQuietly();
                    $count++;
                });

            return $count;
        });
    }
    $this->info("Swafoto dihapus dari {$total} presensi lama.");
})->purpose('Hapus swafoto presensi sesuai masa simpan sekolah');

// H12: pengingat dokumen kerja sama yang akan habis untuk admin sekolah.
Artisan::command('jurnalin:pengingat-hubin', function (): void {
    foreach (TenantContext::runAsSuperAdmin(fn () => School::query()->where('status', 'active')->get()) as $school) {
        if (! $school->hasFeature('hubin')) {
            continue;
        }
        TenantContext::runInSchoolScope($school->id, function () use ($school): void {
            $admins = User::query()->where('role', UserRole::SchoolAdmin)->where('is_active', true)->get();
            foreach (PartnerAgreement::query()->with('company')->whereNotNull('expires_on')->where('status', 'active')->get() as $a) {
                $daysLeft = (int) now($school->timezone)->startOfDay()->diffInDays($a->expires_on, false);
                if (in_array($daysLeft, [$a->reminder_days, 30, 7, 0], true)) {
                    Notify::users($admins, 'hubin.agreement', strtoupper($a->kind)." {$a->company->name} berakhir dalam {$daysLeft} hari", null, '/admin/mitra/'.$a->company_id.'#dokumen');
                }
                if ($daysLeft < 0) {
                    $a->update(['status' => 'expired']);
                }
            }
        });
    }
    $this->info('Pengingat Hubin selesai.');
})->purpose('Pengingat MoU/PKS yang akan berakhir');

Schedule::command('jurnalin:ringkasan-harian')->dailyAt('15:00')->timezone('Asia/Jakarta');
Schedule::command('jurnalin:pengingat-presensi')->weekdays()->at('09:30')->timezone('Asia/Jakarta');
Schedule::command('jurnalin:ringkasan-mingguan')->mondays()->at('07:00')->timezone('Asia/Jakarta');
Schedule::command('jurnalin:ringkasan-wali')->fridays()->at('16:00')->timezone('Asia/Jakarta');
Schedule::command('jurnalin:pengingat-hubin')->dailyAt('07:00')->timezone('Asia/Jakarta');
Schedule::command('jurnalin:retensi')->dailyAt('02:00')->timezone('Asia/Jakarta');
