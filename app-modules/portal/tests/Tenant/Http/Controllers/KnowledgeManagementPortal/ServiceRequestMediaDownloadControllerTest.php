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

use AidingApp\Contact\Models\Contact;
use AidingApp\Portal\Settings\PortalSettings;
use AidingApp\ServiceManagement\Models\ServiceRequest;
use AidingApp\ServiceManagement\Models\ServiceRequestUpdate;
use App\Settings\LicenseSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Tests\asSuperAdmin;

beforeEach(function (): void {
    Storage::fake('s3');

    $portalSettings = app(PortalSettings::class);
    $portalSettings->knowledge_management_portal_enabled = true;
    $portalSettings->knowledge_management_portal_service_management = true;
    $portalSettings->save();

    $settings = app(LicenseSettings::class);
    $settings->data->addons->serviceManagement = true;
    $settings->save();
});

test('an authenticated contact can download media from their own service request update', function (): void {
    asSuperAdmin();

    $contact = Contact::factory()->create();
    $contact->createToken('knowledge-management-portal-access-token');

    $serviceRequest = ServiceRequest::factory(['respondent_id' => $contact->getKey()])->create();
    $serviceRequestUpdate = ServiceRequestUpdate::factory(['service_request_id' => $serviceRequest->getKey(), 'internal' => false])->create();
    $serviceRequestUpdate
        ->addMedia(UploadedFile::fake()->image('test-file.png'))
        ->toMediaCollection('uploads');

    $media = $serviceRequestUpdate->getFirstMedia('uploads');

    actingAs($contact, 'contact')
        ->get(route('api.portal.service-request.media.download', ['media' => $media->getKey()]))
        ->assertRedirect();
});

test('an authenticated contact cannot download media from an internal update on their own service request', function (): void {
    $contact = Contact::factory()->create();

    $serviceRequest = ServiceRequest::factory(['respondent_id' => $contact->getKey()])->create();
    $serviceRequestUpdate = ServiceRequestUpdate::factory(['service_request_id' => $serviceRequest->getKey(), 'internal' => true])->create();
    $serviceRequestUpdate
        ->addMedia(UploadedFile::fake()->image('test-file.png'))
        ->toMediaCollection('uploads');

    $media = $serviceRequestUpdate->getFirstMedia('uploads');

    actingAs($contact, 'contact')
        ->get(route('api.portal.service-request.media.download', ['media' => $media->getKey()]))
        ->assertForbidden();
});

test('an authenticated contact cannot download media from another contacts service request update', function (): void {
    asSuperAdmin();

    $contact = Contact::factory()->create();
    $contact->createToken('knowledge-management-portal-access-token');

    $otherContact = Contact::factory()->create();
    $serviceRequest = ServiceRequest::factory(['respondent_id' => $otherContact->getKey()])->create();
    $serviceRequestUpdate = ServiceRequestUpdate::factory(['service_request_id' => $serviceRequest->getKey()])->create();
    $serviceRequestUpdate
        ->addMedia(UploadedFile::fake()->image('test-file.png'))
        ->toMediaCollection('uploads');

    $media = $serviceRequestUpdate->getFirstMedia('uploads');

    actingAs($contact, 'contact')
        ->get(route('api.portal.service-request.media.download', ['media' => $media->getKey()]))
        ->assertForbidden();
});

test('an unauthenticated user cannot download media from the portal endpoint', function (): void {
    $serviceRequestUpdate = ServiceRequestUpdate::factory()->create();
    $serviceRequestUpdate
        ->addMedia(UploadedFile::fake()->image('test-file.png'))
        ->toMediaCollection('uploads');

    $media = $serviceRequestUpdate->getFirstMedia('uploads');

    get(route('api.portal.service-request.media.download', ['media' => $media->getKey()]))
        ->assertForbidden();
});

test('a staff user who is not signed in to the portal cannot download media from the portal endpoint', function (): void {
    $serviceRequest = ServiceRequest::factory()->create();
    $serviceRequest
        ->addMedia(UploadedFile::fake()->image('image.png'))
        ->toMediaCollection('uploads');

    $media = $serviceRequest->getFirstMedia('uploads');

    asSuperAdmin()
        ->get(route('api.portal.service-request.media.download', ['media' => $media->getKey()]))
        ->assertForbidden();
});

test('an authenticated contact can download media from their own service request', function (): void {
    asSuperAdmin();

    $contact = Contact::factory()->create();
    $contact->createToken('knowledge-management-portal-access-token');

    $serviceRequest = ServiceRequest::factory(['respondent_id' => $contact->getKey()])->create();
    $serviceRequest
        ->addMedia(UploadedFile::fake()->image('image.png'))
        ->toMediaCollection('uploads');

    $media = $serviceRequest->getFirstMedia('uploads');

    actingAs($contact, 'contact')
        ->get(route('api.portal.service-request.media.download', ['media' => $media->getKey()]))
        ->assertRedirect();
});

test('an authenticated contact cannot download media from another contacts service request', function (): void {
    asSuperAdmin();

    $contact = Contact::factory()->create();
    $contact->createToken('knowledge-management-portal-access-token');

    $otherContact = Contact::factory()->create();
    $serviceRequest = ServiceRequest::factory(['respondent_id' => $otherContact->getKey()])->create();
    $serviceRequest
        ->addMedia(UploadedFile::fake()->image('image.png'))
        ->toMediaCollection('uploads');

    $media = $serviceRequest->getFirstMedia('uploads');

    actingAs($contact, 'contact')
        ->get(route('api.portal.service-request.media.download', ['media' => $media->getKey()]))
        ->assertForbidden();
});

test('the portal download redirect url contains a temporary url', function (): void {
    asSuperAdmin();

    $contact = Contact::factory()->create();
    $contact->createToken('knowledge-management-portal-access-token');

    $serviceRequest = ServiceRequest::factory(['respondent_id' => $contact->getKey()])->create();
    $serviceRequestUpdate = ServiceRequestUpdate::factory(['service_request_id' => $serviceRequest->getKey(), 'internal' => false])->create();
    $serviceRequestUpdate
        ->addMedia(UploadedFile::fake()->image('test-file.png'))
        ->toMediaCollection('uploads');

    $media = $serviceRequestUpdate->getFirstMedia('uploads');

    $response = actingAs($contact, 'contact')
        ->get(route('api.portal.service-request.media.download', ['media' => $media->getKey()]));

    $response->assertRedirect();
    $redirectUrl = $response->headers->get('Location');
    expect($redirectUrl)->toContain($media->file_name);
});
