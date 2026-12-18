<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pharmacy module: medicine details on products, stock held in batches with
 * expiry dates, pack sizes, prescription and patient details on sales,
 * dosage instructions per sale line, and partial returns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('generic_name')->nullable()->after('name');
            $table->string('strength', 100)->nullable()->after('generic_name');
            $table->string('dosage_form', 100)->nullable()->after('strength');
            $table->string('manufacturer')->nullable()->after('dosage_form');
            $table->boolean('requires_prescription')->default(false)->after('track_inventory');
            $table->boolean('is_controlled')->default(false)->after('requires_prescription');
            $table->boolean('track_batches')->default(false)->after('is_controlled');
            $table->string('default_dosage', 500)->nullable()->after('track_batches');
        });

        Schema::create('stock_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $table->string('batch_number', 100);
            $table->date('expiry_date')->nullable();
            $table->decimal('quantity_on_hand', 15, 2)->default(0);
            $table->decimal('unit_cost', 15, 4)->nullable();
            $table->timestamps();

            $table->index(['product_id', 'warehouse_id', 'expiry_date']);
            $table->index(['company_id', 'expiry_date']);
        });
        DB::statement('CREATE UNIQUE INDEX stock_batches_unique_batch ON stock_batches (product_id, COALESCE(product_variant_id, 0), warehouse_id, batch_number)');

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreignId('stock_batch_id')->nullable()->after('warehouse_id')->constrained('stock_batches')->nullOnDelete();
        });

        Schema::create('product_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            // How many base units (the product's own unit) one of this unit holds.
            $table->decimal('factor', 15, 4);
            $table->decimal('selling_price', 15, 2);
            $table->string('barcode', 100)->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'name']);
            $table->index('barcode');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->string('patient_name')->nullable();
            $table->string('patient_phone', 32)->nullable();
            $table->string('patient_age', 20)->nullable();
            $table->string('prescriber_name')->nullable();
            $table->string('prescription_number', 100)->nullable();
            $table->string('prescription_path')->nullable();
            $table->string('insurance_member_number', 100)->nullable();
            $table->decimal('refunded_amount', 15, 2)->default(0);

            $table->index(['company_id', 'patient_phone']);
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->foreignId('product_unit_id')->nullable()->constrained('product_units')->nullOnDelete();
            $table->string('unit_name', 100)->nullable();
            $table->decimal('unit_factor', 15, 4)->default(1);
            $table->string('dosage_instructions', 500)->nullable();
            $table->decimal('returned_quantity', 15, 2)->default(0);
        });

        Schema::create('sale_item_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_batch_id')->constrained('stock_batches')->cascadeOnDelete();
            // In base units.
            $table->decimal('quantity', 15, 2);
            $table->decimal('returned_quantity', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::table('grn_items', function (Blueprint $table) {
            $table->string('batch_number', 100)->nullable();
            $table->date('expiry_date')->nullable();
        });

        Schema::table('stock_adjustment_items', function (Blueprint $table) {
            $table->string('batch_number', 100)->nullable();
            $table->date('expiry_date')->nullable();
        });

        Schema::create('sale_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->string('reference_number', 100);
            $table->date('return_date');
            $table->string('reason', 500)->nullable();
            $table->boolean('restock')->default(true);
            $table->decimal('refund_amount', 15, 2);
            $table->foreignId('payment_type_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('cash_drawer_session_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'reference_number']);
        });

        Schema::create('sale_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_item_id')->constrained()->cascadeOnDelete();
            // In the unit the line was sold in.
            $table->decimal('quantity', 15, 2);
            $table->decimal('amount', 15, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_return_items');
        Schema::dropIfExists('sale_returns');
        Schema::table('stock_adjustment_items', fn (Blueprint $table) => $table->dropColumn(['batch_number', 'expiry_date']));
        Schema::table('grn_items', fn (Blueprint $table) => $table->dropColumn(['batch_number', 'expiry_date']));
        Schema::dropIfExists('sale_item_batches');
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_unit_id');
            $table->dropColumn(['unit_name', 'unit_factor', 'dosage_instructions', 'returned_quantity']);
        });
        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'patient_phone']);
            $table->dropColumn(['patient_name', 'patient_phone', 'patient_age', 'prescriber_name', 'prescription_number', 'prescription_path', 'insurance_member_number', 'refunded_amount']);
        });
        Schema::dropIfExists('product_units');
        Schema::table('stock_movements', fn (Blueprint $table) => $table->dropConstrainedForeignId('stock_batch_id'));
        Schema::dropIfExists('stock_batches');
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn([
            'generic_name', 'strength', 'dosage_form', 'manufacturer', 'requires_prescription', 'is_controlled', 'track_batches', 'default_dosage',
        ]));
    }
};
