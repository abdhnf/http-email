<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An address at Google, refreshed each time the user comes back from there.
        Schema::table('users', fn (Blueprint $table) => $table->text('google_photo')->nullable());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('google_photo'));
    }
};
