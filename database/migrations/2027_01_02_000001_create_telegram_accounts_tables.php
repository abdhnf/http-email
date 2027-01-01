<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Who may open the Mini App as whom. One Telegram account for each user, and the other way around.
        Schema::create('telegram_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('telegram_user_id')->unique();
            // Only valid for the bot it was connected with: another bot may belong to somebody else.
            $table->string('bot_id', 32);
            $table->string('name');
            $table->string('username')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        // Phones that do not have to enter a two-step code again for a while.
        Schema::create('telegram_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_devices');
        Schema::dropIfExists('telegram_accounts');
    }
};
