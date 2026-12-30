<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sourcing_packages', function (Blueprint $table) {
            $table->string('access', 20)->default('limited')->after('type');
            $table->string('envelope_mode', 20)->default('single')->after('access');
            // Khusus dua sampul. Sampul harga baru boleh dibuka setelah kolom ini terisi.
            $table->timestamp('technical_locked_at')->nullable()->after('published_at');
        });

        Schema::table('sourcing_participants', function (Blueprint $table) {
            $table->string('status', 20)->default('invited')->after('vendor_id');
            $table->timestamp('registered_at')->nullable()->after('invited_at');
            $table->foreignId('registered_by')->nullable()->after('registered_at')->constrained('vendor_users')->restrictOnDelete();
        });

        Schema::table('committee_members', fn (Blueprint $table) => $table->string('role', 20)->default('member')->after('user_id'));

        Schema::create('tender_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->unique()->constrained('sourcing_packages')->restrictOnDelete();
            // Nol berarti tanpa masa sanggah.
            $table->unsignedTinyInteger('objection_days');
            $table->timestamp('announced_at')->nullable();
            $table->timestamp('objection_ends_at')->nullable()->index();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('tender_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained('sourcing_packages')->restrictOnDelete();
            $table->string('stage', 30);
            $table->timestamp('scheduled_at')->nullable();
            $table->string('place')->nullable();
            $table->timestamps();
            $table->unique(['package_id', 'stage']);
        });

        Schema::create('tender_addenda', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained('sourcing_packages')->restrictOnDelete();
            $table->unsignedSmallInteger('number');
            $table->string('title');
            $table->text('content');
            $table->foreignId('published_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['package_id', 'number']);
        });

        Schema::create('aanwijzing_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->unique()->constrained('sourcing_packages')->restrictOnDelete();
            $table->timestamp('held_at')->nullable();
            $table->string('place');
            $table->text('summary');
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('aanwijzing_attendees', function (Blueprint $table) {
            $table->foreignId('record_id')->constrained('aanwijzing_records')->cascadeOnDelete();
            $table->foreignId('participant_id')->constrained('sourcing_participants')->restrictOnDelete();
            $table->primary(['record_id', 'participant_id']);
        });

        Schema::create('bid_openings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained('sourcing_packages')->restrictOnDelete();
            $table->foreignId('round_id')->constrained('sourcing_rounds')->restrictOnDelete();
            $table->string('envelope_kind', 20);
            $table->string('status', 20);
            $table->timestamp('opened_at')->nullable();
            $table->timestamps();
            $table->unique(['round_id', 'envelope_kind']);
        });

        Schema::create('bid_opening_confirmations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opening_id')->constrained('bid_openings')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
            // Dua konfirmasi selalu berasal dari dua orang berbeda (PRD 4.6).
            $table->unique(['opening_id', 'user_id']);
        });

        Schema::create('tender_objections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained('sourcing_packages')->restrictOnDelete();
            $table->foreignId('participant_id')->constrained('sourcing_participants')->restrictOnDelete();
            $table->text('content');
            $table->string('status', 20);
            $table->foreignId('submitted_by')->constrained('vendor_users')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->text('response')->nullable();
            $table->foreignId('responded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
            $table->index(['package_id', 'status']);
        });

        Schema::create('guarantees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained('sourcing_packages')->restrictOnDelete();
            // Peserta untuk jaminan penawaran, pemenang untuk jaminan pelaksanaan.
            $table->morphs('owner');
            $table->string('type', 20);
            $table->string('issuer');
            $table->string('number', 100);
            $table->decimal('amount', 18, 2);
            $table->date('valid_until')->index();
            $table->string('status', 20);
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->string('status_note', 1000)->nullable();
            $table->foreignId('settled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();
            $table->unique(['type', 'issuer', 'number']);
        });
        DB::statement('ALTER TABLE guarantees ADD CONSTRAINT guarantees_check CHECK (amount > 0)');

        // Berkas tersegel menjadi milik sampulnya, bukan penawarannya, agar tiap sampul terbuka sendiri-sendiri.
        DB::statement("UPDATE private_files f JOIN bid_envelopes e ON e.bid_id = f.owner_id SET f.owner_type = 'bid_envelope', f.owner_id = e.id WHERE f.owner_type = 'bid'");
    }

    public function down(): void
    {
        DB::statement("UPDATE private_files f JOIN bid_envelopes e ON e.id = f.owner_id SET f.owner_type = 'bid', f.owner_id = e.bid_id WHERE f.owner_type = 'bid_envelope'");

        foreach (['guarantees', 'tender_objections', 'bid_opening_confirmations', 'bid_openings', 'aanwijzing_attendees', 'aanwijzing_records', 'tender_addenda', 'tender_schedules', 'tender_details'] as $name) {
            Schema::dropIfExists($name);
        }

        Schema::table('committee_members', fn (Blueprint $table) => $table->dropColumn('role'));
        Schema::table('sourcing_participants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('registered_by');
            $table->dropColumn(['status', 'registered_at']);
        });
        Schema::table('sourcing_packages', fn (Blueprint $table) => $table->dropColumn(['access', 'envelope_mode', 'technical_locked_at']));
    }
};
