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

use AidingApp\Contact\Filament\Resources\ContactTypeResource;
use AidingApp\Contact\Filament\Resources\OrganizationIndustryResource;
use AidingApp\Contact\Filament\Resources\OrganizationTypeResource;
use AidingApp\Contact\Livewire\ContactTypesTable;
use AidingApp\Contact\Livewire\OrganizationIndustriesTable;
use AidingApp\Contact\Livewire\OrganizationTypesTable;
use AidingApp\Contact\Models\ContactType;
use App\Filament\Pages\ManageContactManagement;
use App\Models\User;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\XPath;
use Filament\Resources\Resource;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Tests\asSuperAdmin;

it('lists the contact management tabs in order', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('settings.view-any');

    actingAs($user);

    $component = Livewire::test(ManageContactManagement::class)
        ->assertOk();

    $document = HTMLDocument::createFromString($component->html(), LIBXML_NOERROR);
    $tabs = (new XPath($document))->query('(//*[contains(concat(" ", normalize-space(@class), " "), " fi-tabs ")])[1]//*[@role="tab"]');

    expect(array_map(fn (Node $tab): string => trim($tab->textContent), iterator_to_array($tabs)))
        ->toBe(['Types', 'Org Types', 'Org Industries']);
});

it('opens the types tab by default', function (): void {
    asSuperAdmin();

    Livewire::test(ManageContactManagement::class)
        ->assertOk()
        ->assertSet('activeTab', 'types');
});

it('opens the requested tab', function (string $tab): void {
    asSuperAdmin();

    Livewire::withQueryParams(['tab' => $tab])
        ->test(ManageContactManagement::class)
        ->assertOk()
        ->assertSet('activeTab', $tab);
})->with([
    'types',
    'organization-types',
    'organization-industries',
]);

it('renders only the selected tab', function (): void {
    asSuperAdmin();

    Livewire::withQueryParams(['tab' => 'organization-types'])
        ->test(ManageContactManagement::class)
        ->assertSeeLivewire(OrganizationTypesTable::class)
        ->assertDontSeeLivewire(ContactTypesTable::class)
        ->assertDontSeeLivewire(OrganizationIndustriesTable::class);
});

it('keeps the navigation item active on the create and edit pages of every tab', function (): void {
    $patterns = (array) ManageContactManagement::getNavigationItemActiveRoutePattern();

    $routeNames = collect([ContactTypeResource::class, OrganizationTypeResource::class, OrganizationIndustryResource::class])
        ->flatMap(fn (string $resource): array => [
            $resource::getRouteBaseName() . '.create',
            $resource::getRouteBaseName() . '.view',
            $resource::getRouteBaseName() . '.edit',
        ]);

    expect($routeNames->every(fn (string $routeName): bool => Str::is($patterns, $routeName)))->toBeTrue()
        ->and(Str::is($patterns, 'filament.admin.resources.contacts.edit'))->toBeFalse()
        ->and(Str::is($patterns, 'filament.admin.resources.organizations.edit'))->toBeFalse();
});

it('links the index url of every resource to its tab', function (string $resource, string $tab): void {
    assert(is_subclass_of($resource, Resource::class));

    expect($resource::getUrl())->toBe(ManageContactManagement::getUrl(['tab' => $tab]));
})->with([
    'types' => [ContactTypeResource::class, 'types'],
    'organization types' => [OrganizationTypeResource::class, 'organization-types'],
    'organization industries' => [OrganizationIndustryResource::class, 'organization-industries'],
]);

describe('active tab fallback', function (): void {
    it('falls back to the first visible tab when the requested tab is unknown', function (): void {
        asSuperAdmin();

        Livewire::withQueryParams(['tab' => 'does-not-exist'])
            ->test(ManageContactManagement::class)
            ->assertOk()
            ->assertSet('activeTab', 'types');
    });

    it('falls back to the first visible tab when the requested tab is hidden', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        $denyingPolicy = new class () {
            public function viewAny(): bool
            {
                return false;
            }
        };

        Gate::policy(ContactType::class, $denyingPolicy::class);

        Livewire::withQueryParams(['tab' => 'types'])
            ->test(ManageContactManagement::class)
            ->assertOk()
            ->assertSet('activeTab', 'organization-types')
            ->assertSeeLivewire(OrganizationTypesTable::class)
            ->assertDontSeeLivewire(ContactTypesTable::class);
    });
});

describe('authorization', function (): void {
    it('denies access to the contact management page without the `settings.view-any` permission', function (): void {
        actingAs(User::factory()->create());

        Livewire::test(ManageContactManagement::class)->assertForbidden();
    });

    it('allows access to the contact management page with the `settings.view-any` permission', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        Livewire::test(ManageContactManagement::class)->assertOk();
    });

    it('allows a super admin to access the contact management page', function (): void {
        asSuperAdmin();

        Livewire::test(ManageContactManagement::class)->assertOk();
    });

    it('serves the contact management page over HTTP only to users who can view it', function (): void {
        actingAs(User::factory()->create());

        get(ManageContactManagement::getUrl())->assertForbidden();

        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        get(ManageContactManagement::getUrl(['tab' => 'organization-industries']))
            ->assertSuccessful()
            ->assertSeeLivewire(OrganizationIndustriesTable::class);
    });
});
