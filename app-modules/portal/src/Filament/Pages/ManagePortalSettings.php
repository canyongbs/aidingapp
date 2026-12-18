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

namespace AidingApp\Portal\Filament\Pages;

use AidingApp\Ai\Actions\GenerateAssistantEmbedCode;
use AidingApp\Ai\Jobs\PrepareKnowledgeBaseVectorStore;
use AidingApp\Ai\Settings\AiSupportAssistantSettings;
use AidingApp\Form\Enums\Rounding;
use AidingApp\Form\Rules\IsDomain;
use AidingApp\Portal\Enums\GdprBannerButtonLabel;
use AidingApp\Portal\Enums\GdprDeclineOptions;
use AidingApp\Portal\Settings\AiDisclaimerSettings;
use AidingApp\Portal\Settings\PortalSettings;
use App\Enums\Feature;
use App\Enums\NavigationGroup;
use App\Features\PortalHomepageRedesignFeature;
use App\Models\SettingsPropertyWithMedia;
use App\Models\User;
use App\Rules\ValidUrl;
use CanyonGBS\Common\Filament\Forms\Components\ColorSelect;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

class ManagePortalSettings extends SettingsPage
{
    protected static ?string $navigationLabel = 'Client Portal';

    protected static ?int $navigationSort = 90;

    protected static string $settings = PortalSettings::class;

    protected static ?string $title = 'Client Portal';

    protected static string | UnitEnum | null $navigationGroup = NavigationGroup::Settings;

    public static function canAccess(): bool
    {
        if (! Gate::check(Feature::KnowledgeManagement->getGateName())) {
            return false;
        }

        /** @var User $user */
        $user = auth()->user();

        return $user->can(['settings.view-any']);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Client Portal')
                    ->schema([
                        Toggle::make('knowledge_management_portal_enabled')
                            ->label('Knowledge Management')
                            ->disabled(! Gate::check(Feature::KnowledgeManagement->getGateName()))
                            ->hintIcon(fn (Toggle $component): ?string => $component->isDisabled() ? 'heroicon-m-lock-closed' : null)
                            ->hintIconTooltip('Knowledge Management is not a part of your current subscription.')
                            ->live()
                            ->columnSpanFull(),
                        ColorSelect::make('knowledge_management_portal_primary_color')
                            ->label('Primary Color')
                            ->visible(fn (Get $get): mixed => $get('knowledge_management_portal_enabled'))
                            ->disabled(! Gate::check(Feature::KnowledgeManagement->getGateName()))
                            ->hintIcon(fn (Select $component): ?string => $component->isDisabled() ? 'heroicon-m-lock-closed' : null)
                            ->hintIconTooltip('Knowledge Management is not a part of your current subscription.')
                            ->columnSpan(1),
                        Select::make('knowledge_management_portal_rounding')
                            ->label('Rounding')
                            ->options(Rounding::class)
                            ->visible(fn (Get $get): mixed => $get('knowledge_management_portal_enabled'))
                            ->disabled(! Gate::check(Feature::KnowledgeManagement->getGateName()))
                            ->hintIcon(fn (Select $component): ?string => $component->isDisabled() ? 'heroicon-m-lock-closed' : null)
                            ->hintIconTooltip('Knowledge Management is not a part of your current subscription.')
                            ->columnSpan(1),
                        Toggle::make('knowledge_management_portal_requires_authentication')
                            ->label('Require Authentication')
                            ->visible(fn (Get $get): mixed => $get('knowledge_management_portal_enabled'))
                            ->disabled(! Gate::check(Feature::ServiceManagement->getGateName()))
                            ->hintIcon(fn (Toggle $component): ?string => $component->isDisabled() ? 'heroicon-m-lock-closed' : null)
                            ->columnSpanFull(),
                        Toggle::make('knowledge_management_portal_service_management')
                            ->label('Service Management')
                            ->visible(fn (Get $get): mixed => $get('knowledge_management_portal_enabled'))
                            ->disabled(! Gate::check(Feature::ServiceManagement->getGateName()))
                            ->hintIcon(fn (Toggle $component): ?string => $component->isDisabled() ? 'heroicon-m-lock-closed' : null)
                            ->columnSpanFull(),
                        Toggle::make('ai_support_assistant')
                            ->label('AI Support Assistant')
                            ->visible(fn (Get $get): bool => $get('knowledge_management_portal_enabled') && app(AiSupportAssistantSettings::class)->is_enabled)
                            ->live(),
                        Toggle::make('ai_disclaimer_enabled')
                            ->label('AI Disclaimer')
                            ->visible(fn (Get $get): bool => $get('knowledge_management_portal_enabled') && $get('ai_support_assistant') && app(AiSupportAssistantSettings::class)->is_enabled)
                            ->live()
                            ->columnSpanFull(),
                        TextInput::make('ai_disclaimer_text')
                            ->label('AI Disclaimer Text')
                            ->required()
                            ->maxLength(255)
                            ->visible(fn (Get $get): bool => $get('knowledge_management_portal_enabled') && $get('ai_support_assistant') && $get('ai_disclaimer_enabled') && app(AiSupportAssistantSettings::class)->is_enabled)
                            ->columnSpanFull(),
                        Toggle::make('embed_assistant')
                            ->label('Embed Support Assistant')
                            ->visible(fn (Get $get): bool => $get('knowledge_management_portal_enabled') && $get('ai_support_assistant'))
                            ->live()
                            ->helperText('If enabled, the assistant can be embedded on other websites.')
                            ->hintAction(
                                Action::make('embed_snippet')
                                    ->label('Embed Snippet')
                                    ->schema([
                                        TextEntry::make('snippet')
                                            ->label('Click to Copy')
                                            ->state(function () {
                                                $code = resolve(GenerateAssistantEmbedCode::class)->handle();

                                                $state = <<<EOD
                                                ```
                                                {$code}
                                                ```
                                                EOD;

                                                return str($state)->markdown()->toHtmlString();
                                            })
                                            ->copyable()
                                            ->copyableState(fn () => resolve(GenerateAssistantEmbedCode::class)->handle())
                                            ->copyMessage('Copied!')
                                            ->copyMessageDuration(1500)
                                            ->extraAttributes(['class' => 'embed-code-snippet']),
                                    ])
                                    ->modalSubmitAction(false)
                                    ->modalCancelActionLabel('Close')
                                    ->hidden(fn (Get $get): bool => ! $get('embed_assistant'))
                            )
                            ->columnStart(1),
                        TagsInput::make('embed_assistant_allowed_domains')
                            ->label('Allowed Domains')
                            ->helperText('Only these domains will be allowed to embed the assistant.')
                            ->placeholder('example.com')
                            ->visible(fn (Get $get): bool => $get('knowledge_management_portal_enabled') && $get('ai_support_assistant') && $get('embed_assistant'))
                            ->disabled(fn (Get $get): bool => ! $get('embed_assistant'))
                            ->nestedRecursiveRules([
                                new IsDomain(),
                            ]),
                        Grid::make()->schema([
                            TextInput::make('page_title')
                                ->label('Page Title')
                                ->maxLength(255)
                                ->columns(1)
                                ->required()
                                ->visible(fn (Get $get): mixed => $get('knowledge_management_portal_enabled'))
                                ->disabled(! Gate::check(Feature::KnowledgeManagement->getGateName()))
                                ->hintIcon(fn (TextInput $component): ?string => $component->isDisabled() ? 'heroicon-m-lock-closed' : null),
                        ])->columns(2)->columnSpanFull(),
                        SpatieMediaLibraryFileUpload::make('favicon')
                            ->collection('portal_favicon')
                            ->visibility('private')
                            ->visible(fn (Get $get): mixed => $get('knowledge_management_portal_enabled'))
                            ->acceptedFileTypes([
                                'image/png',
                                'image/jpeg',
                                'image/ico',
                                'image/webp',
                                'image/jpg',
                                'image/svg',
                            ])
                            ->model(
                                PortalSettings::getSettingsPropertyModel('portal.favicon'),
                            ),
                        SpatieMediaLibraryFileUpload::make('logo')
                            ->collection('logo')
                            ->visibility('private')
                            ->image()
                            ->model(
                                PortalSettings::getSettingsPropertyModel('portal.logo'),
                            )
                            ->visible(fn (Get $get): mixed => $get('knowledge_management_portal_enabled')),
                        SpatieMediaLibraryFileUpload::make('organization_image')
                            ->label('Organization Image')
                            ->collection('organization_image')
                            ->visibility('private')
                            ->image()
                            ->acceptedFileTypes([
                                'image/png',
                                'image/jpeg',
                                'image/webp',
                                'image/jpg',
                            ])
                            ->helperText('Upload a photo of your campus or organization. The portal automatically applies a gradient using your brand colors.')
                            ->model(
                                fn (): ?SettingsPropertyWithMedia => PortalHomepageRedesignFeature::active()
                                    ? PortalSettings::getSettingsPropertyModel('portal.organization_image')
                                    : null,
                            )
                            ->visible(fn (Get $get): bool => PortalHomepageRedesignFeature::active() && $get('knowledge_management_portal_enabled')),
                        Actions::make([
                            Action::make('view')
                                ->url(fn (): string => route('portal.show'))
                                ->icon('heroicon-m-arrow-top-right-on-square')
                                ->disabled(! Gate::check(Feature::KnowledgeManagement->getGateName()))
                                ->openUrlInNewTab(),
                        ])
                            ->visible(
                                fn (Get $get): bool => $get('knowledge_management_portal_enabled') &&
                                    ! is_null($get('knowledge_management_portal_primary_color')) &&
                                    ! is_null($get('knowledge_management_portal_rounding'))
                            )
                            ->columnSpanFull(),
                    ])->columns(2),
                Section::make('GDPR Banner Notice')
                    ->schema([
                        RichEditor::make('gdpr_banner_text')
                            ->label('GDPR Banner Text')
                            ->required()
                            ->json()
                            ->toolbarButtons(['link'])
                            ->columnSpanFull(),
                        Toggle::make('gdpr_privacy_policy')
                            ->label('Privacy Policy')
                            ->live()
                            ->columnSpanFull(),
                        TextInput::make('gdpr_privacy_policy_url')
                            ->label('Privacy Policy URL')
                            ->visible(fn (Get $get): mixed => $get('gdpr_privacy_policy'))
                            ->maxLength(255)
                            ->rules([new ValidUrl()]),
                        Toggle::make('gdpr_terms_of_use')
                            ->label('Terms of Use')
                            ->live()
                            ->columnSpanFull(),
                        TextInput::make('gdpr_terms_of_use_url')
                            ->label('Terms of Use URL')
                            ->visible(fn (Get $get): mixed => $get('gdpr_terms_of_use'))
                            ->maxLength(255)
                            ->rules([new ValidUrl()]),
                        Select::make('gdpr_banner_button_label')
                            ->options(GdprBannerButtonLabel::class)
                            ->enum(GdprBannerButtonLabel::class)
                            ->required()
                            ->label('GDPR Button Label'),
                        Toggle::make('gdpr_decline')
                            ->label('GDPR Decline')
                            ->live()
                            ->columnSpanFull(),
                        Select::make('gdpr_decline_value')
                            ->options(GdprDeclineOptions::class)
                            ->enum(GdprDeclineOptions::class)
                            ->visible(fn (Get $get): mixed => $get('gdpr_decline'))
                            ->label('GDPR Decline Option'),
                    ])
                    ->visible(fn (Get $get): mixed => $get('knowledge_management_portal_enabled')),
            ])
            ->disabled(! auth()->user()->can('settings.*.update'));
    }

    public function save(): void
    {
        if (! auth()->user()->can('settings.*.update')) {
            return;
        }

        parent::save();

        if (app(AiSupportAssistantSettings::class)->is_enabled && app(PortalSettings::class)->ai_support_assistant) {
            PrepareKnowledgeBaseVectorStore::dispatch();
        }
    }

    /**
     * @return array<Action|ActionGroup>
     */
    public function getFormActions(): array
    {
        if (! auth()->user()->can('settings.*.update')) {
            return [];
        }

        return parent::getFormActions();
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $aiDisclaimerSettings = app(AiDisclaimerSettings::class);

        return [
            ...$data,
            'ai_disclaimer_enabled' => $aiDisclaimerSettings->is_enabled,
            'ai_disclaimer_text' => $aiDisclaimerSettings->text,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $aiDisclaimerSettings = app(AiDisclaimerSettings::class);
        $aiDisclaimerSettings->is_enabled = $data['ai_disclaimer_enabled'] ?? $aiDisclaimerSettings->is_enabled;
        $aiDisclaimerSettings->text = $data['ai_disclaimer_text'] ?? $aiDisclaimerSettings->text;
        $aiDisclaimerSettings->save();

        unset($data['ai_disclaimer_enabled'], $data['ai_disclaimer_text']);

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
