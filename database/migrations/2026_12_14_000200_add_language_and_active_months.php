<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('language', 2)->default('nl')->after('organisation');
            $table->timestamp('invited_at')->nullable()->after('last_login_at');
        });
        Schema::table('placements', function (Blueprint $table) {
            // Maanden waarin het kanaal loopt (1-12). Leeg = het hele jaar.
            $table->json('active_months')->nullable()->after('management_fee');
        });
    }

    public function down(): void
    {
        Schema::table('placements', fn (Blueprint $t) => $t->dropColumn('active_months'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['language', 'invited_at']));
    }
};
