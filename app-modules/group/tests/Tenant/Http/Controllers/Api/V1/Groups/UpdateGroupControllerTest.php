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

use AidingApp\Group\Models\Group;
use App\Models\SystemUser;

use function Pest\Laravel\patchJson;
use function Tests\actingAsApiUser;

$actingAsGroupUpdater = function (): SystemUser {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo('group.view-any');
    $user->givePermissionTo('group.*.update');

    return actingAsApiUser($user);
};

it('is gated with proper access control', function (): void {
    $group = Group::factory()->create(['name' => 'Advising Team']);

    actingAsApiUser(SystemUser::factory()->create());
    patchJson(route('api.v1.groups.update', ['group' => $group], false), ['name' => 'Student Success'])
        ->assertForbidden();

    $user = SystemUser::factory()->create();
    $user->givePermissionTo('group.view-any');
    actingAsApiUser($user);
    patchJson(route('api.v1.groups.update', ['group' => $group], false), ['name' => 'Student Success'])
        ->assertForbidden();

    $user = SystemUser::factory()->create();
    $user->givePermissionTo('group.*.update');
    actingAsApiUser($user);
    patchJson(route('api.v1.groups.update', ['group' => $group], false), ['name' => 'Student Success'])
        ->assertForbidden();

    expect($group->refresh()->name)->toBe('Advising Team');
});

it('checks permissions before validating the request', function (): void {
    $group = Group::factory()->create();

    actingAsApiUser(SystemUser::factory()->create());

    patchJson(route('api.v1.groups.update', ['group' => $group], false), ['name' => 123])
        ->assertForbidden();
});

it('can update a group', function () use ($actingAsGroupUpdater): void {
    $actingAsGroupUpdater();

    $group = Group::factory()->create(['name' => 'Advising Team', 'description' => 'Old description.']);

    patchJson(route('api.v1.groups.update', ['group' => $group], false), [
        'name' => 'Student Success',
        'description' => 'New description.',
    ])
        ->assertOk()
        ->assertJsonPath('data.name', 'Student Success')
        ->assertJsonPath('data.description', 'New description.');

    $group->refresh();

    expect($group->name)->toBe('Student Success')
        ->and($group->description)->toBe('New description.');
});

it('only changes the attributes included in the request', function () use ($actingAsGroupUpdater): void {
    $actingAsGroupUpdater();

    $group = Group::factory()->create(['name' => 'Advising Team', 'description' => 'Original description.']);

    patchJson(route('api.v1.groups.update', ['group' => $group], false), ['name' => 'Student Success'])
        ->assertOk();

    $group->refresh();

    expect($group->name)->toBe('Student Success')
        ->and($group->description)->toBe('Original description.');
});

it('validates the request', function (array $data, array $errors) use ($actingAsGroupUpdater): void {
    $actingAsGroupUpdater();

    $group = Group::factory()->create(['name' => 'Advising Team']);

    patchJson(route('api.v1.groups.update', ['group' => $group], false), $data)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($errors);

    expect($group->refresh()->name)->toBe('Advising Team');
})->with([
    'name string' => [['name' => 123], ['name']],
    'name max' => [['name' => str_repeat('a', 256)], ['name']],
    'description string' => [['description' => 123], ['description']],
]);

it('requires a unique name regardless of case', function () use ($actingAsGroupUpdater): void {
    $actingAsGroupUpdater();

    Group::factory()->create(['name' => 'Student Success']);
    $group = Group::factory()->create(['name' => 'Advising Team']);

    patchJson(route('api.v1.groups.update', ['group' => $group], false), ['name' => 'STUDENT SUCCESS'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name']);
});

it('allows a group to keep its own name', function () use ($actingAsGroupUpdater): void {
    $actingAsGroupUpdater();

    $group = Group::factory()->create(['name' => 'Advising Team']);

    patchJson(route('api.v1.groups.update', ['group' => $group], false), [
        'name' => 'Advising Team',
        'description' => 'Updated description.',
    ])
        ->assertOk();
});
