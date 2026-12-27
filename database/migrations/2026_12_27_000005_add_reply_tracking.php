<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('emails', function (Blueprint $table) {
            // reply | reply_all | forward, for mail sent from the inbox: a forward does not answer anybody.
            $table->string('inbox_mode', 12)->nullable();
        });

        // Forwards sent so far have no thread headers and hold our own "Forwarded message" line, not quoted.
        DB::table('emails')->whereNotNull('mailbox_id')->update([
            'inbox_mode' => DB::raw("case when headers is null and text ~ '(^|\\n)---------- Forwarded message ----------\\nFrom: ' then 'forward' else 'reply' end"),
        ]);

        Schema::table('inbound_emails', function (Blueprint $table) {
            // Newsletters, notifications and auto-replies. Null = not looked at yet, see inbound:classify.
            $table->boolean('is_automated')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('inbound_emails', fn (Blueprint $table) => $table->dropColumn('is_automated'));
        Schema::table('emails', fn (Blueprint $table) => $table->dropColumn('inbox_mode'));
    }
};
