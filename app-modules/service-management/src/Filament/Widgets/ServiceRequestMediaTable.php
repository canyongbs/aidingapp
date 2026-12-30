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

namespace AidingApp\ServiceManagement\Filament\Widgets;

use AidingApp\Contact\Models\Contact;
use AidingApp\ServiceManagement\Actions\RecordServiceRequestFileDeletionHistory;
use AidingApp\ServiceManagement\Actions\RecordServiceRequestFileUploadHistory;
use AidingApp\ServiceManagement\Enums\ServiceRequestFileUploadType;
use AidingApp\ServiceManagement\Models\MediaCollections\UploadsMediaCollection;
use AidingApp\ServiceManagement\Models\ServiceRequest;
use AidingApp\ServiceManagement\Models\ServiceRequestUpdate;
use App\Models\Media;
use App\Models\Scopes\WhereFullNameLike;
use App\Models\User;
use App\Settings\DisplaySettings;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileCannotBeAdded;
use Spatie\MediaLibrary\MediaCollections\MediaCollection;

class ServiceRequestMediaTable extends TableWidget
{
    public Model&HasMedia $record;

    #[Locked]
    public string $collectionName = 'uploads';

    protected static ?string $heading = 'Uploads';

    protected int|string|array $columnSpan = 'full';

    public function mount(Model&HasMedia $record, string $collectionName = 'uploads'): void
    {
        $this->record = $record;
        $this->collectionName = $collectionName;
    }

    public function table(Table $table): Table
    {
        $timezone = app(DisplaySettings::class)->getTimezone();
        $modelType = $this->record->getMorphClass();
        $modelId = $this->record->getKey();
        $collectionName = $this->collectionName;
        $isShowingUploadType = $this->record instanceof ServiceRequest;
        $isListingServiceRequestUpdateFiles = $isShowingUploadType && $this->canListServiceRequestUpdateFiles();

        return $table
            ->query(
                Media::query()
                    ->where(function (Builder $query) use ($modelType, $modelId, $collectionName, $isListingServiceRequestUpdateFiles): void {
                        $query->where(fn (Builder $query) => $query
                            ->where('model_type', $modelType)
                            ->where('model_id', $modelId)
                            ->where('collection_name', $collectionName));

                        if ($isListingServiceRequestUpdateFiles) {
                            $query->orWhere(fn (Builder $query) => $query
                                ->where('model_type', (new ServiceRequestUpdate())->getMorphClass())
                                ->whereIn('model_id', ServiceRequestUpdate::query()->select('id')->where('service_request_id', $modelId))
                                ->where('collection_name', 'uploads'));
                        }
                    })
                    ->with('createdBy')
            )
            ->columns([
                TextColumn::make('display_name')
                    ->label('File Name')
                    ->getStateUsing(fn (Media $record): string => $record->getDownloadFilename())
                    ->searchable(
                        query: fn (Builder $query, string $search) => $query->whereRaw('LOWER(name) LIKE ?', ['%' . Str::lower($search) . '%'])
                    )
                    ->wrap(),

                TextColumn::make('created_by_name')
                    ->label('Uploaded By')
                    ->getStateUsing(fn (Media $record): string => $record->created_by_name)
                    ->description(fn (Media $record): ?string => $record->created_by_sub_label)
                    ->searchable(
                        query: fn (Builder $query, string $search) => $query->whereHasMorph(
                            'createdBy',
                            [User::class, Contact::class],
                            function (Builder $subQuery, string $type) use ($search): void {
                                $searchLower = Str::lower($search);

                                if ($type === User::class) {
                                    $subQuery->tap(new WhereFullNameLike($search));
                                } elseif ($type === Contact::class) {
                                    $subQuery->where(function (Builder $query) use ($searchLower): void {
                                        $query->whereRaw('LOWER(first_name) LIKE ?', ['%' . $searchLower . '%'])
                                            ->orWhereRaw('LOWER(last_name) LIKE ?', ['%' . $searchLower . '%'])
                                            ->orWhereRaw('LOWER(full_name) LIKE ?', ['%' . $searchLower . '%']);
                                    });
                                }
                            }
                        )
                    ),

                TextColumn::make('upload_type')
                    ->label('Update Type')
                    ->badge()
                    ->state(fn (Media $record): ?ServiceRequestFileUploadType => ServiceRequestFileUploadType::fromMedia($record))
                    ->visible($isShowingUploadType),

                TextColumn::make('created_at')
                    ->label('Date')
                    ->dateTime()
                    ->sortable(),
            ])
            ->headerActions([
                $this->uploadFileAction(),
            ])
            ->recordActions([
                Action::make('download')
                    ->label('Download')
                    ->icon('heroicon-m-arrow-down-tray')
                    ->color('primary')
                    ->url(fn (Media $record): string => route('service-request.media.download', ['media' => $record->getKey()])),
                $this->deleteFileAction(),
            ])
            ->emptyStateHeading('No uploads')
            ->defaultSort('created_at', 'desc');
    }

    protected function canListServiceRequestUpdateFiles(): bool
    {
        return auth()->user()->can('viewAny', ServiceRequestUpdate::class);
    }

    protected function uploadFileAction(): Action
    {
        $collection = $this->record->getMediaCollection($this->collectionName);

        $maxNumberOfFiles = $this->getMaxNumberOfFiles($collection);

        $collectionName = $this->collectionName;

        $fileUpload = FileUpload::make('file')
            ->label('File')
            ->disk('s3')
            ->directory(fn (): string => 'tmp/' . Str::uuid())
            ->visibility('private')
            ->preserveFilenames()
            ->preventFilePathTampering()
            ->required();

        if ($collection instanceof UploadsMediaCollection) {
            $fileUpload->acceptedFileTypes($collection->getMimes());

            if ($maxFileSizeInMb = $collection->getMaxFileSizeInMb()) {
                $fileUpload->maxSize((int) floor($maxFileSizeInMb * 1000 * 1000 / 1024));
            }
        } elseif ($collection instanceof MediaCollection && filled($collection->acceptsMimeTypes)) {
            $fileUpload->acceptedFileTypes($collection->acceptsMimeTypes);
        }

        $hasReachedFileLimit = fn (): bool => ($maxNumberOfFiles !== null)
            && ($this->record->getMedia($collectionName)->count() >= $maxNumberOfFiles);

        return Action::make('uploadFile')
            ->label('Upload File')
            ->icon(Heroicon::ArrowUpTray)
            ->authorize(fn (): bool => auth()->user()->can('update', $this->record))
            ->disabled($hasReachedFileLimit)
            ->tooltip(fn (): ?string => $hasReachedFileLimit() ? "You have reached the maximum of {$maxNumberOfFiles} uploaded files." : null)
            ->schema([$fileUpload])
            ->action(function (array $data) use ($hasReachedFileLimit, $maxNumberOfFiles, $collectionName): void {
                if ($hasReachedFileLimit()) {
                    Notification::make()
                        ->title("You have reached the maximum of {$maxNumberOfFiles} uploaded files.")
                        ->danger()
                        ->send();

                    return;
                }

                $path = $data['file'];

                if (! $this->isTemporaryUploadPath($path)) {
                    Notification::make()
                        ->title('That file could not be uploaded.')
                        ->danger()
                        ->send();

                    return;
                }

                try {
                    $fileAdder = $this->record
                        ->addMediaFromDisk($path, 's3')
                        ->usingName(pathinfo($path, PATHINFO_FILENAME))
                        ->usingFileName(basename($path));

                    if ($this->record instanceof ServiceRequest) {
                        $fileAdder->withCustomProperties([
                            ServiceRequestFileUploadType::CUSTOM_PROPERTY => ServiceRequestFileUploadType::StaffUpload->value,
                        ]);
                    }

                    $media = $fileAdder->toMediaCollection($collectionName);
                } catch (FileCannotBeAdded $exception) {
                    Storage::disk('s3')->delete($path);

                    Notification::make()
                        ->title('That file could not be uploaded.')
                        ->body($exception->getMessage())
                        ->danger()
                        ->send();

                    return;
                }

                app(RecordServiceRequestFileUploadHistory::class)($this->record, $media->file_name);

                Notification::make()
                    ->title('File uploaded.')
                    ->success()
                    ->send();
            });
    }

    protected function isTemporaryUploadPath(mixed $path): bool
    {
        return is_string($path)
            && preg_match('/^tmp\/[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}\/(?!\.{1,2}\z)[^\/\\\\]+\z/', $path) === 1;
    }

    protected function getMaxNumberOfFiles(?MediaCollection $collection): ?int
    {
        if ($collection instanceof UploadsMediaCollection) {
            return $collection->getMaxNumberOfFiles();
        }

        if (($collection instanceof MediaCollection) && is_int($collection->collectionSizeLimit)) {
            return $collection->collectionSizeLimit;
        }

        return null;
    }

    protected function deleteFileAction(): Action
    {
        return Action::make('delete')
            ->label('Delete')
            ->icon(Heroicon::Trash)
            ->color('danger')
            ->requiresConfirmation()
            ->authorize(fn (): bool => auth()->user()->can('update', $this->record))
            ->visible(fn (Media $record): bool => ($record->model_type === $this->record->getMorphClass()) && ($record->model_id === $this->record->getKey()))
            ->action(function (Media $record): void {
                $fileName = $record->file_name;

                $record->delete();

                app(RecordServiceRequestFileDeletionHistory::class)($this->record, $fileName);

                Notification::make()
                    ->title('File deleted.')
                    ->success()
                    ->send();
            });
    }
}
