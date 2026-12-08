<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /** Crea los permisos del catálogo de productos y se los da a Contador/Nómina (el deploy no siembra permisos). En tests los siembran los seeders. */
    public function up(): void
    {
        if (app()->environment('testing')) {
            return;
        }

        $names = collect(['view_any', 'view', 'create', 'update', 'delete'])
            ->map(fn (string $ability) => "{$ability}_merchandise_product")
            ->all();

        foreach ($names as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        Role::where('name', 'Contador/Nómina')->where('guard_name', 'web')->first()?->givePermissionTo($names);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', collect(['view_any', 'view', 'create', 'update', 'delete'])
            ->map(fn (string $ability) => "{$ability}_merchandise_product")->all())->delete();
    }
};
