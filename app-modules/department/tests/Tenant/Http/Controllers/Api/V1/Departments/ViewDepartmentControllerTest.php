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
use App\Models\SystemUser;

use function Pest\Laravel\getJson;
use function Tests\actingAsApiUser;

it('is gated with proper access control', function (): void {
    $department = Department::factory()->create();

    actingAsApiUser(SystemUser::factory()->create());
    getJson(route('api.v1.departments.show', ['department' => $department], false))
        ->assertForbidden();

    $user = SystemUser::factory()->create();
    $user->givePermissionTo('department.view-any');
    actingAsApiUser($user);
    getJson(route('api.v1.departments.show', ['department' => $department], false))
        ->assertForbidden();

    $user = SystemUser::factory()->create();
    $user->givePermissionTo('department.*.view');
    actingAsApiUser($user);
    getJson(route('api.v1.departments.show', ['department' => $department], false))
        ->assertForbidden();

    $user = SystemUser::factory()->create();
    $user->givePermissionTo(['department.view-any', 'department.*.view']);
    actingAsApiUser($user);
    getJson(route('api.v1.departments.show', ['department' => $department], false))
        ->assertOk();
});

it('returns a department resource', function (): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo(['department.view-any', 'department.*.view']);
    actingAsApiUser($user);

    $department = Department::factory()->create(['name' => 'Engineering', 'description' => 'Builds features']);

    getJson(route('api.v1.departments.show', ['department' => $department], false))
        ->assertOk()
        ->assertJsonStructure([
            'data' => ['id', 'name', 'description', 'created_at', 'updated_at'],
        ])
        ->assertJsonPath('data.id', $department->getKey())
        ->assertJsonPath('data.name', 'Engineering')
        ->assertJsonPath('data.description', 'Builds features');
});
