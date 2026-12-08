<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class () extends Migration {
    /**
     * @var array<string>
     */
    private array $apiPermissions = [
        'advisories.view-any',
        'advisories.create',
        'advisories.*.view',
        'advisories.*.update',
        'advisories.*.delete',
        'contacts.view-any',
        'contacts.create',
        'contacts.*.view',
        'contacts.*.update',
        'contacts.*.delete',
        'organization.view-any',
        'organization.create',
        'organization.*.view',
        'organization.*.update',
        'organization.*.delete',
        'service_request.view-any',
        'service_request.*.view',
        'service_request.*.update',
        'settings.view-any',
        'settings.create',
        'settings.*.view',
        'settings.*.update',
        'settings.*.delete',
        'user.view-any',
        'user.create',
        'user.*.view',
        'user.*.update',
        'user.*.delete',
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            $permissionsToDelete = DB::table('permissions')
                ->where('guard_name', 'api')
                ->whereNotIn('name', $this->apiPermissions)
                ->get(['id', 'group_id']);

            if ($permissionsToDelete->isEmpty()) {
                return;
            }

            $permissionIds = $permissionsToDelete->pluck('id')->all();
            $permissionGroupIds = $permissionsToDelete->pluck('group_id')->unique()->all();

            DB::table('permission_system_user')
                ->whereIn('permission_id', $permissionIds)
                ->delete();

            DB::table('permissions')
                ->whereIn('id', $permissionIds)
                ->delete();

            DB::table('permission_groups')
                ->whereIn('id', $permissionGroupIds)
                ->whereNotIn('id', DB::table('permissions')->select('group_id')->whereNotNull('group_id'))
                ->delete();

            DB::afterCommit(function (): void {
                app(PermissionRegistrar::class)->forgetCachedPermissions();
            });
        });
    }

    // This migration is destructive and so the down method is intentionally left blank
    public function down(): void {}
};
