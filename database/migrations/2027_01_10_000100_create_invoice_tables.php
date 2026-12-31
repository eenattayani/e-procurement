<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            // Nomor internal, diberikan saat pertama diajukan.
            $table->string('number', 100)->nullable()->unique();
            $table->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->foreignId('contract_term_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('vendor_invoice_number', 100);
            $table->date('invoice_date');
            $table->string('tax_invoice_number', 50)->nullable();
            $table->text('note')->nullable();

            foreach (['subtotal', 'discount', 'tax_base', 'tax_total', 'total', 'withholding_total', 'payable', 'paid_total'] as $column) {
                $table->decimal($column, 18, 2)->default(0);
            }

            $table->string('status', 30);
            $table->string('mismatch_reason', 1000)->nullable();
            $table->string('return_reason', 2000)->nullable();
            $table->date('due_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('created_by')->constrained('vendor_users')->restrictOnDelete();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();
            $table->unique(['vendor_id', 'vendor_invoice_number']);
            $table->index(['purchase_order_id', 'status']);
            $table->index(['status', 'due_at']);
            // Satu invoice yang berlaku untuk setiap termin pada PO yang sama.
            $table->string('active_term_key', 50)->nullable()->unique()->virtualAs("IF(contract_term_id IS NULL OR status = 'rejected', NULL, CONCAT(purchase_order_id, ':', contract_term_id))");
        });
        DB::statement('ALTER TABLE invoices ADD CONSTRAINT invoices_check CHECK (total >= 0 AND payable >= 0 AND withholding_total >= 0 AND paid_total >= 0 AND paid_total <= payable)');

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('po_item_id')->constrained('purchase_order_items')->restrictOnDelete();
            $table->decimal('quantity', 15, 4);
            $table->decimal('unit_price', 18, 2);
            $table->decimal('discount', 18, 2)->default(0);
            $table->decimal('line_total', 18, 2);
            $table->decimal('tax_amount', 18, 2)->default(0);
            $table->timestamps();
            $table->unique(['invoice_id', 'po_item_id']);
        });
        DB::statement('ALTER TABLE invoice_items ADD CONSTRAINT invoice_items_check CHECK (quantity > 0 AND unit_price > 0 AND discount >= 0 AND line_total >= 0 AND tax_amount >= 0)');

        // Hasil pencocokan terakhir per baris. Riwayatnya ada di audit.
        Schema::create('invoice_match_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_item_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('quantity_billable', 15, 4);
            $table->decimal('quantity_variance', 15, 4);
            $table->decimal('price_variance', 18, 2);
            $table->boolean('is_matched');
            $table->timestamp('checked_at');
        });

        Schema::create('invoice_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 18, 2);
            $table->date('paid_at');
            $table->string('reference', 100);
            $table->foreignId('bank_account_id')->constrained('vendor_bank_accounts')->restrictOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['invoice_id', 'reference']);
        });
        DB::statement('ALTER TABLE invoice_payments ADD CONSTRAINT invoice_payments_check CHECK (amount > 0)');

        Schema::table('purchase_order_item_allocations', function (Blueprint $table) {
            $table->decimal('invoiced_quantity', 15, 4)->default(0)->after('released_reserve_amount');
            $table->decimal('realized_amount', 18, 2)->default(0)->after('invoiced_quantity');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_order_item_allocations', fn (Blueprint $table) => $table->dropColumn(['invoiced_quantity', 'realized_amount']));

        foreach (['invoice_payments', 'invoice_match_results', 'invoice_items', 'invoices'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
