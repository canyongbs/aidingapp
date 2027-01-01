<?php

/*
<COPYRIGHT>

    Copyright © 2016-2027, Canyon GBS Inc. All rights reserved.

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

namespace AidingApp\ServiceManagement\Filament\Resources\ServiceRequests\Pages;

use AidingApp\Contact\Models\Organization;
use AidingApp\ServiceManagement\Enums\ServiceRequestAssignmentStatus;
use AidingApp\ServiceManagement\Enums\ServiceRequestCategory;
use AidingApp\ServiceManagement\Enums\SystemServiceRequestClassification;
use AidingApp\ServiceManagement\Filament\Resources\ServiceRequests\Actions\AddServiceRequestUpdateBulkAction;
use AidingApp\ServiceManagement\Filament\Resources\ServiceRequests\Actions\ChangeServiceRequestStatusBulkAction;
use AidingApp\ServiceManagement\Filament\Resources\ServiceRequests\ServiceRequestResource;
use AidingApp\ServiceManagement\Models\Scopes\AccessibleServiceRequests;
use AidingApp\ServiceManagement\Models\Scopes\ManagedServiceRequests;
use AidingApp\ServiceManagement\Models\ServiceRequest;
use AidingApp\ServiceManagement\Models\ServiceRequestPriority;
use AidingApp\ServiceManagement\Models\ServiceRequestStatus;
use AidingApp\ServiceManagement\Models\ServiceRequestType;
use AidingApp\ServiceManagement\Models\ServiceRequestTypeCategory;
use App\Filament\Tables\Columns\IdColumn;
use App\Models\Scopes\EducatableSort;
use App\Models\Scopes\OrderByFullName;
use App\Models\Scopes\WhereFullNameLike;
use App\Models\User;
use CodeWithDennis\FilamentSelectTree\SelectTree;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class ListServiceRequests extends ListRecords
{
    protected ?string $heading = 'Service Management';

    protected static string $resource = ServiceRequestResource::class;

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with([
                'latestInboundServiceRequestUpdate',
                'latestOutboundServiceRequestUpdate',
                'priority.sla',
                'assignedTo.user',
                'respondent.organization',
                'feedback',
                'status',
            ])
                ->when(! auth()->user()->isSuperAdmin(), function (Builder $query) {
                    $user = auth()->user();
                    assert($user instanceof User);

                    return $query->tap(new AccessibleServiceRequests($user));
                }))
            ->columns([
                IdColumn::make(),
                ViewColumn::make('service_request_number')
                    ->label('Service Request #')
                    ->view('filament.tables.columns.service-request.number')
                    ->searchable(['service_request_number', 'title'])
                    ->sortable(),
                TextColumn::make('priority.type.name')
                    ->label('Type')
                    ->sortable(query: function (Builder $query, string $direction): Builder {
                        $serviceRequest = new ServiceRequest();
                        $priority = new ServiceRequestPriority();
                        $type = new ServiceRequestType();

                        return $query
                            ->orderBy(
                                $type->newQuery()
                                    ->select($type->qualifyColumn('name'))
                                    ->join(
                                        $priority->getTable(),
                                        $priority->qualifyColumn($priority->type()->getForeignKeyName()),
                                        '=',
                                        $type->qualifyColumn($type->getKeyName())
                                    )
                                    ->whereColumn(
                                        $priority->qualifyColumn($priority->getKeyName()),
                                        $serviceRequest->qualifyColumn($serviceRequest->priority()->getForeignKeyName())
                                    )
                                    ->limit(1),
                                $direction
                            );
                    })
                    ->toggleable(),
                TextColumn::make('status.name')
                    ->label('Status')
                    ->badge()
                    ->color(fn (ServiceRequest $record): string => $record->status->color->value)
                    ->sortable()
                    ->toggleable(),
                ViewColumn::make('related_to')
                    ->label('Related To')
                    ->view('filament.tables.columns.service-request.related-to')
                    ->searchable(
                        query: fn (Builder $query, $search) => $query->whereHas(
                            'respondent',
                            fn (Builder $query) => $query->whereRaw('lower(full_name) like ?', ['%' . Str::lower($search) . '%'])
                        )
                    )
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->tap(new EducatableSort($direction)))
                    ->toggleable(),
                ViewColumn::make('sla')
                    ->label('SLA')
                    ->view('filament.tables.columns.service-request.sla')
                    ->toggleable(),
                ViewColumn::make('feedback_summary')
                    ->label('Feedback')
                    ->view('filament.tables.columns.service-request.feedback')
                    ->toggleable(),
                TextColumn::make('updated_at')
                    ->label('Updated')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label('Created')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('age')
                    ->label('Age')
                    ->state(fn (ServiceRequest $record): ?int => $record->created_at ? (int) $record->created_at->diffInDays(now()) : null)
                    ->formatStateUsing(fn (int $state): string => $state . ' ' . Str::plural('day', $state))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('created_at', $direction === 'asc' ? 'desc' : 'asc')),
            ])
            ->filters([
                SelectFilter::make('priority')
                    ->relationship('priority', 'name', fn (Builder $query) => $query->with('type')->whereRelation('type', 'deleted_at'))
                    ->getOptionLabelFromRecordUsing(fn (ServiceRequestPriority $record): string => "{$record->type->name} - {$record->name}")
                    ->multiple()
                    ->preload(),
                Filter::make('type')
                    ->label('Type')
                    ->schema([
                        SelectTree::make('types')
                            ->label('Type')
                            ->getTreeUsing(fn (): array => static::buildTypeTreeOptions())
                            ->multiple()
                            ->placeholder('All'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        ! empty($data['types']),
                        fn (Builder $query) => $query->whereHas(
                            'priority',
                            fn (Builder $query) => $query->whereIn('type_id', $data['types'])
                        )
                    ))
                    ->indicateUsing(
                        fn (array $data): ?string => empty($data['types'])
                            ? null
                            : 'Type: ' . ServiceRequestType::whereIn('id', $data['types'])->pluck('name')->implode(', ')
                    ),
                SelectFilter::make('status')
                    ->relationship('status', 'name')
                    ->default(
                        fn () => ServiceRequestStatus::query()
                            ->where(
                                'classification',
                                '!=',
                                SystemServiceRequestClassification::Closed
                            )
                            ->pluck('id')
                            ->toArray()
                    )
                    ->multiple()
                    ->preload(),
                Filter::make('category')
                    ->label('Category')
                    ->schema([
                        ToggleButtons::make('category')
                            ->label('Category')
                            ->options(ServiceRequestCategory::class)
                            ->grouped(),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['category'] ?? null),
                        fn (Builder $query) => $query->where(
                            'category',
                            $data['category']
                        )
                    ))
                    ->indicateUsing(function (array $data): ?string {
                        $category = filled($data['category'] ?? null)
                            ? ServiceRequestCategory::tryFrom($data['category'])
                            : null;

                        return $category ? 'Category: ' . $category->getLabel() : null;
                    }),
                SelectFilter::make('organization')
                    ->options(fn (): array => Organization::query()->withoutArchived()->orderBy('name')->pluck('name', 'id')->all())
                    ->modifyQueryUsing(fn (Builder $query, array $state): Builder => $query->when(
                        filled($state['values'] ?? null),
                        fn (Builder $query) => $query->whereHas(
                            'respondent',
                            fn (Builder $query): Builder => $query->whereHas(
                                'organization',
                                fn (Builder $query): Builder => $query->whereKey($state['values'])
                            )
                        )
                    ))
                    ->multiple()
                    ->searchable()
                    ->preload(),
                SelectFilter::make('assignedTo')
                    ->searchable()
                    ->preload()
                    ->options(fn (): array => [
                        '' => ['unassigned' => 'Unassigned'],
                        'Assigned to' => User::query()->tap(new OrderByFullName())->limit(50)->get()->pluck('full_name', 'id')->toArray(), // Initially load 50 users
                    ])
                    ->getOptionLabelUsing(fn (string $value): ?string => $value === 'unassigned'
                        ? 'Unassigned'
                        : User::query()->find($value)?->full_name)
                    ->getSearchResultsUsing(fn (string $search): array => ['Assigned To' => User::query()->tap(new WhereFullNameLike($search))->tap(new OrderByFullName())->take(50)->get()->pluck('full_name', 'id')->toArray()])
                    ->query(
                        fn (Builder $query, array $data) => $query
                            ->when(
                                empty($data['value']),
                                fn (Builder $baseQuery): Builder => $baseQuery
                            )
                            ->when(
                                $data['value'] === 'unassigned',
                                fn (Builder $baseQuery) => $baseQuery->whereDoesntHave('assignedTo', function (Builder $query): void {
                                    $query->where('status', ServiceRequestAssignmentStatus::Active);
                                })
                            )
                            ->when(
                                ! empty($data['value']) && $data['value'] !== 'unassigned',
                                fn (Builder $baseQuery) => $baseQuery->whereHas('assignedTo', function (Builder $assignedToQuery) use ($data): void {
                                    $assignedToQuery
                                        ->whereHas('user', fn (Builder $userQuery) => $userQuery->where('id', $data['value']));
                                })
                            )
                    ),
            ], layout: FiltersLayout::BeforeContent)
            ->recordUrl(fn (ServiceRequest $record): string => ServiceRequestResource::getUrl('view', ['record' => $record]))
            ->toolbarActions([
                BulkActionGroup::make([
                    ChangeServiceRequestStatusBulkAction::make(),
                    AddServiceRequestUpdateBulkAction::make(),
                    DeleteBulkAction::make()
                        ->action(function (Collection $records): void {
                            $deletedRecordsCount = ServiceRequest::query()
                                ->whereKey($records)
                                ->when(! auth()->user()->isSuperAdmin(), function (Builder $query): void {
                                    $user = auth()->user();
                                    assert($user instanceof User);

                                    $query->tap(new ManagedServiceRequests($user));
                                })
                                ->delete();

                            Notification::make()
                                ->title('Deleted ' . $deletedRecordsCount . ' service requests')
                                ->body(($deletedRecordsCount < $records->count()) ? ($records->count() - $deletedRecordsCount) . ' service requests were not deleted because you\'re not an auditor or manager of it.' : null)
                                ->success()
                                ->send();
                        })
                        ->fetchSelectedRecords(false),
                ]),
            ])
            ->defaultSort('created_at', 'desc')
            ->poll('60s');
    }

    /**
     * @param  bool  $withoutArchived
     * @param  array<int, string>|null  $allowedTypeIds
     *
     * @return array<int, array{name: string, value: string, children: array<int, mixed>}>
     */
    public static function buildTypeTreeOptions(bool $withoutArchived = false, ?array $allowedTypeIds = null): array
    {
        $categories = ServiceRequestTypeCategory::query()
            ->orderBy('sort')
            ->get()
            ->groupBy('parent_id');

        $types = ServiceRequestType::query()
            ->when($withoutArchived, fn (Builder $query): Builder => $query->withoutArchived())
            ->with('categories:id')
            ->orderBy('sort')
            ->get();

        // A type can belong to many categories, so it appears under each of them (and once at the
        // root if it belongs to none).
        $typesByCategory = [];
        $uncategorizedTypes = [];

        foreach ($types as $type) {
            $categorySortMap = $type->categorySortMap();

            if ($categorySortMap === []) {
                $uncategorizedTypes[] = $type;

                continue;
            }

            foreach ($categorySortMap as $categoryId => $sort) {
                $typesByCategory[$categoryId][] = ['type' => $type, 'sort' => $sort];
            }
        }

        /** @var Collection<int|string, Collection<int, ServiceRequestType>> $typesByCategory */
        $typesByCategory = collect($typesByCategory)->map(fn (array $group): Collection => collect($group)
            ->sortBy('sort')
            ->map(fn (array $entry): ServiceRequestType => $entry['type'])
            ->values());

        $tree = collect($categories->get('', collect()))
            ->map(fn (ServiceRequestTypeCategory $category): array => static::buildCategoryNode($category, $categories, $typesByCategory))
            ->filter(fn (array $node): bool => ! empty($node['children']))
            ->values()
            ->all();

        $uncategorizedTypes = collect($uncategorizedTypes)
            ->map(fn (ServiceRequestType $type): array => [
                'name' => $type->name,
                'value' => $type->getKey(),
                'children' => [],
            ])
            ->all();

        $fullTree = array_merge($uncategorizedTypes, $tree);

        if ($allowedTypeIds === null) {
            return $fullTree;
        }

        return static::filterTypeTreeOptionsByTypeIds($fullTree, $allowedTypeIds);
    }

    /**
     * @param  array<int, array{name: string, value: string, children: array<int, mixed>}>  $tree
     * @param  array<int, string>  $allowedTypeIds
     *
     * @return array<int, array{name: string, value: string, children: array<int, mixed>}>
     */
    protected static function filterTypeTreeOptionsByTypeIds(array $tree, array $allowedTypeIds): array
    {
        $normalizedAllowedTypeIds = array_map(static fn (string $typeId): string => (string) $typeId, $allowedTypeIds);
        $filteredTree = [];

        foreach ($tree as $node) {
            $children = $node['children'];
            $filteredChildren = static::filterTypeTreeOptionsByTypeIds($children, $normalizedAllowedTypeIds);

            $isLeafNode = empty($children);
            $isAllowedLeaf = $isLeafNode && in_array((string) $node['value'], $normalizedAllowedTypeIds, true);

            if (! $isAllowedLeaf && empty($filteredChildren)) {
                continue;
            }

            $node['children'] = $filteredChildren;

            $filteredTree[] = $node;
        }

        return $filteredTree;
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }

    /**
     * @param  Collection<(int|string), mixed>  $categoriesByParent
     * @param  Collection<(int|string), mixed>  $typesByCategory
     *
     * @return array{name: string, value: string, children: array<int, mixed>}
     */
    protected static function buildCategoryNode(
        ServiceRequestTypeCategory $category,
        Collection $categoriesByParent,
        Collection $typesByCategory,
    ): array {
        $childCategories = $categoriesByParent->get($category->getKey(), collect())
            ->map(fn (ServiceRequestTypeCategory $child): array => static::buildCategoryNode($child, $categoriesByParent, $typesByCategory))
            ->filter(fn (array $node): bool => ! empty($node['children']))
            ->values()
            ->all();

        $childTypes = $typesByCategory->get($category->getKey(), collect())
            ->map(fn (ServiceRequestType $type): array => [
                'name' => $type->name,
                'value' => $type->getKey(),
                'children' => [],
            ])
            ->all();

        return [
            'name' => $category->name,
            'value' => 'category_' . $category->getKey(),
            'children' => array_merge($childCategories, $childTypes),
        ];
    }
}
