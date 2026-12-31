<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tabel yang dipakai API sebagai saringan `updated_since`. */
    private const array SYNCED = ['vendors', 'purchase_requisitions', 'purchase_orders', 'contracts', 'receipts', 'invoices', 'items', 'budgets'];

    public function up(): void
    {
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name', 100);
            $table->string('token', 64)->unique();
            $table->json('abilities');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });

        foreach (self::SYNCED as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->index('updated_at'));
        }
    }

    public function down(): void
    {
        foreach (self::SYNCED as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropIndex(['updated_at']));
        }

        Schema::dropIfExists('personal_access_tokens');
    }
};
