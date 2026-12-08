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

namespace AidingApp\InventoryManagement\Filament\Resources\AssetStatuses;

use AidingApp\InventoryManagement\Filament\Resources\AssetStatuses\Pages\CreateAssetStatus;
use AidingApp\InventoryManagement\Filament\Resources\AssetStatuses\Pages\ViewAssetStatus;
use AidingApp\InventoryManagement\Models\AssetStatus;
use App\Enums\AssetManagementTab;
use App\Filament\Pages\ManageAssetManagement;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;

class AssetStatusResource extends Resource
{
    protected static ?string $model = AssetStatus::class;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-tag';

    protected static ?string $navigationLabel = 'Statuses';

    protected static ?int $navigationSort = 20;

    protected static bool $shouldRegisterNavigation = false;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->autofocus()
                    ->required()
                    ->maxLength(255)
                    ->string()
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->withoutTrashed()),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('classification')
                    ->searchable()
                    ->sortable(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->authorize(fn (): bool => auth()->user()?->can('create', AssetStatus::class) ?? false)
                    ->visible(fn (): bool => auth()->user()?->can('create', AssetStatus::class) ?? false)
                    ->url(fn (): string => static::getUrl('create')),
            ])
            ->recordActions([
                ViewAction::make()
                    ->authorize(fn (AssetStatus $record): bool => auth()->user()?->can('view', $record) ?? false)
                    ->visible(fn (AssetStatus $record): bool => auth()->user()?->can('view', $record) ?? false)
                    ->url(fn (AssetStatus $record): string => static::getUrl('view', ['record' => $record])),
                EditAction::make()
                    ->authorize(fn (AssetStatus $record): bool => auth()->user()?->can('update', $record) ?? false)
                    ->visible(fn (AssetStatus $record): bool => auth()->user()?->can('update', $record) ?? false)
                    ->url(fn (AssetStatus $record): string => static::getUrl('view', ['record' => $record])),
                DeleteAction::make()
                    ->authorize(fn (AssetStatus $record): bool => auth()->user()?->can('delete', $record) ?? false)
                    ->visible(fn (AssetStatus $record): bool => auth()->user()?->can('delete', $record) ?? false),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->authorize(fn (): bool => auth()->user()?->can('deleteAny', AssetStatus::class) ?? false)
                        ->authorizeIndividualRecords('delete'),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'create' => CreateAssetStatus::route('/create'),
            'view' => ViewAssetStatus::route('/{record}'),
        ];
    }

    public static function getIndexUrl(array $parameters = [], bool $isAbsolute = true, ?string $panel = null, ?Model $tenant = null, bool $shouldGuessMissingParameters = false): string
    {
        return ManageAssetManagement::getUrl(['tab' => AssetManagementTab::Statuses->value], $isAbsolute, $panel, $tenant);
    }
}
