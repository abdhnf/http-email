<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Full access" now also covers contacts, templates and broadcasts. Keys handed out before that were
 * meant for email only, so they keep exactly what they could do under the new "Email access".
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('api_keys')->where('permission', 'full_access')->update(['permission' => 'email_access']);
    }

    public function down(): void
    {
        DB::table('api_keys')->where('permission', 'email_access')->update(['permission' => 'full_access']);
    }
};
