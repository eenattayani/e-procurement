<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_rules', function (Blueprint $table) {
            $table->id();
            $table->string('document_type', 30);
            $table->string('name', 150);
            $table->foreignId('division_id')->nullable()->constrained()->restrictOnDelete();
            // Berlaku untuk min < nominal <= max. Batas bawah 0 mencakup dokumen tanpa nominal.
            $table->decimal('min_amount', 18, 2)->default(0);
            $table->decimal('max_amount', 18, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['document_type', 'division_id', 'is_active']);
        });

        DB::statement('ALTER TABLE approval_rules ADD CONSTRAINT approval_rules_range_check CHECK (min_amount >= 0 AND (max_amount IS NULL OR max_amount > min_amount))');

        Schema::create('approval_rule_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rule_id')->constrained('approval_rules')->cascadeOnDelete();
            $table->unsignedTinyInteger('sequence');
            $this->approver($table);
            $table->unsignedSmallInteger('sla_days')->nullable();
            $table->timestamps();
            $table->unique(['rule_id', 'sequence']);
        });

        Schema::create('approval_requests', function (Blueprint $table) {
            $table->id();
            $table->string('document_type', 30);
            $table->morphs('approvable');
            $table->unsignedSmallInteger('cycle');
            $table->string('subject');
            $table->decimal('amount', 18, 2);
            $table->foreignId('division_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('status', 20);
            $table->json('rule_snapshot');
            // Pembuat dan pengaju dokumen, yang tidak pernah boleh memutuskan.
            $table->json('excluded_user_ids');
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->unique(['approvable_type', 'approvable_id', 'cycle']);
            $table->index(['status', 'document_type']);
            $table->string('active_key', 80)->nullable()->unique()
                ->virtualAs("IF(status = 'pending', CONCAT(approvable_type, ':', approvable_id), NULL)");
        });

        Schema::create('approval_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->constrained('approval_requests')->restrictOnDelete();
            $table->unsignedTinyInteger('sequence');
            $this->approver($table);
            $table->unsignedSmallInteger('sla_days');
            $table->string('status', 20);
            $table->foreignId('acted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('on_behalf_of_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('acted_at')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->unique(['request_id', 'sequence']);
            $table->index(['status', 'due_at']);
        });

        Schema::create('approval_delegations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delegator_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('delegate_id')->constrained('users')->restrictOnDelete();
            $table->date('starts_at');
            $table->date('ends_at');
            $table->string('document_type', 30)->nullable();
            $table->string('reason', 500);
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['delegate_id', 'starts_at', 'ends_at']);
            $table->index(['delegator_id', 'starts_at', 'ends_at']);
        });

        DB::statement('ALTER TABLE approval_delegations ADD CONSTRAINT approval_delegations_check CHECK (delegator_id <> delegate_id AND ends_at >= starts_at)');
    }

    public function down(): void
    {
        foreach (['approval_delegations', 'approval_steps', 'approval_requests', 'approval_rule_steps', 'approval_rules'] as $name) {
            Schema::dropIfExists($name);
        }
    }

    private function approver(Blueprint $table): void
    {
        $table->string('approver_type', 20);
        $table->foreignId('role_id')->nullable()->constrained('roles')->restrictOnDelete();
        $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
    }
};
