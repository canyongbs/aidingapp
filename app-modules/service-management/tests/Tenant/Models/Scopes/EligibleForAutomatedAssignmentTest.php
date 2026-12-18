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
use AidingApp\Group\Models\Group;
use AidingApp\ServiceManagement\Models\Scopes\EligibleForAutomatedAssignment;
use AidingApp\ServiceManagement\Models\Scopes\ManagesServiceRequestType;
use AidingApp\ServiceManagement\Models\ServiceRequestType;
use App\Features\AutomatedAssignmentExclusionsFeature;
use App\Models\User;

/**
 * @return array<int, string>
 */
$eligibleIds = function (ServiceRequestType $type): array {
    return User::query()->tap(new EligibleForAutomatedAssignment($type->getKey()))->pluck('id')->all();
};

beforeEach(function (): void {
    AutomatedAssignmentExclusionsFeature::activate();
});

it('returns the manager pool when there are no exclusions', function () use ($eligibleIds): void {
    $type = ServiceRequestType::factory()->create();
    $type->managerUsers()->attach(User::factory()->count(2)->create());
    User::factory()->create();

    $managerIds = User::query()->tap(new ManagesServiceRequestType($type->getKey()))->pluck('id')->all();

    expect($eligibleIds($type))->toEqualCanonicalizing($managerIds)
        ->and($managerIds)->not->toBeEmpty();
});

it('removes users excluded directly', function () use ($eligibleIds): void {
    $type = ServiceRequestType::factory()->create();
    $excluded = User::factory()->create();
    $kept = User::factory()->create();
    $type->managerUsers()->attach([$excluded->getKey(), $kept->getKey()]);
    $type->excludedUsers()->attach($excluded);

    expect($eligibleIds($type))->not->toContain($excluded->getKey())->toContain($kept->getKey());
});

it('removes users whose department is excluded', function () use ($eligibleIds): void {
    $type = ServiceRequestType::factory()->create();
    $department = Department::factory()->create();
    $excluded = User::factory()->create();
    $excluded->department()->associate($department)->save();
    $kept = User::factory()->create();
    $type->managerUsers()->attach([$excluded->getKey(), $kept->getKey()]);
    $type->excludedDepartments()->attach($department);

    expect($eligibleIds($type))->not->toContain($excluded->getKey())->toContain($kept->getKey());
});

it('removes users in an excluded group', function () use ($eligibleIds): void {
    $type = ServiceRequestType::factory()->create();
    $managerGroup = Group::factory()->create();
    $excludedGroup = Group::factory()->create();
    $excluded = User::factory()->create();
    $kept = User::factory()->create();
    $managerGroup->users()->attach([$excluded->getKey(), $kept->getKey()]);
    $excludedGroup->users()->attach($excluded);
    $type->managerGroups()->attach($managerGroup);
    $type->excludedGroups()->attach($excludedGroup);

    expect($eligibleIds($type))->not->toContain($excluded->getKey())->toContain($kept->getKey());
});

it('keeps users with no department when a department is excluded', function () use ($eligibleIds): void {
    $type = ServiceRequestType::factory()->create();
    $manager = User::factory()->create(['department_id' => null]);
    $type->managerUsers()->attach($manager);
    $type->excludedDepartments()->attach(Department::factory()->create());
    $type->excludedGroups()->attach(Group::factory()->create());

    expect($eligibleIds($type))->toContain($manager->getKey());
});

it('ignores exclusions saved on other types', function () use ($eligibleIds): void {
    $type = ServiceRequestType::factory()->create();
    $otherType = ServiceRequestType::factory()->create();
    $manager = User::factory()->create();
    $type->managerUsers()->attach($manager);
    $otherType->excludedUsers()->attach($manager);

    expect($eligibleIds($type))->toContain($manager->getKey());
});

describe('with the automated assignment exclusions feature inactive', function () use ($eligibleIds): void {
    it('ignores saved exclusions', function () use ($eligibleIds): void {
        AutomatedAssignmentExclusionsFeature::deactivate();

        $type = ServiceRequestType::factory()->create();
        $manager = User::factory()->create();
        $type->managerUsers()->attach($manager);
        $type->excludedUsers()->attach($manager);

        expect($eligibleIds($type))->toContain($manager->getKey());
    });
});
