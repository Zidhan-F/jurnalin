<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jangka waktu di dalam periode (1, 3, 6 bulan, kustom). Urutan penyusunan: periode, jangka waktu,
 * kelas (memilih jangka waktu), lalu grup penempatan (dari kelas di jangka waktu itu).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('period_terms', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('school_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('pkl_period_id')->constrained()->cascadeOnDelete();
            $t->date('start_date');
            $t->date('end_date');
            $t->timestampsTz();
            $t->unique(['pkl_period_id', 'start_date', 'end_date']);
        });
        Schema::table('period_classes', fn (Blueprint $t) => $t->foreignUuid('period_term_id')->nullable()->constrained('period_terms')->restrictOnDelete());
        Schema::table('placement_groups', fn (Blueprint $t) => $t->foreignUuid('period_term_id')->nullable()->constrained('period_terms')->restrictOnDelete());

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared("
                ALTER TABLE period_terms ENABLE ROW LEVEL SECURITY;
                ALTER TABLE period_terms FORCE ROW LEVEL SECURITY;
                CREATE POLICY tenant_isolation_policy ON period_terms
                    USING (app_is_super_admin() OR school_id = app_current_school_id())
                    WITH CHECK (app_is_super_admin() OR school_id = app_current_school_id());
            ");
        }
    }

    public function down(): void
    {
        Schema::table('placement_groups', fn (Blueprint $t) => $t->dropConstrainedForeignId('period_term_id'));
        Schema::table('period_classes', fn (Blueprint $t) => $t->dropConstrainedForeignId('period_term_id'));
        Schema::dropIfExists('period_terms');
    }
};
