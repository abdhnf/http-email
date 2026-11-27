<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('broadcasts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('status', 12)->default('draft'); // draft|scheduled|running|paused|completed|canceled
            $table->string('channel', 20)->default('email');

            // Content is snapshotted at launch so editing a template later cannot rewrite history.
            $table->foreignId('template_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject', 998);
            $table->longText('html')->nullable();
            $table->longText('text')->nullable();

            $table->foreignId('contact_list_id')->nullable()->constrained()->nullOnDelete();

            $table->string('from', 320);
            $table->jsonb('reply_to')->nullable();
            $table->string('route')->nullable();
            $table->jsonb('tags')->nullable();
            $table->unsignedInteger('per_minute')->nullable();
            $table->unsignedInteger('window')->default(300);

            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();

            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('sent')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->unsignedInteger('skipped')->default(0);

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'scheduled_at']);
        });

        Schema::create('broadcast_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('broadcast_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 20)->default('email');
            $table->string('address', 320);
            $table->string('name')->nullable();
            // Snapshot of custom fields plus the unsubscribe token, so rendering
            // does not depend on a contact row that may be edited or deleted.
            $table->jsonb('data')->nullable();
            $table->string('token', 40)->nullable();
            $table->string('status', 12)->default('pending'); // pending|queued|sent|failed|skipped|canceled
            $table->foreignUuid('email_id')->nullable()->constrained('emails')->nullOnDelete();
            $table->text('error')->nullable();
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();

            $table->unique(['broadcast_id', 'address']);
            $table->index(['broadcast_id', 'status']);
        });

        Schema::table('emails', function (Blueprint $table) {
            $table->foreign('broadcast_id')->references('id')->on('broadcasts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('emails', function (Blueprint $table) {
            $table->dropForeign(['broadcast_id']);
        });

        foreach (['broadcast_recipients', 'broadcasts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
