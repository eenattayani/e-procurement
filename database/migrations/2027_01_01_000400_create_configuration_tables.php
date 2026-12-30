<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->json('value')->nullable();
            $table->boolean('is_encrypted')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('module_states', function (Blueprint $table) {
            $table->id();
            $table->string('module', 50)->unique();
            $table->boolean('is_enabled');
            $table->foreignId('changed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('custom_field_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('entity', 30);
            $table->string('key', 50);
            $table->string('label');
            $table->string('type', 20);
            $table->json('options')->nullable();
            $table->boolean('is_required')->default(false);
            $table->boolean('show_in_export')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['entity', 'key']);
        });

        Schema::create('custom_field_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('definition_id')->constrained('custom_field_definitions')->restrictOnDelete();
            $table->morphs('entity');
            $table->text('value_text')->nullable();
            $table->decimal('value_number', 18, 4)->nullable();
            $table->date('value_date')->nullable();
            $table->boolean('value_boolean')->nullable();
            $table->timestamps();
            $table->unique(['definition_id', 'entity_type', 'entity_id'], 'custom_field_values_unique');
        });

        Schema::create('document_number_formats', function (Blueprint $table) {
            $table->id();
            $table->string('document_type', 30)->unique();
            $table->string('pattern', 100);
            $table->string('reset_period', 10);
            $table->unsignedTinyInteger('padding')->default(4);
            $table->timestamps();
        });

        Schema::create('document_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('document_type', 30);
            $table->string('period_key', 10);
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();
            $table->unique(['document_type', 'period_key']);
        });

        // Nomor yang pernah terbit, agar tidak pernah dipakai ulang walau format berubah.
        Schema::create('issued_document_numbers', function (Blueprint $table) {
            $table->id();
            $table->string('document_type', 30);
            $table->string('number', 100);
            $table->timestamp('issued_at');
            $table->unique(['document_type', 'number']);
        });

        Schema::create('private_files', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->string('disk', 30);
            $table->string('path')->unique();
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64);
            $table->string('collection', 50)->index();
            $table->nullableMorphs('owner');
            $table->nullableMorphs('uploader');
            $table->timestamps();
        });

        Schema::create('document_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50);
            $table->string('channel', 10);
            $table->unsignedInteger('version');
            $table->string('subject');
            $table->text('body');
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['code', 'channel', 'version']);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->json('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['notifications', 'document_templates', 'private_files', 'issued_document_numbers', 'document_sequences', 'document_number_formats', 'custom_field_values', 'custom_field_definitions', 'module_states', 'settings'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
