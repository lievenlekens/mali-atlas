<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Marktgemiddelden uit het maandrapport, per kanaal en kerncijfer
        Schema::create('benchmarks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $t->foreignId('report_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedTinyInteger('month');
            $t->string('channel', 150);
            $t->string('metric', 10); // cpc, ctr, cpm
            $t->decimal('market', 10, 4)->nullable();
            $t->decimal('value', 10, 4)->nullable();
            $t->string('source', 150)->nullable();
            $t->timestamps();
            $t->unique(['plan_id', 'month', 'channel', 'metric']);
        });
        // Hoogtepunten van de maand: Atlas stelt voor, het team past aan en zet ze zichtbaar
        Schema::create('highlights', function (Blueprint $t) {
            $t->id();
            $t->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('month');
            $t->text('body');
            $t->boolean('visible')->default(false);
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['plan_id', 'month']);
        });
        // Reactie van de klant op een advertentie
        Schema::create('ad_reactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ad_creative_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('reaction', 10)->nullable(); // goed, minder
            $t->text('comment')->nullable();
            $t->timestamps();
            $t->unique(['ad_creative_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_reactions');
        Schema::dropIfExists('highlights');
        Schema::dropIfExists('benchmarks');
    }
};
