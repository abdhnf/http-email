<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Cookies from "Keep me signed in" used to work for 400 days. They stop working here; everybody signs in again. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->update(['remember_token' => null]);
    }

    public function down(): void {}
};
