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
use AidingApp\ServiceManagement\Enums\ServiceRequestAssignmentStatus;
use AidingApp\ServiceManagement\Enums\ServiceRequestTypeAssignmentTypes;
use AidingApp\ServiceManagement\Enums\SystemServiceRequestClassification;
use AidingApp\ServiceManagement\Models\ServiceRequest;
use AidingApp\ServiceManagement\Models\ServiceRequestPriority;
use AidingApp\ServiceManagement\Models\ServiceRequestStatus;
use AidingApp\ServiceManagement\Models\ServiceRequestType;
use AidingApp\ServiceManagement\Services\ServiceRequestType\WorkloadAssigner;
use App\Features\AutomatedAssignmentExclusionsFeature;
use App\Models\Scopes\OrderByFullName;
use App\Models\User;

use function Pest\Laravel\travelBack;
use function Pest\Laravel\travelTo;
use function Tests\asSuperAdmin;

/**
 * @param array<int, User> $managers
 */
$workloadTypeWithManagers = function (array $managers): ServiceRequestType {
    $serviceRequestType = ServiceRequestType::factory()
        ->state(['assignment_type' => ServiceRequestTypeAssignmentTypes::Workload])
        ->create();
    $serviceRequestType->managerUsers()->attach(collect($managers)->map->getKey()->all());

    return $serviceRequestType;
};

$giveWorkloadActiveRequests = function (ServiceRequestType $serviceRequestType, User $user, int $count): void {
    foreach (range(1, $count) as $ignored) {
        $serviceRequest = ServiceRequest::factory()->state([
            'status_id' => ServiceRequestStatus::factory()->create([
                'classification' => SystemServiceRequestClassification::Open,
            ])->getKey(),
            'priority_id' => ServiceRequestPriority::factory()->create([
                'type_id' => $serviceRequestType->getKey(),
            ])->getKey(),
        ])->create();

        $serviceRequest->assignments()->create([
            'user_id' => $user->getKey(),
            'assigned_at' => now(),
            'status' => ServiceRequestAssignmentStatus::Active,
        ]);
    }
};

$assignWorkloadRequest = function (ServiceRequestType $serviceRequestType): ServiceRequest {
    $serviceRequest = ServiceRequest::factory()->state([
        'status_id' => ServiceRequestStatus::factory()->create([
            'classification' => SystemServiceRequestClassification::Open,
        ])->getKey(),
        'priority_id' => ServiceRequestPriority::factory()->create([
            'type_id' => $serviceRequestType->getKey(),
        ])->getKey(),
    ])->create();
    app(WorkloadAssigner::class)->execute($serviceRequest);

    return $serviceRequest;
};

test('workload assigner assigns to user with fewest active requests', function (): void {
    asSuperAdmin();

    $department = Department::factory()
        ->has(User::factory()->count(3), 'users')
        ->create();

    $serviceRequestType = ServiceRequestType::factory()
        ->hasAttached($department, relationship: 'managerDepartments')
        ->state([
            'assignment_type' => ServiceRequestTypeAssignmentTypes::Workload,
        ])
        ->create();

    $users = $department->users()->tap(new OrderByFullName())->orderBy('id')->get();

    // Give the first two users 2 active assignments each
    foreach ($users->take(2) as $user) {
        for ($index = 0; $index < 2; $index++) {
            $existingRequest = ServiceRequest::factory()->state([
                'status_id' => ServiceRequestStatus::factory()->create([
                    'classification' => SystemServiceRequestClassification::Open,
                ])->getKey(),
                'priority_id' => ServiceRequestPriority::factory()->create([
                    'type_id' => $serviceRequestType->getKey(),
                ])->getKey(),
            ])->create();

            $existingRequest->assignments()->create([
                'user_id' => $user->getKey(),
                'assigned_at' => now(),
                'status' => ServiceRequestAssignmentStatus::Active,
            ]);
        }
    }

    // The third user has 0 assignments, should be assigned
    $serviceRequest = ServiceRequest::factory()->state([
        'status_id' => ServiceRequestStatus::factory()->create([
            'classification' => SystemServiceRequestClassification::Open,
        ])->getKey(),
        'priority_id' => ServiceRequestPriority::factory()->create([
            'type_id' => $serviceRequestType->getKey(),
        ])->getKey(),
    ])->create();

    app(WorkloadAssigner::class)->execute($serviceRequest);

    $thirdUser = $users->get(2);

    expect($serviceRequest->assignedTo?->user_id)->toBe($thirdUser->getKey());
    expect($serviceRequestType->refresh()->last_assigned_id)->toBe($thirdUser->getKey());
});

test('workload assigner distributes evenly when all managers have same workload', function (): void {
    asSuperAdmin();

    $department = Department::factory()
        ->has(User::factory()->count(3), 'users')
        ->create();

    $serviceRequestType = ServiceRequestType::factory()
        ->hasAttached($department, relationship: 'managerDepartments')
        ->state([
            'assignment_type' => ServiceRequestTypeAssignmentTypes::Workload,
        ])
        ->create();

    $users = $department->users()->tap(new OrderByFullName())->orderBy('id')->get();

    travelTo(now()->subSeconds(count($users)));

    // All start with 0 workload — should assign in order
    foreach ($users as $user) {
        $serviceRequest = ServiceRequest::factory()->state([
            'status_id' => ServiceRequestStatus::factory()->create([
                'classification' => SystemServiceRequestClassification::Open,
            ])->getKey(),
            'priority_id' => ServiceRequestPriority::factory()->create([
                'type_id' => $serviceRequestType->getKey(),
            ])->getKey(),
        ])->create();

        app(WorkloadAssigner::class)->execute($serviceRequest);

        expect($serviceRequest->assignedTo?->user_id)->toBe($user->getKey());

        travelTo(now()->addSecond());
    }

    travelBack();
});

it('assigns to a manager through group membership', function (): void {
    asSuperAdmin();

    $manager = User::factory()->create();
    $group = Group::factory()->create();
    $group->users()->attach($manager);

    $serviceRequestType = ServiceRequestType::factory()
        ->hasAttached($group, relationship: 'managerGroups')
        ->state(['assignment_type' => ServiceRequestTypeAssignmentTypes::Workload])
        ->create();

    $serviceRequest = ServiceRequest::factory()->state([
        'status_id' => ServiceRequestStatus::factory()->create([
            'classification' => SystemServiceRequestClassification::Open,
        ])->getKey(),
        'priority_id' => ServiceRequestPriority::factory()->create([
            'type_id' => $serviceRequestType->getKey(),
        ])->getKey(),
    ])->create();

    app(WorkloadAssigner::class)->execute($serviceRequest);

    expect($serviceRequest->assignedTo?->user_id)->toBe($manager->getKey());
});

it('does not count inactive assignments toward a manager\'s workload', function (): void {
    asSuperAdmin();

    $alice = User::factory()->create(['first_name' => 'Alice']);
    $bob = User::factory()->create(['first_name' => 'Bob']);
    $carol = User::factory()->create(['first_name' => 'Carol']);

    $serviceRequestType = ServiceRequestType::factory()
        ->state(['assignment_type' => ServiceRequestTypeAssignmentTypes::Workload])
        ->create();

    $serviceRequestType->managerUsers()->attach([$alice->getKey(), $bob->getKey(), $carol->getKey()]);

    $reassignedRequest = ServiceRequest::factory()->state([
        'status_id' => ServiceRequestStatus::factory()->create([
            'classification' => SystemServiceRequestClassification::Open,
        ])->getKey(),
        'priority_id' => ServiceRequestPriority::factory()->create([
            'type_id' => $serviceRequestType->getKey(),
        ])->getKey(),
    ])->create();

    $bobsAssignment = $reassignedRequest->assignments()->create([
        'user_id' => $bob->getKey(),
        'assigned_at' => now(),
        'status' => ServiceRequestAssignmentStatus::Active,
    ]);

    $reassignedRequest->assignments()->create([
        'user_id' => $alice->getKey(),
        'assigned_at' => now(),
        'status' => ServiceRequestAssignmentStatus::Active,
    ]);

    expect($bobsAssignment->refresh()->status)->toBe(ServiceRequestAssignmentStatus::Inactive);

    $serviceRequestType->last_assigned_id = $alice->getKey();
    $serviceRequestType->save();

    $serviceRequest = ServiceRequest::factory()->state([
        'status_id' => ServiceRequestStatus::factory()->create([
            'classification' => SystemServiceRequestClassification::Open,
        ])->getKey(),
        'priority_id' => ServiceRequestPriority::factory()->create([
            'type_id' => $serviceRequestType->getKey(),
        ])->getKey(),
    ])->create();

    app(WorkloadAssigner::class)->execute($serviceRequest);

    expect($serviceRequest->assignedTo?->user_id)->toBe($bob->getKey());
});

test('workload assigner does not assign when no managers exist', function (): void {
    asSuperAdmin();

    $serviceRequestType = ServiceRequestType::factory()->state([
        'assignment_type' => ServiceRequestTypeAssignmentTypes::Workload,
    ])->create();

    $serviceRequest = ServiceRequest::factory()->state([
        'status_id' => ServiceRequestStatus::factory()->create([
            'classification' => SystemServiceRequestClassification::Open,
        ])->getKey(),
        'priority_id' => ServiceRequestPriority::factory()->create([
            'type_id' => $serviceRequestType->getKey(),
        ])->getKey(),
    ])->create();

    app(WorkloadAssigner::class)->execute($serviceRequest);

    expect($serviceRequest->assignments()->count())->toBe(0);
});

test('workload assigner skips users excluded directly', function () use ($workloadTypeWithManagers, $assignWorkloadRequest): void {
    asSuperAdmin();
    AutomatedAssignmentExclusionsFeature::activate();

    $excluded = User::factory()->create(['first_name' => 'Aaron', 'last_name' => 'Able']);
    $eligible = User::factory()->create(['first_name' => 'Bella', 'last_name' => 'Baker']);

    $serviceRequestType = $workloadTypeWithManagers([$excluded, $eligible]);
    $serviceRequestType->excludedUsers()->attach($excluded);

    foreach (range(1, 2) as $ignored) {
        expect($assignWorkloadRequest($serviceRequestType)->assignedTo?->user_id)->toBe($eligible->getKey());
    }
});

test('workload assigner assigns nobody when every manager is excluded', function () use ($workloadTypeWithManagers, $assignWorkloadRequest): void {
    asSuperAdmin();
    AutomatedAssignmentExclusionsFeature::activate();

    $managers = User::factory()->count(2)->create()->all();

    $serviceRequestType = $workloadTypeWithManagers($managers);
    $serviceRequestType->last_assigned_id = $managers[0]->getKey();
    $serviceRequestType->save();
    $serviceRequestType->excludedUsers()->attach(collect($managers)->map->getKey()->all());

    $serviceRequest = $assignWorkloadRequest($serviceRequestType);

    expect($serviceRequest->assignedTo)->toBeNull()
        ->and($serviceRequestType->refresh()->last_assigned_id)->toBe($managers[0]->getKey());
});

test('workload assigner baseline ignores excluded users', function () use ($workloadTypeWithManagers, $giveWorkloadActiveRequests, $assignWorkloadRequest): void {
    asSuperAdmin();
    AutomatedAssignmentExclusionsFeature::activate();

    $excluded = User::factory()->create(['first_name' => 'Aaron', 'last_name' => 'Able']);
    $earlierEligible = User::factory()->create(['first_name' => 'Abby', 'last_name' => 'Adams']);
    $lastAssigned = User::factory()->create(['first_name' => 'Bella', 'last_name' => 'Baker']);
    $laterEligible = User::factory()->create(['first_name' => 'Carl', 'last_name' => 'Cole']);

    $serviceRequestType = $workloadTypeWithManagers([$excluded, $earlierEligible, $lastAssigned, $laterEligible]);
    $serviceRequestType->excludedUsers()->attach($excluded);
    $serviceRequestType->last_assigned_id = $lastAssigned->getKey();
    $serviceRequestType->save();

    $giveWorkloadActiveRequests($serviceRequestType, $earlierEligible, 2);
    $giveWorkloadActiveRequests($serviceRequestType, $lastAssigned, 5);
    $giveWorkloadActiveRequests($serviceRequestType, $laterEligible, 2);

    expect($assignWorkloadRequest($serviceRequestType)->assignedTo?->user_id)->toBe($laterEligible->getKey());
});

test('workload assigner skips users in excluded departments', function () use ($workloadTypeWithManagers, $giveWorkloadActiveRequests, $assignWorkloadRequest): void {
    asSuperAdmin();
    AutomatedAssignmentExclusionsFeature::activate();

    $excludedDepartment = Department::factory()->create();

    $excluded = User::factory()->create(['first_name' => 'Aaron', 'last_name' => 'Able']);
    $excluded->department()->associate($excludedDepartment)->save();
    $eligible = User::factory()->create(['first_name' => 'Bella', 'last_name' => 'Baker']);

    $serviceRequestType = $workloadTypeWithManagers([$excluded, $eligible]);
    $serviceRequestType->excludedDepartments()->attach($excludedDepartment);

    $giveWorkloadActiveRequests($serviceRequestType, $eligible, 3);

    expect($assignWorkloadRequest($serviceRequestType)->assignedTo?->user_id)->toBe($eligible->getKey());
});
