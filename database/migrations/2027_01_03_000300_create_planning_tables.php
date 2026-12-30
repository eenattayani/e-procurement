<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('procurement_plans', function (Blueprint $table) {
            $table->id();
            $table->string('number', 100)->nullable()->unique();
            $table->unsignedSmallInteger('fiscal_year');
            $table->foreignId('division_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('revision');
            $table->string('status', 20);
            $table->text('notes')->nullable();
            $table->string('revision_reason', 1000)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();
            $table->unique(['fiscal_year', 'division_id', 'revision']);
            $table->index(['status', 'fiscal_year']);
            // Paling banyak satu yang berlaku dan satu yang sedang disusun per divisi dan tahun.
            $table->string('open_key', 60)->nullable()->unique()
                ->virtualAs("CASE WHEN status = 'active' THEN CONCAT(fiscal_year, ':', division_id, ':active') WHEN status IN ('draft','submitted') THEN CONCAT(fiscal_year, ':', division_id, ':open') END");
        });

        Schema::create('procurement_plan_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('procurement_plans')->restrictOnDelete();
            // Identitas tetap di semua revisi, agar PR lama tetap terhitung sebagai realisasi.
            $table->char('lineage', 26)->index();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->foreignId('budget_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('funding_source', 100);
            $table->decimal('estimated_amount', 18, 2);
            $table->unsignedTinyInteger('planned_month');
            $table->timestamps();
            $table->unique(['plan_id', 'lineage']);
            $table->index(['plan_id', 'planned_month']);
        });

        DB::statement('ALTER TABLE procurement_plan_items ADD CONSTRAINT procurement_plan_items_check CHECK (planned_month BETWEEN 1 AND 12 AND estimated_amount > 0)');

        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30);
            $table->morphs('target');
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('success')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('import_failures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('import_batches')->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->json('payload');
            $table->json('errors');
            $table->index(['batch_id', 'row_number']);
        });
    }

    public function down(): void
    {
        foreach (['import_failures', 'import_batches', 'procurement_plan_items', 'procurement_plans'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
