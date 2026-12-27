<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('emails', function (Blueprint $table) {
            // No foreign key on purpose: when the provider is deleted the email has to fail, and setting this to
            // null would send it through any other provider instead.
            $table->unsignedBigInteger('forced_provider_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('emails', fn (Blueprint $table) => $table->dropColumn('forced_provider_id'));
    }
};
