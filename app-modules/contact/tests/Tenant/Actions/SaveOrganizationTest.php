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

use AidingApp\Contact\Actions\SaveOrganization;
use AidingApp\Contact\DataTransferObjects\OrganizationDataObject;
use AidingApp\Contact\Models\Organization;
use AidingApp\Contact\Models\OrganizationIndustry;
use AidingApp\Contact\Support\OrganizationDomainsLock;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\mock;

it('takes the organization domains lock when saving domains', function (): void {
    mock(OrganizationDomainsLock::class)->shouldReceive('acquire')->once();

    app(SaveOrganization::class)(OrganizationDataObject::fromData(['name' => 'Acme', 'domains' => ['acme.test']]));

    expect(Organization::query()->where('name', 'Acme')->exists())->toBeTrue();
});

it('does not take the organization domains lock when no domains are saved', function (): void {
    mock(OrganizationDomainsLock::class)->shouldNotReceive('acquire');

    app(SaveOrganization::class)(OrganizationDataObject::fromData(['name' => 'Acme']));

    expect(Organization::query()->where('name', 'Acme')->exists())->toBeTrue();
});

it('moves a domain held by another organization to the saved organization', function (): void {
    $holder = Organization::factory()->create(['domains' => [['domain' => 'Shared.edu'], ['domain' => 'kept.edu']]]);

    $organization = app(SaveOrganization::class)(OrganizationDataObject::fromData(['name' => 'Acme', 'domains' => ['shared.edu']]));

    expect($organization->refresh()->domains)->toBe([['domain' => 'shared.edu']])
        ->and($holder->refresh()->domains)->toBe([['domain' => 'kept.edu']]);
});

it('keeps the domains of an updated organization and moves the ones held by others', function (): void {
    $holder = Organization::factory()->create(['domains' => [['domain' => 'taken.edu']]]);
    $organization = Organization::factory()->create(['domains' => [['domain' => 'Mine.edu']]]);

    app(SaveOrganization::class)(OrganizationDataObject::fromData(['domains' => ['mine.edu', 'TAKEN.edu']]), $organization);

    expect($organization->refresh()->domains)->toBe([['domain' => 'mine.edu'], ['domain' => 'TAKEN.edu']])
        ->and($holder->refresh()->domains)->toBeNull();
});

it('keeps a domain that another request moved away from a stale organization and back to it', function (): void {
    $organization = Organization::factory()->create(['domains' => [['domain' => 'shared.edu']]]);
    $holder = Organization::factory()->create();
    $staleOrganization = Organization::query()->findOrFail($organization->getKey());

    $organization->update(['domains' => null]);
    $holder->update(['domains' => [['domain' => 'shared.edu']]]);

    app(SaveOrganization::class)(OrganizationDataObject::fromData(['domains' => ['shared.edu']]), $staleOrganization);

    expect($organization->refresh()->domains)->toBe([['domain' => 'shared.edu']])
        ->and($holder->refresh()->domains)->toBeNull();
});

it('resolves the industry by name and rejects a name that no longer exists', function (): void {
    $industry = OrganizationIndustry::factory()->create(['name' => 'Retail']);
    $action = app(SaveOrganization::class);

    $organization = $action(OrganizationDataObject::fromData(['name' => 'Acme', 'industry' => 'retail']));

    expect($organization->industry_id)->toBe($industry->getKey());

    $industry->delete();

    expect(fn () => $action(OrganizationDataObject::fromData(['industry' => 'Retail']), $organization))
        ->toThrow(ValidationException::class);

    expect($organization->refresh()->industry_id)->toBe($industry->getKey());
});
