<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->string('number', 100)->nullable()->unique();
            $table->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('contract_term_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->string('delivery_note_number', 100)->nullable();
            $table->date('received_at');
            $table->text('note')->nullable();
            $table->string('status', 30);
            $table->foreignId('inspected_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('inspected_at')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->string('cancel_reason', 1000)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();
            $table->index(['purchase_order_id', 'status']);
            $table->index(['status', 'received_at']);
            // Satu penerimaan yang berlaku untuk setiap termin pada PO yang sama.
            $table->string('active_term_key', 50)->nullable()->unique()->virtualAs("IF(contract_term_id IS NULL OR status = 'cancelled', NULL, CONCAT(purchase_order_id, ':', contract_term_id))");
        });

        Schema::create('receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receipt_id')->constrained()->restrictOnDelete();
            $table->foreignId('po_item_id')->constrained('purchase_order_items')->restrictOnDelete();
            $table->decimal('quantity_received', 15, 4);
            $table->decimal('quantity_accepted', 15, 4);
            $table->decimal('quantity_rejected', 15, 4)->default(0);
            $table->decimal('quantity_returned', 15, 4)->default(0);
            $table->string('nonconformity', 1000)->nullable();
            $table->timestamps();
            $table->unique(['receipt_id', 'po_item_id']);
        });
        DB::statement('ALTER TABLE receipt_items ADD CONSTRAINT receipt_items_check CHECK (quantity_received > 0 AND quantity_accepted >= 0 AND quantity_rejected >= 0 AND quantity_accepted + quantity_rejected = quantity_received AND quantity_returned >= 0 AND quantity_returned <= quantity_accepted)');

        Schema::create('receipt_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receipt_item_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 15, 4);
            $table->string('reason', 1000);
            $table->date('returned_at');
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
        DB::statement('ALTER TABLE receipt_returns ADD CONSTRAINT receipt_returns_check CHECK (quantity > 0)');
    }

    public function down(): void
    {
        foreach (['receipt_returns', 'receipt_items', 'receipts'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
