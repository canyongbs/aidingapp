<?php

namespace AidingApp\Project\Filament\Resources\Projects\Actions;

use AidingApp\Project\Actions\DuplicateProject;
use AidingApp\Project\Filament\Resources\Projects\Forms\Components\ProjectNameInput;
use AidingApp\Project\Filament\Resources\Projects\ProjectResource;
use AidingApp\Project\Models\Project;
use Filament\Actions\Action;
use Throwable;

class DuplicateProjectAction
{
    public static function make(): Action
    {
        return Action::make('duplicate')
            ->label('Duplicate')
            ->authorize('create', Project::class)
            ->schema([
                ProjectNameInput::make(),
            ])
            ->fillForm(fn (Project $record): array => ['name' => "{$record->name} (Copy)"])
            ->modalSubmitActionLabel('Duplicate')
            ->successNotificationTitle('Project Duplicated')
            ->failureNotificationTitle('Project Duplication Failed')
            ->action(function (Project $record, array $data, Action $action): void {
                try {
                    $duplicate = app(DuplicateProject::class)($record, $data['name']);
                } catch (Throwable $exception) {
                    report($exception);

                    $action->failure();

                    return;
                }

                $action->success();
                $action->redirect(ProjectResource::getUrl('view', ['record' => $duplicate]));
            });
    }
}
