<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SKU is optional on products. The (company_id, sku) unique index stays:
 * Postgres allows any number of NULLs in it, so products without a SKU never clash.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('sku')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Products saved without a SKU would break NOT NULL; leave the column nullable.
    }
};
