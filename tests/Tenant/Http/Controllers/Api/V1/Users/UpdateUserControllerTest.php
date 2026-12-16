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
use App\Models\Authenticatable;
use App\Models\SystemUser;
use App\Models\User;

use function Pest\Laravel\patchJson;
use function Tests\actingAsApiUser;

it('is gated with proper access control', function (): void {
    $targetUser = User::factory()->create();

    $user = SystemUser::factory()->create();
    actingAsApiUser($user);
    patchJson(route('api.v1.users.update', ['user' => $targetUser], false), ['first_name' => 'Updated'])
        ->assertForbidden();

    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.view-any');
    actingAsApiUser($user);
    patchJson(route('api.v1.users.update', ['user' => $targetUser], false), ['first_name' => 'Updated'])
        ->assertForbidden();

    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.*.update');
    actingAsApiUser($user);
    patchJson(route('api.v1.users.update', ['user' => $targetUser], false), ['first_name' => 'Updated'])
        ->assertForbidden();

    $user = SystemUser::factory()->create();
    $user->givePermissionTo(['user.view-any', 'user.*.update']);
    actingAsApiUser($user);
    patchJson(route('api.v1.users.update', ['user' => $targetUser], false), ['first_name' => 'Updated'])
        ->assertOk();
});

it('checks permissions before validating the request', function (): void {
    $targetUser = User::factory()->create();

    actingAsApiUser(SystemUser::factory()->create());

    patchJson(route('api.v1.users.update', ['user' => $targetUser], false), ['email' => 'invalid'])
        ->assertForbidden();
});

it('updates a user and associates one department', function (): void {
    $department = Department::factory()->create(['name' => 'Engineering']);

    $actingUser = SystemUser::factory()->create();
    $actingUser->givePermissionTo(['user.view-any', 'user.*.update']);
    actingAsApiUser($actingUser);

    $targetUser = User::factory()->create(['first_name' => 'Jane', 'last_name' => 'Doe', 'department_id' => null]);

    patchJson(route('api.v1.users.update', ['user' => $targetUser], false), [
        'first_name' => 'Janet',
        'job_title' => 'Engineer',
        'department' => 'engineering',
    ])
        ->assertOk()
        ->assertJsonPath('data.first_name', 'Janet')
        ->assertJsonPath('data.department.id', $department->getKey())
        ->assertJsonPath('data.department.name', $department->name);

    $targetUser->refresh();

    expect($targetUser->first_name)->toBe('Janet')
        ->and($targetUser->job_title)->toBe('Engineer')
        ->and($targetUser->department_id)->toBe($department->getKey());
});

it('can clear the assigned department', function (): void {
    $department = Department::factory()->create();

    $actingUser = SystemUser::factory()->create();
    $actingUser->givePermissionTo(['user.view-any', 'user.*.update']);
    actingAsApiUser($actingUser);

    $targetUser = User::factory()->create(['department_id' => $department->getKey()]);

    patchJson(route('api.v1.users.update', ['user' => $targetUser], false), ['department' => null])
        ->assertOk()
        ->assertJsonPath('data.department', null);

    expect($targetUser->refresh()->department_id)->toBeNull();
});

it('only changes attributes included in the request', function (): void {
    $actingUser = SystemUser::factory()->create();
    $actingUser->givePermissionTo(['user.view-any', 'user.*.update']);
    actingAsApiUser($actingUser);

    $targetUser = User::factory()->create([
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'job_title' => 'Analyst',
    ]);

    patchJson(route('api.v1.users.update', ['user' => $targetUser], false), ['first_name' => 'Janet'])
        ->assertOk();

    $targetUser->refresh();

    expect($targetUser->first_name)->toBe('Janet')
        ->and($targetUser->last_name)->toBe('Doe')
        ->and($targetUser->job_title)->toBe('Analyst');
});

it('validates the request', function (array $payload, array $errors): void {
    $actingUser = SystemUser::factory()->create();
    $actingUser->givePermissionTo(['user.view-any', 'user.*.update']);
    actingAsApiUser($actingUser);

    $targetUser = User::factory()->create();

    patchJson(route('api.v1.users.update', ['user' => $targetUser], false), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($errors);
})->with([
    'first name required' => [['first_name' => null], ['first_name']],
    'email format' => [['email' => 'not-an-email'], ['email']],
    'is external boolean' => [['is_external' => 'yes'], ['is_external']],
    'department not a string' => [['department' => ['Engineering']], ['department']],
    'department missing' => [['department' => 'does-not-exist'], ['department']],
]);

it('rejects duplicate and soft-deleted emails while allowing the current email', function (): void {
    $actingUser = SystemUser::factory()->create();
    $actingUser->givePermissionTo(['user.view-any', 'user.*.update']);
    actingAsApiUser($actingUser);

    $targetUser = User::factory()->create(['email' => 'mine@example.com']);
    User::factory()->create(['email' => 'taken@example.com']);

    $archived = User::factory()->create(['email' => 'archived@example.com']);
    $archived->delete();

    patchJson(route('api.v1.users.update', ['user' => $targetUser], false), ['email' => 'taken@example.com'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

    patchJson(route('api.v1.users.update', ['user' => $targetUser], false), ['email' => 'archived@example.com'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

    patchJson(route('api.v1.users.update', ['user' => $targetUser], false), ['email' => 'mine@example.com'])
        ->assertOk()
        ->assertJsonPath('data.email', 'mine@example.com');
});

it('returns not found when updating an admin user', function (string $adminRole): void {
    $actingUser = SystemUser::factory()->create();
    $actingUser->givePermissionTo(['user.view-any', 'user.*.update']);
    actingAsApiUser($actingUser);

    $adminUser = User::factory()->create();
    $adminUser->assignRole($adminRole);

    patchJson(route('api.v1.users.update', ['user' => $adminUser], false), ['first_name' => 'Nope'])
        ->assertNotFound();
})->with([
    'SaaS Global Admin' => [Authenticatable::SUPER_ADMIN_ROLE],
    'Partner Admin' => [Authenticatable::PARTNER_ADMIN_ROLE],
    'AI Admin' => [Authenticatable::AI_ADMIN_ROLE],
]);
