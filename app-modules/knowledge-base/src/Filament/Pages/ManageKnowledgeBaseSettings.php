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

namespace AidingApp\KnowledgeBase\Filament\Pages;

use AidingApp\KnowledgeBase\Enums\KnowledgeBaseSettingsTab;
use AidingApp\KnowledgeBase\Filament\Resources\KnowledgeBaseCategories\KnowledgeBaseCategoryResource;
use AidingApp\KnowledgeBase\Filament\Resources\KnowledgeBaseStatuses\KnowledgeBaseStatusResource;
use AidingApp\KnowledgeBase\Filament\Schemas\KnowledgeBasePortalSettingsForm;
use AidingApp\KnowledgeBase\Livewire\KnowledgeBaseCategoriesTable;
use AidingApp\KnowledgeBase\Livewire\KnowledgeBaseStatusesTable;
use AidingApp\KnowledgeBase\Livewire\KnowledgeBaseTagsTable;
use AidingApp\KnowledgeBase\Settings\KnowledgeBasePortalSettings;
use App\Enums\NavigationGroup;
use App\Filament\Resources\Tags\TagResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * @property-read Schema $portalForm
 */
class ManageKnowledgeBaseSettings extends Page
{
    protected static string | UnitEnum | null $navigationGroup = NavigationGroup::Settings;

    protected static ?string $navigationLabel = 'Knowledge Base';

    protected static ?string $title = 'Knowledge Base';

    protected static ?int $navigationSort = 60;

    #[Url(as: 'tab')]
    public ?string $activeTab = null;

    /** @var array<string, mixed> */
    public ?array $portalData = [];

    /**
     * @return string | array<string>
     */
    public static function getNavigationItemActiveRoutePattern(): string | array
    {
        return [
            static::getRouteName(),
            KnowledgeBaseCategoryResource::getRouteBaseName() . '.*',
            KnowledgeBaseStatusResource::getRouteBaseName() . '.*',
            TagResource::getRouteBaseName() . '.*',
        ];
    }

    public static function canAccess(): bool
    {
        return collect(KnowledgeBaseSettingsTab::cases())
            ->contains(fn (KnowledgeBaseSettingsTab $tab): bool => $tab->canView());
    }

    public function mount(): void
    {
        if (! KnowledgeBaseSettingsTab::tryFrom($this->activeTab ?? '')?->canView()) {
            $this->activeTab = collect(KnowledgeBaseSettingsTab::cases())
                ->first(fn (KnowledgeBaseSettingsTab $tab): bool => $tab->canView())?->value;
        }

        if (KnowledgeBaseSettingsTab::Portal->canView()) {
            $this->portalForm->fill(app(KnowledgeBasePortalSettings::class)->toArray());
        }
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make()
                    ->livewireProperty('activeTab')
                    ->tabs([
                        KnowledgeBaseSettingsTab::Categories->value => $this->makeTab(KnowledgeBaseSettingsTab::Categories)
                            ->schema([
                                Livewire::make(KnowledgeBaseCategoriesTable::class),
                            ]),
                        KnowledgeBaseSettingsTab::Statuses->value => $this->makeTab(KnowledgeBaseSettingsTab::Statuses)
                            ->schema([
                                Livewire::make(KnowledgeBaseStatusesTable::class),
                            ]),
                        KnowledgeBaseSettingsTab::Tags->value => $this->makeTab(KnowledgeBaseSettingsTab::Tags)
                            ->schema([
                                Livewire::make(KnowledgeBaseTagsTable::class),
                            ]),
                        KnowledgeBaseSettingsTab::Portal->value => $this->makeTab(KnowledgeBaseSettingsTab::Portal)
                            ->schema([
                                $this->makeFormContentComponent('portalForm', 'savePortal'),
                            ]),
                    ]),
            ]);
    }

    public function portalForm(Schema $schema): Schema
    {
        return KnowledgeBasePortalSettingsForm::configure($schema)
            ->disabled(! $this->canUpdate())
            ->statePath('portalData');
    }

    public function savePortal(): void
    {
        abort_unless(KnowledgeBaseSettingsTab::Portal->canView() && $this->canUpdate(), 403);

        DB::transaction(function (): void {
            $settings = app(KnowledgeBasePortalSettings::class);

            $settings->fill($this->portalForm->getState());
            $settings->save();
        });

        Notification::make()
            ->success()
            ->title(__('filament-spatie-laravel-settings-plugin::pages/settings-page.notifications.saved.title'))
            ->send();
    }

    protected function makeTab(KnowledgeBaseSettingsTab $tab): Tab
    {
        return Tab::make($tab->getLabel())
            ->visible(fn (): bool => $tab->canView());
    }

    protected function makeFormContentComponent(string $schema, string $submitHandler): Component
    {
        return Form::make([EmbeddedSchema::make($schema)])
            ->id($schema)
            ->livewireSubmitHandler($submitHandler)
            ->footer([
                Actions::make([
                    Action::make($submitHandler)
                        ->label('Save')
                        ->submit($submitHandler)
                        ->visible(fn (): bool => $this->canUpdate()),
                ])->key($submitHandler . 'Actions'),
            ]);
    }

    protected function canUpdate(): bool
    {
        return auth()->user()?->can('settings.*.update') ?? false;
    }
}
