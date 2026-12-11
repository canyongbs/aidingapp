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
use App\Models\Import;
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
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Component;

class ImportsTable extends Component implements HasActions, HasForms, HasTable
{
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;

    /**
     * @var array<int|string, bool>
     */
    protected array $importFileExistsCache = [];

    public function table(Table $table): Table
    {
        $canDownload = auth()->user()->can('import_export.import');

        return $table
            ->query(Import::query()->with('user')->whereNotIn('importer', Feature::getDisabledImporterAndExporterClasses()))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('requestor')
                    ->getStateUsing(function (Import $record): ?string {
                        return $record->user->name ?? null;
                    }),
                TextColumn::make('importer')
                    ->label('Import Name')
                    ->getStateUsing(function (Import $record): string {
                        if (defined($record->importer . '::IMPORT_NAME')) {
                            return constant($record->importer . '::IMPORT_NAME') . ' Import';
                        }

                        return Str::of(class_basename($record->importer))
                            ->replaceLast('Importer', '')
                            ->headline() . ' Import';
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
                    ->tooltip(fn (Import $record): ?string => $record->total_rows ? 'Number of Rows: ' . number_format($record->total_rows) : null)
                    ->url(fn (Import $record) => url()->signedRoute('imports.download', $record))
                    ->visible(fn (Import $record): bool => $canDownload
                        && $record->completed_at !== null
                        && $this->importFileExists($record)),
            ]);
    }

    public function render(): View
    {
        return view('livewire.import-export-table');
    }

    protected function importFileExists(Import $import): bool
    {
        return $this->importFileExistsCache[$import->getKey()] ??= Storage::disk('s3')->exists("imports/{$import->getKey()}.csv");
    }
}
