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

use AidingApp\ServiceManagement\Enums\SystemChangeRequestClassification;
use AidingApp\ServiceManagement\Filament\Resources\ChangeRequests\Pages\EditChangeRequest;
use AidingApp\ServiceManagement\Models\ChangeRequest;
use AidingApp\ServiceManagement\Models\ChangeRequestStatus;
use AidingApp\ServiceManagement\Models\ChangeRequestType;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

use function Tests\asSuperAdmin;

test('EditChangeRequest end_time field is disabled', function (): void {
    asSuperAdmin();

    $changeRequestStatus = ChangeRequestStatus::factory()->create([
        'classification' => SystemChangeRequestClassification::New,
    ]);

    $changeRequest = ChangeRequest::factory()->create([
        'change_request_status_id' => $changeRequestStatus->getKey(),
        'change_request_type_id' => ChangeRequestType::factory()->create()->getKey(),
    ]);

    Livewire::test(EditChangeRequest::class, ['record' => $changeRequest->getRouteKey()])
        ->assertSuccessful()
        ->assertFormFieldIsDisabled('end_time');
});

test('EditChangeRequest recalculates end_time from start_time and duration and saves successfully', function (): void {
    asSuperAdmin();

    $changeRequestStatus = ChangeRequestStatus::factory()->create([
        'classification' => SystemChangeRequestClassification::New,
    ]);

    $changeRequest = ChangeRequest::factory()->create([
        'change_request_status_id' => $changeRequestStatus->getKey(),
        'change_request_type_id' => ChangeRequestType::factory()->create()->getKey(),
    ]);

    $startTime = '2026-08-20 11:05:00';
    $duration = 3;
    $expectedEndTime = CarbonImmutable::parse($startTime)->addMinutes($duration)->toDateTimeString();

    Livewire::test(EditChangeRequest::class, ['record' => $changeRequest->getRouteKey()])
        ->fillForm([
            'start_time' => $startTime,
        ])
        ->fillForm([
            'duration' => $duration,
        ])
        ->assertFormSet([
            'end_time' => $expectedEndTime,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $changeRequest->refresh();

    expect($changeRequest->start_time->toDateTimeString())->toEqual($startTime)
        ->and($changeRequest->end_time->toDateTimeString())->toEqual($expectedEndTime);
});

test('EditChangeRequest hydrates duration from existing start_time and end_time', function (): void {
    asSuperAdmin();

    $changeRequestStatus = ChangeRequestStatus::factory()->create([
        'classification' => SystemChangeRequestClassification::New,
    ]);

    $startTime = CarbonImmutable::parse('2026-08-14 20:23:28');
    $endTime = CarbonImmutable::parse('2026-08-14 20:48:28');

    $changeRequest = ChangeRequest::factory()->create([
        'change_request_status_id' => $changeRequestStatus->getKey(),
        'change_request_type_id' => ChangeRequestType::factory()->create()->getKey(),
        'start_time' => $startTime,
        'end_time' => $endTime,
    ]);

    Livewire::test(EditChangeRequest::class, ['record' => $changeRequest->getRouteKey()])
        ->assertSuccessful()
        ->assertFormSet([
            'duration' => 25,
        ]);
});

test('EditChangeRequest saves with its own type and status when other types and statuses exist', function (SystemChangeRequestClassification $classification): void {
    asSuperAdmin();

    ChangeRequestType::factory()->create();
    ChangeRequestStatus::factory()->create();

    $changeRequest = ChangeRequest::factory()->create([
        'change_request_status_id' => ChangeRequestStatus::factory()->create([
            'classification' => $classification,
        ])->getKey(),
        'change_request_type_id' => ChangeRequestType::factory()->create()->getKey(),
    ]);

    Livewire::test(EditChangeRequest::class, ['record' => $changeRequest->getRouteKey()])
        ->call('save')
        ->assertHasNoFormErrors();
})->with([
    'new' => SystemChangeRequestClassification::New,
    'completed' => SystemChangeRequestClassification::Completed,
]);
