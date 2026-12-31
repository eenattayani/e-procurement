<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->string('number', 100)->nullable()->unique();
            $table->string('title');
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->foreignId('award_id')->nullable()->constrained()->restrictOnDelete();
            // Termasuk pajak, sebanding dengan total PO. current_value sudah memuat addendum yang disetujui.
            $table->decimal('value', 18, 2);
            $table->decimal('current_value', 18, 2);
            $table->date('starts_at');
            $table->date('ends_at');
            $table->text('description')->nullable();
            $table->string('status', 30);
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('close_reason', 1000)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();
            $table->index(['status', 'ends_at']);
            $table->index(['vendor_id', 'status']);
        });
        DB::statement('ALTER TABLE contracts ADD CONSTRAINT contracts_check CHECK (ends_at >= starts_at AND value > 0 AND current_value > 0)');

        Schema::create('contract_terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->string('name');
            $table->decimal('percentage', 7, 4);
            $table->decimal('amount', 18, 2);
            $table->string('status', 20);
            $table->timestamps();
            $table->unique(['contract_id', 'sequence']);
        });
        DB::statement('ALTER TABLE contract_terms ADD CONSTRAINT contract_terms_check CHECK (percentage > 0 AND percentage <= 100 AND amount >= 0)');

        Schema::create('contract_obligations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->string('description', 1000);
            $table->date('due_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('note', 1000)->nullable();
            $table->timestamps();
            $table->unique(['contract_id', 'sequence']);
        });

        Schema::create('contract_amendments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('number');
            // Bertanda. Nol berarti addendum hanya mengubah masa berlaku.
            $table->decimal('value_change', 18, 2)->default(0);
            $table->date('new_ends_at')->nullable();
            $table->decimal('previous_value', 18, 2);
            $table->date('previous_ends_at');
            $table->string('reason', 1000);
            $table->string('status', 30);
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['contract_id', 'number']);
            // Satu addendum berjalan per kontrak.
            $table->unsignedBigInteger('open_key')->nullable()->unique()->virtualAs("IF(status = 'pending_approval', contract_id, NULL)");
        });
        DB::statement('ALTER TABLE contract_amendments ADD CONSTRAINT contract_amendments_check CHECK (value_change <> 0 OR new_ends_at IS NOT NULL)');

        // Tanggal akhir ikut menjadi kunci, sehingga kontrak yang diperpanjang mendapat pengingat baru.
        Schema::create('contract_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->restrictOnDelete();
            $table->date('ends_at');
            $table->unsignedSmallInteger('days_before');
            $table->timestamp('sent_at');
            $table->unique(['contract_id', 'ends_at', 'days_before']);
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->foreignId('contract_id')->nullable()->after('requisition_id')->constrained()->restrictOnDelete();
        });

        // Jaminan pelaksanaan dapat dicatat pada kontrak yang tidak berasal dari tender.
        Schema::table('guarantees', function (Blueprint $table) {
            $table->unsignedBigInteger('package_id')->nullable()->change();
            $table->foreignId('contract_id')->nullable()->after('package_id')->constrained()->restrictOnDelete();
        });
        DB::statement('ALTER TABLE guarantees ADD CONSTRAINT guarantees_source_check CHECK ((package_id IS NULL) <> (contract_id IS NULL))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE guarantees DROP CHECK guarantees_source_check');
        DB::table('guarantees')->whereNull('package_id')->delete();
        Schema::table('guarantees', function (Blueprint $table) {
            $table->dropConstrainedForeignId('contract_id');
            $table->unsignedBigInteger('package_id')->nullable(false)->change();
        });
        Schema::table('purchase_orders', fn (Blueprint $table) => $table->dropConstrainedForeignId('contract_id'));

        foreach (['contract_reminders', 'contract_amendments', 'contract_obligations', 'contract_terms', 'contracts'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
