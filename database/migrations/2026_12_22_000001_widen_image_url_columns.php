<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Picture links copied from websites are often longer than 255 characters
 * (the forms already allow 2048), which made saving the product fail.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['products', 'categories'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->string('image_url', 2048)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        // Links longer than 255 characters may now be stored; shrinking would cut them off.
    }
};
