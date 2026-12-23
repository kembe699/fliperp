<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cash in/out can be counted in the second currency: the amount typed in that
 * currency and the rate used are kept; `amount` (and the posting) stays in base.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_drawer_movements', function (Blueprint $table) {
            $table->string('currency_code', 3)->nullable()->after('amount');
            $table->decimal('foreign_amount', 18, 2)->nullable()->after('currency_code');
            $table->decimal('exchange_rate', 20, 8)->nullable()->after('foreign_amount');
        });
    }

    public function down(): void
    {
        Schema::table('cash_drawer_movements', function (Blueprint $table) {
            $table->dropColumn(['currency_code', 'foreign_amount', 'exchange_rate']);
        });
    }
};
