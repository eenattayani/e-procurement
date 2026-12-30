<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('fiscal_year');
            $table->foreignId('division_id')->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('code', 50);
            $table->string('name', 150);
            $table->string('funding_source', 100);
            // Ringkasan dari budget_entries. Hanya ditulis BudgetLedger.
            $table->decimal('allocated', 18, 2)->default(0);
            $table->decimal('reserved', 18, 2)->default(0);
            $table->decimal('committed', 18, 2)->default(0);
            $table->decimal('realized', 18, 2)->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->unique(['fiscal_year', 'code']);
            $table->index(['fiscal_year', 'division_id']);
        });

        DB::statement('ALTER TABLE budgets ADD CONSTRAINT budgets_balance_check CHECK (allocated >= 0 AND reserved >= 0 AND committed >= 0 AND realized >= 0)');

        Schema::create('budget_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('budget_id')->constrained()->restrictOnDelete();
            $table->string('type', 30);
            foreach (['allocated', 'reserved', 'committed', 'realized'] as $balance) {
                $table->decimal("delta_{$balance}", 18, 2)->default(0);
            }
            $table->morphs('source');
            $table->unsignedBigInteger('source_line_id')->nullable();
            $table->string('idempotency_key', 150)->unique();
            $table->string('reason', 500)->nullable();
            $table->foreignId('causer_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->index(['budget_id', 'id']);
        });

        foreach (['UPDATE', 'DELETE'] as $operation) {
            $name = 'budget_entries_block_'.strtolower($operation);
            DB::unprepared("CREATE TRIGGER {$name} BEFORE {$operation} ON budget_entries FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'budget_entries hanya dapat ditambah'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_entries');
        Schema::dropIfExists('budgets');
    }
};
