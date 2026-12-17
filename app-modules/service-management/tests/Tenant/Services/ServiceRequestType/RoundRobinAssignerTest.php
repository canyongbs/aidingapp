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
use AidingApp\ServiceManagement\Enums\ServiceRequestTypeAssignmentTypes;
use AidingApp\ServiceManagement\Enums\SystemServiceRequestClassification;
use AidingApp\ServiceManagement\Models\ServiceRequest;
use AidingApp\ServiceManagement\Models\ServiceRequestPriority;
use AidingApp\ServiceManagement\Models\ServiceRequestStatus;
use AidingApp\ServiceManagement\Models\ServiceRequestType;
use AidingApp\ServiceManagement\Services\ServiceRequestType\RoundRobinAssigner;
use App\Features\AutomatedAssignmentExclusionsFeature;
use App\Models\Scopes\OrderByFullName;
use App\Models\User;

use function Pest\Laravel\travelBack;
use function Pest\Laravel\travelTo;
use function Tests\asSuperAdmin;

/**
 * @param array<int, User> $managers
 */
$roundRobinTypeWithManagers = function (array $managers): ServiceRequestType {
    $serviceRequestType = ServiceRequestType::factory()
        ->state(['assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin])
        ->create();
    $serviceRequestType->managerUsers()->attach(collect($managers)->map->getKey()->all());

    return $serviceRequestType;
};

$assignRoundRobinRequest = function (ServiceRequestType $serviceRequestType): ServiceRequest {
    $serviceRequest = ServiceRequest::factory()->state([
        'status_id' => ServiceRequestStatus::factory()->create([
            'classification' => SystemServiceRequestClassification::Open,
        ])->getKey(),
        'priority_id' => ServiceRequestPriority::factory()->create([
            'type_id' => $serviceRequestType->getKey(),
        ])->getKey(),
    ])->create();
    app(RoundRobinAssigner::class)->execute($serviceRequest);

    return $serviceRequest;
};

test('round robin assigner distributes requests evenly across managers', function (): void {
    asSuperAdmin();

    $department = Department::factory()
        ->has(User::factory()->count(3), 'users')
        ->create();

    $serviceRequestType = ServiceRequestType::factory()
        ->hasAttached($department, relationship: 'managerDepartments')
        ->state([
            'assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin,
        ])
        ->create();

    $users = $department->users()->tap(new OrderByFullName())->orderBy('id')->get();

    travelTo(now()->subSeconds(count($users)));

    foreach ($users as $user) {
        $serviceRequest = ServiceRequest::factory()->state([
            'status_id' => ServiceRequestStatus::factory()->create([
                'classification' => SystemServiceRequestClassification::Open,
            ])->getKey(),
            'priority_id' => ServiceRequestPriority::factory()->create([
                'type_id' => $serviceRequestType->getKey(),
            ])->getKey(),
        ])->create();

        app(RoundRobinAssigner::class)->execute($serviceRequest);

        $serviceRequestType->refresh();

        expect($serviceRequestType->last_assigned_id)->toBe($user->getKey());
        expect($serviceRequest->assignedTo?->user_id)->toBe($user->getKey());

        travelTo(now()->addSecond());
    }

    travelBack();
});

test('round robin assigner wraps around after all managers have been assigned', function (): void {
    asSuperAdmin();

    $department = Department::factory()
        ->has(User::factory()->count(3), 'users')
        ->create();

    $serviceRequestType = ServiceRequestType::factory()
        ->hasAttached($department, relationship: 'managerDepartments')
        ->state([
            'assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin,
        ])
        ->create();

    $users = $department->users()->tap(new OrderByFullName())->orderBy('id')->get();
    $firstUser = $users->first();

    travelTo(now()->subSeconds(count($users) + 1));

    // Assign to all users first
    foreach ($users as $user) {
        $serviceRequest = ServiceRequest::factory()->state([
            'status_id' => ServiceRequestStatus::factory()->create([
                'classification' => SystemServiceRequestClassification::Open,
            ])->getKey(),
            'priority_id' => ServiceRequestPriority::factory()->create([
                'type_id' => $serviceRequestType->getKey(),
            ])->getKey(),
        ])->create();

        app(RoundRobinAssigner::class)->execute($serviceRequest);

        travelTo(now()->addSecond());
    }

    travelBack();

    // Next assignment should wrap to first user
    $serviceRequest = ServiceRequest::factory()->state([
        'status_id' => ServiceRequestStatus::factory()->create([
            'classification' => SystemServiceRequestClassification::Open,
        ])->getKey(),
        'priority_id' => ServiceRequestPriority::factory()->create([
            'type_id' => $serviceRequestType->getKey(),
        ])->getKey(),
    ])->create();

    app(RoundRobinAssigner::class)->execute($serviceRequest);

    $serviceRequestType->refresh();

    expect($serviceRequestType->last_assigned_id)->toBe($firstUser->getKey());
    expect($serviceRequest->assignedTo?->user_id)->toBe($firstUser->getKey());
});

it('assigns to a manager through group membership', function (): void {
    asSuperAdmin();

    $manager = User::factory()->create();
    $group = Group::factory()->create();
    $group->users()->attach($manager);

    $serviceRequestType = ServiceRequestType::factory()
        ->hasAttached($group, relationship: 'managerGroups')
        ->state(['assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin])
        ->create();

    $serviceRequest = ServiceRequest::factory()->state([
        'status_id' => ServiceRequestStatus::factory()->create([
            'classification' => SystemServiceRequestClassification::Open,
        ])->getKey(),
        'priority_id' => ServiceRequestPriority::factory()->create([
            'type_id' => $serviceRequestType->getKey(),
        ])->getKey(),
    ])->create();

    app(RoundRobinAssigner::class)->execute($serviceRequest);

    expect($serviceRequest->assignedTo?->user_id)->toBe($manager->getKey());
});

test('round robin assigner does not assign when no managers exist', function (): void {
    asSuperAdmin();

    $serviceRequestType = ServiceRequestType::factory()->state([
        'assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin,
    ])->create();

    $serviceRequest = ServiceRequest::factory()->state([
        'status_id' => ServiceRequestStatus::factory()->create([
            'classification' => SystemServiceRequestClassification::Open,
        ])->getKey(),
        'priority_id' => ServiceRequestPriority::factory()->create([
            'type_id' => $serviceRequestType->getKey(),
        ])->getKey(),
    ])->create();

    app(RoundRobinAssigner::class)->execute($serviceRequest);

    expect($serviceRequest->assignments()->count())->toBe(0);
});

test('round robin assigner skips users excluded directly', function () use ($roundRobinTypeWithManagers, $assignRoundRobinRequest): void {
    asSuperAdmin();
    AutomatedAssignmentExclusionsFeature::activate();

    $first = User::factory()->create(['first_name' => 'Aaron', 'last_name' => 'Able']);
    $excluded = User::factory()->create(['first_name' => 'Bella', 'last_name' => 'Baker']);
    $third = User::factory()->create(['first_name' => 'Carl', 'last_name' => 'Cole']);

    $serviceRequestType = $roundRobinTypeWithManagers([$first, $excluded, $third]);
    $serviceRequestType->excludedUsers()->attach($excluded);

    $assigned = [];

    foreach (range(1, 4) as $ignored) {
        $assigned[] = $assignRoundRobinRequest($serviceRequestType)->assignedTo?->user_id;
    }

    expect($assigned)->toBe([$first->getKey(), $third->getKey(), $first->getKey(), $third->getKey()]);
});

test('round robin assigner skips users excluded through a department or group', function () use ($roundRobinTypeWithManagers, $assignRoundRobinRequest): void {
    asSuperAdmin();
    AutomatedAssignmentExclusionsFeature::activate();

    $department = Department::factory()->create();
    $group = Group::factory()->create();

    $inDepartment = User::factory()->create();
    $inDepartment->department()->associate($department)->save();
    $inGroup = User::factory()->create();
    $group->users()->attach($inGroup);
    $eligible = User::factory()->create();

    $serviceRequestType = $roundRobinTypeWithManagers([$inDepartment, $inGroup, $eligible]);
    $serviceRequestType->excludedDepartments()->attach($department);
    $serviceRequestType->excludedGroups()->attach($group);

    foreach (range(1, 2) as $ignored) {
        expect($assignRoundRobinRequest($serviceRequestType)->assignedTo?->user_id)->toBe($eligible->getKey());
    }
});

test('round robin assigner assigns nobody when every manager is excluded', function () use ($roundRobinTypeWithManagers, $assignRoundRobinRequest): void {
    asSuperAdmin();
    AutomatedAssignmentExclusionsFeature::activate();

    $managers = User::factory()->count(2)->create()->all();

    $serviceRequestType = $roundRobinTypeWithManagers($managers);
    $serviceRequestType->last_assigned_id = $managers[0]->getKey();
    $serviceRequestType->save();
    $serviceRequestType->excludedUsers()->attach(collect($managers)->map->getKey()->all());

    $serviceRequest = $assignRoundRobinRequest($serviceRequestType);

    expect($serviceRequest->assignedTo)->toBeNull()
        ->and($serviceRequestType->refresh()->last_assigned_id)->toBe($managers[0]->getKey());
});

test('round robin assigner continues in order when the last assignee is later excluded', function () use ($roundRobinTypeWithManagers, $assignRoundRobinRequest): void {
    asSuperAdmin();
    AutomatedAssignmentExclusionsFeature::activate();

    $first = User::factory()->create(['first_name' => 'Aaron', 'last_name' => 'Able']);
    $second = User::factory()->create(['first_name' => 'Bella', 'last_name' => 'Baker']);
    $third = User::factory()->create(['first_name' => 'Carl', 'last_name' => 'Cole']);

    $serviceRequestType = $roundRobinTypeWithManagers([$first, $second, $third]);

    expect($assignRoundRobinRequest($serviceRequestType)->assignedTo?->user_id)->toBe($first->getKey());
    expect($assignRoundRobinRequest($serviceRequestType)->assignedTo?->user_id)->toBe($second->getKey());

    $serviceRequestType->excludedUsers()->attach($second);

    expect($assignRoundRobinRequest($serviceRequestType)->assignedTo?->user_id)->toBe($third->getKey());
});
