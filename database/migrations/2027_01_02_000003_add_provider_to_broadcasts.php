<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // No foreign key, as with emails.forced_provider_id: a deleted provider must not turn into any other one.
        Schema::table('broadcasts', fn (Blueprint $table) => $table->unsignedBigInteger('provider_id')->nullable());
    }

    public function down(): void
    {
        Schema::table('broadcasts', fn (Blueprint $table) => $table->dropColumn('provider_id'));
    }
};
