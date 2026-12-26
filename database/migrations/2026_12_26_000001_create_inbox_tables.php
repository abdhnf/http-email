<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mailboxes', function (Blueprint $table) {
            $table->id();
            $table->string('address', 320)->unique(); // full address, lowercase, without +tag
            $table->string('display_name')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('telegram_chat_id', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('mailbox_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mailbox_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('can_reply')->default(true);
            $table->unique(['mailbox_id', 'user_id']);
        });

        Schema::create('mail_threads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mailbox_id')->constrained()->restrictOnDelete();
            $table->text('subject')->nullable();
            $table->timestamp('last_message_at');
            $table->timestamps();

            $table->index(['mailbox_id', 'last_message_at']);
        });

        Schema::create('inbound_emails', function (Blueprint $table) {
            // The delivery_id made by the Worker, which also makes redelivery harmless.
            $table->uuid('id')->primary();
            $table->foreignId('mailbox_id')->constrained()->restrictOnDelete();
            $table->foreignId('thread_id')->nullable()->constrained('mail_threads')->nullOnDelete();
            $table->string('envelope_from', 320)->default(''); // empty for bounces
            $table->string('envelope_to', 320);
            $table->string('message_id', 998)->nullable(); // chosen by the sender, so never unique
            $table->string('in_reply_to', 998)->nullable();
            $table->jsonb('references')->nullable();
            $table->string('from_email', 320)->nullable();
            $table->string('from_name')->nullable();
            $table->jsonb('to')->nullable();
            $table->jsonb('cc')->nullable();
            $table->jsonb('reply_to')->nullable();
            $table->text('subject')->nullable();
            $table->longText('text')->nullable();
            $table->longText('html')->nullable();
            $table->string('snippet')->nullable();
            $table->text('auth_results')->nullable();
            $table->string('raw_path');
            $table->unsignedBigInteger('raw_size');
            $table->string('status', 12)->default('received'); // received | parsed | failed
            $table->text('parse_error')->nullable();
            $table->boolean('is_read')->default(false);
            $table->boolean('is_starred')->default(false);
            $table->timestamp('archived_at')->nullable();
            $table->timestamp('trashed_at')->nullable();
            $table->timestamp('received_at');
            $table->timestamps();

            $table->index(['mailbox_id', 'trashed_at', 'archived_at', 'received_at']);
            $table->index(['thread_id', 'received_at']);
            $table->index('message_id');
        });

        Schema::create('inbound_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('inbound_email_id')->constrained()->cascadeOnDelete();
            $table->string('filename');
            $table->string('content_type')->nullable();
            $table->string('content_id', 998)->nullable();
            $table->string('path');
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamps();
        });

        Schema::table('emails', function (Blueprint $table) {
            // Restrict, not null: a reply without its mailbox would become readable in the send log and the API.
            $table->foreignId('mailbox_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('thread_id')->nullable()->constrained('mail_threads')->nullOnDelete();
            $table->foreignId('sent_by_user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->index('mailbox_id');
            $table->index('thread_id');
        });
    }

    public function down(): void
    {
        Schema::table('emails', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sent_by_user_id');
            $table->dropConstrainedForeignId('thread_id');
            $table->dropConstrainedForeignId('mailbox_id');
        });
        foreach (['inbound_attachments', 'inbound_emails', 'mail_threads', 'mailbox_user', 'mailboxes'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
