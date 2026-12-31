<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_contributors', function (Blueprint $table) {
            $table->id();
            $table->string('document_type', 50);
            $table->unsignedBigInteger('document_id');
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            // Jumlah persetujuan yang sudah selesai saat isi diubah. Versi baru dokumen memakai siklus berikutnya.
            $table->unsignedInteger('cycle')->default(0);
            $table->timestamp('created_at');

            $table->unique(['document_type', 'document_id', 'user_id', 'cycle'], 'document_contributors_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_contributors');
    }
};
