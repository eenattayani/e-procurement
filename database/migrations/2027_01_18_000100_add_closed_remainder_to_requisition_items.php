<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_requisition_items', function (Blueprint $table) {
            $table->decimal('closed_quantity', 15, 4)->default(0)->after('ordered_quantity');
            $table->decimal('closed_amount', 18, 2)->default(0)->after('closed_quantity');
        });

        DB::statement('ALTER TABLE purchase_requisition_items ADD CONSTRAINT purchase_requisition_items_closed_check CHECK (closed_quantity >= 0 AND closed_amount BETWEEN 0 AND estimated_total AND ordered_quantity + closed_quantity <= quantity AND sourced_quantity + closed_quantity <= quantity)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE purchase_requisition_items DROP CONSTRAINT purchase_requisition_items_closed_check');
        Schema::table('purchase_requisition_items', fn (Blueprint $table) => $table->dropColumn(['closed_quantity', 'closed_amount']));
    }
};
