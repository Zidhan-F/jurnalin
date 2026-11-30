<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - placement_groups.works_on_holidays: tempat PKL yang tetap buka saat libur nasional (hotel, restoran, rumah sakit).
 *   Hari libur periode tidak berlaku untuk siswa di grup ini.
 * - push_subscriptions: langganan notifikasi push per perangkat (Web Push), dengan RLS per sekolah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('placement_groups', fn (Blueprint $t) => $t->boolean('works_on_holidays')->default(false));

        Schema::create('push_subscriptions', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('school_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $t->text('endpoint');
            $t->string('endpoint_hash', 64)->unique();
            $t->string('public_key', 255);
            $t->string('auth_token', 255);
            $t->timestampsTz();
            $t->index('user_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared("
                ALTER TABLE push_subscriptions ENABLE ROW LEVEL SECURITY;
                ALTER TABLE push_subscriptions FORCE ROW LEVEL SECURITY;
                CREATE POLICY tenant_isolation_policy ON push_subscriptions
                    USING (app_is_super_admin() OR school_id = app_current_school_id())
                    WITH CHECK (app_is_super_admin() OR school_id = app_current_school_id());
            ");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
        Schema::table('placement_groups', fn (Blueprint $t) => $t->dropColumn('works_on_holidays'));
    }
};
