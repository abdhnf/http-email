<?php

use App\Auth\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Existing roles keep the permissions they had: grant the new audience
     * abilities only to the built-in roles that already manage people.
     */
    private const GRANTS = [
        'Admin' => ['view_contacts', 'manage_contacts'],
        'Developer' => ['view_contacts'],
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

                DB::table('roles')->where('id', $role->id)->update([
                    'permissions' => json_encode($merged),
                ]);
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
