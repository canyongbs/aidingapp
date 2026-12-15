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

namespace App\Filament\Resources\Tags\Tables;

use App\Filament\Resources\Tags\TagResource;
use App\Models\Contracts\HasTags;
use App\Models\Tag;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

class TagsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => TagResource::getEloquentQuery())
            ->columns([
                TextColumn::make('name'),
                TextColumn::make('type')
                    ->formatStateUsing(
                        function (?string $state): ?string {
                            if (blank($state)) {
                                return null;
                            }

                            $model = Relation::getMorphedModel($state);

                            return $model && is_subclass_of($model, HasTags::class) ? $model::getTagLabel() : $state;
                        }
                    ),
            ])
            ->recordUrl(fn (Model $record): ?string => TagResource::canEdit($record)
                ? TagResource::getUrl('edit', ['record' => $record])
                : null)
            ->headerActions([
                CreateAction::make()
                    ->authorize('create', Tag::class)
                    ->url(fn (): string => TagResource::getUrl('create')),
            ])
            ->recordActions([
                EditAction::make()
                    ->authorize('update')
                    ->url(fn (Model $record): string => TagResource::getUrl('edit', ['record' => $record])),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->authorize('deleteAny', Tag::class)
                        ->authorizeIndividualRecords('delete'),
                ]),
            ]);
    }
}
