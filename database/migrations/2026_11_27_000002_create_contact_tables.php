<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_lists', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            // Stored lowercased by the model, so the plain unique index is the conflict target
            // for upserts during import.
            $table->string('email', 320)->unique();
            $table->string('name')->nullable();
            $table->string('status', 12)->default('subscribed');
            $table->jsonb('custom')->nullable();
            $table->string('token', 40)->unique();
            $table->string('source', 20)->default('manual');
            $table->timestamp('subscribed_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamps();

            $table->index('status');
        });

        // Defence in depth for rows written outside the model (manual SQL, legacy imports).
        DB::statement('create unique index contacts_email_lower_unique on contacts (lower(email))');

        Schema::create('contact_list_contact', function (Blueprint $table) {
            $table->foreignId('contact_list_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->timestamp('added_at')->useCurrent();

            $table->primary(['contact_list_id', 'contact_id']);
        });

        Schema::create('contact_imports', function (Blueprint $table) {
            $table->id();
            $table->string('filename');
            $table->string('original_filename');
            $table->string('format', 10);
            $table->string('sheet')->nullable();
            $table->foreignId('contact_list_id')->nullable()->constrained()->nullOnDelete();
            $table->jsonb('mapping')->nullable();
            $table->boolean('update_existing')->default(true);
            $table->string('status', 12)->default('pending');
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('created')->default(0);
            $table->unsignedInteger('updated')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->unsignedInteger('failed_rows')->default(0);
            $table->jsonb('errors')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['contact_imports', 'contact_list_contact', 'contacts', 'contact_lists'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
