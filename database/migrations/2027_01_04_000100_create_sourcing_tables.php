<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sourcing_packages', function (Blueprint $table) {
            $table->id();
            $table->string('number', 100)->nullable()->unique();
            $table->string('type', 20);
            $table->string('title');
            $table->text('description')->nullable();
            $table->timestamp('submission_deadline')->nullable();
            $table->string('evaluation_method', 20);
            $table->decimal('technical_weight', 7, 4);
            $table->decimal('price_weight', 7, 4);
            $table->decimal('technical_minimum', 7, 4);
            $table->string('award_mode', 20);
            $table->string('status', 30);
            $table->string('close_reason', 1000)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('evaluation_locked_at')->nullable();
            $table->foreignId('parent_package_id')->nullable()->constrained('sourcing_packages')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();
            $table->index(['type', 'status']);
            $table->index(['status', 'submission_deadline']);
        });
        DB::statement('ALTER TABLE sourcing_packages ADD CONSTRAINT sourcing_packages_weight_check CHECK (technical_weight >= 0 AND price_weight >= 0 AND technical_weight + price_weight = 100 AND technical_minimum BETWEEN 0 AND 100)');

        Schema::create('sourcing_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained('sourcing_packages')->restrictOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->foreignId('item_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('description');
            $table->text('specification')->nullable();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 15, 4);
            $table->timestamps();
            $table->index(['package_id', 'sequence']);
        });
        DB::statement('ALTER TABLE sourcing_items ADD CONSTRAINT sourcing_items_check CHECK (quantity > 0)');

        Schema::create('sourcing_item_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sourcing_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pr_item_id')->constrained('purchase_requisition_items')->restrictOnDelete();
            $table->decimal('quantity', 15, 4);
            // Bagian yang dikembalikan ke PR karena paket gagal, batal, atau itemnya tidak ada pemenang.
            $table->decimal('released_quantity', 15, 4)->default(0);
            $table->timestamps();
            $table->unique(['sourcing_item_id', 'pr_item_id']);
        });
        DB::statement('ALTER TABLE sourcing_item_sources ADD CONSTRAINT sourcing_item_sources_check CHECK (quantity > 0 AND released_quantity BETWEEN 0 AND quantity)');

        Schema::create('sourcing_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained('sourcing_packages')->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->timestamp('invited_at')->nullable();
            $table->timestamps();
            $table->unique(['package_id', 'vendor_id']);
        });

        Schema::create('sourcing_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained('sourcing_packages')->restrictOnDelete();
            $table->foreignId('participant_id')->constrained('sourcing_participants')->restrictOnDelete();
            $table->foreignId('asked_by')->constrained('vendor_users')->restrictOnDelete();
            $table->text('question');
            // Kalimat yang dibaca semua peserta. Petugas dapat menghapus petunjuk identitas penanya.
            $table->text('published_question')->nullable();
            $table->text('answer')->nullable();
            $table->foreignId('answered_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->index(['package_id', 'published_at']);
        });

        Schema::create('deadline_extensions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained('sourcing_packages')->restrictOnDelete();
            $table->timestamp('old_deadline')->nullable();
            $table->timestamp('new_deadline')->nullable();
            $table->string('reason', 1000);
            $table->foreignId('extended_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
        DB::statement('ALTER TABLE deadline_extensions ADD CONSTRAINT deadline_extensions_check CHECK (new_deadline > old_deadline)');

        Schema::create('sourcing_rounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained('sourcing_packages')->restrictOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->string('type', 20);
            $table->timestamp('deadline')->nullable();
            $table->string('note', 2000)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            // Terisi saat sampul dibuka. Selama kosong, tidak ada isi penawaran yang dapat dibaca petugas.
            $table->timestamp('opened_at')->nullable();
            $table->foreignId('opened_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['package_id', 'sequence']);
            $table->index(['opened_at', 'deadline']);
        });

        Schema::create('sourcing_round_participants', function (Blueprint $table) {
            $table->foreignId('round_id')->constrained('sourcing_rounds')->cascadeOnDelete();
            $table->foreignId('participant_id')->constrained('sourcing_participants')->restrictOnDelete();
            $table->primary(['round_id', 'participant_id']);
        });

        Schema::create('bids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('round_id')->constrained('sourcing_rounds')->restrictOnDelete();
            $table->foreignId('participant_id')->constrained('sourcing_participants')->restrictOnDelete();
            $table->unsignedSmallInteger('version');
            $table->string('status', 20);
            $table->string('receipt_code', 40)->unique();
            $table->foreignId('submitted_by')->constrained('vendor_users')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
            $table->unique(['round_id', 'participant_id', 'version']);
            // Paling banyak satu penawaran berlaku per peserta dan putaran.
            $table->string('active_key', 50)->nullable()->unique()->virtualAs("IF(status = 'submitted', CONCAT(round_id, ':', participant_id), NULL)");
        });

        Schema::create('bid_envelopes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bid_id')->constrained()->restrictOnDelete();
            $table->string('kind', 20);
            $table->longText('ciphertext');
            $table->char('ciphertext_sha256', 64);
            $table->timestamp('opened_at')->nullable();
            // Diisi saat pembukaan. Sebelumnya hanya ada di dalam ciphertext.
            $table->unsignedSmallInteger('delivery_days')->nullable();
            $table->date('valid_until')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->unique(['bid_id', 'kind']);
        });

        Schema::create('bid_item_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('envelope_id')->constrained('bid_envelopes')->restrictOnDelete();
            $table->foreignId('sourcing_item_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 15, 4);
            $table->decimal('unit_price', 18, 2);
            $table->decimal('discount', 18, 2)->default(0);
            // Setelah diskon, sebelum pajak (K-24).
            $table->decimal('total', 18, 2);
            $table->string('note', 500)->nullable();
            $table->timestamps();
            $table->unique(['envelope_id', 'sourcing_item_id']);
        });
        DB::statement('ALTER TABLE bid_item_prices ADD CONSTRAINT bid_item_prices_check CHECK (quantity > 0 AND unit_price > 0 AND discount >= 0 AND total > 0)');

        Schema::create('bid_clarifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained('sourcing_packages')->restrictOnDelete();
            $table->foreignId('participant_id')->constrained('sourcing_participants')->restrictOnDelete();
            $table->text('question');
            $table->foreignId('asked_by')->constrained('users')->restrictOnDelete();
            $table->text('answer')->nullable();
            $table->foreignId('answered_by')->nullable()->constrained('vendor_users')->restrictOnDelete();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();
        });

        Schema::table('private_files', function (Blueprint $table) {
            $table->boolean('is_sealed')->default(false)->after('collection');
        });
    }

    public function down(): void
    {
        Schema::table('private_files', fn (Blueprint $table) => $table->dropColumn('is_sealed'));

        foreach (['bid_clarifications', 'bid_item_prices', 'bid_envelopes', 'bids', 'sourcing_round_participants', 'sourcing_rounds', 'deadline_extensions', 'sourcing_questions', 'sourcing_participants', 'sourcing_item_sources', 'sourcing_items', 'sourcing_packages'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
