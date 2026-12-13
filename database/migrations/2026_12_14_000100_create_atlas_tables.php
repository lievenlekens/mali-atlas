<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('language', 2)->default('nl');
            $table->text('notes')->nullable(); // intern
            $table->timestamps();
        });

        // Wie bij welke klant hoort, en met welke rol: team (intern), klant_beslisser, klant_medewerker, partner.
        Schema::create('client_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('access_role');
            $table->date('expires_on')->nullable();
            $table->timestamps();
            $table->unique(['client_id', 'user_id']);
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedSmallInteger('year');
            $table->decimal('total_budget', 12, 2)->default(0);
            $table->string('status')->default('concept'); // concept, goedgekeurd, actief, afgesloten
            $table->json('season'); // 12 percentages, samen 100
            $table->text('objectives')->nullable();
            // Intern
            $table->string('commission_partner')->nullable();
            $table->decimal('commission_pct', 5, 2)->default(0);
            $table->string('invoice_mode')->default('gelijk'); // gelijk, besteding
            $table->text('internal_notes')->nullable();
            // Delen
            $table->timestamp('shared_at')->nullable();
            $table->boolean('share_budget')->default(true); // bedragen tonen aan klant-beslissers
            $table->timestamps();
        });

        Schema::create('markets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->decimal('share_pct', 5, 2);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('placements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('market_id')->constrained()->cascadeOnDelete();
            $table->string('channel');
            $table->string('media_partner')->nullable();
            $table->decimal('share_pct', 5, 2);
            $table->decimal('cpm', 8, 2)->nullable();
            $table->decimal('cpc', 8, 2)->nullable();
            $table->decimal('management_fee', 10, 2)->default(0); // intern, per maand
            $table->boolean('visible_to_partners')->default(false);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->date('decided_on');
            $table->string('title');
            $table->text('reason')->nullable();
            $table->string('decided_by')->nullable();
            $table->decimal('budget_impact', 12, 2)->nullable();
            $table->string('visibility')->default('intern'); // intern, klant
            $table->timestamps();
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->date('due_on')->nullable();
            $table->string('status')->default('open'); // open, bezig, klaar
            $table->string('visibility')->default('intern'); // intern, klant, partner
            $table->timestamps();
        });

        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('action');
            $table->text('details')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['activity_log', 'tasks', 'decisions', 'placements', 'markets', 'plans', 'client_user', 'clients'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
