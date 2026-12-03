<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who added a currency: null for the built-in list everyone shares, otherwise
 * the company that added it from Exchange Rates › Currencies (only that
 * company may rename or remove it; every company can use it).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('currencies', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->after('symbol')->constrained('companies')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('currencies', function (Blueprint $table) {
            $table->dropConstrainedForeignId('company_id');
        });
    }
};
