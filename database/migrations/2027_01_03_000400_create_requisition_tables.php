<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_requisitions', function (Blueprint $table) {
            $table->id();
            $table->string('number', 100)->nullable()->unique();
            $table->foreignId('division_id')->constrained()->restrictOnDelete();
            $table->foreignId('requester_id')->constrained('users')->restrictOnDelete();
            $table->string('title');
            $table->text('purpose')->nullable();
            $table->string('priority', 20);
            $table->date('needed_at')->nullable();
            $table->boolean('is_unplanned')->default(false);
            $table->text('unplanned_reason')->nullable();
            // Salinan tarif saat transaksi (PRD 4.4).
            $table->foreignId('tax_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('tax_code', 30)->nullable();
            $table->decimal('tax_rate', 7, 4)->nullable();
            $table->unsignedInteger('tax_base_numerator')->nullable();
            $table->unsignedInteger('tax_base_denominator')->nullable();
            $table->decimal('estimated_subtotal', 18, 2)->default(0);
            $table->decimal('estimated_tax', 18, 2)->default(0);
            $table->decimal('estimated_total', 18, 2)->default(0);
            // Diajukan melebihi anggaran, sehingga Finance ikut menyetujui.
            $table->boolean('is_over_budget')->default(false);
            $table->string('method', 20)->nullable();
            $table->string('method_override_reason', 1000)->nullable();
            $table->string('status', 30);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('copied_from_id')->nullable()->constrained('purchase_requisitions')->restrictOnDelete();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['division_id', 'status']);
        });

        Schema::create('purchase_requisition_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requisition_id')->constrained('purchase_requisitions')->restrictOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->foreignId('plan_item_id')->nullable()->constrained('procurement_plan_items')->restrictOnDelete();
            $table->foreignId('budget_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('item_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('description');
            $table->text('specification')->nullable();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 15, 4);
            $table->decimal('estimated_price', 18, 2);
            $table->decimal('estimated_subtotal', 18, 2);
            $table->decimal('estimated_tax', 18, 2);
            $table->decimal('estimated_total', 18, 2);
            $table->decimal('sourced_quantity', 15, 4)->default(0);
            $table->decimal('ordered_quantity', 15, 4)->default(0);
            $table->timestamps();
            $table->index(['requisition_id', 'sequence']);
        });

        DB::statement('ALTER TABLE purchase_requisition_items ADD CONSTRAINT purchase_requisition_items_check CHECK (quantity > 0 AND estimated_price > 0 AND ordered_quantity BETWEEN 0 AND quantity AND sourced_quantity BETWEEN 0 AND quantity)');

        Schema::create('procurement_method_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requisition_id')->constrained('purchase_requisitions')->restrictOnDelete();
            $table->string('from_method', 20);
            $table->string('to_method', 20);
            $table->string('reason', 1000);
            $table->string('status', 20);
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['requisition_id', 'status']);
            $table->unsignedBigInteger('open_key')->nullable()->unique()->virtualAs("IF(status = 'proposed', requisition_id, NULL)");
        });
    }

    public function down(): void
    {
        foreach (['procurement_method_changes', 'purchase_requisition_items', 'purchase_requisitions'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
