<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mail_threads', function (Blueprint $table) {
            // Used in the address of a conversation. The default also gives every existing row its own value.
            $table->uuid('uuid')->default(DB::raw('gen_random_uuid()'))->unique();
        });
    }

    public function down(): void
    {
        Schema::table('mail_threads', fn (Blueprint $table) => $table->dropColumn('uuid'));
    }
};
