<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per Cloudflare Worker that signs with a secret of its own. The Worker that uses
        // MAILROUTE_INBOUND_SECRET has no row; its status stays in `settings`.
        Schema::create('inbound_workers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('public_id', 32)->unique();
            $table->text('secret');
            // First contact with the current secret. Null after a change, until the Worker has it.
            $table->timestamp('secret_used_at')->nullable();
            $table->text('previous_secret')->nullable();
            $table->jsonb('domains');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_seen_at')->nullable();
            $table->jsonb('report')->nullable();
            $table->jsonb('alert_state')->nullable();
            $table->timestamps();
        });

        Schema::table('inbound_emails', function (Blueprint $table) {
            // Null = the Worker that uses MAILROUTE_INBOUND_SECRET.
            $table->foreignId('inbound_worker_id')->nullable()->index()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('inbound_emails', fn (Blueprint $table) => $table->dropConstrainedForeignId('inbound_worker_id'));
        Schema::dropIfExists('inbound_workers');
    }
};
