<?php

use App\Auth\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const GRANTS = [
        'Admin' => ['view_broadcasts', 'manage_broadcasts'],
        'Developer' => ['view_broadcasts'],
    ];

    public function up(): void
    {
        foreach (self::GRANTS as $roleName => $grants) {
            foreach (DB::table('roles')->where('name', $roleName)->where('is_owner', false)->get() as $role) {
                $current = json_decode((string) $role->permissions, true) ?: [];
                $merged = array_values(array_unique(array_intersect(
                    Permission::keys(),
                    array_merge($current, $grants)
                )));

                DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode($merged)]);
            }
        }
    }

    public function down(): void
    {
        foreach (self::GRANTS as $roleName => $grants) {
            foreach (DB::table('roles')->where('name', $roleName)->where('is_owner', false)->get() as $role) {
                $current = json_decode((string) $role->permissions, true) ?: [];

                DB::table('roles')->where('id', $role->id)->update([
                    'permissions' => json_encode(array_values(array_diff($current, $grants))),
                ]);
            }
        }
    }
};
