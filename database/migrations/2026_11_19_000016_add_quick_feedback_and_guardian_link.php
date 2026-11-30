<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nilai singkat pembimbing industri per rentang tanda tangan, minat rekrut,
 * dan tautan pantau orang tua (token di-hash, tanpa akun).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mentor_signoffs', function (Blueprint $t): void {
            $t->jsonb('ratings')->nullable();
            $t->boolean('recruit_interest')->default(false);
        });
        Schema::table('students', function (Blueprint $t): void {
            $t->string('guardian_link_hash', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('mentor_signoffs', fn (Blueprint $t) => $t->dropColumn(['ratings', 'recruit_interest']));
        Schema::table('students', fn (Blueprint $t) => $t->dropColumn('guardian_link_hash'));
    }
};
