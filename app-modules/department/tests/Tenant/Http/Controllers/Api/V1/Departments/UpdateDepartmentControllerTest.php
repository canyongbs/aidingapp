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

use function Pest\Laravel\patchJson;
use function Tests\actingAsApiUser;

it('is gated with proper access control', function (): void {
    $department = Department::factory()->create(['name' => 'Engineering']);

    actingAsApiUser(SystemUser::factory()->create());
    patchJson(route('api.v1.departments.update', ['department' => $department], false), ['name' => 'Platform'])
        ->assertForbidden();

    $user = SystemUser::factory()->create();
    $user->givePermissionTo('department.view-any');
    actingAsApiUser($user);
    patchJson(route('api.v1.departments.update', ['department' => $department], false), ['name' => 'Platform'])
        ->assertForbidden();

    $user = SystemUser::factory()->create();
    $user->givePermissionTo('department.*.update');
    actingAsApiUser($user);
    patchJson(route('api.v1.departments.update', ['department' => $department], false), ['name' => 'Platform'])
        ->assertForbidden();

    expect($department->refresh()->name)->toBe('Engineering');
});

it('checks permissions before validating the request', function (): void {
    $department = Department::factory()->create();

    actingAsApiUser(SystemUser::factory()->create());

    patchJson(route('api.v1.departments.update', ['department' => $department], false), ['name' => null])
        ->assertForbidden();
});

it('can update a department', function (): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo(['department.view-any', 'department.*.update']);
    actingAsApiUser($user);

    $department = Department::factory()->create(['name' => 'Engineering', 'description' => 'Builds features']);

    patchJson(route('api.v1.departments.update', ['department' => $department], false), [
        'name' => 'Platform Engineering',
        'description' => 'Builds platform services',
    ])
        ->assertOk()
        ->assertJsonPath('data.name', 'Platform Engineering')
        ->assertJsonPath('data.description', 'Builds platform services');

    expect($department->refresh()->name)->toBe('Platform Engineering')
        ->and($department->description)->toBe('Builds platform services');
});

it('only changes attributes included in the request', function (): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo(['department.view-any', 'department.*.update']);
    actingAsApiUser($user);

    $department = Department::factory()->create(['name' => 'Engineering', 'description' => 'Builds features']);

    patchJson(route('api.v1.departments.update', ['department' => $department], false), ['name' => 'Platform'])
        ->assertOk();

    expect($department->refresh()->name)->toBe('Platform')
        ->and($department->description)->toBe('Builds features');
});

it('validates the request', function (array $payload, array $errors): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo(['department.view-any', 'department.*.update']);
    actingAsApiUser($user);

    $department = Department::factory()->create(['name' => 'Engineering']);

    patchJson(route('api.v1.departments.update', ['department' => $department], false), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($errors);
})->with([
    'name required' => [['name' => null], ['name']],
    'name string' => [['name' => 123], ['name']],
    'name max' => [['name' => str_repeat('a', 256)], ['name']],
    'description string' => [['description' => 123], ['description']],
]);

it('requires a unique name regardless of case while allowing the current name', function (): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo(['department.view-any', 'department.*.update']);
    actingAsApiUser($user);

    Department::factory()->create(['name' => 'Operations']);
    $department = Department::factory()->create(['name' => 'Engineering']);

    patchJson(route('api.v1.departments.update', ['department' => $department], false), ['name' => 'OPERATIONS'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name']);

    patchJson(route('api.v1.departments.update', ['department' => $department], false), ['name' => 'engineering'])
        ->assertOk();
});
