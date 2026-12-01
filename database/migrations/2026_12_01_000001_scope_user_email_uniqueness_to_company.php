<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Emails were unique across the whole platform, so a person with an account
 * in one company could not be given one in another. Each company is its own
 * tenant (sign-in asks for the client code), so uniqueness now applies per
 * company: same email allowed in different companies, never twice in one.
 * Platform accounts (company_id NULL) stay unique among themselves.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function ($table) {
            $table->dropUnique('users_email_unique');
        });

        DB::statement('CREATE UNIQUE INDEX users_company_email_unique ON users (company_id, LOWER(email)) WHERE company_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX users_platform_email_unique ON users (LOWER(email)) WHERE company_id IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS users_company_email_unique');
        DB::statement('DROP INDEX IF EXISTS users_platform_email_unique');

        Schema::table('users', function ($table) {
            $table->unique('email');
        });
    }
};
