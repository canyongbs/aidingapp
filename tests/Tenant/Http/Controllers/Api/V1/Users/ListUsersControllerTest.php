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

use AidingApp\Authorization\Models\Permission;
use AidingApp\Authorization\Models\PermissionGroup;
use AidingApp\Authorization\Models\Role;
use AidingApp\Department\Models\Department;
use AidingApp\Group\Models\Group;
use App\Models\Authenticatable;
use App\Models\SystemUser;
use App\Models\User;

use function Pest\Laravel\getJson;
use function Tests\actingAsApiUser;

it('is gated with proper access control', function (): void {
    $user = SystemUser::factory()->create();
    actingAsApiUser($user);
    getJson(route('api.v1.users.index', [], false))
        ->assertForbidden();

    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.view-any');
    actingAsApiUser($user);
    getJson(route('api.v1.users.index', [], false))
        ->assertOk();
});

it('returns a paginated list of users', function (): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.view-any');
    actingAsApiUser($user);

    User::factory()->count(3)->create();

    $response = getJson(route('api.v1.users.index', [], false));
    $response->assertOk();
    $response->assertJsonStructure([
        'data',
        'links',
        'meta',
    ]);

    expect($response['data'])->toHaveCount(3);
});

it('returns correct user fields', function (string $responseKey, Closure $getExpected): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.view-any');
    actingAsApiUser($user);

    $targetUser = User::factory()->create();

    $response = getJson(route('api.v1.users.index', [], false));
    $response->assertOk();

    expect($response['data'][0][$responseKey])->toBe($getExpected($targetUser));
})->with([
    '`id`' => ['id',    fn (User $user) => $user->id],
    '`name`' => ['name',  fn (User $user) => $user->full_name],
    '`email`' => ['email', fn (User $user) => $user->email],
]);

it('returns correct roles relationship structure', function (): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.view-any');
    actingAsApiUser($user);

    $targetUser = User::factory()->create();
    $role = Role::factory()->create();
    $targetUser->roles()->attach($role);

    $response = getJson(route('api.v1.users.index', [], false));
    $response->assertOk();

    expect($response['data'][0]['roles'])->toBe([$role->name]);
});

it('returns correct department relationship structure', function (): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.view-any');
    actingAsApiUser($user);

    $department = Department::factory()->create();
    $targetUser = User::factory()->create();
    $targetUser->assignDepartment($department->id);

    $response = getJson(route('api.v1.users.index', [], false));
    $response->assertOk();

    expect($response['data'][0]['department'])->toBe([
        'id' => $department->id,
        'name' => $department->name,
    ]);
});

it('returns null department when no department is assigned', function (): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.view-any');
    actingAsApiUser($user);

    $targetUser = User::factory()->create();

    $response = getJson(route('api.v1.users.index', [], false));
    $response->assertOk();

    expect($response['data'][0]['department'])->toBeNull();
});

it('returns correct permissions relationship structure', function (): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.view-any');
    actingAsApiUser($user);

    $targetUser = User::factory()->create();
    $role = Role::factory()->create();
    $permissionGroup = PermissionGroup::create(['name' => 'test-group']);
    $permission = Permission::factory()->create(['guard_name' => 'web', 'group_id' => $permissionGroup->id]);
    $role->givePermissionTo($permission);
    $targetUser->roles()->attach($role);

    $response = getJson(route('api.v1.users.index', [], false));
    $response->assertOk();

    expect($response['data'][0]['permissions'])->toBe([$permission->name]);
});

it('returns correct groups relationship structure', function (): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.view-any');
    actingAsApiUser($user);

    $targetUser = User::factory()->create();
    $group = Group::factory()->create();
    $targetUser->groups()->attach($group);

    $response = getJson(route('api.v1.users.index', [], false));
    $response->assertOk();

    $targetUserData = $response->collect('data')->firstWhere('id', $targetUser->id);

    expect($targetUserData['groups'])->toBe([
        ['id' => $group->id, 'name' => $group->name],
    ]);
});

it('excludes users with admin roles from the list', function (string $adminRole): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.view-any');
    actingAsApiUser($user);

    $regularUser = User::factory()->create();
    $adminUser = User::factory()->create();
    $adminUser->assignRole($adminRole);

    $response = getJson(route('api.v1.users.index', [], false));
    $response->assertOk();

    expect($response['meta']['total'])->toBe(1);
    expect($response['data'][0]['id'])->toBe($regularUser->id);
})->with([
    'SaaS Global Admin' => [Authenticatable::SUPER_ADMIN_ROLE],
    'Partner Admin' => [Authenticatable::PARTNER_ADMIN_ROLE],
    'AI Admin' => [Authenticatable::AI_ADMIN_ROLE],
]);

it('can filter users by name', function (): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.view-any');
    actingAsApiUser($user);

    $matchingUser = User::factory()->create(['first_name' => 'John', 'last_name' => 'Doe']);
    User::factory()->create(['first_name' => 'Jane', 'last_name' => 'Smith']);
    User::factory()->create(['first_name' => 'Alice', 'last_name' => 'Brown']);

    $response = getJson(route('api.v1.users.index', ['filter' => ['name' => 'John']], false));
    $response->assertOk();

    expect($response['meta']['total'])->toBe(1);
    expect($response['data'][0]['id'])->toBe($matchingUser->id);
    expect($response['data'][0]['name'])->toBe($matchingUser->full_name);
});

it('can filter users by multiple names', function (array $filter): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.view-any');
    actingAsApiUser($user);

    $john = User::factory()->create(['first_name' => 'John', 'last_name' => 'Doe']);
    $jane = User::factory()->create(['first_name' => 'Jane', 'last_name' => 'Smith']);
    User::factory()->create(['first_name' => 'Alice', 'last_name' => 'Brown']);

    $response = getJson(route('api.v1.users.index', ['filter' => $filter], false));
    $response->assertOk();

    expect($response['meta']['total'])->toBe(2)
        ->and($response->json('data.*.id'))->toEqualCanonicalizing([$john->id, $jane->id]);
})->with([
    'comma separated' => [['name' => 'John,Jane']],
    'array' => [['name' => ['John', 'Jane']]],
]);

it('can filter users by department', function (): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.view-any');
    actingAsApiUser($user);

    $department = Department::factory()->create(['name' => 'Engineering']);
    $matchingUser = User::factory()->create();
    $matchingUser->assignDepartment($department->id);

    User::factory()->count(2)->create();

    // Exact name
    $response = getJson(route('api.v1.users.index', ['filter' => ['department' => 'Engineering']], false));
    $response->assertOk();

    expect($response['meta']['total'])->toBe(1);
    expect($response['data'][0]['id'])->toBe($matchingUser->id);
    expect($response['data'][0]['department']['name'])->toBe($department->name);

    // Partial name
    $response = getJson(route('api.v1.users.index', ['filter' => ['department' => 'Engin']], false));
    $response->assertOk();

    expect($response['meta']['total'])->toBe(1);
    expect($response['data'][0]['id'])->toBe($matchingUser->id);
});

dataset('user_sorts', [
    '`name`' => ['name',  ['first_name' => 'Alpha', 'last_name' => 'User'], ['first_name' => 'Zulu', 'last_name' => 'User'], 'name',  'Alpha User',          'Zulu User'],
    '`email`' => ['email', ['email' => 'alpha@example.com'],  ['email' => 'zulu@example.com'],  'email', 'alpha@example.com',  'zulu@example.com'],
]);

it('can sort users by all attributes ascending', function (string $requestKey, array $firstAttributes, array $secondAttributes, string $responseKey, mixed $responseFirstValue, mixed $responseSecondValue): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.view-any');
    actingAsApiUser($user);

    User::factory()->create($firstAttributes);
    User::factory()->create($secondAttributes);

    $response = getJson(route('api.v1.users.index', ['sort' => $requestKey], false));
    $response->assertOk();

    expect($response['data'][0][$responseKey])->toBe($responseFirstValue);
    expect($response['data'][1][$responseKey])->toBe($responseSecondValue);
})->with('user_sorts');

it('can sort users by all attributes descending', function (string $requestKey, array $firstAttributes, array $secondAttributes, string $responseKey, mixed $responseFirstValue, mixed $responseSecondValue): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.view-any');
    actingAsApiUser($user);

    User::factory()->create($firstAttributes);
    User::factory()->create($secondAttributes);

    $response = getJson(route('api.v1.users.index', ['sort' => '-' . $requestKey], false));
    $response->assertOk();

    expect($response['data'][0][$responseKey])->toBe($responseSecondValue);
    expect($response['data'][1][$responseKey])->toBe($responseFirstValue);
})->with('user_sorts');
