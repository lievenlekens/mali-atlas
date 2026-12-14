<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Een opdeling binnen een kanaal (bv. een advertentiegroep of thema bij ChatGPT ads). Het kanaal blijft het kanaal. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('placements', function (Blueprint $t) {
            $t->string('subgroup')->nullable()->after('channel');
        });
    }

    public function down(): void
    {
        Schema::table('placements', function (Blueprint $t) {
            $t->dropColumn('subgroup');
        });
    }
};
