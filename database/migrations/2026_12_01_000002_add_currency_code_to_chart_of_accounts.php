<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An account may be held in one currency (a USD or SSP bank account). Null
 * means no fixed currency, which is every existing account: they behave
 * exactly as before. See ChartOfAccountService and JournalEntryService.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            $table->string('currency_code', 3)->nullable()->after('type');
        });
    }

    public function down(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            $table->dropColumn('currency_code');
        });
    }
};
