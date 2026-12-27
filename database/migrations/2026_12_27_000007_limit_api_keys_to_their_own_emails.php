<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A key reads the emails it sent. Reading everything is a separate choice, off for every existing key. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_keys', function (Blueprint $table) {
            $table->boolean('reads_all_emails')->default(false);
        });
        Schema::table('emails', function (Blueprint $table) {
            $table->index(['api_key_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('emails', function (Blueprint $table) {
            $table->dropIndex(['api_key_id', 'created_at']);
        });
        Schema::table('api_keys', function (Blueprint $table) {
            $table->dropColumn('reads_all_emails');
        });
    }
};
