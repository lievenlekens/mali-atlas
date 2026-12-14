<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Een plan is een campagne met een eigen periode: startmaand en aantal maanden.
 * Maandnummers in resultaten, rapporten, commissie enz. tellen vanaf de start van het plan (1 = eerste maand).
 * Bestaande plannen beginnen in januari en duren 12 maanden, dus voor hen verandert er niets.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $t) {
            $t->unsignedTinyInteger('start_month')->default(1)->after('year');
            $t->unsignedTinyInteger('month_count')->default(12)->after('start_month');
        });
    }

    public function down(): void
    {
        Schema::table('plans', function (Blueprint $t) {
            $t->dropColumn(['start_month', 'month_count']);
        });
    }
};
