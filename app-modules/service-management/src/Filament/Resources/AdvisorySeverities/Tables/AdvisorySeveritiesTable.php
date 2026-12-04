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

namespace AidingApp\ServiceManagement\Filament\Resources\AdvisorySeverities\Tables;

use AidingApp\ServiceManagement\Filament\Resources\AdvisorySeverities\AdvisorySeverityResource;
use AidingApp\ServiceManagement\Models\AdvisorySeverity;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

class AdvisorySeveritiesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->query(AdvisorySeverity::query())
            ->columns([
                TextColumn::make('name')
                    ->label('Name')
                    ->searchable()
                    ->sortable(),
                ColorColumn::make('rgb_color')
                    ->label('Color'),
            ])
            ->description('Severities are ranked from highest (top) to lowest (bottom). The portal sorts advisories by this ranking.')
            ->defaultSort('sort')
            ->reorderable('sort', fn (): bool => Auth::user()?->can('reorder', AdvisorySeverity::class) ?? false)
            ->headerActions([
                CreateAction::make()
                    ->authorize('create', AdvisorySeverity::class)
                    ->url(fn (): string => AdvisorySeverityResource::getUrl('create')),
            ])
            ->recordActions([
                ViewAction::make()
                    ->authorize('view')
                    ->url(fn (AdvisorySeverity $record): string => AdvisorySeverityResource::getUrl('view', ['record' => $record])),
                EditAction::make()
                    ->authorize('update')
                    ->url(fn (AdvisorySeverity $record): string => AdvisorySeverityResource::getUrl('edit', ['record' => $record])),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->authorize('deleteAny', AdvisorySeverity::class)
                        ->authorizeIndividualRecords('delete')
                        ->action(function (Collection $records): void {
                            /** @var Collection<int, AdvisorySeverity> $records */
                            $deletedAdvisorySeveritiesCount = AdvisorySeverity::query()
                                ->whereKey($records->modelKeys())
                                ->whereDoesntHave('advisories')
                                ->delete();

                            Notification::make()
                                ->title('Deleted ' . $deletedAdvisorySeveritiesCount . ' advisory severities')
                                ->body(($deletedAdvisorySeveritiesCount < $records->count()) ? ($records->count() - $deletedAdvisorySeveritiesCount) . ' advisory severities were not deleted because they have advisories.' : null)
                                ->success()
                                ->send();
                        }),
                ]),
            ]);
    }
}
