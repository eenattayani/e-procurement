<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('divisions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->unsignedBigInteger('head_user_id')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->foreignId('division_id')->nullable()->constrained()->restrictOnDelete();
            $table->boolean('is_active')->default(true)->index();
            $table->text('app_authentication_secret')->nullable();
            $table->text('app_authentication_recovery_codes')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::table('divisions', function (Blueprint $table) {
            $table->foreign('head_user_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('vendors', function (Blueprint $table) {
            $table->id();
            $table->string('name')->index();
            $table->string('status', 30)->index();
            $table->timestamps();
        });

        Schema::create('vendor_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role', 20);
            $table->boolean('is_active')->default(true)->index();
            $table->text('app_authentication_secret')->nullable();
            $table->text('app_authentication_recovery_codes')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        foreach (['password_reset_tokens', 'vendor_password_reset_tokens'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->string('email')->primary();
                $table->string('token');
                $table->timestamp('created_at')->nullable();
            });
        }

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        Schema::create('login_logs', function (Blueprint $table) {
            $table->id();
            $table->string('guard', 20);
            $table->nullableMorphs('authenticatable');
            $table->string('email')->nullable();
            $table->string('result', 20)->index();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('occurred_at')->index();
            $table->index(['email', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::table('divisions', fn (Blueprint $table) => $table->dropForeign(['head_user_id']));

        foreach (['login_logs', 'sessions', 'vendor_password_reset_tokens', 'password_reset_tokens', 'vendor_users', 'vendors', 'users', 'divisions'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
