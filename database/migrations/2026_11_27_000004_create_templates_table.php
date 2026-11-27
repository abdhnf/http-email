<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('channel', 20)->default('email');
            $table->string('subject', 998)->nullable();
            $table->longText('html')->nullable();
            $table->longText('text')->nullable();
            // Cache of the variable names used in subject/html/text, refreshed on save.
            $table->jsonb('variables')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('templates');
    }
};
