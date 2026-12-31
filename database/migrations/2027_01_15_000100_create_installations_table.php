<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installations', function (Blueprint $table) {
            $table->id();
            // Selalu 1, sehingga tidak mungkin ada dua baris.
            $table->unsignedTinyInteger('singleton')->default(1)->unique();
            $table->string('version', 30);
            $table->timestamp('completed_at');
        });

        // Instalasi yang sudah berjalan sebelum wizard ada langsung terkunci.
        if (DB::table('users')->exists()) {
            DB::table('installations')->insert(['version' => '0.6.0', 'completed_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('installations');
    }
};
