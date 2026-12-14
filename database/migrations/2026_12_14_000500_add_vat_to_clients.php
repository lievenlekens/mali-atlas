<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Btw per klant, afhankelijk van waar de klant gevestigd is. Bedragen in Atlas zijn altijd zonder btw. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $t) {
            $t->string('country', 2)->nullable()->after('language');
            $t->string('vat_number', 30)->nullable()->after('country');
            $t->string('vat_regime')->default('be')->after('vat_number'); // be, eu, non_eu
        });
    }

    public function down(): void
    {
        Schema::table('clients', fn (Blueprint $t) => $t->dropColumn(['country', 'vat_number', 'vat_regime']));
    }
};
