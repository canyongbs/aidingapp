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

use function Pest\Laravel\getJson;
use function Tests\actingAsApiUser;

$actingAsGroupViewer = function (): SystemUser {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo('group.view-any');

    return actingAsApiUser($user);
};

it('is gated with proper access control', function (): void {
    actingAsApiUser(SystemUser::factory()->create());
    getJson(route('api.v1.groups.index', [], false))
        ->assertForbidden();

    $user = SystemUser::factory()->create();
    $user->givePermissionTo('group.view-any');
    actingAsApiUser($user);
    getJson(route('api.v1.groups.index', [], false))
        ->assertOk();
});

it('returns a paginated list of groups', function () use ($actingAsGroupViewer): void {
    $actingAsGroupViewer();

    $group = Group::factory()->create(['name' => 'Advising Team', 'description' => 'Handles advising requests.']);

    getJson(route('api.v1.groups.index', [], false))
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                '*' => ['id', 'name', 'description', 'created_at', 'updated_at'],
            ],
            'links',
            'meta',
        ])
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $group->getKey())
        ->assertJsonPath('data.0.name', 'Advising Team');
});

it('does not return soft deleted groups', function () use ($actingAsGroupViewer): void {
    $actingAsGroupViewer();

    Group::factory()->create();
    Group::factory()->create()->delete();

    getJson(route('api.v1.groups.index', [], false))
        ->assertJsonPath('meta.total', 1);
});

it('can filter groups by name', function () use ($actingAsGroupViewer): void {
    $actingAsGroupViewer();

    Group::factory()->create(['name' => 'Advising Team']);
    Group::factory()->create(['name' => 'Financial Aid']);

    getJson(route('api.v1.groups.index', ['filter' => ['name' => 'advis']], false))
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.name', 'Advising Team');
});

it('can filter groups by description', function () use ($actingAsGroupViewer): void {
    $actingAsGroupViewer();

    Group::factory()->create(['name' => 'Advising Team', 'description' => 'Handles advising requests.']);
    Group::factory()->create(['name' => 'Financial Aid', 'description' => 'Handles financial aid requests.']);

    getJson(route('api.v1.groups.index', ['filter' => ['description' => 'advising']], false))
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.name', 'Advising Team');
});

it('sorts groups by name by default and supports descending sorts', function () use ($actingAsGroupViewer): void {
    $actingAsGroupViewer();

    Group::factory()->create(['name' => 'Bravo']);
    Group::factory()->create(['name' => 'Alpha']);
    Group::factory()->create(['name' => 'Charlie']);

    expect(getJson(route('api.v1.groups.index', [], false))->json('data.*.name'))
        ->toBe(['Alpha', 'Bravo', 'Charlie']);

    expect(getJson(route('api.v1.groups.index', ['sort' => '-name'], false))->json('data.*.name'))
        ->toBe(['Charlie', 'Bravo', 'Alpha']);
});

it('rejects filters and sorts that are not allowed', function () use ($actingAsGroupViewer): void {
    $actingAsGroupViewer();

    getJson(route('api.v1.groups.index', ['filter' => ['id' => 'x']], false))
        ->assertBadRequest();

    getJson(route('api.v1.groups.index', ['sort' => 'id'], false))
        ->assertBadRequest();
});
