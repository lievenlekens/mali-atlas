<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_creatives', function (Blueprint $t) {
            $t->id();
            $t->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $t->foreignId('report_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedTinyInteger('month');
            $t->string('channel', 150)->nullable();
            $t->string('market', 100)->nullable();
            $t->text('caption')->nullable();
            $t->string('path');
            $t->unsignedSmallInteger('width')->nullable();
            $t->unsignedSmallInteger('height')->nullable();
            $t->boolean('visible')->default(true);
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
            $t->index(['plan_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_creatives');
    }
};
