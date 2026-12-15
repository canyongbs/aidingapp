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

namespace AidingApp\InventoryManagement\Filament\Resources\MaintenanceProviders\Tables;

use AidingApp\InventoryManagement\Filament\Resources\MaintenanceProviders\MaintenanceProviderResource;
use AidingApp\InventoryManagement\Models\MaintenanceProvider;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class MaintenanceProvidersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->query(MaintenanceProvider::query())
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('maintenance_activities_count')
                    ->label('Activities Count')
                    ->default('0')
                    ->counts('maintenanceActivities'),
            ])
            ->recordUrl(fn (MaintenanceProvider $record): ?string => match (true) {
                MaintenanceProviderResource::canView($record) => MaintenanceProviderResource::getUrl('view', ['record' => $record]),
                MaintenanceProviderResource::canEdit($record) => MaintenanceProviderResource::getUrl('edit', ['record' => $record]),
                default => null,
            })
            ->headerActions([
                CreateAction::make()
                    ->authorize('create', MaintenanceProvider::class)
                    ->url(fn (): string => MaintenanceProviderResource::getUrl('create')),
            ])
            ->recordActions([
                ViewAction::make()
                    ->authorize('view')
                    ->url(fn (MaintenanceProvider $record): string => MaintenanceProviderResource::getUrl('view', ['record' => $record])),
                EditAction::make()
                    ->authorize('update')
                    ->url(fn (MaintenanceProvider $record): string => MaintenanceProviderResource::getUrl('edit', ['record' => $record])),
                DeleteAction::make()
                    ->authorize('delete')
                    ->hidden(fn (MaintenanceProvider $record): bool => $record->maintenanceActivities()->exists()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->authorize('deleteAny', MaintenanceProvider::class)
                        ->authorizeIndividualRecords('delete')
                        ->action(function (Collection $records): void {
                            $successfullyDeleted = 0;
                            $unsuccessfullyDeleted = 0;

                            foreach ($records as $record) {
                                assert($record instanceof MaintenanceProvider);

                                if ($record->maintenanceActivities()->exists()) {
                                    $unsuccessfullyDeleted++;

                                    continue;
                                }

                                $record->delete();
                                $successfullyDeleted++;
                            }

                            if ($successfullyDeleted > 0) {
                                Notification::make()
                                    ->title(__(':count maintenance providers has been deleted.', ['count' => $successfullyDeleted]))
                                    ->success()
                                    ->send();
                            }

                            if ($unsuccessfullyDeleted > 0) {
                                Notification::make()
                                    ->title(__(':count maintenance providers cannot be deleted as they are currently associated with assets.', ['count' => $unsuccessfullyDeleted]))
                                    ->danger()
                                    ->send();
                            }
                        }),
                ]),
            ]);
    }
}
