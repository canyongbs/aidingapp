<?php

/*
<COPYRIGHT>

    Copyright © 2016-2026, Canyon GBS Inc. All rights reserved.

    Aiding App® is licensed under the Elastic License 2.0. For more details,
    see <https://github.com/canyongbs/aidingapp/blob/main/LICENSE.>

    Notice:

    - You may not provide the software to third parties as a hosted or managed
      service, where the service provides users with access to any substantial set of
      the features or functionality of the software.
    - You may not move, change, disable, or circumvent the license key functionality
      in the software, and you may not remove or obscure any functionality in the
      software that is protected by the license key.
    - You may not alter, remove, or obscure any licensing, copyright, or other notices
      of the licensor in the software. Any use of the licensor’s trademarks is subject
      to applicable law.
    - Canyon GBS Inc. respects the intellectual property rights of others and expects the
      same in return. Canyon GBS® and Aiding App® are registered trademarks of
      Canyon GBS Inc., and we are committed to enforcing and protecting our trademarks
      vigorously.
    - The software solution, including services, infrastructure, and code, is offered as a
      Software as a Service (SaaS) by Canyon GBS Inc.
    - Use of this software implies agreement to the license terms and conditions as stated
      in the Elastic License 2.0.

    For more information or inquiries please visit our website at
    <https://www.canyongbs.com> or contact us via email at legal@canyongbs.com.

</COPYRIGHT>
*/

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
