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

namespace AidingApp\Contact\Filament\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ContactManagementResourceTable
{
    /**
     * Wires the query, labels and actions shared by the Contact Management tabs. These actions run outside the
     * resource's pages, so each one authorizes itself against the model policy.
     *
     * @param class-string<Resource> $resource
     */
    public static function configure(Table $table, string $resource): Table
    {
        $model = $resource::getModel();

        return $table
            ->query($model::query())
            ->modelLabel($resource::getModelLabel())
            ->pluralModelLabel($resource::getPluralModelLabel())
            ->recordUrl(function (Model $record) use ($resource): ?string {
                if ($resource::canView($record)) {
                    return $resource::getUrl('view', ['record' => $record]);
                }

                if ($resource::canEdit($record)) {
                    return $resource::getUrl('edit', ['record' => $record]);
                }

                return null;
            })
            ->headerActions([
                CreateAction::make()
                    ->url(fn (): string => $resource::getUrl('create'))
                    ->authorize('create', $model),
            ])
            ->recordActions([
                ViewAction::make()
                    ->url(fn (Model $record): string => $resource::getUrl('view', ['record' => $record]))
                    ->authorize('view'),
                EditAction::make()
                    ->url(fn (Model $record): string => $resource::getUrl('edit', ['record' => $record]))
                    ->authorize('update'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->authorize('deleteAny', $model)
                        ->authorizeIndividualRecords('delete'),
                ]),
            ]);
    }
}
