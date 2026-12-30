<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->string('code', 30)->unique();
            $table->string('name', 150)->index();
            $table->string('type', 20)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 100);
            $table->unsignedTinyInteger('decimal_places')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name')->index();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->string('type', 20)->index();
            $table->text('specification')->nullable();
            $table->decimal('reference_price', 18, 2)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('taxes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('name', 150);
            $table->string('kind', 20)->index();
            $table->decimal('rate', 7, 4);
            // Faktor DPP disimpan sebagai pecahan agar 11/12 tidak kehilangan ketelitian (K-40).
            $table->unsignedInteger('base_numerator')->default(1);
            $table->unsignedInteger('base_denominator')->default(1);
            $table->date('valid_from');
            $table->date('valid_until')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->unique(['code', 'valid_from']);
        });

        DB::statement('ALTER TABLE taxes ADD CONSTRAINT taxes_rate_check CHECK (rate >= 0 AND rate <= 100)');
        DB::statement('ALTER TABLE taxes ADD CONSTRAINT taxes_base_check CHECK (base_numerator > 0 AND base_denominator > 0)');
        DB::statement('ALTER TABLE taxes ADD CONSTRAINT taxes_period_check CHECK (valid_until IS NULL OR valid_until >= valid_from)');

        Schema::create('payment_terms', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->unsignedSmallInteger('due_days');
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('name', 150);
            $table->timestamps();
        });

        Schema::create('vendor_document_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->boolean('is_required')->default(false);
            $table->boolean('has_expiry')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['vendor_document_types', 'holidays', 'payment_terms', 'taxes', 'items', 'units', 'categories'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
