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

use function Pest\Laravel\postJson;
use function Tests\actingAsApiUser;

$actingAsGroupCreator = function (): SystemUser {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo('group.view-any');
    $user->givePermissionTo('group.create');

    return actingAsApiUser($user);
};

it('is gated with proper access control', function (): void {
    $data = ['name' => 'Advising Team'];

    actingAsApiUser(SystemUser::factory()->create());
    postJson(route('api.v1.groups.store', [], false), $data)
        ->assertForbidden();

    $user = SystemUser::factory()->create();
    $user->givePermissionTo('group.create');
    actingAsApiUser($user);
    postJson(route('api.v1.groups.store', [], false), $data)
        ->assertForbidden();

    $user = SystemUser::factory()->create();
    $user->givePermissionTo('group.view-any');
    actingAsApiUser($user);
    postJson(route('api.v1.groups.store', [], false), $data)
        ->assertForbidden();

    expect(Group::query()->count())->toBe(0);
});

it('checks permissions before validating the request', function (): void {
    actingAsApiUser(SystemUser::factory()->create());

    postJson(route('api.v1.groups.store', [], false), [])
        ->assertForbidden();
});

it('can create a group', function () use ($actingAsGroupCreator): void {
    $actingAsGroupCreator();

    $response = postJson(route('api.v1.groups.store', [], false), [
        'name' => 'Advising Team',
        'description' => 'Handles advising requests.',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.name', 'Advising Team')
        ->assertJsonPath('data.description', 'Handles advising requests.');

    $group = Group::query()->findOrFail($response->json('data.id'));

    expect($group->name)->toBe('Advising Team')
        ->and($group->description)->toBe('Handles advising requests.');
});

it('can create a group without a description', function () use ($actingAsGroupCreator): void {
    $actingAsGroupCreator();

    $response = postJson(route('api.v1.groups.store', [], false), [
        'name' => 'Advising Team',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.description', null);
});

it('validates the request', function (array $data, array $errors) use ($actingAsGroupCreator): void {
    $actingAsGroupCreator();

    postJson(route('api.v1.groups.store', [], false), $data)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($errors);

    expect(Group::query()->count())->toBe(0);
})->with([
    'name required' => [[], ['name']],
    'name string' => [['name' => 123], ['name']],
    'name max' => [['name' => str_repeat('a', 256)], ['name']],
    'description string' => [['name' => 'Advising Team', 'description' => 123], ['description']],
]);

it('requires a unique name regardless of case', function () use ($actingAsGroupCreator): void {
    $actingAsGroupCreator();

    Group::factory()->create(['name' => 'Advising Team']);

    postJson(route('api.v1.groups.store', [], false), ['name' => 'ADVISING TEAM'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name']);
});

it('allows a name that matches a soft deleted group', function () use ($actingAsGroupCreator): void {
    $actingAsGroupCreator();

    Group::factory()->create(['name' => 'Advising Team'])->delete();

    postJson(route('api.v1.groups.store', [], false), ['name' => 'Advising Team'])
        ->assertCreated();
});
