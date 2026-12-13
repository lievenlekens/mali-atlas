<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Opvolging per kanaal: naast het geplande budget ook geboekt, gefactureerd en gerealiseerd. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('placements', function (Blueprint $t) {
            $t->decimal('booked_amount', 12, 2)->nullable()->after('management_fee');
            $t->decimal('invoiced_amount', 12, 2)->nullable()->after('booked_amount');
            $t->decimal('realised_amount', 12, 2)->nullable()->after('invoiced_amount');
            $t->date('tracked_on')->nullable()->after('realised_amount');
        });
    }

    public function down(): void
    {
        Schema::table('placements', function (Blueprint $t) {
            $t->dropColumn(['booked_amount', 'invoiced_amount', 'realised_amount', 'tracked_on']);
        });
    }
};
