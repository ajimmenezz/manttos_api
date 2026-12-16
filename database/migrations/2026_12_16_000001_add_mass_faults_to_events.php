<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Fallas masivas: una incidencia «madre» agrupa las fallas que tienen una sola causa (un lazo en corto, un panel
 * caído). Los eventos agrupados apuntan a la madre con `parent_event_id`; los dispositivos afectados quedan
 * listados en `event_affected_devices`, con o sin evento propio (la ráfaga de CLSS trae 179 fallas y no se
 * levantan 179 incidencias).
 *
 * El permiso `events.mass-manage` se otorga a los roles que ya pueden cambiar el estado de un evento: es la misma
 * responsabilidad, aplicada a varios a la vez. Va en la migración y no en RoleSeeder para no deshacer lo ajustado
 * en la pantalla de Roles (mismo criterio que 2026_11_18_000001).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $t) {
            $t->foreignId('parent_event_id')->nullable()->after('device_id')
                ->constrained('events')->nullOnDelete();
            $t->boolean('is_mass')->default(false)->after('parent_event_id');
            $t->jsonb('mass_origin')->nullable()->after('is_mass');
            $t->index('parent_event_id');
            $t->index('is_mass');
        });

        Schema::create('event_affected_devices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $t->foreignId('device_id')->nullable()->constrained('devices')->nullOnDelete();
            $t->string('label', 190)->nullable();
            $t->string('panel', 40)->nullable();
            $t->string('lazo', 40)->nullable();
            $t->string('direccion', 40)->nullable();
            $t->string('tipo', 120)->nullable();
            $t->timestamp('occurred_at')->nullable();
            $t->timestamp('restored_at')->nullable();
            $t->timestamps();
            $t->index(['event_id', 'device_id']);
            $t->index('device_id');
        });

        $perm = Permission::firstOrCreate(['name' => 'events.mass-manage', 'guard_name' => 'web']);
        Role::where('guard_name', 'web')->get()
            ->filter(fn (Role $r) => $r->hasPermissionTo('events.change-status'))
            ->each(fn (Role $r) => $r->givePermissionTo($perm));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('event_affected_devices');
        Schema::table('events', function (Blueprint $t) {
            $t->dropConstrainedForeignId('parent_event_id');
            $t->dropColumn(['is_mass', 'mass_origin']);
        });
        Permission::where('name', 'events.mass-manage')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
