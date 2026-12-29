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

namespace AidingApp\KnowledgeBase\Filament\Resources\KnowledgeBaseItems\Pages;

use AidingApp\KnowledgeBase\Filament\Actions\AssignManagerBulkAction;
use AidingApp\KnowledgeBase\Filament\Resources\KnowledgeBaseItems\KnowledgeBaseItemResource;
use AidingApp\KnowledgeBase\Models\KnowledgeBaseCategory;
use AidingApp\KnowledgeBase\Models\KnowledgeBaseItem;
use AidingApp\KnowledgeBase\Models\KnowledgeBaseStatus;
use App\Features\KnowledgeBaseItemNotesFeature;
use App\Filament\Tables\Columns\IdColumn;
use App\Models\Scopes\TagsForClass;
use App\Models\Tag;
use CodeWithDennis\FilamentSelectTree\SelectTree;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ReplicateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Section;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class ListKnowledgeBaseItems extends ListRecords
{
    protected ?string $heading = 'Knowledge Base';

    protected static string $resource = KnowledgeBaseItemResource::class;

    public function table(Table $table): Table
    {
        return $table
            ->splitSearchTerms(false)
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount([
                'votes',
                'votes as helpful_votes_count' => fn (Builder $query) => $query->where('is_helpful', true),
            ])->with(['managers', 'concerns', 'category.parentCategoryWithAncestors']))
            ->columns([
                IdColumn::make(),
                TextColumn::make('title')
                    ->label('Title')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereRaw(
                            "search_vector @@ plainto_tsquery('english', ?)",
                            [$search]
                        );
                    })
                    ->sortable()
                    ->description(fn (KnowledgeBaseItem $record): ?string => $record->category?->getPath()),
                TextColumn::make('rating')
                    ->label('Rating')
                    ->toggleable()
                    ->getStateUsing(function (KnowledgeBaseItem $record): string {
                        $totalVotes = $record->votes_count;

                        if ($totalVotes === 0) {
                            return 'Unrated';
                        }

                        return (int) round(($record->getAttribute('helpful_votes_count') / $totalVotes) * 100) . '%';
                    }),
                IconColumn::make('health')
                    ->label('Health')
                    ->toggleable()
                    ->boolean(),
                TextColumn::make('status.name')
                    ->label('Status')
                    ->badge()
                    ->toggleable()
                    ->sortable(),
                TextColumn::make('public')
                    ->label('Public')
                    ->toggleable()
                    ->sortable()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Yes' : 'No'),
                TextColumn::make('created_at')
                    ->label('Created')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label('Last Updated')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('tags.name')
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->relationship('status', 'name')
                    ->multiple()
                    ->preload(),
                Filter::make('category')
                    ->label('Category')
                    ->schema([
                        // Workaround for codewithdennis/filament-select-tree v4.2.3, which drops
                        // orphaned records (a child whose parent is excluded, e.g. soft-deleted)
                        // when promoting them to the root. Build the tree ourselves via
                        // getTreeUsing() instead of query(); revert once the fix is released:
                        // https://github.com/CodeWithDennis/filament-select-tree/pull/221
                        SelectTree::make('categories')
                            ->label('Category')
                            ->getTreeUsing(fn (): array => static::buildCategoryTreeOptions())
                            ->enableBranchNode()
                            ->multiple()
                            ->searchable()
                            ->placeholder('All'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        ! empty($data['categories']),
                        fn (Builder $query) => $query->whereIn('category_id', $data['categories'])
                    ))
                    ->indicateUsing(
                        fn (array $data): ?string => empty($data['categories'])
                            ? null
                            : 'Category: ' . KnowledgeBaseCategory::query()
                                ->whereIn('id', $data['categories'])
                                ->pluck('name')
                                ->implode(', ')
                    ),
                Filter::make('public')
                    ->schema([
                        ToggleButtons::make('value')
                            ->label('Public')
                            ->boolean()
                            ->inline(),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query->when(
                            filled($data['value'] ?? null),
                            fn (Builder $query): Builder => $query->where('public', (bool) $data['value']),
                        );
                    })
                    ->indicateUsing(function (array $data): array {
                        if (blank($data['value'] ?? null)) {
                            return [];
                        }

                        return [Indicator::make('Public: ' . ($data['value'] ? 'Yes' : 'No'))];
                    }),
                Filter::make('created_at')
                    ->label('Created After')
                    ->schema([
                        DatePicker::make('created_after')
                            ->native(false)
                            ->format('d-m-Y'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['created_after'],
                                fn (Builder $query, $date): Builder => $query->whereDate('created_at', '>=', $date),
                            );
                    }),
                Filter::make('updated_at')
                    ->label('Updated After')
                    ->schema([
                        DatePicker::make('updated_after')
                            ->native(false)
                            ->format('d-m-Y'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['updated_after'],
                                fn (Builder $query, $date): Builder => $query->whereDate('updated_at', '>=', $date),
                            );
                    }),
            ], layout: FiltersLayout::BeforeContent)
            ->recordActions([
                ReplicateAction::make()
                    ->authorize('create', KnowledgeBaseItem::class)
                    ->slideOver()
                    ->mutateRecordDataUsing(function (array $data, KnowledgeBaseItem $record): array {
                        $data['tags'] = $record->tags()->pluck('id')->toArray();

                        return $data;
                    })
                    ->schema([
                        Section::make()
                            ->schema([
                                TextInput::make('title')
                                    ->label('Article Title')
                                    ->required()
                                    ->string(),
                                Toggle::make('public')
                                    ->label('Public')
                                    ->default(false)
                                    ->onColor('success')
                                    ->offColor('gray'),
                                // TODO: Cleanup Task (knowledge-base-item-notes): Delete this field entirely; the notes column is dropped when the flag is removed.
                                Textarea::make('notes')
                                    ->label('Notes')
                                    ->string()
                                    ->hidden(fn (): bool => KnowledgeBaseItemNotesFeature::active()),
                                Select::make('tags')
                                    ->options(
                                        fn () => Tag::query()->tap(new TagsForClass(new KnowledgeBaseItem()))->limit(50)->pluck('name', 'id')
                                    )
                                    ->searchable()
                                    ->getOptionLabelUsing(fn ($value): ?string => filled($value)
                                        ? Tag::query()
                                            ->whereKey($value)
                                            ->value('name')
                                        : null)
                                    ->preload()
                                    ->multiple()
                                    ->columnSpanFull(),
                            ]),
                        Section::make()
                            ->schema([
                                Select::make('status_id')
                                    ->label('Status')
                                    ->relationship('status', 'name')
                                    ->searchable()
                                    ->preload()
                                    ->exists((new KnowledgeBaseStatus())->getTable(), (new KnowledgeBaseStatus())->getKeyName()),
                                Select::make('category_id')
                                    ->label('Category')
                                    ->relationship('category', 'name')
                                    ->searchable()
                                    ->preload()
                                    ->exists((new KnowledgeBaseCategory())->getTable(), (new KnowledgeBaseCategory())->getKeyName()),
                            ]),
                    ])
                    ->after(function (array $data, KnowledgeBaseItem $replica, KnowledgeBaseItem $record): void {
                        $replica->tags()->attach($data['tags'] ?? []);

                        $media = $record->getMedia('article_details');
                        $uuidMap = [];

                        foreach ($media as $mediaItem) {
                            $newMedia = $mediaItem->copy($replica, 'article_details');
                            $uuidMap[$mediaItem->uuid] = $newMedia->uuid;
                        }

                        if (! empty($uuidMap) && is_array($replica->article_details)) {
                            $details = $replica->article_details;
                            $json = json_encode($details);

                            foreach ($uuidMap as $oldUuid => $newUuid) {
                                $json = str_replace($oldUuid, $newUuid, $json);
                            }

                            $replica->article_details = json_decode($json, associative: true);
                        }

                        $replica->save();
                    })
                    ->excludeAttributes(fn (): array => [
                        'public_id',
                        'views_count',
                        'upvotes_count',
                        'my_upvotes_count',
                        'search_vector',
                        'votes_count',
                        'helpful_votes_count',
                        'expires_at',
                        // TODO: Cleanup Task (knowledge-base-item-notes): Remove the notes exclusion; the notes column is dropped when the flag is removed.
                        ...(KnowledgeBaseItemNotesFeature::active() ? ['notes'] : []),
                    ])
                    ->successNotificationTitle('Article duplicated successfully!'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    AssignManagerBulkAction::make(),
                    DeleteBulkAction::make()
                        ->authorizeIndividualRecords('delete'),
                ]),
            ])
            ->defaultSort('updated_at', 'desc');
    }

    /**
     * Build the nested option tree a `SelectTree` expects from the self-referencing
     * (parent/child) `KnowledgeBaseCategory` model, so managed subcategories are shown
     * instead of a flat list.
     *
     * @return array<int, array{name: string, value: string, children: array<int, mixed>}>
     */
    public static function buildCategoryTreeOptions(): array
    {
        $records = KnowledgeBaseCategory::query()
            ->orderBy('sort')
            ->get();

        $presentKeys = $records
            ->map(fn (KnowledgeBaseCategory $record): string => (string) $record->getKey())
            ->flip()
            ->all();

        $recordsByParent = $records
            ->groupBy(function (KnowledgeBaseCategory $record) use ($presentKeys): string {
                $parentKey = (string) $record->parent_id;

                // Promote records whose parent is absent from the result set (e.g. a
                // soft-deleted parent category) to the root so their still-active
                // descendants remain reachable instead of being stranded under a key
                // the recursion never visits.
                return isset($presentKeys[$parentKey]) ? $parentKey : '';
            });

        return static::buildCategoryTreeNodes($recordsByParent, '');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->disabled(fn (): bool => ! auth()->user()->can('knowledge_base_item.create'))
                ->modalHeading('New Article')
                ->createAnother(false)
                ->slideOver()
                ->successRedirectUrl(fn (Model $record): string => KnowledgeBaseItemResource::getUrl('edit', ['record' => $record])),
        ];
    }

    /**
     * @param  Collection<int|string, EloquentCollection<int, KnowledgeBaseCategory>>  $recordsByParent
     *
     * @return array<int, array{name: string, value: string, children: array<int, mixed>}>
     */
    protected static function buildCategoryTreeNodes(
        Collection $recordsByParent,
        string $parentKey,
    ): array {
        return $recordsByParent
            ->get($parentKey, collect())
            ->map(fn (KnowledgeBaseCategory $record): array => [
                'name' => $record->name,
                'value' => $record->getKey(),
                'children' => static::buildCategoryTreeNodes($recordsByParent, (string) $record->getKey()),
            ])
            ->values()
            ->all();
    }
}
