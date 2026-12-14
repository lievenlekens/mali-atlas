<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Een factuur kan meer commissies bevatten: koppeling per factuurlijn. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commission_settlements', function (Blueprint $t) {
            $t->string('exact_line_id')->nullable()->after('exact_entry_id');
            $t->string('exact_line_description')->nullable()->after('exact_line_id');
        });
    }

    public function down(): void
    {
        Schema::table('commission_settlements', fn (Blueprint $t) => $t->dropColumn(['exact_line_id', 'exact_line_description']));
    }
};
