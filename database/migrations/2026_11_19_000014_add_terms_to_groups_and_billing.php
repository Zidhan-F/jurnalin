<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jangka waktu PKL per grup penempatan (1, 3, 6 bulan, atau kustom di dalam periode) dan
 * jangka waktu yang ditagih per baris tagihan. Kosong = mengikuti tanggal periode.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('placement_groups', function (Blueprint $t): void {
            $t->date('start_date')->nullable();
            $t->date('end_date')->nullable();
        });
        Schema::table('billing_groups', function (Blueprint $t): void {
            $t->date('term_start')->nullable();
            $t->date('term_end')->nullable();
            $t->boolean('auto')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('billing_groups', fn (Blueprint $t) => $t->dropColumn(['term_start', 'term_end', 'auto']));
        Schema::table('placement_groups', fn (Blueprint $t) => $t->dropColumn(['start_date', 'end_date']));
    }
};
