<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('performance_criteria', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->decimal('weight', 7, 4);
            // Asal nilai usulan: quality, timeliness, atau manual.
            $table->string('source', 20);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sequence');
            $table->timestamps();
        });
        DB::statement('ALTER TABLE performance_criteria ADD CONSTRAINT performance_criteria_check CHECK (weight >= 0 AND weight <= 100)');

        Schema::create('vendor_evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            // Contoh: 2026-Q1, 2026-S1, atau 2026.
            $table->string('period', 10);
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 20);
            $table->decimal('total_score', 7, 4)->nullable();
            $table->string('grade', 1)->nullable();
            $table->string('recommendation', 2000)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('assessed_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();
            $table->unique(['vendor_id', 'period']);
            $table->index(['status', 'period_start']);
            $table->index(['vendor_id', 'status', 'period_end']);
        });
        DB::statement('ALTER TABLE vendor_evaluations ADD CONSTRAINT vendor_evaluations_check CHECK (period_end > period_start AND (total_score IS NULL OR (total_score >= 0 AND total_score <= 100)))');

        Schema::create('vendor_evaluation_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluation_id')->constrained('vendor_evaluations')->cascadeOnDelete();
            $table->foreignId('criterion_id')->constrained('performance_criteria')->restrictOnDelete();
            // Salinan saat penilaian dibuat, sehingga perubahan kriteria tidak mengubah riwayat.
            $table->string('name', 100);
            $table->decimal('weight', 7, 4);
            $table->string('source', 20);
            $table->unsignedSmallInteger('sequence');
            $table->decimal('suggested_score', 7, 4)->nullable();
            $table->string('suggestion_basis', 500)->nullable();
            $table->decimal('score', 7, 4)->nullable();
            $table->string('note', 1000)->nullable();
            $table->timestamps();
            $table->unique(['evaluation_id', 'criterion_id']);
        });
        DB::statement('ALTER TABLE vendor_evaluation_scores ADD CONSTRAINT vendor_evaluation_scores_check CHECK (score IS NULL OR (score >= 0 AND score <= 100))');
    }

    public function down(): void
    {
        foreach (['vendor_evaluation_scores', 'vendor_evaluations', 'performance_criteria'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
