<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->string('log_name')->nullable()->index();
            $table->text('description');
            $table->nullableMorphs('subject', 'subject');
            $table->string('event')->nullable()->index();
            $table->nullableMorphs('causer', 'causer');
            $table->foreignId('on_behalf_of_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->json('attribute_changes')->nullable();
            $table->json('properties')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamps();
            $table->index('created_at');
        });

        // Audit hanya dapat ditambah. Server dengan binary log membutuhkan
        // log_bin_trust_function_creators=1 saat migrasi (docs/DECISIONS.md K-19).
        foreach (['UPDATE', 'DELETE'] as $operation) {
            $name = 'activity_log_block_'.strtolower($operation);
            DB::unprepared("CREATE TRIGGER {$name} BEFORE {$operation} ON activity_log FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'activity_log hanya dapat ditambah'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_log');
    }
};
