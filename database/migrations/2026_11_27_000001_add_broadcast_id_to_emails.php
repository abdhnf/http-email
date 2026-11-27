<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Broadcast provenance on the send log. The foreign key is added in the
     * broadcast migration; this column only has to exist before that table.
     */
    public function up(): void
    {
        Schema::table('emails', function (Blueprint $table) {
            $table->uuid('broadcast_id')->nullable();
            $table->index('broadcast_id');
        });
    }

    public function down(): void
    {
        Schema::table('emails', function (Blueprint $table) {
            $table->dropIndex(['broadcast_id']);
            $table->dropColumn('broadcast_id');
        });
    }
};
