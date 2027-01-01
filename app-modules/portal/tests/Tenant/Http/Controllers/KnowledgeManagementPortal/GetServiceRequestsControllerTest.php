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
use AidingApp\Portal\Settings\PortalSettings;
use AidingApp\ServiceManagement\Enums\SystemServiceRequestClassification;
use AidingApp\ServiceManagement\Models\ServiceRequest;
use AidingApp\ServiceManagement\Models\ServiceRequestForm;
use AidingApp\ServiceManagement\Models\ServiceRequestFormSubmission;
use AidingApp\ServiceManagement\Models\ServiceRequestPriority;
use AidingApp\ServiceManagement\Models\ServiceRequestStatus;
use AidingApp\ServiceManagement\Models\ServiceRequestType;
use AidingApp\ServiceManagement\Models\ServiceRequestUpdate;
use App\Settings\LicenseSettings;
use Illuminate\Support\Carbon;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Tests\asSuperAdmin;

beforeEach(function (): void {
    $portalSettings = app(PortalSettings::class);
    $portalSettings->knowledge_management_portal_enabled = true;
    $portalSettings->knowledge_management_portal_service_management = true;
    $portalSettings->save();

    $licenseSettings = app(LicenseSettings::class);
    $licenseSettings->data->addons->serviceManagement = true;
    $licenseSettings->save();

    asSuperAdmin();
});

it('displays the service request data', function (): void {
    $contact = Contact::factory()->create();
    $serviceRequest = ServiceRequest::factory(['respondent_id' => $contact->getKey()])->create();

    actingAs($contact, 'contact');

    getJson(route('api.portal.service-request.show', ['serviceRequest' => $serviceRequest->getKey()]))
        ->assertOk()
        ->assertJsonPath('serviceRequestDetails.id', $serviceRequest->getKey())
        ->assertJsonPath('serviceRequestDetails.serviceRequestNumber', $serviceRequest->service_request_number);
});

describe('listing', function (): void {
    it('displays the listed service request data', function (): void {
        $contact = Contact::factory()->create();

        actingAs($contact, 'contact');

        $status = ServiceRequestStatus::factory()->waiting()->create(['name' => 'Pending for Customer']);
        $type = ServiceRequestType::factory()->create(['name' => 'Network Support', 'icon' => 'heroicon-o-wifi']);

        $serviceRequest = ServiceRequest::factory()
            ->for($contact, 'respondent')
            ->for($status, 'status')
            ->for(ServiceRequestPriority::factory()->for($type, 'type'), 'priority')
            ->create(['title' => 'Campus Wi-Fi keeps disconnecting']);

        $response = getJson(route('api.portal.service-request.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $serviceRequest->getKey())
            ->assertJsonPath('data.0.number', $serviceRequest->service_request_number)
            ->assertJsonPath('data.0.title', 'Campus Wi-Fi keeps disconnecting')
            ->assertJsonPath('data.0.type_name', 'Network Support')
            ->assertJsonPath('data.0.status', ['name' => 'Pending for Customer', 'classification' => 'waiting']);

        expect($response->json('data.0.icon'))->toStartWith('<svg');
    });

    it('still displays a status, priority and type that have been deleted', function (): void {
        $contact = Contact::factory()->create();

        actingAs($contact, 'contact');

        $status = ServiceRequestStatus::factory()->closed()->create();
        $type = ServiceRequestType::factory()->create();
        $priority = ServiceRequestPriority::factory()->for($type, 'type')->create();

        ServiceRequest::factory()
            ->for($contact, 'respondent')
            ->for($status, 'status')
            ->for($priority, 'priority')
            ->create();

        $status->deleteQuietly();
        $priority->deleteQuietly();
        $type->deleteQuietly();

        getJson(route('api.portal.service-request.index'))
            ->assertOk()
            ->assertJsonPath('data.0.type_name', $type->name)
            ->assertJsonPath('data.0.status.classification', 'closed')
            ->assertJsonPath('counts', ['all' => 1, 'open' => 0, 'closed' => 1]);
    });

    it('lists the requests in each tab', function (?string $tab, array $classifications): void {
        $contact = Contact::factory()->create();

        actingAs($contact, 'contact');

        $serviceRequests = collect(SystemServiceRequestClassification::cases())
            ->mapWithKeys(fn (SystemServiceRequestClassification $classification): array => [
                $classification->value => ServiceRequest::factory()
                    ->for($contact, 'respondent')
                    ->for(ServiceRequestStatus::factory()->state(['classification' => $classification]), 'status')
                    ->create()
                    ->getKey(),
            ]);

        $ids = getJson(route('api.portal.service-request.index', array_filter(['tab' => $tab])))
            ->assertOk()
            ->collect('data')
            ->pluck('id');

        expect($ids->all())->toEqualCanonicalizing($serviceRequests->only($classifications)->values()->all());
    })->with([
        'no tab' => [null, ['open', 'in_progress', 'waiting', 'custom', 'closed']],
        'all' => ['all', ['open', 'in_progress', 'waiting', 'custom', 'closed']],
        'open' => ['open', ['open', 'in_progress', 'waiting', 'custom']],
        'closed' => ['closed', ['closed']],
    ]);

    it('returns the tab and needs reply counts regardless of the tab and search', function (): void {
        $contact = Contact::factory()->create();

        actingAs($contact, 'contact');

        ServiceRequest::factory()->count(2)->for($contact, 'respondent')->for(ServiceRequestStatus::factory()->waiting(), 'status')->create();
        ServiceRequest::factory()->for($contact, 'respondent')->for(ServiceRequestStatus::factory()->inProgress(), 'status')->create();
        ServiceRequest::factory()->for($contact, 'respondent')->for(ServiceRequestStatus::factory()->closed(), 'status')->create();

        getJson(route('api.portal.service-request.index', ['tab' => 'closed', 'search' => 'no request matches this']))
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('counts', ['all' => 4, 'open' => 3, 'closed' => 1])
            ->assertJsonPath('needs_reply_count', 2);
    });

    it('resolves the last updated date from what the contact can see', function (Closure $arrange, string $expected): void {
        $contact = Contact::factory()->create();

        actingAs($contact, 'contact');

        $serviceRequest = ServiceRequest::factory()->for($contact, 'respondent')->create();

        $serviceRequest->forceFill([
            'created_at' => Carbon::parse('2026-09-14 07:00:00', 'UTC'),
            'status_updated_at' => null,
        ])->saveQuietly();

        $arrange($serviceRequest);

        getJson(route('api.portal.service-request.index'))
            ->assertOk()
            ->assertJsonPath('data.0.last_updated_at', $expected);
    })->with([
        'date opened' => [fn (ServiceRequest $serviceRequest): null => null, '2026-09-14T07:00:00+00:00'],
        'newest public update' => [function (ServiceRequest $serviceRequest): void {
            ServiceRequestUpdate::factory()->for($serviceRequest, 'serviceRequest')->create(['internal' => false, 'created_at' => '2026-09-14 08:00:00']);
            ServiceRequestUpdate::factory()->for($serviceRequest, 'serviceRequest')->create(['internal' => false, 'created_at' => '2026-09-14 09:00:00']);
        }, '2026-09-14T09:00:00+00:00'],
        'status change' => [function (ServiceRequest $serviceRequest): void {
            ServiceRequestUpdate::factory()->for($serviceRequest, 'serviceRequest')->create(['internal' => false, 'created_at' => '2026-09-14 08:00:00']);
            $serviceRequest->forceFill(['status_updated_at' => '2026-09-14 10:00:00'])->saveQuietly();
        }, '2026-09-14T10:00:00+00:00'],
        'internal update ignored' => [function (ServiceRequest $serviceRequest): void {
            ServiceRequestUpdate::factory()->for($serviceRequest, 'serviceRequest')->create(['internal' => true, 'created_at' => '2026-09-14 08:00:00']);
        }, '2026-09-14T07:00:00+00:00'],
        'deleted update ignored' => [function (ServiceRequest $serviceRequest): void {
            ServiceRequestUpdate::factory()->for($serviceRequest, 'serviceRequest')->create(['internal' => false, 'created_at' => '2026-09-14 08:00:00'])->delete();
        }, '2026-09-14T07:00:00+00:00'],
    ]);

    it('sorts by the most recently updated request', function (): void {
        $contact = Contact::factory()->create();

        actingAs($contact, 'contact');

        $serviceRequests = ServiceRequest::factory()->count(3)->for($contact, 'respondent')->create();

        $serviceRequests->each(fn (ServiceRequest $serviceRequest, int $index) => $serviceRequest->forceFill([
            'created_at' => Carbon::parse('2026-09-14 07:00:00', 'UTC')->addMinutes($index),
            'status_updated_at' => null,
        ])->saveQuietly());

        ServiceRequestUpdate::factory()->for($serviceRequests[0], 'serviceRequest')->create(['internal' => false, 'created_at' => '2026-09-14 09:00:00']);

        $ids = getJson(route('api.portal.service-request.index'))->assertOk()->collect('data')->pluck('id');

        expect($ids->all())->toBe([
            $serviceRequests[0]->getKey(),
            $serviceRequests[2]->getKey(),
            $serviceRequests[1]->getKey(),
        ]);
    });

    it('can search by subject or number', function (string $search): void {
        $contact = Contact::factory()->create();

        actingAs($contact, 'contact');

        $matchingServiceRequest = ServiceRequest::factory()
            ->for($contact, 'respondent')
            ->create(['title' => 'Campus Wi-Fi drops 100% of calls', 'service_request_number' => 'NR7K4W3P9X2B6']);

        ServiceRequest::factory()
            ->for($contact, 'respondent')
            ->create(['title' => 'Replacement student ID card', 'service_request_number' => 'M5TX9C2L7W4JF']);

        getJson(route('api.portal.service-request.index', ['search' => $search]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $matchingServiceRequest->getKey());
    })->with([
        'subject' => 'campus WI-FI',
        'number' => 'nr7k4w',
        'number with a leading hash' => '#NR7K4W3P9X2B6',
        'literal wildcard' => '100%',
    ]);

    it('searches the subject that is displayed', function (): void {
        $contact = Contact::factory()->create();

        actingAs($contact, 'contact');

        $submission = new ServiceRequestFormSubmission(['description' => 'Printer jam']);
        $submission->submissible()->associate(ServiceRequestForm::factory()->create());
        $submission->save();

        $serviceRequest = ServiceRequest::factory()
            ->for($contact, 'respondent')
            ->for($submission, 'serviceRequestFormSubmission')
            ->create(['title' => 'Hidden title']);

        getJson(route('api.portal.service-request.index', ['search' => 'printer']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $serviceRequest->getKey())
            ->assertJsonPath('data.0.title', 'Printer jam');

        getJson(route('api.portal.service-request.index', ['search' => 'hidden']))
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $submission->delete();

        getJson(route('api.portal.service-request.index', ['search' => 'hidden']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Hidden title');
    });

    it('does not match every request when searching for only a hash', function (): void {
        $contact = Contact::factory()->create();

        actingAs($contact, 'contact');

        ServiceRequest::factory()->for($contact, 'respondent')->create(['title' => 'Campus Wi-Fi']);

        getJson(route('api.portal.service-request.index', ['search' => '#']))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    });

    it('paginates the requests', function (): void {
        $contact = Contact::factory()->create();

        actingAs($contact, 'contact');

        ServiceRequest::factory()->count(12)->for($contact, 'respondent')->create();

        getJson(route('api.portal.service-request.index', ['page' => 2]))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta', [
                'current_page' => 2,
                'last_page' => 2,
                'from' => 11,
                'to' => 12,
                'total' => 12,
                'per_page' => 10,
            ]);
    });

    it('validates the inputs', function (array $parameters, string $error): void {
        actingAs(Contact::factory()->create(), 'contact');

        getJson(route('api.portal.service-request.index', $parameters))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$error]);
    })->with([
        'tab enum' => [['tab' => 'archived'], 'tab'],
        'search max' => [['search' => str_repeat('a', 256)], 'search'],
    ]);
});

describe('authorization', function (): void {
    it('does not list or count another contact\'s service requests', function (): void {
        ServiceRequest::factory()
            ->for(Contact::factory(), 'respondent')
            ->for(ServiceRequestStatus::factory()->waiting(), 'status')
            ->create();

        actingAs(Contact::factory()->create(), 'contact');

        getJson(route('api.portal.service-request.index'))
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('counts', ['all' => 0, 'open' => 0, 'closed' => 0])
            ->assertJsonPath('needs_reply_count', 0);
    });

    it('does not show another contact\'s service request', function (): void {
        $serviceRequest = ServiceRequest::factory(['respondent_id' => Contact::factory()->create()->getKey()])->create();

        actingAs(Contact::factory()->create(), 'contact');

        getJson(route('api.portal.service-request.show', ['serviceRequest' => $serviceRequest->getKey()]))
            ->assertNotFound();
    });

    it('denies access to guests', function (): void {
        $serviceRequest = ServiceRequest::factory()->create();

        auth()->logout();

        getJson(route('api.portal.service-request.show', ['serviceRequest' => $serviceRequest->getKey()]))
            ->assertUnauthorized();
    });
});
