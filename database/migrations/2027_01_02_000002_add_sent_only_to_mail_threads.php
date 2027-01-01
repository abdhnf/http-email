<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // True until somebody answers an email that was written in the inbox.
        Schema::table('mail_threads', fn (Blueprint $table) => $table->boolean('sent_only')->default(false));
    }

    public function down(): void
    {
        Schema::table('mail_threads', fn (Blueprint $table) => $table->dropColumn('sent_only'));
    }
};
