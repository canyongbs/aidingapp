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

use AidingApp\Department\Models\Department;
use AidingApp\ServiceManagement\Models\Advisory;
use App\Models\SystemUser;
use App\Models\User;

use function Pest\Laravel\assertModelExists;
use function Pest\Laravel\assertModelMissing;
use function Pest\Laravel\deleteJson;
use function Tests\actingAsApiUser;

it('is gated with proper access control', function (): void {
    $department = Department::factory()->create();

    actingAsApiUser(SystemUser::factory()->create());
    deleteJson(route('api.v1.departments.delete', ['department' => $department], false))
        ->assertForbidden();

    $user = SystemUser::factory()->create();
    $user->givePermissionTo('department.view-any');
    actingAsApiUser($user);
    deleteJson(route('api.v1.departments.delete', ['department' => $department], false))
        ->assertForbidden();

    $user = SystemUser::factory()->create();
    $user->givePermissionTo('department.*.delete');
    actingAsApiUser($user);
    deleteJson(route('api.v1.departments.delete', ['department' => $department], false))
        ->assertForbidden();

    assertModelExists($department);
});

it('deletes a department', function (): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo(['department.view-any', 'department.*.delete']);
    actingAsApiUser($user);

    $department = Department::factory()->create();

    assertModelExists($department);

    deleteJson(route('api.v1.departments.delete', ['department' => $department], false))
        ->assertNoContent();

    assertModelMissing($department);
});

it('does not delete a department that is assigned to users', function (): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo(['department.view-any', 'department.*.delete']);
    actingAsApiUser($user);

    $department = Department::factory()->create();
    User::factory()->create(['department_id' => $department->getKey()]);

    deleteJson(route('api.v1.departments.delete', ['department' => $department], false))
        ->assertConflict()
        ->assertJsonPath('message', 'This department cannot be deleted because it is associated with users or advisories.');

    assertModelExists($department);
});

it('does not delete a department that is assigned to advisories', function (): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo(['department.view-any', 'department.*.delete']);
    actingAsApiUser($user);

    $department = Department::factory()->create();
    Advisory::factory()->create(['assigned_department_id' => $department->getKey()]);

    deleteJson(route('api.v1.departments.delete', ['department' => $department], false))
        ->assertConflict()
        ->assertJsonPath('message', 'This department cannot be deleted because it is associated with users or advisories.');

    assertModelExists($department);
});

it('does not delete a department that is assigned to soft-deleted users', function (): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo(['department.view-any', 'department.*.delete']);
    actingAsApiUser($user);

    $department = Department::factory()->create();

    $departmentUser = User::factory()->create(['department_id' => $department->getKey()]);
    $departmentUser->delete();

    deleteJson(route('api.v1.departments.delete', ['department' => $department], false))
        ->assertConflict()
        ->assertJsonPath('message', 'This department cannot be deleted because it is associated with users or advisories.');

    assertModelExists($department);
});

it('does not delete a department that is assigned to soft-deleted advisories', function (): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo(['department.view-any', 'department.*.delete']);
    actingAsApiUser($user);

    $department = Department::factory()->create();

    $advisory = Advisory::factory()->create(['assigned_department_id' => $department->getKey()]);
    $advisory->delete();

    deleteJson(route('api.v1.departments.delete', ['department' => $department], false))
        ->assertConflict()
        ->assertJsonPath('message', 'This department cannot be deleted because it is associated with users or advisories.');

    assertModelExists($department);
});
