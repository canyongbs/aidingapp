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

namespace AidingApp\Contact\Filament\Pages;

use AidingApp\Contact\Enums\ContactManagementTab;
use AidingApp\Contact\Filament\Resources\ContactTypeResource;
use AidingApp\Contact\Filament\Resources\OrganizationIndustryResource;
use AidingApp\Contact\Filament\Resources\OrganizationTypeResource;
use AidingApp\Contact\Livewire\ContactTypesTable;
use AidingApp\Contact\Livewire\OrganizationIndustriesTable;
use AidingApp\Contact\Livewire\OrganizationTypesTable;
use App\Enums\NavigationGroup;
use Filament\Pages\Page;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Livewire\Attributes\Url;
use UnitEnum;

class ManageContactManagement extends Page
{
    protected static string | UnitEnum | null $navigationGroup = NavigationGroup::Settings;

    protected static ?string $navigationLabel = 'Contact Management';

    protected static ?string $title = 'Contact Management';

    protected static ?int $navigationSort = 20;

    #[Url(as: 'tab')]
    public ?string $activeTab = null;

    /**
     * @return string | array<string>
     */
    public static function getNavigationItemActiveRoutePattern(): string | array
    {
        return [
            static::getRouteName(),
            ContactTypeResource::getRouteBaseName() . '.*',
            OrganizationTypeResource::getRouteBaseName() . '.*',
            OrganizationIndustryResource::getRouteBaseName() . '.*',
        ];
    }

    public static function canAccess(): bool
    {
        return collect(ContactManagementTab::cases())
            ->contains(fn (ContactManagementTab $tab): bool => $tab->canView());
    }

    public function mount(): void
    {
        if (! ContactManagementTab::tryFrom($this->activeTab ?? '')?->canView()) {
            $this->activeTab = collect(ContactManagementTab::cases())
                ->first(fn (ContactManagementTab $tab): bool => $tab->canView())
                ?->value;
        }
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make()
                    ->livewireProperty('activeTab')
                    ->tabs([
                        ContactManagementTab::Types->value => $this->makeTab(ContactManagementTab::Types)
                            ->schema([
                                Livewire::make(ContactTypesTable::class),
                            ]),
                        ContactManagementTab::OrganizationTypes->value => $this->makeTab(ContactManagementTab::OrganizationTypes)
                            ->schema([
                                Livewire::make(OrganizationTypesTable::class),
                            ]),
                        ContactManagementTab::OrganizationIndustries->value => $this->makeTab(ContactManagementTab::OrganizationIndustries)
                            ->schema([
                                Livewire::make(OrganizationIndustriesTable::class),
                            ]),
                    ]),
            ]);
    }

    protected function makeTab(ContactManagementTab $tab): Tab
    {
        return Tab::make($tab->getLabel())
            ->visible(fn (): bool => $tab->canView());
    }
}
