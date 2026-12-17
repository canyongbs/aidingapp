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

use AidingApp\ServiceManagement\Enums\ServiceRequestTypeAssignmentTypes;
use AidingApp\ServiceManagement\Models\ServiceRequestType;
use AidingApp\ServiceManagement\Services\ServiceRequestType\NoEligibleAssigneeWarning;
use App\Features\AutomatedAssignmentExclusionsFeature;
use App\Models\User;
use Filament\Notifications\Notification;

$title = 'No one is eligible for automatic assignment';

beforeEach(function (): void {
    AutomatedAssignmentExclusionsFeature::activate();
});

it('warns when a round robin type has no eligible user', function () use ($title): void {
    $type = ServiceRequestType::factory()->create(['assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin]);

    NoEligibleAssigneeWarning::sendIfNeeded($type);

    Notification::assertNotified($title);
});

it('sends the warning with the expected body', function () use ($title): void {
    $type = ServiceRequestType::factory()->create(['assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin]);

    NoEligibleAssigneeWarning::sendIfNeeded($type);

    Notification::assertNotified(
        Notification::make()
            ->warning()
            ->title($title)
            ->body('Requests of this type will stay unassigned until a manager is added or an exclusion is removed.')
    );
});

it('warns for workload', function () use ($title): void {
    $type = ServiceRequestType::factory()->create(['assignment_type' => ServiceRequestTypeAssignmentTypes::Workload]);

    NoEligibleAssigneeWarning::sendIfNeeded($type);

    Notification::assertNotified($title);
});

it('does not warn when someone is eligible', function () use ($title): void {
    $type = ServiceRequestType::factory()->create(['assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin]);
    $type->managerUsers()->attach(User::factory()->create());

    NoEligibleAssigneeWarning::sendIfNeeded($type);

    Notification::assertNotNotified($title);
});

it('warns when every manager is excluded', function () use ($title): void {
    $type = ServiceRequestType::factory()->create(['assignment_type' => ServiceRequestTypeAssignmentTypes::Workload]);
    $manager = User::factory()->create();
    $type->managerUsers()->attach($manager);
    $type->excludedUsers()->attach($manager);

    NoEligibleAssigneeWarning::sendIfNeeded($type);

    Notification::assertNotified($title);
});

it('does not warn for None and Individual', function (ServiceRequestTypeAssignmentTypes $assignmentType) use ($title): void {
    $type = ServiceRequestType::factory()->create(['assignment_type' => $assignmentType]);

    NoEligibleAssigneeWarning::sendIfNeeded($type);

    Notification::assertNotNotified($title);
})->with([
    'none' => [ServiceRequestTypeAssignmentTypes::None],
    'individual' => [ServiceRequestTypeAssignmentTypes::Individual],
]);

describe('with the automated assignment exclusions feature inactive', function () use ($title): void {
    it('does not warn', function () use ($title): void {
        AutomatedAssignmentExclusionsFeature::deactivate();

        $type = ServiceRequestType::factory()->create(['assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin]);

        NoEligibleAssigneeWarning::sendIfNeeded($type);

        Notification::assertNotNotified($title);
    });
});
