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

namespace AidingApp\KnowledgeBase\Livewire;

use AidingApp\KnowledgeBase\Models\KnowledgeBaseItem;
use AidingApp\KnowledgeBase\Models\KnowledgeBaseItemNote;
use App\Settings\DisplaySettings;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * @property-read Schema $form
 */
class KnowledgeBaseItemNotes extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    #[Locked]
    public KnowledgeBaseItem $knowledgeBaseItem;

    #[Locked]
    public int $visibleNotesLimit = 50;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var Collection<string, KnowledgeBaseItemNote>|null */
    protected ?Collection $renderedNotes = null;

    public function mount(): void
    {
        Gate::authorize('view', $this->knowledgeBaseItem);

        $this->form->fill();
    }

    public function hydrate(): void
    {
        Gate::authorize('view', $this->knowledgeBaseItem);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('New Note')
                    ->key('newNote', isInheritable: false)
                    ->schema([
                        Textarea::make('content')
                            ->label('Note')
                            ->placeholder('Write a note…')
                            ->rows(4)
                            ->autosize()
                            ->required()
                            ->string(),
                    ])
                    ->footer([
                        Action::make('addNote')
                            ->label('Add Note')
                            ->icon(Heroicon::PaperAirplane)
                            ->submit('create'),
                    ]),
            ])
            ->model(KnowledgeBaseItemNote::class)
            ->statePath('data');
    }

    public function create(): void
    {
        abort_unless($this->canCreateNotes(), 403);

        $data = $this->form->getState();

        $note = new KnowledgeBaseItemNote();
        $note->content = $data['content'];
        $note->knowledgeBaseItem()->associate($this->knowledgeBaseItem);
        $note->save();

        Notification::make()
            ->title('Note added')
            ->success()
            ->send();

        $this->form->fill();
    }

    public function editNoteAction(): EditAction
    {
        return EditAction::make('editNote')
            ->record(fn (array $arguments): ?KnowledgeBaseItemNote => $this->findNote($arguments['note'] ?? null))
            ->authorize('update')
            ->hidden(fn (?KnowledgeBaseItemNote $record): bool => ! $record)
            ->modalHeading('Edit note')
            ->schema([
                Textarea::make('content')
                    ->label('Note')
                    ->rows(4)
                    ->autosize()
                    ->required()
                    ->string(),
            ])
            ->icon(Heroicon::PencilSquare)
            ->tooltip('Edit')
            ->keyBindings([])
            ->iconButton()
            ->size(Size::Small)
            ->color('gray');
    }

    public function deleteNoteAction(): DeleteAction
    {
        return DeleteAction::make('deleteNote')
            ->record(fn (array $arguments): ?KnowledgeBaseItemNote => $this->findNote($arguments['note'] ?? null))
            ->authorize('delete')
            ->hidden(fn (?KnowledgeBaseItemNote $record): bool => ! $record)
            ->modalHeading('Delete note')
            ->icon(Heroicon::Trash)
            ->tooltip('Delete')
            ->keyBindings([])
            ->iconButton()
            ->size(Size::Small)
            ->color('gray');
    }

    public function loadEarlierNotes(): void
    {
        $this->visibleNotesLimit += 50;
    }

    public function render(): View
    {
        $timezone = app(DisplaySettings::class)->getTimezone();

        $notesCount = $this->knowledgeBaseItem->itemNotes()->count();

        $notes = $this->knowledgeBaseItem
            ->itemNotes()
            ->with(['createdBy.media', 'lastUpdatedBy'])
            ->latest()
            ->orderByDesc('id')
            ->limit($this->visibleNotesLimit)
            ->get()
            ->each(fn (KnowledgeBaseItemNote $note) => $note->setRelation('knowledgeBaseItem', $this->knowledgeBaseItem))
            ->reverse();

        $this->renderedNotes = $notes->keyBy(fn (KnowledgeBaseItemNote $note): string => (string) $note->getKey());

        return view('knowledge-base::livewire.knowledge-base-item-notes', [
            'canCreateNotes' => $this->canCreateNotes(),
            'hasEarlierNotes' => $notesCount > $notes->count(),
            'notesByDate' => $notes->groupBy(
                fn (KnowledgeBaseItemNote $note): string => $note->created_at->copy()->setTimezone($timezone)->toDateString(),
            ),
            'notesCount' => $notesCount,
            'timezone' => $timezone,
        ]);
    }

    protected function findNote(mixed $noteId): ?KnowledgeBaseItemNote
    {
        if (! is_string($noteId)) {
            return null;
        }

        if ($this->renderedNotes?->has($noteId)) {
            return $this->renderedNotes->get($noteId);
        }

        return $this->knowledgeBaseItem->itemNotes()->find($noteId)?->setRelation('knowledgeBaseItem', $this->knowledgeBaseItem);
    }

    protected function canCreateNotes(): bool
    {
        return Gate::allows('create', [KnowledgeBaseItemNote::class, $this->knowledgeBaseItem]);
    }
}
