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

use AidingApp\InventoryManagement\Filament\Pages\ManageAssetManagement;
use AidingApp\InventoryManagement\Filament\Resources\AssetLocations\AssetLocationResource;
use AidingApp\InventoryManagement\Filament\Resources\AssetStatuses\AssetStatusResource;
use AidingApp\InventoryManagement\Filament\Resources\AssetTypes\AssetTypeResource;
use AidingApp\InventoryManagement\Filament\Resources\MaintenanceProviders\MaintenanceProviderResource;
use AidingApp\InventoryManagement\Filament\Widgets\AssetLocationsTableWidget;
use AidingApp\InventoryManagement\Filament\Widgets\AssetStatusesTableWidget;
use AidingApp\InventoryManagement\Filament\Widgets\AssetTypesTableWidget;
use AidingApp\InventoryManagement\Filament\Widgets\MaintenanceProvidersTableWidget;
use App\Models\User;
use App\Settings\LicenseSettings;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\XPath;
use Illuminate\Support\Str;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('renders the asset management tabs in order', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('assets.view-any');

    actingAs($user);

    $component = Livewire::test(ManageAssetManagement::class)
        ->assertOk()
        ->assertSet('activeTab', 'locations');

    $document = HTMLDocument::createFromString($component->html(), LIBXML_NOERROR);
    $tabs = (new XPath($document))->query('(//*[contains(concat(" ", normalize-space(@class), " "), " fi-tabs ")])[1]//*[@role="tab"]');

    expect(array_map(fn (Node $tab): string => trim($tab->textContent), iterator_to_array($tabs)))
        ->toBe(['Locations', 'Statuses', 'Types', 'Maintenance Providers']);
});

it('renders only the table of the requested tab', function (string $tab, string $table): void {
    $user = User::factory()->create();
    $user->givePermissionTo('assets.view-any');

    actingAs($user);

    $tables = [
        AssetLocationsTableWidget::class,
        AssetStatusesTableWidget::class,
        AssetTypesTableWidget::class,
        MaintenanceProvidersTableWidget::class,
    ];

    $response = get(ManageAssetManagement::getUrl(['tab' => $tab]))
        ->assertSuccessful()
        ->assertSeeLivewire($table);

    foreach (array_diff($tables, [$table]) as $otherTable) {
        $response->assertDontSeeLivewire($otherTable);
    }
})->with([
    'locations' => ['locations', AssetLocationsTableWidget::class],
    'statuses' => ['statuses', AssetStatusesTableWidget::class],
    'types' => ['types', AssetTypesTableWidget::class],
    'maintenance providers' => ['maintenance-providers', MaintenanceProvidersTableWidget::class],
]);

it('falls back to the first visible tab when the requested tab is unknown', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('assets.view-any');

    actingAs($user);

    Livewire::withQueryParams(['tab' => 'does-not-exist'])
        ->test(ManageAssetManagement::class)
        ->assertOk()
        ->assertSet('activeTab', 'locations');
});

it('links the asset locations, statuses, types and maintenance providers back to their tabs', function (): void {
    expect(AssetLocationResource::getUrl())->toBe(ManageAssetManagement::getUrl(['tab' => 'locations']))
        ->and(AssetStatusResource::getUrl())->toBe(ManageAssetManagement::getUrl(['tab' => 'statuses']))
        ->and(AssetTypeResource::getUrl())->toBe(ManageAssetManagement::getUrl(['tab' => 'types']))
        ->and(MaintenanceProviderResource::getUrl())->toBe(ManageAssetManagement::getUrl(['tab' => 'maintenance-providers']));
});

it('highlights the navigation item on the pages of the asset management resources', function (): void {
    $patterns = ManageAssetManagement::getNavigationItemActiveRoutePattern();

    $matchesPattern = fn (string $routeName): bool => collect($patterns)->contains(fn (string $pattern): bool => Str::is($pattern, $routeName));

    expect($matchesPattern(ManageAssetManagement::getRouteName()))->toBeTrue()
        ->and($matchesPattern(AssetLocationResource::getRouteBaseName() . '.create'))->toBeTrue()
        ->and($matchesPattern(AssetStatusResource::getRouteBaseName() . '.view'))->toBeTrue()
        ->and($matchesPattern(AssetTypeResource::getRouteBaseName() . '.create'))->toBeTrue()
        ->and($matchesPattern(MaintenanceProviderResource::getRouteBaseName() . '.edit'))->toBeTrue();
});

describe('authorization', function (): void {
    it('denies access to the asset management page without the `assets.view-any` permission', function (): void {
        actingAs(User::factory()->create());

        get(ManageAssetManagement::getUrl())
            ->assertForbidden();
    });

    it('denies access to the asset management page when the asset management addon is disabled', function (): void {
        $settings = app(LicenseSettings::class);
        $settings->data->addons->assetManagement = false;
        $settings->save();

        $user = User::factory()->create();
        $user->givePermissionTo('assets.view-any');

        actingAs($user);

        get(ManageAssetManagement::getUrl())
            ->assertForbidden();
    });

    it('allows access to the asset management page with the `assets.view-any` permission', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo('assets.view-any');

        actingAs($user);

        get(ManageAssetManagement::getUrl())
            ->assertSuccessful();
    });
});
