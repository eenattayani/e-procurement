<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendors', function (Blueprint $table) {
            $table->string('number', 100)->nullable()->unique()->after('id');
            $table->string('npwp', 16)->nullable()->unique()->after('name');
            $table->string('nib', 13)->nullable()->unique()->after('npwp');
            $table->string('address', 500)->nullable()->after('nib');
            $table->string('city', 100)->nullable()->after('address');
            $table->string('province', 100)->nullable()->after('city');
            $table->string('postal_code', 10)->nullable()->after('province');
            $table->string('phone', 30)->nullable()->after('postal_code');
            $table->string('email')->nullable()->after('phone');
            $table->string('website')->nullable()->after('email');
            $table->boolean('is_avl')->default(false)->index()->after('status');
            $table->timestamp('avl_since')->nullable()->after('is_avl');
            $table->text('revision_note')->nullable()->after('avl_since');
            $table->timestamp('submitted_at')->nullable()->after('revision_note');
            $table->nullableMorphs('submitted_by');
            $table->timestamp('activated_at')->nullable();
        });

        Schema::create('category_vendor', function (Blueprint $table) {
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->primary(['vendor_id', 'category_id']);
        });

        Schema::create('vendor_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->string('name', 150);
            $table->string('position', 100)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 30)->nullable();
            $table->timestamps();
        });

        Schema::create('vendor_bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->string('bank_name', 100);
            $table->string('branch', 100)->nullable();
            $table->text('account_number');
            $table->string('account_last_four', 4);
            $table->string('account_holder', 150);
            $table->string('status', 20)->index();
            $table->morphs('submitted_by');
            $table->foreignId('verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['vendor_id', 'status']);
            // Paling banyak satu yang menunggu dan satu yang sah pada saat yang sama.
            $table->string('open_key', 60)->nullable()->unique()
                ->virtualAs("IF(status IN ('pending','verified'), CONCAT(vendor_id, ':', status), NULL)");
        });

        Schema::create('vendor_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->foreignId('type_id')->constrained('vendor_document_types')->restrictOnDelete();
            $table->string('number', 100);
            $table->date('issued_at')->nullable();
            $table->date('expires_at')->nullable()->index();
            $table->string('status', 20)->index();
            $table->morphs('submitted_by');
            $table->foreignId('verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['vendor_id', 'type_id', 'status']);
            $table->string('open_key', 80)->nullable()->unique()
                ->virtualAs("IF(status IN ('pending','verified'), CONCAT(vendor_id, ':', type_id, ':', status), NULL)");
        });

        Schema::create('vendor_blacklists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->text('reason');
            $table->date('starts_at');
            $table->date('ends_at')->nullable();
            $table->string('status', 20);
            $table->foreignId('proposed_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('lifted_at')->nullable();
            $table->timestamps();
            $table->index(['vendor_id', 'status']);
        });

        DB::statement('ALTER TABLE vendor_blacklists ADD CONSTRAINT vendor_blacklists_period_check CHECK (ends_at IS NULL OR ends_at >= starts_at)');

        Schema::create('vendor_reminders', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type', 50);
            $table->unsignedBigInteger('subject_id');
            $table->unsignedSmallInteger('days_before');
            $table->timestamp('sent_at');
            $table->unique(['subject_type', 'subject_id', 'days_before']);
        });
    }

    public function down(): void
    {
        foreach (['vendor_reminders', 'vendor_blacklists', 'vendor_documents', 'vendor_bank_accounts', 'vendor_contacts', 'category_vendor'] as $name) {
            Schema::dropIfExists($name);
        }

        Schema::table('vendors', function (Blueprint $table) {
            $table->dropMorphs('submitted_by');
            $table->dropColumn([
                'number', 'npwp', 'nib', 'address', 'city', 'province', 'postal_code', 'phone', 'email', 'website',
                'is_avl', 'avl_since', 'revision_note', 'submitted_at', 'activated_at',
            ]);
        });
    }
};
