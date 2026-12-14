<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('results', function (Blueprint $t) {
            $t->decimal('cpm', 8, 3)->nullable()->after('reach');
            $t->decimal('cpc', 8, 3)->nullable()->after('cpm');
        });
    }

    public function down(): void
    {
        Schema::table('results', function (Blueprint $t) {
            $t->dropColumn(['cpm', 'cpc']);
        });
    }
};
