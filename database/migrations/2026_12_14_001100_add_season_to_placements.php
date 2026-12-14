<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('placements', function (Blueprint $t) {
            // Eigen seizoensverdeling van dit kanaal (12 percentages); leeg = die van het plan.
            $t->json('season')->nullable()->after('active_months');
        });
    }

    public function down(): void
    {
        Schema::table('placements', function (Blueprint $t) {
            $t->dropColumn('season');
        });
    }
};
