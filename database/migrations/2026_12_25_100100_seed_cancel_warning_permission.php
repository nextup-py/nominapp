<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /** Permiso de anular amonestaciones y su asignación a RR.HH. (el deploy no siembra permisos). En tests lo siembran los seeders. */
    public function up(): void
    {
        if (app()->environment('testing')) {
            return;
        }

        Permission::firstOrCreate(['name' => 'cancel_warning', 'guard_name' => 'web']);

        Role::where('name', 'RRHH')->where('guard_name', 'web')->first()?->givePermissionTo('cancel_warning');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'cancel_warning')->delete();
    }
};
