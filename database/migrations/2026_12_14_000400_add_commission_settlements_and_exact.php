<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Commissie zichtbaar voor de klant (als wij dat aanzetten), afrekening per maand en koppeling met Exact Online. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $t) {
            $t->boolean('share_commission')->default(false)->after('share_budget');
        });
        Schema::create('commission_settlements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('month'); // 1-12
            $t->string('partner_invoice_number')->nullable(); // factuurnummer van de partner (bv. Glenaki)
            $t->date('partner_invoice_date')->nullable();
            $t->decimal('partner_invoice_amount', 12, 2)->nullable();
            $t->date('paid_on')->nullable();
            $t->string('exact_entry_id')->nullable(); // boeking in Exact Online
            $t->boolean('exact_open')->nullable(); // laatste stand in Exact: nog open (true) of betaald (false)
            $t->timestamp('exact_checked_at')->nullable();
            $t->timestamps();
            $t->unique(['plan_id', 'month']);
        });
        Schema::create('exact_connections', function (Blueprint $t) {
            $t->id();
            $t->text('access_token')->nullable();
            $t->text('refresh_token')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->unsignedInteger('division')->nullable();
            $t->string('division_name')->nullable();
            $t->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exact_connections');
        Schema::dropIfExists('commission_settlements');
        Schema::table('plans', fn (Blueprint $t) => $t->dropColumn('share_commission'));
    }
};
