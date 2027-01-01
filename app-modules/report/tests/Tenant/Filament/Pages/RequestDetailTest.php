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

use AidingApp\Contact\Filament\Resources\ContactResource;
use AidingApp\Contact\Models\Contact;
use AidingApp\Department\Models\Department;
use AidingApp\Form\Filament\Blocks\PasswordFormFieldBlock;
use AidingApp\Group\Models\Group;
use AidingApp\Report\Enums\ReportAccessKey;
use AidingApp\Report\Filament\Pages\RequestDetail;
use AidingApp\Report\Livewire\RequestDetailMediaTable;
use AidingApp\Report\Models\ReportDepartmentAccess;
use AidingApp\Report\Models\ReportGroupAccess;
use AidingApp\Report\Models\ReportUserAccess;
use AidingApp\ServiceManagement\Filament\Resources\ServiceRequestUpdates\ServiceRequestUpdateResource;
use AidingApp\ServiceManagement\Models\Secret;
use AidingApp\ServiceManagement\Models\ServiceRequest;
use AidingApp\ServiceManagement\Models\ServiceRequestForm;
use AidingApp\ServiceManagement\Models\ServiceRequestFormField;
use AidingApp\ServiceManagement\Models\ServiceRequestFormSubmission;
use AidingApp\ServiceManagement\Models\ServiceRequestUpdate;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Settings\LicenseSettings;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Tests\asSuperAdmin;
use function Tests\htmlText;

beforeEach(function (): void {
    Storage::fake('s3');

    $settings = app(LicenseSettings::class);
    $settings->data->addons->serviceManagement = true;
    $settings->save();
});

$createReportUser = function (): User {
    $user = User::factory()->create(['timezone' => 'UTC']);

    ReportUserAccess::factory()->create([
        'report_key' => ReportAccessKey::RequestDetail->value,
        'user_id' => $user->getKey(),
    ]);

    return $user;
};

$sectionHeadings = fn (Testable $component): string => htmlText($component->html(), '//*[contains(@class, "fi-section-header-heading")]');

$sectionContent = fn (Testable $component, string $heading): string => htmlText(
    $component->html(),
    "//section[header//*[contains(@class, 'fi-section-header-heading') and normalize-space()='{$heading}']]//*[contains(@class, 'fi-section-content')]",
);

$emptyStateHeading = fn (Testable $component): string => htmlText($component->html(), '//*[contains(@class, "fi-empty-state-heading")]');

it('can render the request detail page with a service request number in the URL', function () use ($createReportUser): void {
    actingAs($createReportUser());

    $serviceRequest = ServiceRequest::factory()->create(['title' => 'Printer is on fire']);

    get(RequestDetail::getUrl(['number' => $serviceRequest->service_request_number]))
        ->assertSuccessful()
        ->assertSeeLivewire(RequestDetailMediaTable::class);
});

it('displays the service request data without any service request permissions', function () use ($createReportUser, $sectionHeadings, $sectionContent): void {
    actingAs($createReportUser());

    $serviceRequest = ServiceRequest::factory()->create([
        'title' => 'Printer is on fire',
        'close_details' => 'Smoke is coming out of the tray.',
    ]);

    $component = Livewire::withQueryParams(['number' => $serviceRequest->service_request_number])
        ->test(RequestDetail::class)
        ->assertSeeLivewire(RequestDetailMediaTable::class);

    expect($sectionHeadings($component))
        ->toContain("Service Request: {$serviceRequest->service_request_number}", 'Title', 'Description', 'Uploaded Files', 'Updates');
    expect($sectionHeadings($component))->not->toContain('Form Details');
    expect(htmlText($component->html(), '//*[contains(@class, "fi-in-entry")][.//*[normalize-space()="Customer Contact"]]'))
        ->toContain($serviceRequest->respondent->full_name)
        ->and($sectionContent($component, 'Title'))->toContain('Printer is on fire')
        ->and($sectionContent($component, 'Description'))->toContain('Smoke is coming out of the tray.');
});

it('finds an entered number regardless of case and surrounding whitespace', function () use ($createReportUser, $sectionContent, $emptyStateHeading): void {
    actingAs($createReportUser());

    $serviceRequest = ServiceRequest::factory()->create(['title' => 'Printer is on fire']);

    $component = Livewire::test(RequestDetail::class)
        ->assertDontSeeLivewire(RequestDetailMediaTable::class);

    expect($emptyStateHeading($component))->toBe('');

    $component
        ->set('serviceRequestNumber', '  ' . Str::lower($serviceRequest->service_request_number) . '  ')
        ->call('search');

    expect($sectionContent($component, 'Title'))->toContain('Printer is on fire');
});

it('replaces the details when a different number is entered', function () use ($createReportUser, $sectionContent, $emptyStateHeading): void {
    actingAs($createReportUser());

    $firstServiceRequest = ServiceRequest::factory()->create(['title' => 'Printer is on fire']);
    $secondServiceRequest = ServiceRequest::factory()->create(['title' => 'Monitor will not wake']);

    $component = Livewire::test(RequestDetail::class)
        ->set('serviceRequestNumber', $firstServiceRequest->service_request_number);

    expect($sectionContent($component, 'Title'))->toContain('Printer is on fire');

    $component->set('serviceRequestNumber', 'UNKNOWN');

    expect($emptyStateHeading($component))->toBe('Service request not found')
        ->and($sectionContent($component, 'Title'))->toBe('');

    $component->set('serviceRequestNumber', $secondServiceRequest->service_request_number);

    expect($sectionContent($component, 'Title'))->toContain('Monitor will not wake');
    expect($sectionContent($component, 'Title'))->not->toContain('Printer is on fire');
});

it('does not show a service request for', function (Closure $resolveNumber) use ($createReportUser, $sectionHeadings, $emptyStateHeading): void {
    actingAs($createReportUser());

    $component = Livewire::test(RequestDetail::class)
        ->set('serviceRequestNumber', $resolveNumber())
        ->assertDontSeeLivewire(RequestDetailMediaTable::class);

    expect($emptyStateHeading($component))->toBe('Service request not found')
        ->and($sectionHeadings($component))->toBe('');
})->with([
    'an unknown number' => fn (): string => 'UNKNOWN',
    'a primary key' => fn (): string => ServiceRequest::factory()->create()->getKey(),
    'a draft' => fn (): string => ServiceRequest::factory()->create(['is_draft' => true])->service_request_number,
    'a deleted request' => function (): string {
        $serviceRequest = ServiceRequest::factory()->create();
        $serviceRequest->delete();

        return $serviceRequest->service_request_number;
    },
]);

it('does not link to the contact, the update authors, or the update itself', function () use ($sectionContent): void {
    $user = User::factory()->create(['timezone' => 'UTC']);

    // A super admin would get the links if the page were not read-only.
    asSuperAdmin($user);

    $serviceRequest = ServiceRequest::factory()->create();
    $update = ServiceRequestUpdate::factory()->for($serviceRequest, 'serviceRequest')->create([
        'created_by_type' => $user->getMorphClass(),
        'created_by_id' => $user->getKey(),
    ]);

    $component = Livewire::withQueryParams(['number' => $serviceRequest->service_request_number])
        ->test(RequestDetail::class);

    expect($sectionContent($component, 'Updates'))->toContain($update->update);

    $linkedUrls = htmlText($component->html(), '//a/@href');

    expect($linkedUrls)->not->toContain(ContactResource::getUrl('view', ['record' => $serviceRequest->respondent]));
    expect($linkedUrls)->not->toContain(UserResource::getUrl('view', ['record' => $user]));
    expect($linkedUrls)->not->toContain(ServiceRequestUpdateResource::getUrl('view', ['record' => $update, 'service_request' => $serviceRequest]));
});

describe('updates', function () use ($createReportUser, $sectionContent): void {
    it('shows both internal and customer visible updates', function () use ($createReportUser, $sectionContent): void {
        actingAs($createReportUser());

        $serviceRequest = ServiceRequest::factory()->create();

        ServiceRequestUpdate::factory()->for($serviceRequest, 'serviceRequest')->create([
            'update' => 'Replaced the toner.',
            'internal' => false,
        ]);
        ServiceRequestUpdate::factory()->for($serviceRequest, 'serviceRequest')->create([
            'update' => 'Warranty has expired.',
            'internal' => true,
        ]);
        ServiceRequestUpdate::factory()->create(['update' => 'Belongs to another request.']);

        $component = Livewire::withQueryParams(['number' => $serviceRequest->service_request_number])
            ->test(RequestDetail::class);

        expect(htmlText($component->html(), '//section/header//*[contains(@class, "fi-badge")]'))->toContain('2 updates')
            ->and($sectionContent($component, 'Updates'))
            ->toContain('Replaced the toner.', 'Warranty has expired.', 'Internal · Staff only');
        expect($sectionContent($component, 'Updates'))->not->toContain('Belongs to another request.');
    });

    it('loads earlier updates on demand', function () use ($createReportUser, $sectionContent): void {
        actingAs($createReportUser());

        $serviceRequest = ServiceRequest::factory()->create();

        ServiceRequestUpdate::factory()->for($serviceRequest, 'serviceRequest')->create([
            'update' => 'The very first update.',
            'created_at' => now()->subDay(),
        ]);
        ServiceRequestUpdate::factory()->count(50)->for($serviceRequest, 'serviceRequest')->create();

        $component = Livewire::withQueryParams(['number' => $serviceRequest->service_request_number])
            ->test(RequestDetail::class);

        expect($sectionContent($component, 'Updates'))->not->toContain('The very first update.');

        $component->call('loadEarlierUpdates');

        expect($sectionContent($component, 'Updates'))->toContain('The very first update.');
    });
});

describe('form details', function () use ($createReportUser, $sectionContent): void {
    it('shows submitted passwords masked without a way to reveal them', function () use ($createReportUser, $sectionContent): void {
        actingAs($createReportUser());

        $serviceRequest = ServiceRequest::factory()->create();

        $secret = Secret::factory()->create([
            'related_type' => $serviceRequest->getMorphClass(),
            'related_id' => $serviceRequest->getKey(),
        ]);

        $form = ServiceRequestForm::factory()->create();
        $field = new ServiceRequestFormField([
            'label' => 'Private credential',
            'type' => PasswordFormFieldBlock::type(),
            'is_required' => true,
            'config' => [],
        ]);
        $field->submissible()->associate($form);
        $field->save();

        $form->setAttribute('content', [
            'type' => 'doc',
            'content' => [[
                'type' => 'customBlock',
                'attrs' => [
                    'id' => PasswordFormFieldBlock::type(),
                    'config' => [
                        'fieldId' => $field->getKey(),
                        'label' => $field->label,
                        'isRequired' => true,
                    ],
                ],
            ]],
        ]);
        $form->save();

        $submission = ServiceRequestFormSubmission::create([
            'service_request_form_id' => $form->getKey(),
            'submitted_at' => now(),
        ]);
        $submission->author()->associate(Contact::factory()->create());
        $submission->save();
        $submission->fields()->attach($field, [
            'id' => Str::orderedUuid(),
            'response' => $secret->getKey(),
        ]);

        $serviceRequest->serviceRequestFormSubmission()->associate($submission);
        $serviceRequest->save();

        $component = Livewire::withQueryParams(['number' => $serviceRequest->service_request_number])
            ->test(RequestDetail::class);

        expect($sectionContent($component, 'Form Details'))->toContain('Private credential', '••••••••')
            ->and(htmlText($component->html(), '//button[@data-secret-reveal]'))->toBe('')
            ->and(htmlText($component->html(), '//*[@data-secret-id]/@data-secret-id'))->toBe('')
            ->and(htmlText($component->html(), '//a/@href'))
            ->not->toContain(ContactResource::getUrl('view', ['record' => $submission->author]));
    });
});

describe('authorization', function (): void {
    it('denies access without report access', function (): void {
        actingAs(User::factory()->create(['timezone' => 'UTC']));

        Livewire::test(RequestDetail::class)->assertForbidden();
    });

    it('denies access without the service management feature', function (): void {
        $settings = app(LicenseSettings::class);
        $settings->data->addons->serviceManagement = false;
        $settings->save();

        $user = User::factory()->create(['timezone' => 'UTC']);
        ReportUserAccess::factory()->create([
            'report_key' => ReportAccessKey::RequestDetail->value,
            'user_id' => $user->getKey(),
        ]);

        actingAs($user);

        Livewire::test(RequestDetail::class)->assertForbidden();
    });

    it('allows access through a department', function (): void {
        $department = Department::factory()->create();

        ReportDepartmentAccess::factory()->create([
            'report_key' => ReportAccessKey::RequestDetail->value,
            'department_id' => $department->getKey(),
        ]);

        actingAs(User::factory()->create(['timezone' => 'UTC', 'department_id' => $department->getKey()]));

        Livewire::test(RequestDetail::class)->assertOk();
    });

    it('allows access through a group', function (): void {
        $user = User::factory()->create(['timezone' => 'UTC']);
        $group = Group::factory()->create();
        $user->groups()->attach($group);

        ReportGroupAccess::factory()->create([
            'report_key' => ReportAccessKey::RequestDetail->value,
            'group_id' => $group->getKey(),
        ]);

        actingAs($user);

        Livewire::test(RequestDetail::class)->assertOk();
    });

    it('allows a super admin to access the page', function (): void {
        asSuperAdmin();

        Livewire::test(RequestDetail::class)->assertOk();
    });
});
