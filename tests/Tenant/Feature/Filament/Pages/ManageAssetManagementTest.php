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

use AidingApp\InventoryManagement\Filament\Resources\AssetLocations\AssetLocationResource;
use AidingApp\InventoryManagement\Filament\Resources\AssetStatuses\AssetStatusResource;
use AidingApp\InventoryManagement\Filament\Resources\AssetTypes\AssetTypeResource;
use AidingApp\InventoryManagement\Filament\Resources\MaintenanceProviders\MaintenanceProviderResource;
use App\Filament\Pages\ManageAssetManagement;
use App\Models\User;
use DOM\HTMLDocument;
use DOM\Node;
use DOM\XPath;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

it('renders the asset management tabs based on role tab labels', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo(['assets.view-any', 'assets.*.view']);

    actingAs($user);

    $component = Livewire::test(ManageAssetManagement::class)
        ->assertOk()
        ->assertSet('activeTab', 'locations');

    $document = HTMLDocument::createFromString($component->html(), LIBXML_NOERROR);
    $tabs = (new XPath($document))->query('(//*[contains(concat(" ", normalize-space(@class), " "), " fi-tabs ")])[1]//*[@role="tab"]');

    expect(array_map(fn (Node $tab): string => trim($tab->textContent), iterator_to_array($tabs)))
        ->toBe(['Locations', 'Statuses', 'Types', 'Maintenance Providers']);
});

it('opens the requested tab when it is visible', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo(['assets.view-any', 'assets.*.view']);

    actingAs($user);

    Livewire::withQueryParams(['tab' => 'types'])
        ->test(ManageAssetManagement::class)
        ->assertOk()
        ->assertSet('activeTab', 'types');
});

it('falls back to the first visible tab when the requested tab is unknown', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo(['assets.view-any', 'assets.*.view']);

    actingAs($user);

    Livewire::withQueryParams(['tab' => 'does-not-exist'])
        ->test(ManageAssetManagement::class)
        ->assertOk()
        ->assertSet('activeTab', 'locations');
});

describe('authorization', function (): void {
    it('denies access when no tab is visible', function (): void {
        $user = User::factory()->create();

        actingAs($user);

        Livewire::test(ManageAssetManagement::class)->assertForbidden();
    });

    it('allows access when at least one tab is visible', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo(['assets.view-any', 'assets.*.view']);

        actingAs($user);

        Livewire::test(ManageAssetManagement::class)->assertOk();
    });
});

it('routes locations index URLs to the asset management locations tab', function (): void {
    expect(AssetLocationResource::getUrl())
        ->toBe(ManageAssetManagement::getUrl(['tab' => 'locations']));
});

it('routes statuses index URLs to the asset management statuses tab', function (): void {
    expect(AssetStatusResource::getUrl())
        ->toBe(ManageAssetManagement::getUrl(['tab' => 'statuses']));
});

it('routes types index URLs to the asset management types tab', function (): void {
    expect(AssetTypeResource::getUrl())
        ->toBe(ManageAssetManagement::getUrl(['tab' => 'types']));
});

it('routes maintenance providers index URLs to the asset management maintenance providers tab', function (): void {
    expect(MaintenanceProviderResource::getUrl())
        ->toBe(ManageAssetManagement::getUrl(['tab' => 'maintenance-providers']));
});
