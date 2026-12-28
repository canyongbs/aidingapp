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

namespace AidingApp\ServiceManagement\Filament\Actions;

use AidingApp\ServiceManagement\Actions\RecordServiceRequestAssignmentRemovalHistory;
use AidingApp\ServiceManagement\Enums\ServiceRequestAssignmentStatus;
use AidingApp\ServiceManagement\Filament\Resources\ServiceRequests\Pages\ListServiceRequests;
use AidingApp\ServiceManagement\Filament\Resources\ServiceRequests\ServiceRequestResource;
use AidingApp\ServiceManagement\Models\Scopes\ManagesServiceRequestType;
use AidingApp\ServiceManagement\Models\ServiceRequest;
use AidingApp\ServiceManagement\Models\ServiceRequestPriority;
use AidingApp\ServiceManagement\Models\ServiceRequestType;
use AidingApp\ServiceManagement\Notifications\ServiceRequestReclassified;
use App\Models\Scopes\OrderByFullName;
use App\Models\Scopes\WhereFullNameLike;
use App\Models\User;
use CodeWithDennis\FilamentSelectTree\SelectTree;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Throwable;

class ReclassifyServiceRequestAction extends Action
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Reclassify')
            ->authorize('update')
            ->modalSubmitActionLabel('Reclassify')
            ->modalHeading(fn (ServiceRequest $record): HtmlString => new HtmlString(
                'Reclassify Service Request<br><span class="text-sm font-normal text-gray-500">' . $record->service_request_number . '</span>'
            ))
            ->modalDescription('Reclassify this request to a different service request type. The selected type determines the responsible department, assignment rules, and communication templates.')
            ->schema([
                Section::make('Assignment')
                    ->schema(fn (ServiceRequest $record): array => [
                        SelectTree::make('type_id')
                            ->label('Type')
                            ->getTreeUsing(fn (): array => ListServiceRequests::buildTypeTreeOptions(
                                withoutArchived: true,
                                allowedTypeIds: ServiceRequestType::query()
                                    ->withoutArchived()
                                    ->whereKeyNot($record->priority->type->getKey())
                                    ->pluck('id')
                                    ->all(),
                            ))
                            ->searchable()
                            ->afterStateUpdated(function (?string $state, Set $set, ServiceRequest $record): void {
                                if (! $state) {
                                    $set('priority_id', null);

                                    return;
                                }

                                $currentPriorityName = $record->priority?->name;

                                $matchingPriority = ServiceRequestPriority::query()
                                    ->where('type_id', $state)
                                    ->where('name', $currentPriorityName)
                                    ->first();

                                $set('priority_id', $matchingPriority?->getKey());
                            })
                            ->required()
                            ->live()
                            ->exists(ServiceRequestType::class, 'id'),

                        ToggleButtons::make('priority_id')
                            ->label('Priority')
                            ->options(fn (Get $get) => ServiceRequestPriority::query()
                                ->where('type_id', $get('type_id'))
                                ->orderBy('order')
                                ->pluck('name', 'id'))
                            ->inline()
                            ->required()
                            ->visible(fn (Get $get): bool => filled($get('type_id'))),

                        ToggleButtons::make('assignment_method')
                            ->label('Assignment Method')
                            ->options([
                                'default' => 'Default',
                                'override' => 'Override',
                            ])
                            ->default('default')
                            ->inline()
                            ->required()
                            ->live()
                            ->helperText(fn (Get $get): string => $get('assignment_method') === 'override'
                                ? 'Override lets you manually assign the request to a specific eligible agent.'
                                : 'Default applies the assignment rules configured for the selected service request type.'),

                        Select::make('assign_to')
                            ->label('Assign To')
                            ->visible(fn (Get $get): bool => $get('assignment_method') === 'override')
                            ->required(fn (Get $get): bool => $get('assignment_method') === 'override')
                            ->searchable()
                            ->options(
                                fn (Get $get): array => User::query()
                                    ->tap(new ManagesServiceRequestType((string) $get('type_id')))
                                    ->tap(new OrderByFullName())
                                    ->limit(50)
                                    ->get()
                                    ->pluck('full_name', 'id')
                                    ->all()
                            )
                            ->getSearchResultsUsing(fn (string $search, Get $get): array => User::query()
                                ->tap(new ManagesServiceRequestType((string) $get('type_id')))
                                ->when(filled($search), fn (Builder $query) => $query->tap(new WhereFullNameLike($search)))
                                ->tap(new OrderByFullName())
                                ->limit(50)
                                ->get()
                                ->pluck('full_name', 'id')
                                ->all())
                            ->getOptionLabelUsing(fn ($value): ?string => User::find($value)?->full_name),
                    ]),
            ])
            ->action(function (array $data, ServiceRequest $record): void {
                $previousTypeName = $record->priority->type->name;

                try {
                    DB::beginTransaction();

                    $removedAssignment = $record->assignedTo()->first();

                    $record->assignments()
                        ->where('status', ServiceRequestAssignmentStatus::Active)
                        ->update(['status' => ServiceRequestAssignmentStatus::Inactive]);

                    $record->priority_id = $data['priority_id'];
                    $record->save();
                    $record->refresh();

                    if ($data['assignment_method'] === 'override') {
                        $assignmentData = [
                            'user_id' => $data['assign_to'],
                            'assigned_by_id' => auth()->id(),
                            'assigned_by_type' => auth()->user()?->getMorphClass(),
                            'assigned_at' => now(),
                            'status' => ServiceRequestAssignmentStatus::Active,
                        ];

                        $record->assignments()->create($assignmentData);
                    } else {
                        $record->priority->type
                            ->assignment_type
                            ->getAssignerClass()
                            ?->execute($record);
                    }

                    if ($removedAssignment && ! $record->assignedTo()->exists()) {
                        app(RecordServiceRequestAssignmentRemovalHistory::class)($record, $removedAssignment);
                    }

                    DB::commit();
                } catch (Throwable $exception) {
                    DB::rollBack();

                    report($exception);

                    Notification::make()
                        ->title('Something went wrong reclassifying the service request.')
                        ->danger()
                        ->send();

                    $record->refresh();

                    $this->failure();

                    return;
                }

                $user = auth()->user();
                assert($user instanceof User);

                $user->notify(new ServiceRequestReclassified($record, $previousTypeName, $record->priority->type->name));

                Notification::make()
                    ->title('Service request reclassified successfully.')
                    ->success()
                    ->send();
            })
            ->successRedirectUrl(fn (): string => ServiceRequestResource::getUrl('index'));
    }
}
