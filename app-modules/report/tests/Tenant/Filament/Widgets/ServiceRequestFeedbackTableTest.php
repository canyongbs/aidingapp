<?php

/*
<COPYRIGHT>

    Copyright © 2016-2027, Canyon GBS Inc. All rights reserved.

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

use AidingApp\Report\Enums\ReportAccessKey;
use AidingApp\Report\Filament\Pages\RequestDetail;
use AidingApp\Report\Filament\Widgets\ServiceRequestFeedbackTable;
use AidingApp\Report\Models\ReportUserAccess;
use AidingApp\ServiceManagement\Models\ServiceRequest;
use AidingApp\ServiceManagement\Models\ServiceRequestAssignment;
use AidingApp\ServiceManagement\Models\ServiceRequestFeedback;
use AidingApp\ServiceManagement\Models\ServiceRequestPriority;
use AidingApp\ServiceManagement\Models\ServiceRequestType;
use App\Models\User;
use App\Settings\LicenseSettings;
use Filament\Tables\Columns\TextColumn;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

it('links the request number to the Request Detail report only with access to it', function (): void {
    $settings = app(LicenseSettings::class);
    $settings->data->addons->serviceManagement = true;
    $settings->save();

    $user = User::factory()->create(['timezone' => 'UTC']);

    actingAs($user);

    $serviceRequest = ServiceRequest::factory()->create();
    $feedback = ServiceRequestFeedback::factory()->state(['service_request_id' => $serviceRequest->getKey()])->create();
    $url = RequestDetail::getUrl(['number' => $serviceRequest->service_request_number]);

    Livewire::test(ServiceRequestFeedbackTable::class, ['cacheTag' => 'test-links', 'pageFilters' => []])
        ->assertTableColumnExists('serviceRequest.service_request_number', fn (TextColumn $column): bool => $column->getUrl() === null, $feedback);

    ReportUserAccess::factory()->create([
        'report_key' => ReportAccessKey::RequestDetail->value,
        'user_id' => $user->getKey(),
    ]);

    Livewire::test(ServiceRequestFeedbackTable::class, ['cacheTag' => 'test-links', 'pageFilters' => []])
        ->assertTableColumnExists('serviceRequest.service_request_number', fn (TextColumn $column): bool => $column->getUrl() === $url, $feedback);
});

it('returns service request feedbacks within the given date range', function (): void {
    $startDate = now()->subDays(10);
    $endDate = now()->subDays(5);

    $typeOne = ServiceRequestType::factory()->create();
    $typeTwo = ServiceRequestType::factory()->create();

    $priorityOne = ServiceRequestPriority::factory()->state(['type_id' => $typeOne->id])->create();
    $priorityTwo = ServiceRequestPriority::factory()->state(['type_id' => $typeTwo->id])->create();

    $requestOne = ServiceRequest::factory()->state(['priority_id' => $priorityOne->id, 'created_at' => $startDate])->create();
    $requestTwo = ServiceRequest::factory()->state(['priority_id' => $priorityTwo->id, 'created_at' => $endDate])->create();
    $requestThree = ServiceRequest::factory()->state(['priority_id' => $priorityOne->id, 'created_at' => now()->subDays(20)])->create();

    $feedbackOne = ServiceRequestFeedback::factory()->state([
        'service_request_id' => $requestOne->id,
        'created_at' => $startDate,
    ])->create();

    $feedbackTwo = ServiceRequestFeedback::factory()->state([
        'service_request_id' => $requestTwo->id,
        'created_at' => $endDate,
    ])->create();

    $feedbackThree = ServiceRequestFeedback::factory()->state([
        'service_request_id' => $requestThree->id,
        'created_at' => now()->subDays(20),
    ])->create();

    $filters = [
        'startDate' => $startDate->toDateString(),
        'endDate' => $endDate->toDateString(),
    ];

    Livewire::test(ServiceRequestFeedbackTable::class, [
        'cacheTag' => 'report-service-request-feedback',
        'pageFilters' => $filters,
    ])
        ->assertCanSeeTableRecords(collect([
            $feedbackOne,
            $feedbackTwo,
        ]))
        ->assertCanNotSeeTableRecords(collect([
            $feedbackThree,
        ]));
});

it('filters service request feedbacks by date and type', function (): void {
    $startDate = now()->subDays(10);
    $endDate = now()->subDays(5);

    $typeA = ServiceRequestType::factory()->create(['name' => 'Type A']);
    $typeB = ServiceRequestType::factory()->create(['name' => 'Type B']);

    $priorityA = ServiceRequestPriority::factory()->state(['type_id' => $typeA->id])->create();
    $priorityB = ServiceRequestPriority::factory()->state(['type_id' => $typeB->id])->create();

    $requestOne = ServiceRequest::factory()->state([
        'priority_id' => $priorityA->id,
        'created_at' => $startDate,
    ])->create();

    $requestTwo = ServiceRequest::factory()->state([
        'priority_id' => $priorityB->id,
        'created_at' => $endDate,
    ])->create();

    $requestThree = ServiceRequest::factory()->state([
        'priority_id' => $priorityA->id,
        'created_at' => now()->subDays(20),
    ])->create();

    $feedbackOne = ServiceRequestFeedback::factory()->state([
        'service_request_id' => $requestOne->id,
        'created_at' => $startDate,
    ])->create();

    $feedbackTwo = ServiceRequestFeedback::factory()->state([
        'service_request_id' => $requestTwo->id,
        'created_at' => $endDate,
    ])->create();

    $feedbackThree = ServiceRequestFeedback::factory()->state([
        'service_request_id' => $requestThree->id,
        'created_at' => now()->subDays(20),
    ])->create();

    $filters = [
        'startDate' => $startDate->toDateString(),
        'endDate' => $endDate->toDateString(),
        'serviceRequestTypes' => [$typeA->id],
    ];

    Livewire::test(ServiceRequestFeedbackTable::class, [
        'cacheTag' => 'report-service-request-feedback',
        'pageFilters' => $filters,
    ])
        ->assertSee($feedbackOne->serviceRequest->service_request_number)
        ->assertDontSee($feedbackTwo->serviceRequest->service_request_number)
        ->assertDontSee($feedbackThree->serviceRequest->service_request_number);

    $filters = [
        'startDate' => $startDate->toDateString(),
        'endDate' => $endDate->toDateString(),
    ];

    Livewire::test(ServiceRequestFeedbackTable::class, [
        'cacheTag' => 'report-service-request-feedback',
        'pageFilters' => $filters,
    ])
        ->assertSee($feedbackOne->serviceRequest->service_request_number)
        ->assertSee($feedbackTwo->serviceRequest->service_request_number)
        ->assertDontSee($feedbackThree->serviceRequest->service_request_number);

    Livewire::test(ServiceRequestFeedbackTable::class, [
        'cacheTag' => 'report-service-request-feedback',
        'pageFilters' => [],
    ])
        ->assertSee($feedbackOne->serviceRequest->service_request_number)
        ->assertSee($feedbackTwo->serviceRequest->service_request_number)
        ->assertSee($feedbackThree->serviceRequest->service_request_number);
});

it('searches the assigned to column by full name, including a quoted phrase', function (string $search): void {
    $matchingRequest = ServiceRequest::factory()->create();
    $otherRequest = ServiceRequest::factory()->create();

    foreach ([[$matchingRequest, 'Avery', 'Smith'], [$otherRequest, 'Jordan', 'Lee']] as [$serviceRequest, $firstName, $lastName]) {
        $assignee = User::factory()->create(['first_name' => $firstName, 'last_name' => $lastName]);

        $serviceRequest->priority->type->managerUsers()->attach($assignee);

        ServiceRequestAssignment::factory()->active()->create([
            'service_request_id' => $serviceRequest->getKey(),
            'user_id' => $assignee->getKey(),
        ]);
    }

    $matching = ServiceRequestFeedback::factory()->state(['service_request_id' => $matchingRequest->getKey()])->create();
    $other = ServiceRequestFeedback::factory()->state(['service_request_id' => $otherRequest->getKey()])->create();

    Livewire::test(ServiceRequestFeedbackTable::class, [
        'cacheTag' => 'report-service-request-feedback-assigned-to-search',
        'pageFilters' => [],
    ])
        ->searchTable($search)
        ->assertCountTableRecords(1)
        ->assertCanSeeTableRecords([$matching])
        ->assertCanNotSeeTableRecords([$other]);
})->with([
    'first name' => 'Avery',
    'last name' => 'Smith',
    'full name' => 'Avery Smith',
    'quoted full name' => '"Avery Smith"',
]);
