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

namespace App\Filament\Pages;

use App\Enums\AssetManagementTab;
use App\Enums\NavigationGroup;
use App\Filament\Pages\ManageAssetManagement\Tables\AssetLocationsTable;
use App\Filament\Pages\ManageAssetManagement\Tables\AssetStatusesTable;
use App\Filament\Pages\ManageAssetManagement\Tables\AssetTypesTable;
use App\Filament\Pages\ManageAssetManagement\Tables\MaintenanceProvidersTable;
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
                        AssetManagementTab::Locations->value => Tab::make(AssetManagementTab::Locations->getLabel())
                            ->visible(fn (): bool => AssetManagementTab::Locations->canView())
                            ->schema([
                                Livewire::make(AssetLocationsTable::class),
                            ]),
                        AssetManagementTab::Statuses->value => Tab::make(AssetManagementTab::Statuses->getLabel())
                            ->visible(fn (): bool => AssetManagementTab::Statuses->canView())
                            ->schema([
                                Livewire::make(AssetStatusesTable::class),
                            ]),
                        AssetManagementTab::Types->value => Tab::make(AssetManagementTab::Types->getLabel())
                            ->visible(fn (): bool => AssetManagementTab::Types->canView())
                            ->schema([
                                Livewire::make(AssetTypesTable::class),
                            ]),
                        AssetManagementTab::MaintenanceProviders->value => Tab::make(AssetManagementTab::MaintenanceProviders->getLabel())
                            ->visible(fn (): bool => AssetManagementTab::MaintenanceProviders->canView())
                            ->schema([
                                Livewire::make(MaintenanceProvidersTable::class),
                            ]),
                    ]),
            ]);
    }
}
