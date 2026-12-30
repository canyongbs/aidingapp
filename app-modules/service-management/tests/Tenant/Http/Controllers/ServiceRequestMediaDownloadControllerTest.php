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

use AidingApp\Contact\Models\Contact;
use AidingApp\Report\Enums\ReportAccessKey;
use AidingApp\Report\Models\ReportUserAccess;
use AidingApp\ServiceManagement\Models\ServiceRequest;
use AidingApp\ServiceManagement\Models\ServiceRequestUpdate;
use App\Models\User;
use App\Settings\LicenseSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Tests\asSuperAdmin;

beforeEach(function (): void {
    Storage::fake('s3');
});

test('an authenticated user with permission can download service request update media', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('service_request.view-any');
    $user->givePermissionTo('service_request.*.view');

    $serviceRequestUpdate = ServiceRequestUpdate::factory()->create();
    $serviceRequestUpdate->serviceRequest->priority->type->managerUsers()->attach($user);
    $serviceRequestUpdate
        ->addMedia(UploadedFile::fake()->image('test-file.png'))
        ->toMediaCollection('uploads');

    $media = $serviceRequestUpdate->getFirstMedia('uploads');

    actingAs($user)
        ->get(route('service-request.media.download', ['media' => $media->getKey()]))
        ->assertRedirect();
});

test('a manager who is also signed in to the portal as a contact can download service request media', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('service_request.view-any');
    $user->givePermissionTo('service_request.*.view');

    $serviceRequest = ServiceRequest::factory()->create();
    $serviceRequest->priority->type->managerUsers()->attach($user);
    $serviceRequest
        ->addMedia(UploadedFile::fake()->image('test-file.png'))
        ->toMediaCollection('uploads');

    $media = $serviceRequest->getFirstMedia('uploads');

    $contact = Contact::factory()->create(['user_id' => $user->getKey()]);

    expect($serviceRequest->respondent()->is($contact))->toBeFalse();

    actingAs($contact, 'contact')
        ->actingAs($user, 'web')
        ->get(route('service-request.media.download', ['media' => $media->getKey()]))
        ->assertRedirect();
});

test('an authenticated user with permission who neither manages nor audits the request type cannot download service request update media', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('service_request.view-any');
    $user->givePermissionTo('service_request.*.view');

    $serviceRequestUpdate = ServiceRequestUpdate::factory()->create();
    $serviceRequestUpdate
        ->addMedia(UploadedFile::fake()->image('test-file.png'))
        ->toMediaCollection('uploads');

    $media = $serviceRequestUpdate->getFirstMedia('uploads');

    actingAs($user)
        ->get(route('service-request.media.download', ['media' => $media->getKey()]))
        ->assertForbidden();
});

test('an authenticated user without permission cannot download service request update media', function (): void {
    $user = User::factory()->create();

    $serviceRequestUpdate = ServiceRequestUpdate::factory()->create();
    $serviceRequestUpdate
        ->addMedia(UploadedFile::fake()->image('test-file.png'))
        ->toMediaCollection('uploads');

    $media = $serviceRequestUpdate->getFirstMedia('uploads');

    actingAs($user)
        ->get(route('service-request.media.download', ['media' => $media->getKey()]))
        ->assertForbidden();
});

test('an unauthenticated user cannot download service request media', function (): void {
    $serviceRequestUpdate = ServiceRequestUpdate::factory()->create();
    $serviceRequestUpdate
        ->addMedia(UploadedFile::fake()->image('test-file.png'))
        ->toMediaCollection('uploads');

    $media = $serviceRequestUpdate->getFirstMedia('uploads');

    get(route('service-request.media.download', ['media' => $media->getKey()]))
        ->assertRedirect();
});

test('a super admin can download service request update media', function (): void {
    $serviceRequestUpdate = ServiceRequestUpdate::factory()->create();
    $serviceRequestUpdate
        ->addMedia(UploadedFile::fake()->image('document.png'))
        ->toMediaCollection('uploads');

    $media = $serviceRequestUpdate->getFirstMedia('uploads');

    asSuperAdmin()
        ->get(route('service-request.media.download', ['media' => $media->getKey()]))
        ->assertRedirect();
});

test('an authenticated user with permission can download service request media', function (): void {
    $serviceRequest = ServiceRequest::factory()->create();
    $serviceRequest
        ->addMedia(UploadedFile::fake()->image('test-file.png'))
        ->toMediaCollection('uploads');

    $media = $serviceRequest->getFirstMedia('uploads');

    asSuperAdmin()
        ->get(route('service-request.media.download', ['media' => $media->getKey()]))
        ->assertRedirect();
});

test('an authenticated user without permission cannot download service request media', function (): void {
    $user = User::factory()->create();

    $serviceRequest = ServiceRequest::factory()->create();
    $serviceRequest
        ->addMedia(UploadedFile::fake()->image('test-file.png'))
        ->toMediaCollection('uploads');

    $media = $serviceRequest->getFirstMedia('uploads');

    actingAs($user)
        ->get(route('service-request.media.download', ['media' => $media->getKey()]))
        ->assertForbidden();
});

test('the download redirect url contains a temporary url', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('service_request.view-any');
    $user->givePermissionTo('service_request.*.view');

    $serviceRequestUpdate = ServiceRequestUpdate::factory()->create();
    $serviceRequestUpdate->serviceRequest->priority->type->managerUsers()->attach($user);
    $serviceRequestUpdate
        ->addMedia(UploadedFile::fake()->image('test-file.png'))
        ->toMediaCollection('uploads');

    $media = $serviceRequestUpdate->getFirstMedia('uploads');

    $response = actingAs($user)
        ->get(route('service-request.media.download', ['media' => $media->getKey()]));

    $response->assertRedirect();
    $redirectUrl = $response->headers->get('Location');
    expect($redirectUrl)->toContain($media->file_name);
});

test('a user cannot download media that does not belong to a service request or service request update', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('service_request.view-any');
    $user->givePermissionTo('service_request.*.view');

    // Create media on a different model type by using a ServiceRequestUpdate,
    // then manually changing the model_type to simulate an unrecognized model
    $serviceRequestUpdate = ServiceRequestUpdate::factory()->create();
    $serviceRequestUpdate
        ->addMedia(UploadedFile::fake()->image('test-file.png'))
        ->toMediaCollection('uploads');

    $media = $serviceRequestUpdate->getFirstMedia('uploads');
    $media->update(['model_type' => 'unknown_model_type']);

    actingAs($user)
        ->get(route('service-request.media.download', ['media' => $media->getKey()]))
        ->assertForbidden();
});

test('a user with only Request Detail report access can download', function (Closure $createModel): void {
    $settings = app(LicenseSettings::class);
    $settings->data->addons->serviceManagement = true;
    $settings->save();

    $user = User::factory()->create();

    $media = $createModel()
        ->addMedia(UploadedFile::fake()->image('test-file.png'))
        ->toMediaCollection('uploads');

    actingAs($user)
        ->get(route('service-request.media.download', ['media' => $media->getKey()]))
        ->assertForbidden();

    ReportUserAccess::factory()->create([
        'report_key' => ReportAccessKey::RequestDetail->value,
        'user_id' => $user->getKey(),
    ]);

    actingAs($user)
        ->get(route('service-request.media.download', ['media' => $media->getKey()]))
        ->assertRedirect();
})->with([
    'service request media' => fn (): ServiceRequest => ServiceRequest::factory()->create(),
    'internal update media' => fn (): ServiceRequestUpdate => ServiceRequestUpdate::factory()->create(['internal' => true]),
]);

test('Request Detail report access does not allow downloading media of a draft service request', function (): void {
    $settings = app(LicenseSettings::class);
    $settings->data->addons->serviceManagement = true;
    $settings->save();

    $user = User::factory()->create();
    ReportUserAccess::factory()->create([
        'report_key' => ReportAccessKey::RequestDetail->value,
        'user_id' => $user->getKey(),
    ]);

    $media = ServiceRequest::factory()
        ->create(['is_draft' => true])
        ->addMedia(UploadedFile::fake()->image('test-file.png'))
        ->toMediaCollection('uploads');

    actingAs($user)
        ->get(route('service-request.media.download', ['media' => $media->getKey()]))
        ->assertForbidden();
});
