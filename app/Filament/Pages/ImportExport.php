<?php

/*
<COPYRIGHT>

    Copyright © 2016-2026, Canyon GBS Inc. All rights reserved.

    Aiding App® is licensed under the Elastic License 2.0. For more details,
    see <https://github.com/canyongbs/aidingapp/blob/main/LICENSE.>

</COPYRIGHT>
*/

namespace App\Filament\Pages;

use App\Enums\ImportExportTab;
use App\Enums\NavigationGroup;
use App\Livewire\ExportsTable;
use App\Livewire\ImportsTable;
use Filament\Pages\Page;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Livewire\Attributes\Url;
use UnitEnum;

class ImportExport extends Page
{
    protected static string | UnitEnum | null $navigationGroup = NavigationGroup::Analytics;

    protected static ?string $navigationLabel = 'Import/Export';

    protected static ?string $title = 'Import/Export';

    protected static ?int $navigationSort = 2;

    #[Url(as: 'tab')]
    public string $activeTab = ImportExportTab::Import->value;

    public static function canAccess(): bool
    {
        return collect(ImportExportTab::cases())
            ->contains(fn (ImportExportTab $tab): bool => $tab->canView());
    }

    public function mount(): void
    {
        if (! ImportExportTab::tryFrom($this->activeTab)?->canView()) {
            $firstVisibleTab = collect(ImportExportTab::cases())
                ->first(fn (ImportExportTab $tab): bool => $tab->canView());

            if ($firstVisibleTab instanceof ImportExportTab) {
                $this->activeTab = $firstVisibleTab->value;
            }
        }
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make()
                    ->livewireProperty('activeTab')
                    ->tabs([
                        ImportExportTab::Import->value => $this->makeTab(ImportExportTab::Import)
                            ->schema([
                                Livewire::make(ImportsTable::class),
                            ]),
                        ImportExportTab::Export->value => $this->makeTab(ImportExportTab::Export)
                            ->schema([
                                Livewire::make(ExportsTable::class),
                            ]),
                    ]),
            ]);
    }

    protected function makeTab(ImportExportTab $tab): Tab
    {
        return Tab::make($tab->getLabel())
            ->visible(fn (): bool => $tab->canView());
    }
}
