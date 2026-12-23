<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cash put into or taken out of a till during a shift that isn't a sale:
 * breakfast, transport and other small expenses paid from the drawer, or a
 * float top-up. Each one is posted to the ledger and counted in the drawer's
 * expected cash.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_drawer_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('cash_drawer_session_id')->constrained()->restrictOnDelete();
            $table->string('type', 3); // in | out
            $table->decimal('amount', 15, 2);
            $table->string('reason', 100);
            $table->text('notes')->nullable();
            $table->foreignId('account_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_drawer_movements');
    }
};
