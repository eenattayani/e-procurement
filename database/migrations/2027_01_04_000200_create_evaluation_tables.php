<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('committee_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained('sourcing_packages')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamp('conflict_declared_at')->nullable();
            $table->boolean('has_conflict')->nullable();
            $table->string('conflict_note', 1000)->nullable();
            $table->timestamps();
            $table->unique(['package_id', 'user_id']);
        });

        Schema::create('evaluation_criteria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained('sourcing_packages')->restrictOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->string('stage', 20);
            $table->string('name');
            $table->decimal('weight', 7, 4)->nullable();
            $table->timestamps();
            $table->index(['package_id', 'stage', 'sequence']);
        });
        DB::statement("ALTER TABLE evaluation_criteria ADD CONSTRAINT evaluation_criteria_check CHECK ((stage = 'administrative' AND weight IS NULL) OR (stage = 'technical' AND weight > 0 AND weight <= 100))");

        // Nilai melekat pada peserta, bukan versi penawaran, sehingga tetap berlaku setelah negosiasi harga.
        Schema::create('evaluation_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('criterion_id')->constrained('evaluation_criteria')->restrictOnDelete();
            $table->foreignId('participant_id')->constrained('sourcing_participants')->restrictOnDelete();
            $table->foreignId('member_id')->constrained('committee_members')->restrictOnDelete();
            $table->decimal('score', 7, 4)->nullable();
            $table->boolean('passed')->nullable();
            $table->string('note', 1000)->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->timestamps();
            $table->unique(['criterion_id', 'participant_id', 'member_id']);
        });
        DB::statement('ALTER TABLE evaluation_scores ADD CONSTRAINT evaluation_scores_check CHECK ((score IS NULL) <> (passed IS NULL) AND (score IS NULL OR score BETWEEN 0 AND 100))');

        Schema::create('evaluation_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained('sourcing_packages')->restrictOnDelete();
            $table->foreignId('participant_id')->constrained('sourcing_participants')->restrictOnDelete();
            // Kosong berarti hasil untuk seluruh paket.
            $table->foreignId('sourcing_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->boolean('administrative_passed');
            $table->decimal('technical_score', 9, 4)->nullable();
            $table->boolean('technical_passed');
            $table->decimal('price', 18, 2)->nullable();
            $table->decimal('price_score', 9, 4)->nullable();
            $table->decimal('final_score', 9, 4)->nullable();
            $table->unsignedSmallInteger('rank')->nullable();
            $table->timestamps();
            $table->unsignedBigInteger('scope_key')->virtualAs('IFNULL(sourcing_item_id, 0)');
            $table->unique(['package_id', 'participant_id', 'scope_key']);
        });

        Schema::create('awards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained('sourcing_packages')->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('proposal');
            $table->decimal('total', 18, 2);
            $table->string('reason_not_first', 1000)->nullable();
            $table->string('status', 20);
            $table->foreignId('proposed_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->unique(['package_id', 'vendor_id', 'proposal']);
            $table->index(['vendor_id', 'status']);
        });

        Schema::create('award_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('award_id')->constrained()->restrictOnDelete();
            $table->foreignId('sourcing_item_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 15, 4);
            $table->decimal('unit_price', 18, 2);
            $table->decimal('discount', 18, 2);
            $table->decimal('total', 18, 2);
            $table->unsignedSmallInteger('rank');
            $table->timestamps();
            $table->unique(['award_id', 'sourcing_item_id']);
        });
        DB::statement('ALTER TABLE award_items ADD CONSTRAINT award_items_check CHECK (quantity > 0 AND unit_price > 0 AND discount >= 0 AND total > 0)');
    }

    public function down(): void
    {
        foreach (['award_items', 'awards', 'evaluation_results', 'evaluation_scores', 'evaluation_criteria', 'committee_members'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
