<?php

declare(strict_types=1);

namespace App\Http\Controllers\Spec;

use App\Actions\Placement\ActivatePlacementAction;
use App\Enums\PlacementStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PeriodClass;
use App\Models\PeriodTerm;
use App\Models\Placement;
use App\Models\PlacementGroup;
use App\Models\PklPeriod;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Susunan periode berurutan: jangka waktu (1, 3, 6 bulan, kustom), kelas (memilih jangka waktu),
 * lalu grup penempatan (siswa dari kelas di jangka waktu yang sama). Grup = tempat PKL + guru
 * pembimbing + jam kerja; menambah anggota membuat penempatan aktif, mengubah guru atau jam kerja
 * grup ikut mengubah semua penempatan anggotanya. Tagihan dan jadwal siswa mengikuti jangka waktu.
 */
final class PeriodRosterController extends Controller
{
    // ---------- Jangka waktu ----------

    public function storeTerm(Request $request, PklPeriod $period): RedirectResponse
    {
        [$start, $end] = $this->resolveTerm($request, $period);
        if (PeriodTerm::query()->where('pkl_period_id', $period->id)->whereDate('start_date', $start)->whereDate('end_date', $end)->exists()) {
            return back()->withErrors(['duration' => 'Jangka waktu dengan tanggal yang sama sudah ada.'])->withInput();
        }
        $term = PeriodTerm::query()->create(['school_id' => $period->school_id, 'pkl_period_id' => $period->id, 'start_date' => $start, 'end_date' => $end]);
        AuditLog::record('period.term_created', $term, ['start' => $start, 'end' => $end]);

        return $this->backTo($period, 'jangka')->with('status', $term->label().' ditambahkan. Lanjutkan dengan menambah kelas.');
    }

    public function updateTerm(Request $request, PklPeriod $period, PeriodTerm $periodTerm): RedirectResponse
    {
        $this->ensureSamePeriod($period, $periodTerm->pkl_period_id);
        [$start, $end] = $this->resolveTerm($request, $period);
        DB::transaction(function () use ($periodTerm, $start, $end): void {
            $from = $periodTerm->only(['start_date', 'end_date']);
            $periodTerm->update(['start_date' => $start, 'end_date' => $end]);
            PlacementGroup::query()->where('period_term_id', $periodTerm->id)->update(['start_date' => $start, 'end_date' => $end]);
            AuditLog::record('period.term_updated', $periodTerm, ['from' => $from]);
        });

        return $this->backTo($period, 'jangka')->with('status', 'Jangka waktu diubah menjadi '.$periodTerm->fresh()->label().'. Kelas dan grup di dalamnya ikut berubah; tagihan yang belum dibayar menyesuaikan.');
    }

    public function destroyTerm(PklPeriod $period, PeriodTerm $periodTerm): RedirectResponse
    {
        $this->ensureSamePeriod($period, $periodTerm->pkl_period_id);
        if ($periodTerm->classes()->exists() || $periodTerm->groups()->exists()) {
            return back()->withErrors(['duration' => 'Jangka waktu ini masih dipakai kelas atau grup. Pindahkan atau hapus kelas dan grupnya dulu.']);
        }
        $periodTerm->delete();

        return $this->backTo($period, 'jangka')->with('status', 'Jangka waktu dihapus.');
    }

    // ---------- Kelas ----------

    public function storeClass(Request $request, PklPeriod $period): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:64'],
            'period_term_id' => [$this->hasTerms($period) ? 'required' : 'nullable', 'uuid', Rule::exists('period_terms', 'id')->where('pkl_period_id', $period->id)],
        ], ['period_term_id.required' => 'Pilih jangka waktu untuk kelas ini.']);
        $name = trim($data['name']);
        if (PeriodClass::query()->where('pkl_period_id', $period->id)->where('name', $name)->exists()) {
            return back()->withErrors(['name' => "Kelas {$name} sudah ada di periode ini."]);
        }
        $students = Student::query()->where('class_name', $name)->get();
        $class = PeriodClass::query()->create([
            'school_id' => $period->school_id, 'pkl_period_id' => $period->id, 'name' => $name,
            'period_term_id' => $data['period_term_id'] ?? null,
            'major' => $students->pluck('major')->filter()->countBy()->sortDesc()->keys()->first(),
        ]);
        [$added, $skipped] = $this->addToClass($class, $students->pluck('id')->all());
        AuditLog::record('period.class_created', $class, ['students' => $added]);

        return $this->backTo($period, 'kelas')->with('status', "Kelas {$name} ditambahkan dengan {$added} siswa.".$this->skippedNote($skipped));
    }

    public function updateClassTerm(Request $request, PklPeriod $period, PeriodClass $periodClass): RedirectResponse
    {
        $this->ensureSamePeriod($period, $periodClass->pkl_period_id);
        $data = $request->validate(['period_term_id' => ['required', 'uuid', Rule::exists('period_terms', 'id')->where('pkl_period_id', $period->id)]]);
        $grouped = Placement::query()->where('pkl_period_id', $period->id)->whereNotNull('placement_group_id')
            ->whereIn('student_id', $periodClass->members()->select('students.id'))->exists();
        if ($grouped) {
            return back()->withErrors(['period_term_id' => "Siswa {$periodClass->name} sudah masuk grup. Keluarkan dari grup dulu sebelum mengganti jangka waktu kelas."]);
        }
        $periodClass->update(['period_term_id' => $data['period_term_id']]);

        return $this->backTo($period, 'kelas')->with('status', "Jangka waktu {$periodClass->name} diperbarui.");
    }

    public function addClassMembers(Request $request, PklPeriod $period, PeriodClass $periodClass): RedirectResponse
    {
        $this->ensureSamePeriod($period, $periodClass->pkl_period_id);
        $data = $request->validate(['student_ids' => ['required', 'array', 'min:1'], 'student_ids.*' => ['uuid']]);
        [$added, $skipped] = $this->addToClass($periodClass, $data['student_ids']);

        return $this->backTo($period, 'kelas')->with('status', "{$added} siswa ditambahkan ke {$periodClass->name}.".$this->skippedNote($skipped));
    }

    public function removeClassMember(PklPeriod $period, PeriodClass $periodClass, Student $student): RedirectResponse
    {
        $this->ensureSamePeriod($period, $periodClass->pkl_period_id);
        DB::table('period_class_members')->where('period_class_id', $periodClass->id)->where('student_id', $student->id)->delete();

        return $this->backTo($period, 'kelas')->with('status', "{$student->user->name} dikeluarkan dari {$periodClass->name}.");
    }

    public function destroyClass(PklPeriod $period, PeriodClass $periodClass): RedirectResponse
    {
        $this->ensureSamePeriod($period, $periodClass->pkl_period_id);
        AuditLog::record('period.class_deleted', $periodClass, ['name' => $periodClass->name]);
        $periodClass->delete();

        return $this->backTo($period, 'kelas')->with('status', "Kelas {$periodClass->name} dihapus dari periode. Data siswa dan penempatan tidak berubah.");
    }

    // ---------- Grup penempatan ----------

    public function storeGroup(Request $request, PklPeriod $period, ActivatePlacementAction $activate): RedirectResponse
    {
        $data = $this->validateGroup($request, $period, withCompany: true);
        $group = PlacementGroup::query()->create([
            'school_id' => $period->school_id, 'pkl_period_id' => $period->id, 'name' => $this->groupName($period, $data),
            'company_id' => $data['company_id'], 'teacher_id' => $data['teacher_id'], 'department_divisi' => $data['department_divisi'] ?? null,
            'work_start_time' => $data['work_start_time'].':00', 'work_end_time' => $data['work_end_time'].':00',
            'works_on_holidays' => $request->boolean('works_on_holidays'),
        ] + $this->groupTermFields($period, $data['period_term_id'] ?? null));
        AuditLog::record('period.group_created', $group, ['company' => $group->company_id, 'teacher' => $group->teacher_id]);
        [$ok, $errors] = $this->placeInGroup($request, $group, $data['student_ids'] ?? [], $activate);

        return $this->backTo($period, 'grup')->with('status', "Grup {$group->name} dibuat dengan {$ok} siswa.")->with('import_errors', $errors);
    }

    public function addGroupMembers(Request $request, PklPeriod $period, PlacementGroup $placementGroup, ActivatePlacementAction $activate): RedirectResponse
    {
        $this->ensureSamePeriod($period, $placementGroup->pkl_period_id);
        $data = $request->validate(['student_ids' => ['required', 'array', 'min:1'], 'student_ids.*' => ['uuid']]);
        [$ok, $errors] = $this->placeInGroup($request, $placementGroup, $data['student_ids'], $activate);

        return $this->backTo($period, 'grup')->with('status', "{$ok} siswa ditambahkan ke {$placementGroup->name}.")->with('import_errors', $errors);
    }

    /** Terapkan saran penempatan yang dicentang admin (satu siswa ke satu grup). */
    public function applySuggestions(Request $request, PklPeriod $period, ActivatePlacementAction $activate): RedirectResponse
    {
        $data = $request->validate(['pairs' => ['required', 'array', 'min:1'], 'pairs.*' => ['uuid']]);
        $groups = PlacementGroup::query()->where('pkl_period_id', $period->id)->whereIn('id', array_unique(array_values($data['pairs'])))->get()->keyBy('id');
        $ok = 0;
        $errors = [];
        foreach (collect($data['pairs'])->filter(fn ($groupId, $studentId) => \Illuminate\Support\Str::isUuid((string) $studentId) && $groups->has($groupId))->groupBy(fn ($groupId) => $groupId, true) as $groupId => $pairs) {
            [$added, $failed] = $this->placeInGroup($request, $groups[$groupId], $pairs->keys()->all(), $activate);
            $ok += $added;
            $errors = [...$errors, ...$failed];
        }

        return $this->backTo($period, 'grup')->with('status', "{$ok} siswa ditempatkan sesuai saran.")->with('import_errors', $errors);
    }

    /**
     * Kartu masuk siswa satu kelas: QR + tautan masuk sekali pakai (7 hari). Dibuat lewat POST karena
     * setiap cetak membuat tautan baru. Kartu adalah kunci akun, jadi dibagikan langsung ke siswanya.
     */
    public function loginCards(PklPeriod $period, PeriodClass $periodClass): \Illuminate\View\View
    {
        $this->ensureSamePeriod($period, $periodClass->pkl_period_id);
        $expires = now()->addDays(7);
        $cards = $periodClass->members()->with('user')->get()->sortBy('user.name')->filter(fn ($s) => $s->user?->is_active)
            ->map(fn ($s) => ['name' => $s->user->name, 'nis' => $s->nis, 'url' => \App\Support\LoginLinks::create($s->user, $expires)])->values();
        AuditLog::record('period.login_cards_printed', $periodClass, ['class' => $periodClass->name, 'count' => $cards->count()]);

        return view('spec.login-cards', ['class' => $periodClass, 'period' => $period, 'cards' => $cards, 'expires' => $expires]);
    }

    public function updateGroup(Request $request, PklPeriod $period, PlacementGroup $placementGroup): RedirectResponse
    {
        $this->ensureSamePeriod($period, $placementGroup->pkl_period_id);
        $data = $this->validateGroup($request, $period, withCompany: false, ignore: $placementGroup);
        $teacher = Teacher::query()->with('user')->findOrFail($data['teacher_id']);
        $members = Placement::query()->where('placement_group_id', $placementGroup->id)->where('status', PlacementStatus::Active)->get();

        $moving = $members->where('teacher_id', '!=', $teacher->id)->count();
        if ($moving > 0) {
            $load = Placement::query()->where('teacher_id', $teacher->id)->where('status', PlacementStatus::Active)->count();
            if ($load + $moving > $teacher->max_mentees) {
                return back()->withErrors(['teacher_id' => "Beban {$teacher->user->name} akan menjadi ".($load + $moving)." siswa, melebihi batas {$teacher->max_mentees}."]);
            }
        }

        $data['works_on_holidays'] = $request->boolean('works_on_holidays');
        DB::transaction(function () use ($placementGroup, $data, $members): void {
            $from = $placementGroup->only(['teacher_id', 'department_divisi', 'work_start_time', 'work_end_time']);
            $placementGroup->update([
                'name' => trim($data['name']), 'teacher_id' => $data['teacher_id'], 'department_divisi' => $data['department_divisi'] ?? null,
                'work_start_time' => $data['work_start_time'].':00', 'work_end_time' => $data['work_end_time'].':00',
                'works_on_holidays' => $data['works_on_holidays'],
            ]);
            // Keputusan review lama tetap atas nama guru sebelumnya (validated_by_teacher_id tidak diubah).
            foreach ($members as $p) {
                $p->update($placementGroup->only(['teacher_id', 'department_divisi', 'work_start_time', 'work_end_time']));
            }
            AuditLog::record('period.group_updated', $placementGroup, ['from' => $from, 'members' => $members->count()]);
        });

        return $this->backTo($period, 'grup')->with('status', "Grup {$placementGroup->name} diperbarui untuk {$members->count()} siswa.");
    }

    public function removeGroupMember(PklPeriod $period, PlacementGroup $placementGroup, Placement $placement): RedirectResponse
    {
        $this->ensureSamePeriod($period, $placementGroup->pkl_period_id);
        abort_unless($placement->placement_group_id === $placementGroup->id, 404);
        $placement->update(['placement_group_id' => null]);
        AuditLog::record('period.group_member_removed', $placement, ['group' => $placementGroup->id]);

        return $this->backTo($period, 'grup')->with('status', "{$placement->student->user->name} dikeluarkan dari grup. Penempatannya tetap aktif; ubah atau akhiri di menu Penempatan siswa bila perlu.");
    }

    public function destroyGroup(PklPeriod $period, PlacementGroup $placementGroup): RedirectResponse
    {
        $this->ensureSamePeriod($period, $placementGroup->pkl_period_id);
        AuditLog::record('period.group_deleted', $placementGroup, ['name' => $placementGroup->name]);
        $placementGroup->delete();

        return $this->backTo($period, 'grup')->with('status', "Grup {$placementGroup->name} dihapus. Penempatan anggotanya tetap aktif tanpa grup.");
    }

    // ---------- Bantuan ----------

    /**
     * Tanggal jangka waktu dari pilihan form: seluruh periode, 1/3/6 bulan dari tanggal mulai, atau kustom.
     *
     * @return array{0:string, 1:string}
     */
    private function resolveTerm(Request $request, PklPeriod $period): array
    {
        $pStart = $period->start_date->toDateString();
        $pEnd = $period->end_date->toDateString();
        $data = $request->validate([
            'duration' => ['required', 'in:period,1,3,6,custom'],
            'start_date' => ['nullable', 'required_if:duration,1,3,6,custom', 'date', 'after_or_equal:'.$pStart, 'before_or_equal:'.$pEnd],
            'end_date' => ['nullable', 'required_if:duration,custom', 'date', 'after_or_equal:start_date', 'before_or_equal:'.$pEnd],
        ], [
            'duration.required' => 'Pilih lama PKL.',
            'start_date.after_or_equal' => 'Tanggal mulai harus di dalam periode.',
            'start_date.before_or_equal' => 'Tanggal mulai harus di dalam periode.',
            'end_date.before_or_equal' => 'Tanggal selesai tidak boleh melewati akhir periode ('.$period->end_date->format('d/m/Y').').',
        ]);
        if ($data['duration'] === 'period') {
            return [$pStart, $pEnd];
        }
        $start = \Carbon\CarbonImmutable::parse($data['start_date']);
        $end = $data['duration'] === 'custom' ? \Carbon\CarbonImmutable::parse($data['end_date']) : \App\Support\BillingTerm::endAfterMonths($start, (int) $data['duration']);
        if ($end->toDateString() > $pEnd) {
            throw ValidationException::withMessages(['start_date' => "PKL {$data['duration']} bulan dari {$start->format('d/m/Y')} selesai {$end->format('d/m/Y')}, melewati akhir periode ({$period->end_date->format('d/m/Y')}). Majukan tanggal mulai atau pilih kustom."]);
        }

        return [$start->toDateString(), $end->toDateString()];
    }

    /** @return array{period_term_id:?string, start_date:?string, end_date:?string} */
    private function groupTermFields(PklPeriod $period, ?string $termId): array
    {
        $term = $termId ? PeriodTerm::query()->where('pkl_period_id', $period->id)->findOrFail($termId) : null;

        return ['period_term_id' => $term?->id, 'start_date' => $term?->start_date?->toDateString(), 'end_date' => $term?->end_date?->toDateString()];
    }

    /** Nama grup: isian admin, atau otomatis "Tempat PKL - Divisi" (diberi nomor bila sudah dipakai). */
    private function groupName(PklPeriod $period, array $data): string
    {
        if (filled($data['name'] ?? null)) {
            return trim($data['name']);
        }
        $base = \App\Models\Company::query()->whereKey($data['company_id'])->value('name').(filled($data['department_divisi'] ?? null) ? ' - '.trim($data['department_divisi']) : '');
        $name = $base;
        for ($i = 2; PlacementGroup::query()->where('pkl_period_id', $period->id)->where('name', $name)->exists(); $i++) {
            $name = "{$base} ({$i})";
        }

        return mb_substr($name, 0, 100);
    }

    private function hasTerms(PklPeriod $period): bool
    {
        return PeriodTerm::query()->where('pkl_period_id', $period->id)->exists();
    }

    /** @return array<string, mixed> */
    private function validateGroup(Request $request, PklPeriod $period, bool $withCompany, ?PlacementGroup $ignore = null): array
    {
        return $request->validate([
            'name' => [$withCompany ? 'nullable' : 'required', 'string', 'max:100', Rule::unique('placement_groups', 'name')->where('pkl_period_id', $period->id)->ignore($ignore?->id)],
            'company_id' => $withCompany ? ['required', 'uuid', Rule::exists('companies', 'id')->where('school_id', $period->school_id)] : ['prohibited'],
            'teacher_id' => ['required', 'uuid', Rule::exists('teachers', 'id')->where('school_id', $period->school_id)],
            'department_divisi' => ['nullable', 'string', 'max:100'],
            'work_start_time' => ['required', 'date_format:H:i'],
            'work_end_time' => ['required', 'date_format:H:i', 'after:work_start_time'],
            'student_ids' => ['nullable', 'array'],
            'student_ids.*' => ['uuid'],
            'period_term_id' => $withCompany
                ? [$this->hasTerms($period) ? 'required' : 'nullable', 'uuid', Rule::exists('period_terms', 'id')->where('pkl_period_id', $period->id)]
                : ['prohibited'],
        ], [
            'period_term_id.required' => 'Pilih jangka waktu grup.',
            'name.unique' => 'Nama grup sudah dipakai di periode ini.',
            'work_end_time.after' => 'Jam pulang harus setelah jam masuk.',
        ]);
    }

    /**
     * Membuat penempatan aktif untuk tiap siswa. Siswa yang sudah ditempatkan di tempat PKL yang sama
     * tanpa grup langsung digabungkan; yang sudah di tempat lain dilaporkan, tidak dipindah diam-diam.
     *
     * @param  list<string>  $studentIds
     * @return array{0:int, 1:list<string>}
     */
    private function placeInGroup(Request $request, PlacementGroup $group, array $studentIds, ActivatePlacementAction $activate): array
    {
        $group->loadMissing(['company', 'teacher.user']);
        $ok = 0;
        $errors = [];
        $classTerm = DB::table('period_class_members as m')->join('period_classes as c', 'c.id', '=', 'm.period_class_id')
            ->where('m.pkl_period_id', $group->pkl_period_id)->whereIn('m.student_id', $studentIds)->pluck('c.period_term_id', 'm.student_id');
        foreach (Student::query()->with('user')->whereIn('id', $studentIds)->get() as $student) {
            if ($group->period_term_id && $classTerm->has($student->id) && $classTerm[$student->id] !== $group->period_term_id) {
                $errors[] = $student->user->name.': kelasnya memakai jangka waktu lain. Pilih grup dengan jangka waktu yang sama.';

                continue;
            }
            $existing = Placement::query()->with('company')->where('pkl_period_id', $group->pkl_period_id)
                ->where('student_id', $student->id)->where('status', PlacementStatus::Active)->first();
            try {
                if ($existing !== null) {
                    if ($existing->placement_group_id === $group->id) {
                        continue;
                    }
                    if ($existing->company_id !== $group->company_id) {
                        throw ValidationException::withMessages(['student_id' => "sudah ditempatkan di {$existing->company->name}. Akhiri penempatan itu dulu bila ingin dipindah."]);
                    }
                    if ($existing->teacher_id !== $group->teacher_id) {
                        $load = Placement::query()->where('teacher_id', $group->teacher_id)->where('status', PlacementStatus::Active)->count();
                        if ($load >= $group->teacher->max_mentees) {
                            throw ValidationException::withMessages(['teacher_id' => 'Kuota siswa aktif guru pembimbing sudah tercapai.']);
                        }
                    }
                    $existing->update(['placement_group_id' => $group->id] + $group->only(['teacher_id', 'department_divisi', 'work_start_time', 'work_end_time']));
                } else {
                    $activate->handle($request->user()->school, new Placement([
                        'pkl_period_id' => $group->pkl_period_id, 'student_id' => $student->id, 'company_id' => $group->company_id,
                        'teacher_id' => $group->teacher_id, 'department_divisi' => $group->department_divisi,
                        'work_start_time' => $group->work_start_time, 'work_end_time' => $group->work_end_time,
                        'placement_group_id' => $group->id,
                    ]));
                }
                $ok++;
            } catch (ValidationException $e) {
                $errors[] = $student->user->name.': '.collect($e->errors())->flatten()->first();
            }
        }
        if ($ok > 0) {
            AuditLog::record('period.group_members_added', $group, ['count' => $ok]);
        }

        return [$ok, $errors];
    }

    /**
     * @param  list<string>  $studentIds
     * @return array{0:int, 1:int}
     */
    private function addToClass(PeriodClass $class, array $studentIds): array
    {
        $taken = DB::table('period_class_members')->where('pkl_period_id', $class->pkl_period_id)->whereIn('student_id', $studentIds)->pluck('student_id')->all();
        $valid = Student::query()->whereIn('id', array_diff($studentIds, $taken))->pluck('id');
        DB::table('period_class_members')->insert($valid->map(fn ($id) => [
            'period_class_id' => $class->id, 'school_id' => $class->school_id, 'pkl_period_id' => $class->pkl_period_id, 'student_id' => $id,
        ])->all());

        return [$valid->count(), count($taken)];
    }

    private function skippedNote(int $skipped): string
    {
        return $skipped > 0 ? " {$skipped} siswa dilewati karena sudah terdaftar di kelas lain pada periode ini." : '';
    }

    private function ensureSamePeriod(PklPeriod $period, string $periodId): void
    {
        abort_unless($period->id === $periodId, 404);
    }

    private function backTo(PklPeriod $period, string $tab): RedirectResponse
    {
        return redirect()->to(route('admin.periods.show', ['period' => $period, 'tab' => $tab]));
    }
}
