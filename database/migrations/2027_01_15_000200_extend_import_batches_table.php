<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Impor data awal tidak memiliki dokumen induk dan berjalan bertahap: pratinjau, antrean, selesai. */
    public function up(): void
    {
        Schema::table('import_batches', function (Blueprint $table) {
            $table->string('target_type')->nullable()->change();
            $table->unsignedBigInteger('target_id')->nullable()->change();
            $table->string('status', 20)->default('completed')->after('target_id');
            // Nomor baris terakhir yang sudah tersimpan, sehingga impor yang terputus dapat dilanjutkan.
            $table->unsignedInteger('processed_row')->default(0)->after('failed');
            $table->string('error', 500)->nullable()->after('processed_row');
            $table->foreignId('started_by')->nullable()->after('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->index(['type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('import_batches', function (Blueprint $table) {
            $table->dropForeign(['started_by']);
            $table->dropIndex(['type', 'status']);
            $table->dropColumn(['status', 'processed_row', 'error', 'started_by', 'completed_at']);
        });
    }
};
