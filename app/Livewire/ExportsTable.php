<?php

/*
<COPYRIGHT>

    Copyright © 2016-2026, Canyon GBS Inc. All rights reserved.

    Aiding App® is licensed under the Elastic License 2.0. For more details,
    see <https://github.com/canyongbs/aidingapp/blob/main/LICENSE.>

</COPYRIGHT>
*/

namespace App\Livewire;

use App\Enums\Feature;
use App\Models\Export;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Component;

class ExportsTable extends Component implements HasActions, HasForms, HasTable
{
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;

    public function table(Table $table): Table
    {
        return $table
            ->query(Export::query()->with('user')->whereNotIn('exporter', Feature::getDisabledImporterAndExporterClasses()))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('requestor')
                    ->getStateUsing(function (Export $record): ?string {
                        return $record->user->name ?? null;
                    }),
                TextColumn::make('exporter')
                    ->label('Export Name')
                    ->getStateUsing(function (Export $record): string {
                        if (defined($record->exporter . '::EXPORT_NAME')) {
                            return constant($record->exporter . '::EXPORT_NAME') . ' Export';
                        }

                        return Str::of(class_basename($record->exporter))
                            ->replaceLast('Exporter', '')
                            ->headline() . ' Export';
                    }),
                TextColumn::make('created_at')
                    ->label('Date Started')
                    ->dateTime(),
                TextColumn::make('completed_at')
                    ->label('Date Completed')
                    ->dateTime(),
            ])->recordActions([
                Action::make('download')
                    ->label('Download')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->url(fn (Export $record) => url()->signedRoute('exports.download', $record))
                    ->visible(fn (Export $record): bool => $record->completed_at !== null && auth()->user()->can('import_export.import')),
            ]);
    }

    public function render(): View
    {
        return view('livewire.import-export-table');
    }
}
