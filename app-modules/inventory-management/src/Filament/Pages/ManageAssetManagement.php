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

namespace AidingApp\InventoryManagement\Filament\Pages;

use AidingApp\InventoryManagement\Enums\AssetManagementTab;
use AidingApp\InventoryManagement\Filament\Resources\AssetLocations\AssetLocationResource;
use AidingApp\InventoryManagement\Filament\Resources\AssetStatuses\AssetStatusResource;
use AidingApp\InventoryManagement\Filament\Resources\AssetTypes\AssetTypeResource;
use AidingApp\InventoryManagement\Filament\Resources\MaintenanceProviders\MaintenanceProviderResource;
use AidingApp\InventoryManagement\Filament\Widgets\AssetLocationsTableWidget;
use AidingApp\InventoryManagement\Filament\Widgets\AssetStatusesTableWidget;
use AidingApp\InventoryManagement\Filament\Widgets\AssetTypesTableWidget;
use AidingApp\InventoryManagement\Filament\Widgets\MaintenanceProvidersTableWidget;
use App\Enums\NavigationGroup;
use Filament\Pages\Page;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Livewire\Attributes\Url;
use UnitEnum;

class ManageAssetManagement extends Page
{
    protected static string | UnitEnum | null $navigationGroup = NavigationGroup::Settings;

    protected static ?string $navigationLabel = 'Asset Management';

    protected static ?string $title = 'Asset Management';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'asset-management';

    #[Url(as: 'tab')]
    public ?string $activeTab = null;

    /**
     * @return string | array<string>
     */
    public static function getNavigationItemActiveRoutePattern(): string | array
    {
        return [
            static::getRouteName(),
            AssetLocationResource::getRouteBaseName() . '.*',
            AssetStatusResource::getRouteBaseName() . '.*',
            AssetTypeResource::getRouteBaseName() . '.*',
            MaintenanceProviderResource::getRouteBaseName() . '.*',
        ];
    }

    public static function canAccess(): bool
    {
        return collect(AssetManagementTab::cases())
            ->contains(fn (AssetManagementTab $tab): bool => $tab->canView());
    }

    public function mount(): void
    {
        if (! AssetManagementTab::tryFrom($this->activeTab ?? '')?->canView()) {
            $this->activeTab = collect(AssetManagementTab::cases())
                ->first(fn (AssetManagementTab $tab): bool => $tab->canView())?->value;
        }
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make()
                    ->livewireProperty('activeTab')
                    ->tabs([
                        AssetManagementTab::Locations->value => $this->makeTab(AssetManagementTab::Locations)
                            ->schema([
                                Livewire::make(AssetLocationsTableWidget::class),
                            ]),
                        AssetManagementTab::Statuses->value => $this->makeTab(AssetManagementTab::Statuses)
                            ->schema([
                                Livewire::make(AssetStatusesTableWidget::class),
                            ]),
                        AssetManagementTab::Types->value => $this->makeTab(AssetManagementTab::Types)
                            ->schema([
                                Livewire::make(AssetTypesTableWidget::class),
                            ]),
                        AssetManagementTab::MaintenanceProviders->value => $this->makeTab(AssetManagementTab::MaintenanceProviders)
                            ->schema([
                                Livewire::make(MaintenanceProvidersTableWidget::class),
                            ]),
                    ]),
            ]);
    }

    protected function makeTab(AssetManagementTab $tab): Tab
    {
        return Tab::make($tab->getLabel())
            ->visible(fn (): bool => $tab->canView());
    }
}
