<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Maandrapporten die het team oplaadt, en de resultaten die daaruit na bevestiging in het plan komen.
 * Atlas haalt nooit zelf cijfers op.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('month');
            $t->string('title');
            $t->string('path');
            $t->string('original_name');
            $t->unsignedInteger('size')->default(0);
            $t->boolean('visible_to_client')->default(false);
            $t->timestamp('processed_at')->nullable();
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('results', function (Blueprint $t) {
            $t->id();
            $t->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $t->foreignId('placement_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('month');
            $t->unsignedBigInteger('impressions')->nullable();
            $t->unsignedBigInteger('clicks')->nullable();
            $t->unsignedBigInteger('reach')->nullable();
            $t->decimal('spend', 12, 2)->nullable(); // intern
            $t->foreignId('report_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['placement_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('results');
        Schema::dropIfExists('reports');
    }
};
