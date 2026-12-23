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

namespace AidingApp\ServiceManagement\Filament\Resources\ServiceRequestTypes\Pages;

use AidingApp\ServiceManagement\Enums\ServiceRequestTypeAssignmentTypes;
use AidingApp\ServiceManagement\Enums\SystemServiceRequestClassification;
use AidingApp\ServiceManagement\Filament\Resources\ServiceRequests\Schemas\Components\ServiceRequestStatusSelect;
use AidingApp\ServiceManagement\Filament\Resources\ServiceRequestTypes\Schemas\Components\ExcludedDepartmentsSelect;
use AidingApp\ServiceManagement\Filament\Resources\ServiceRequestTypes\Schemas\Components\ExcludedGroupsSelect;
use AidingApp\ServiceManagement\Filament\Resources\ServiceRequestTypes\Schemas\Components\ExcludedUsersSelect;
use AidingApp\ServiceManagement\Filament\Resources\ServiceRequestTypes\ServiceRequestTypeResource;
use AidingApp\ServiceManagement\Models\Scopes\ManagesServiceRequestType;
use AidingApp\ServiceManagement\Models\Scopes\SelectableServiceRequestStatuses;
use AidingApp\ServiceManagement\Models\ServiceRequestStatus;
use AidingApp\ServiceManagement\Models\ServiceRequestType;
use AidingApp\ServiceManagement\Rules\ServiceRequestTypeAssignmentsIndividualUserMustBeAManager;
use AidingApp\ServiceManagement\Services\ServiceRequestType\NoEligibleAssigneeWarning;
use App\Enums\Feature;
use App\Features\AutomatedAssignmentExclusionsFeature;
use App\Filament\Forms\Components\Heading;
use App\Filament\Forms\Components\Paragraph;
use App\Filament\Forms\Components\UserSelect;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;

class EditServiceRequestTypeAssignments extends EditRecord
{
    protected static string $resource = ServiceRequestTypeResource::class;

    protected static ?string $title = 'Assignments';

    protected static ?string $breadcrumb = 'Assignments';

    protected static ?string $navigationLabel = 'Assignments';

    public function getRelationManagers(): array
    {
        // Needed to prevent Filament from loading the relation managers on this page.
        return [];
    }

    public function form(Schema $schema): Schema
    {
        $record = $this->record;

        assert($record instanceof ServiceRequestType);

        $defaultStatusId = ServiceRequestStatus::query()
            ->tap(new SelectableServiceRequestStatuses())
            ->where('classification', SystemServiceRequestClassification::Open)
            ->orderBy('sort')
            ->value('id');

        $usesAutomatedAssignment = function (Get $get): bool {
            $assignmentType = $get('assignment_type');

            return $assignmentType instanceof ServiceRequestTypeAssignmentTypes && $assignmentType->usesAutomatedAssignment();
        };

        return $schema
            ->components([
                Section::make()
                    ->columns()
                    ->schema([
                        Heading::make()
                            ->content('Assignments'),
                        Paragraph::make()
                            ->content('This page is used to configure the assignment methodology for this service request type.'),
                        Radio::make('assignment_type')
                            ->live()
                            ->columnSpanFull()
                            ->label(
                                new HtmlString(
                                    view('service-management::filament.forms.assignment-type-label')->render()
                                )
                            )
                            ->options(ServiceRequestTypeAssignmentTypes::class)
                            ->enum(ServiceRequestTypeAssignmentTypes::class)
                            ->descriptions(
                                collect(ServiceRequestTypeAssignmentTypes::cases())
                                    ->mapWithKeys(fn (ServiceRequestTypeAssignmentTypes $assignmentType): array => [$assignmentType->value => $assignmentType->getDescription()])
                                    ->toArray()
                            )
                            ->required(),
                        UserSelect::make('assignment_type_individual_id')
                            ->label('Assignment Individual')
                            ->columnSpanFull()
                            ->relationship(
                                name: 'assignmentTypeIndividual',
                                modifyQueryUsing: function (Builder $query): void {
                                    $query->tap(new ManagesServiceRequestType($this->record->getKey()));
                                }
                            )
                            ->preload()
                            ->required()
                            ->rules(fn (ServiceRequestType $record): array => [new ServiceRequestTypeAssignmentsIndividualUserMustBeAManager($record)])
                            ->visible(fn (Get $get): bool => $get('assignment_type') === ServiceRequestTypeAssignmentTypes::Individual),
                        ...(AutomatedAssignmentExclusionsFeature::active() ? [
                            ExcludedUsersSelect::make($record)
                                ->columnSpanFull()
                                ->visible($usesAutomatedAssignment),
                            ExcludedDepartmentsSelect::make($record)
                                ->columnSpanFull()
                                ->visible($usesAutomatedAssignment),
                            ExcludedGroupsSelect::make($record)
                                ->columnSpanFull()
                                ->visible($usesAutomatedAssignment),
                        ] : []),
                        Toggle::make('is_automated_status_change_enabled')
                            ->label('Automated Status Change')
                            ->columnSpanFull()
                            ->live()
                            ->visible(fn (Get $get): bool => filled($get('assignment_type'))
                                && $get('assignment_type') !== ServiceRequestTypeAssignmentTypes::None)
                            ->afterStateUpdated(function (bool $state, Get $get, Set $set) use ($defaultStatusId): void {
                                if ($state && blank($get('automated_status_id'))) {
                                    $set('automated_status_id', $defaultStatusId);
                                }
                            }),
                        ServiceRequestStatusSelect::make('automated_status_id', selectedId: $record->automated_status_id)
                            ->required()
                            ->columnSpanFull()
                            ->visible(fn (Get $get): bool => $get('assignment_type') !== ServiceRequestTypeAssignmentTypes::None
                                && (bool) $get('is_automated_status_change_enabled')),
                        Toggle::make('is_live_chat_enabled')
                            ->label('Live Chat')
                            ->columnSpanFull()
                            ->live()
                            ->visible(fn (): bool => Gate::check(Feature::RealtimeChat->getGateName())),
                        Select::make('max_simultaneous_chats')
                            ->label('Maximum Simultaneous Chats')
                            ->options([
                                null => 'Unlimited',
                                1 => '1',
                                2 => '2',
                                3 => '3',
                                4 => '4',
                                5 => '5',
                            ])
                            ->placeholder('Unlimited')
                            ->columnSpanFull()
                            ->visible(fn (Get $get): bool => $get('is_live_chat_enabled') && Gate::check(Feature::RealtimeChat->getGateName())),
                    ]),
            ]);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['is_automated_status_change_enabled'] = filled($data['automated_status_id'] ?? null);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (! ($data['is_automated_status_change_enabled'] ?? false)) {
            $data['automated_status_id'] = null;
        }

        unset($data['is_automated_status_change_enabled']);

        return $data;
    }

    protected function afterSave(): void
    {
        $record = $this->getRecord();

        assert($record instanceof ServiceRequestType);

        NoEligibleAssigneeWarning::sendIfNeeded($record);
    }
}
