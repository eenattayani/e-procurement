<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Hanya berisi satu baris di instalasi peragaan. Selalu kosong di instalasi klien. */
    public function up(): void
    {
        Schema::create('demo_markers', function (Blueprint $table) {
            $table->id();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_markers');
    }
};
