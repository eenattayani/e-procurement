<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('direct_quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requisition_id')->constrained('purchase_requisitions')->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 18, 2);
            $table->date('quoted_at');
            $table->string('note', 1000)->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['requisition_id', 'vendor_id']);
        });
        DB::statement('ALTER TABLE direct_quotes ADD CONSTRAINT direct_quotes_check CHECK (amount > 0)');

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 100)->nullable()->unique();
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('source', 20);
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->foreignId('award_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('requisition_id')->nullable()->constrained('purchase_requisitions')->restrictOnDelete();
            $table->decimal('subtotal', 18, 2)->default(0);
            $table->decimal('discount', 18, 2)->default(0);
            $table->decimal('tax_base', 18, 2)->default(0);
            $table->decimal('tax_total', 18, 2)->default(0);
            $table->decimal('total', 18, 2)->default(0);
            $table->foreignId('payment_term_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('delivery_at')->nullable();
            $table->string('delivery_address', 500)->nullable();
            $table->text('note')->nullable();
            $table->boolean('is_over_budget')->default(false);
            $table->string('revision_reason', 1000)->nullable();
            $table->string('verification_token', 64)->unique();
            $table->string('status', 30);
            $table->timestamp('approved_at')->nullable();
            // Pengiriman pertama ke vendor. Setelah terisi, vendor selalu dapat melihat versi terakhir yang dikirim.
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->foreignId('acknowledged_by')->nullable()->constrained('vendor_users')->restrictOnDelete();
            $table->string('acknowledgement_note', 1000)->nullable();
            $table->string('cancel_reason', 1000)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['vendor_id', 'status']);
        });
        DB::statement("ALTER TABLE purchase_orders ADD CONSTRAINT purchase_orders_check CHECK ((source = 'award' AND award_id IS NOT NULL AND requisition_id IS NULL) OR (source = 'direct' AND award_id IS NULL AND requisition_id IS NOT NULL))");

        Schema::create('purchase_order_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('version');
            $table->json('snapshot');
            $table->string('reason', 1000)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['purchase_order_id', 'version']);
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->foreignId('award_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('item_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('description');
            $table->text('specification')->nullable();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 15, 4);
            $table->decimal('unit_price', 18, 2);
            $table->decimal('discount', 18, 2)->default(0);
            // Setelah diskon, sebelum pajak.
            $table->decimal('line_total', 18, 2);
            // Bagian pajak penambah untuk baris ini, agar jumlah semua baris tepat sama dengan total PO.
            $table->decimal('tax_amount', 18, 2)->default(0);
            $table->decimal('received_quantity', 15, 4)->default(0);
            $table->decimal('invoiced_quantity', 15, 4)->default(0);
            $table->timestamps();
            $table->index(['purchase_order_id', 'sequence']);
        });
        DB::statement('ALTER TABLE purchase_order_items ADD CONSTRAINT purchase_order_items_check CHECK (quantity > 0 AND unit_price > 0 AND discount >= 0 AND line_total > 0 AND received_quantity >= 0 AND invoiced_quantity >= 0)');

        Schema::create('purchase_order_item_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('po_item_id')->constrained('purchase_order_items')->cascadeOnDelete();
            $table->foreignId('pr_item_id')->constrained('purchase_requisition_items')->restrictOnDelete();
            $table->foreignId('budget_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 15, 4);
            $table->decimal('amount', 18, 2);
            $table->decimal('committed_amount', 18, 2)->default(0);
            $table->decimal('released_reserve_amount', 18, 2)->default(0);
            $table->timestamps();
            $table->unique(['po_item_id', 'pr_item_id']);
        });
        DB::statement('ALTER TABLE purchase_order_item_allocations ADD CONSTRAINT po_item_allocations_check CHECK (quantity > 0 AND amount >= 0 AND committed_amount >= 0 AND released_reserve_amount >= 0)');

        // Salinan tarif saat transaksi (PRD 4.4). Dipakai juga oleh invoice.
        Schema::create('document_taxes', function (Blueprint $table) {
            $table->id();
            $table->morphs('document');
            $table->foreignId('tax_id')->constrained()->restrictOnDelete();
            $table->string('code', 30);
            $table->string('name');
            $table->string('kind', 20);
            $table->decimal('rate', 7, 4);
            $table->unsignedInteger('base_numerator');
            $table->unsignedInteger('base_denominator');
            $table->decimal('base_amount', 18, 2);
            $table->decimal('tax_amount', 18, 2);
            $table->timestamps();
            $table->unique(['document_type', 'document_id', 'tax_id']);
        });
    }

    public function down(): void
    {
        foreach (['document_taxes', 'purchase_order_item_allocations', 'purchase_order_items', 'purchase_order_versions', 'purchase_orders', 'direct_quotes'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
