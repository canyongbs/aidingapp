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
use AidingApp\Report\Livewire\RequestDetailMediaTable;
use AidingApp\Report\Models\ReportUserAccess;
use AidingApp\ServiceManagement\Models\ServiceRequest;
use AidingApp\ServiceManagement\Models\ServiceRequestUpdate;
use App\Models\User;
use App\Settings\LicenseSettings;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Tests\asSuperAdmin;

beforeEach(function (): void {
    Storage::fake('s3');

    $settings = app(LicenseSettings::class);
    $settings->data->addons->serviceManagement = true;
    $settings->save();
});

it('lists request and update files without any service request permissions', function (): void {
    $user = User::factory()->create(['timezone' => 'UTC']);
    ReportUserAccess::factory()->create([
        'report_key' => ReportAccessKey::RequestDetail->value,
        'user_id' => $user->getKey(),
    ]);

    actingAs($user);

    $serviceRequest = ServiceRequest::factory()->create();
    $requestMedia = $serviceRequest
        ->addMedia(UploadedFile::fake()->image('request.png'))
        ->toMediaCollection('uploads');
    $updateMedia = ServiceRequestUpdate::factory()
        ->for($serviceRequest, 'serviceRequest')
        ->create()
        ->addMedia(UploadedFile::fake()->image('update.png'))
        ->toMediaCollection('uploads');

    Livewire::test(RequestDetailMediaTable::class, ['record' => $serviceRequest, 'collectionName' => 'uploads'])
        ->assertCanSeeTableRecords([$requestMedia, $updateMedia]);
});

it('hides the upload and delete actions even from a super admin', function (): void {
    asSuperAdmin();

    $serviceRequest = ServiceRequest::factory()->create();
    $media = $serviceRequest
        ->addMedia(UploadedFile::fake()->image('request.png'))
        ->toMediaCollection('uploads');

    Livewire::test(RequestDetailMediaTable::class, ['record' => $serviceRequest, 'collectionName' => 'uploads'])
        ->assertActionHidden(TestAction::make('uploadFile')->table())
        ->assertActionHidden(TestAction::make('delete')->table($media));
});

describe('authorization', function (): void {
    it('denies access without report access', function (): void {
        actingAs(User::factory()->create(['timezone' => 'UTC']));

        Livewire::test(RequestDetailMediaTable::class, [
            'record' => ServiceRequest::factory()->create(),
            'collectionName' => 'uploads',
        ])->assertForbidden();
    });
});
