<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\PlacementStatus;
use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Journal;
use App\Models\Placement;
use App\Models\Student;
use App\Support\Notify;
use App\Support\PublicToken;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tautan pantau orang tua: tanpa akun, hanya baca. Menampilkan kehadiran dan judul jurnal saja,
 * tanpa foto, lokasi, atau nilai. Token disimpan sebagai hash; membuat tautan baru mencabut yang lama.
 */
final class GuardianLinkController extends Controller
{
    public function store(Request $request, Placement $placement): RedirectResponse
    {
        $this->authorize($request, $placement);
        [$token, $hash] = PublicToken::make();
        $placement->student->forceFill(['guardian_link_hash' => $hash])->save();
        AuditLog::record('guardian.link_created', $placement->student, []);

        $url = route('guardian.show', $token);
        $wa = Notify::waShare($placement->student->parent_phone, "Yth. orang tua/wali {$placement->student->user->name}, kehadiran dan kegiatan PKL ananda bisa dipantau lewat tautan ini: {$url}");

        return back()->with('status', 'Tautan orang tua dibuat. Tautan lama tidak berlaku lagi.')->with('guardian_link', ['url' => $url, 'wa' => $wa]);
    }

    public function destroy(Request $request, Placement $placement): RedirectResponse
    {
        $this->authorize($request, $placement);
        $placement->student->forceFill(['guardian_link_hash' => null])->save();
        AuditLog::record('guardian.link_revoked', $placement->student, []);

        return back()->with('status', 'Tautan orang tua dicabut.');
    }

    public function show(string $token): Response
    {
        $response = PublicToken::within(Student::class, $token, function (Student $student): Response {
            $student->load('user', 'school');
            if ($student->school->status !== \App\Enums\SchoolStatus::Active) {
                return response()->view('mentor.invalid', [], 404);
            }
            $placement = Placement::query()->with(['company', 'teacher.user', 'pklPeriod', 'group'])->where('student_id', $student->id)
                ->whereIn('status', [PlacementStatus::Active, PlacementStatus::Completed])->latest()->first();
            $today = CarbonImmutable::now($student->school->timezone);
            $from = $today->subDays(13)->toDateString();

            $attendances = $placement ? Attendance::query()->where('placement_id', $placement->id)->whereDate('attendance_date', '>=', $from)->get() : collect();
            $days = $placement ? collect($placement->scheduledDates($today))->filter(fn ($d) => $d >= $from)->values() : collect();
            $byDate = $attendances->keyBy(fn ($a) => $a->attendance_date->toDateString());

            return response(view('guardian.show', [
                'student' => $student,
                'placement' => $placement,
                'today' => $today,
                'todayAttendance' => $byDate[$today->toDateString()] ?? null,
                'excused' => $excused = $attendances->filter(fn ($a) => in_array($a->status->value, ['sick', 'permission'], true))->count(),
                'present' => $attendances->count() - $excused,
                'missing' => $days->reject(fn ($d) => $byDate->has($d) || $d === $today->toDateString())->count(),
                'journals' => $placement ? Journal::query()->where('placement_id', $placement->id)->latest('journal_date')->limit(5)->get(['journal_date', 'activity_title', 'status']) : collect(),
            ])->render());
        }, 'guardian_link_hash');

        return $response ?? response()->view('mentor.invalid', [], 404);
    }

    private function authorize(Request $request, Placement $placement): void
    {
        $user = $request->user();
        abort_unless($user->role === UserRole::SchoolAdmin || $placement->teacher_id === $user->teacher?->id, 403);
    }
}
