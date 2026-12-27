<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The statistics count over all mailboxes at once; the existing indexes start with the mailbox.
        Schema::table('inbound_emails', fn (Blueprint $table) => $table->index('received_at'));
    }

    public function down(): void
    {
        Schema::table('inbound_emails', fn (Blueprint $table) => $table->dropIndex(['received_at']));
    }
};
