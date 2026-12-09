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

use AidingApp\Authorization\Models\Role;
use AidingApp\Group\Models\Group;
use App\Models\Authenticatable;
use App\Models\SystemUser;
use App\Models\User;

use function Pest\Laravel\putJson;
use function Tests\actingAsApiUser;

it('is gated with proper access control', function (): void {
    $targetUser = User::factory()->create();

    $actingUser = SystemUser::factory()->create();
    actingAsApiUser($actingUser);
    putJson(route('api.v1.users.groups.sync', ['user' => $targetUser], false), [
        'groups' => [],
    ])
        ->assertForbidden();

    $actingUser = SystemUser::factory()->create();
    $actingUser->givePermissionTo('user.*.update');
    actingAsApiUser($actingUser);
    putJson(route('api.v1.users.groups.sync', ['user' => $targetUser], false), [
        'groups' => [],
    ])
        ->assertOk();
});

it('returns a user resource', function (): void {
    $actingUser = SystemUser::factory()->create();
    $actingUser->givePermissionTo('user.*.update');

    $targetUser = User::factory()->create();
    actingAsApiUser($actingUser);

    $response = putJson(route('api.v1.users.groups.sync', ['user' => $targetUser], false), [
        'groups' => [],
    ]);
    $response->assertOk();
    $response->assertJsonStructure([
        'data',
    ]);
});

it('attaches a group by id and returns correct groups relationship structure', function (): void {
    $actingUser = SystemUser::factory()->create();
    $actingUser->givePermissionTo('user.*.update');

    $group = Group::factory()->create();
    $targetUser = User::factory()->create();
    actingAsApiUser($actingUser);

    $response = putJson(route('api.v1.users.groups.sync', ['user' => $targetUser], false), [
        'groups' => [$group->id],
    ]);
    $response->assertOk();

    expect($response['data']['groups'])->toBe([
        ['id' => $group->id, 'name' => $group->name],
    ]);
    expect($targetUser->groups()->pluck('groups.id')->all())->toBe([$group->id]);
});

it('attaches a group by name case-insensitively', function (): void {
    $actingUser = SystemUser::factory()->create();
    $actingUser->givePermissionTo('user.*.update');

    $group = Group::factory()->create(['name' => 'Advising Team']);
    $targetUser = User::factory()->create();
    actingAsApiUser($actingUser);

    $response = putJson(route('api.v1.users.groups.sync', ['user' => $targetUser], false), [
        'groups' => ['ADVISING TEAM'],
    ]);
    $response->assertOk();

    expect($targetUser->groups()->pluck('groups.id')->all())->toBe([$group->id]);
});

it('attaches groups provided as a mix of ids and names', function (): void {
    $actingUser = SystemUser::factory()->create();
    $actingUser->givePermissionTo('user.*.update');

    $groupById = Group::factory()->create();
    $groupByName = Group::factory()->create(['name' => 'Financial Aid']);
    $targetUser = User::factory()->create();
    actingAsApiUser($actingUser);

    putJson(route('api.v1.users.groups.sync', ['user' => $targetUser], false), [
        'groups' => [$groupById->id, 'Financial Aid'],
    ])->assertOk();

    expect($targetUser->groups()->pluck('groups.id')->sort()->values()->all())
        ->toBe(collect([$groupById->id, $groupByName->id])->sort()->values()->all());
});

it('replaces the user groups instead of adding to them', function (): void {
    $actingUser = SystemUser::factory()->create();
    $actingUser->givePermissionTo('user.*.update');

    $originalGroup = Group::factory()->create();
    $replacementGroup = Group::factory()->create();

    $targetUser = User::factory()->create();
    $targetUser->groups()->attach($originalGroup);

    actingAsApiUser($actingUser);

    putJson(route('api.v1.users.groups.sync', ['user' => $targetUser], false), [
        'groups' => [$replacementGroup->id],
    ])->assertOk();

    expect($targetUser->groups()->pluck('groups.id')->all())->toBe([$replacementGroup->id]);
});

it('returns an empty groups list when no groups are provided', function (): void {
    $actingUser = SystemUser::factory()->create();
    $actingUser->givePermissionTo('user.*.update');

    $group = Group::factory()->create();
    $targetUser = User::factory()->create();
    $targetUser->groups()->attach($group);

    actingAsApiUser($actingUser);

    $response = putJson(route('api.v1.users.groups.sync', ['user' => $targetUser], false), [
        'groups' => [],
    ]);
    $response->assertOk();

    expect($response['data']['groups'])->toBe([]);
    expect($targetUser->groups()->count())->toBe(0);
});

it('requires groups to be present', function (): void {
    $actingUser = SystemUser::factory()->create();
    $actingUser->givePermissionTo('user.*.update');

    $targetUser = User::factory()->create();
    actingAsApiUser($actingUser);

    putJson(route('api.v1.users.groups.sync', ['user' => $targetUser], false), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['groups']);
});

it('rejects more than the allowed number of groups', function (): void {
    $actingUser = SystemUser::factory()->create();
    $actingUser->givePermissionTo('user.*.update');

    $targetUser = User::factory()->create();
    actingAsApiUser($actingUser);

    putJson(route('api.v1.users.groups.sync', ['user' => $targetUser], false), [
        'groups' => array_map(fn (int $index): string => "group-{$index}", range(1, 101)),
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['groups']);
});

it('rejects a group id that does not exist', function (): void {
    $actingUser = SystemUser::factory()->create();
    $actingUser->givePermissionTo('user.*.update');

    $targetUser = User::factory()->create();
    actingAsApiUser($actingUser);

    putJson(route('api.v1.users.groups.sync', ['user' => $targetUser], false), [
        'groups' => ['11111111-1111-1111-1111-111111111111'],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['groups.0']);
});

it('rejects a group name that does not exist', function (): void {
    $actingUser = SystemUser::factory()->create();
    $actingUser->givePermissionTo('user.*.update');

    $targetUser = User::factory()->create();
    actingAsApiUser($actingUser);

    putJson(route('api.v1.users.groups.sync', ['user' => $targetUser], false), [
        'groups' => ['Nonexistent Group'],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['groups.0']);
});

it('rejects a soft deleted group id', function (): void {
    $actingUser = SystemUser::factory()->create();
    $actingUser->givePermissionTo('user.*.update');

    $group = Group::factory()->create();
    $group->delete();

    $targetUser = User::factory()->create();
    actingAsApiUser($actingUser);

    putJson(route('api.v1.users.groups.sync', ['user' => $targetUser], false), [
        'groups' => [$group->id],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['groups.0']);
});

it('rejects an archived group id', function (): void {
    $actingUser = SystemUser::factory()->create();
    $actingUser->givePermissionTo('user.*.update');

    $group = Group::factory()->archived()->create();

    $targetUser = User::factory()->create();
    actingAsApiUser($actingUser);

    putJson(route('api.v1.users.groups.sync', ['user' => $targetUser], false), [
        'groups' => [$group->id],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['groups.0']);
});

it('rejects an archived group name', function (): void {
    $actingUser = SystemUser::factory()->create();
    $actingUser->givePermissionTo('user.*.update');

    $group = Group::factory()->archived()->create(['name' => 'Archived Team']);

    $targetUser = User::factory()->create();
    actingAsApiUser($actingUser);

    putJson(route('api.v1.users.groups.sync', ['user' => $targetUser], false), [
        'groups' => ['Archived Team'],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['groups.0']);
});

it('returns 404 if the target user is an admin', function (): void {
    $adminRole = Role::firstOrCreate([
        'name' => Authenticatable::SUPER_ADMIN_ROLE,
        'guard_name' => 'web',
    ]);

    $targetUser = User::factory()->create();
    $targetUser->roles()->sync([$adminRole->id]);

    $actingUser = SystemUser::factory()->create();
    $actingUser->givePermissionTo('user.*.update');
    actingAsApiUser($actingUser);

    putJson(route('api.v1.users.groups.sync', ['user' => $targetUser], false), [
        'groups' => [],
    ])
        ->assertNotFound();
});
