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

use AidingApp\KnowledgeBase\Livewire\KnowledgeBaseItemNotes;
use AidingApp\KnowledgeBase\Models\KnowledgeBaseItem;
use AidingApp\KnowledgeBase\Models\KnowledgeBaseItemNote;
use App\Models\User;
use App\Settings\LicenseSettings;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertSoftDeleted;
use function Tests\asSuperAdmin;
use function Tests\htmlText;

it('lists notes oldest first with their authors', function (): void {
    asSuperAdmin();

    $article = KnowledgeBaseItem::factory()->create();
    $author = User::factory()->create(['first_name' => 'Cameron', 'last_name' => 'Zimny']);

    KnowledgeBaseItemNote::factory()->for($article, 'knowledgeBaseItem')->create([
        'content' => 'Second note.',
        'created_by_id' => $author->getKey(),
        'created_at' => now()->subHour(),
    ]);

    KnowledgeBaseItemNote::factory()->for($article, 'knowledgeBaseItem')->create([
        'content' => 'First note.',
        'created_by_id' => $author->getKey(),
        'created_at' => now()->subDay(),
    ]);

    $component = Livewire::test(KnowledgeBaseItemNotes::class, ['knowledgeBaseItem' => $article])
        ->assertSuccessful()
        ->assertViewHas('notesCount', 2);

    expect(array_map(
        fn (KnowledgeBaseItemNote $note): string => $note->content,
        $component->viewData('notesByDate')->flatten()->all(),
    ))->toBe(['First note.', 'Second note.']);

    expect(htmlText($component->html(), '//li[.//span[normalize-space()="Cameron Zimny"]]'))
        ->toContain('Cameron Zimny', 'First note.');
});

it('shows an empty state when the article has no notes', function (): void {
    asSuperAdmin();

    $component = Livewire::test(KnowledgeBaseItemNotes::class, ['knowledgeBaseItem' => KnowledgeBaseItem::factory()->create()])
        ->assertViewHas('notesCount', 0);

    expect(htmlText($component->html(), '//*[contains(@class, "fi-empty-state-heading")]'))->toBe('No notes yet');
});

it('does not list notes from other articles', function (): void {
    asSuperAdmin();

    $article = KnowledgeBaseItem::factory()->create();
    KnowledgeBaseItemNote::factory()->create(['content' => 'Belongs elsewhere.']);

    $component = Livewire::test(KnowledgeBaseItemNotes::class, ['knowledgeBaseItem' => $article])
        ->assertViewHas('notesCount', 0);

    expect(htmlText($component->html(), '//li'))->toBe('');
});

it('loads earlier notes on request', function (): void {
    asSuperAdmin();

    $article = KnowledgeBaseItem::factory()->create();

    KnowledgeBaseItemNote::factory()->count(51)->for($article, 'knowledgeBaseItem')->create();

    Livewire::test(KnowledgeBaseItemNotes::class, ['knowledgeBaseItem' => $article])
        ->assertViewHas('hasEarlierNotes', true)
        ->call('loadEarlierNotes')
        ->assertViewHas('hasEarlierNotes', false);
});

it('shows Unknown User for notes without a creator or with a soft deleted creator', function (): void {
    $article = KnowledgeBaseItem::factory()->create();
    $deletedUser = User::factory()->create(['first_name' => 'Removed', 'last_name' => 'Person']);

    KnowledgeBaseItemNote::factory()->for($article, 'knowledgeBaseItem')->create([
        'content' => 'Migrated note.',
        'created_by_id' => null,
        'last_updated_by_id' => null,
    ]);

    KnowledgeBaseItemNote::factory()->for($article, 'knowledgeBaseItem')->create([
        'content' => 'Note from a removed user.',
        'created_by_id' => $deletedUser->getKey(),
    ]);

    $deletedUser->delete();

    asSuperAdmin();

    $component = Livewire::test(KnowledgeBaseItemNotes::class, ['knowledgeBaseItem' => $article])
        ->assertSuccessful()
        ->assertViewHas('notesCount', 2);

    expect(htmlText($component->html(), '//li//span[contains(@class, "font-semibold")]'))->toBe('Unknown User Unknown User');
});

it('adds a note recording who created and last updated it', function (): void {
    asSuperAdmin();

    $user = auth()->user();

    $article = KnowledgeBaseItem::factory()->create();

    Livewire::test(KnowledgeBaseItemNotes::class, ['knowledgeBaseItem' => $article])
        ->fillForm(['content' => 'A fresh note.'])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified('Note added')
        ->assertSet('data.content', null);

    assertDatabaseHas(KnowledgeBaseItemNote::class, [
        'knowledge_base_item_id' => $article->getKey(),
        'content' => 'A fresh note.',
        'created_by_id' => $user->getKey(),
        'last_updated_by_id' => $user->getKey(),
    ]);
});

it('requires content to add a note', function (): void {
    asSuperAdmin();

    $article = KnowledgeBaseItem::factory()->create();

    Livewire::test(KnowledgeBaseItemNotes::class, ['knowledgeBaseItem' => $article])
        ->fillForm(['content' => ''])
        ->call('create')
        ->assertHasFormErrors(['content' => 'required']);

    expect($article->itemNotes()->count())->toBe(0);
});

it('edits a note and shows who edited it', function (): void {
    $author = User::factory()->create();

    $article = KnowledgeBaseItem::factory()->create();

    $note = KnowledgeBaseItemNote::factory()->for($article, 'knowledgeBaseItem')->create([
        'content' => 'Original content.',
        'created_by_id' => $author->getKey(),
        'last_updated_by_id' => $author->getKey(),
        'created_at' => now()->subDay(),
        'updated_at' => now()->subDay(),
    ]);

    asSuperAdmin();

    $editor = auth()->user();
    $editor->forceFill(['first_name' => 'Edith', 'last_name' => 'Editor'])->save();

    $component = Livewire::test(KnowledgeBaseItemNotes::class, ['knowledgeBaseItem' => $article])
        ->callAction(TestAction::make('editNote')->arguments(['note' => $note->getKey()]), data: ['content' => 'Updated content.'])
        ->assertHasNoActionErrors();

    $note->refresh();

    expect($note->content)->toBe('Updated content.')
        ->and($note->created_by_id)->toBe($author->getKey())
        ->and($note->last_updated_by_id)->toBe($editor->getKey());

    expect($component->html())->toContain('Edited by Edith Editor');
});

it('does not show an edited line for notes that were never edited', function (): void {
    asSuperAdmin();

    $article = KnowledgeBaseItem::factory()->create();

    KnowledgeBaseItemNote::factory()->for($article, 'knowledgeBaseItem')->create();

    $component = Livewire::test(KnowledgeBaseItemNotes::class, ['knowledgeBaseItem' => $article]);

    expect($component->html())->not->toContain('Edited by');
});

it('deletes a note', function (): void {
    asSuperAdmin();

    $article = KnowledgeBaseItem::factory()->create();
    $note = KnowledgeBaseItemNote::factory()->for($article, 'knowledgeBaseItem')->create();

    Livewire::test(KnowledgeBaseItemNotes::class, ['knowledgeBaseItem' => $article])
        ->callAction(TestAction::make('deleteNote')->arguments(['note' => $note->getKey()]))
        ->assertHasNoActionErrors();

    assertSoftDeleted($note);
});

it('does not act on notes that belong to another article', function (): void {
    asSuperAdmin();

    $article = KnowledgeBaseItem::factory()->create();
    $otherNote = KnowledgeBaseItemNote::factory()->create();

    Livewire::test(KnowledgeBaseItemNotes::class, ['knowledgeBaseItem' => $article])
        ->assertActionHidden(TestAction::make('deleteNote')->arguments(['note' => $otherNote->getKey()]))
        ->assertActionHidden(TestAction::make('editNote')->arguments(['note' => $otherNote->getKey()]));

    expect($otherNote->refresh()->trashed())->toBeFalse();
});

describe('authorization', function (): void {
    it('stops returning notes on later requests once view access is revoked', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo('knowledge_base_item.*.view');

        actingAs($user);

        $article = KnowledgeBaseItem::factory()->create();
        KnowledgeBaseItemNote::factory()->count(2)->for($article, 'knowledgeBaseItem')->create();

        $component = Livewire::test(KnowledgeBaseItemNotes::class, ['knowledgeBaseItem' => $article])
            ->assertSuccessful();

        $user->revokePermissionTo('knowledge_base_item.*.view');

        $component->call('loadEarlierNotes')->assertForbidden();
    });

    it('stops returning notes on later requests once the knowledge management add-on is disabled', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo('knowledge_base_item.*.view');

        actingAs($user);

        $article = KnowledgeBaseItem::factory()->create();

        $component = Livewire::test(KnowledgeBaseItemNotes::class, ['knowledgeBaseItem' => $article])
            ->assertSuccessful();

        $settings = app(LicenseSettings::class);
        $settings->data->addons->knowledgeManagement = false;
        $settings->save();

        $component->call('loadEarlierNotes')->assertForbidden();
    });

    it('cannot be mounted without the `knowledge_base_item.*.view` permission', function (): void {
        actingAs(User::factory()->create());

        Livewire::test(KnowledgeBaseItemNotes::class, ['knowledgeBaseItem' => KnowledgeBaseItem::factory()->create()])
            ->assertForbidden();
    });

    it('cannot be mounted when the knowledge management add-on is disabled', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo(['knowledge_base_item.*.view', 'knowledge_base_item.*.update']);

        actingAs($user);

        $settings = app(LicenseSettings::class);
        $settings->data->addons->knowledgeManagement = false;
        $settings->save();

        Livewire::test(KnowledgeBaseItemNotes::class, ['knowledgeBaseItem' => KnowledgeBaseItem::factory()->create()])
            ->assertForbidden();
    });

    it('lists notes but does not offer the new note form with only the `knowledge_base_item.*.view` permission', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo('knowledge_base_item.*.view');

        actingAs($user);

        $article = KnowledgeBaseItem::factory()->create();
        KnowledgeBaseItemNote::factory()->for($article, 'knowledgeBaseItem')->create(['content' => 'Readable note.']);

        $component = Livewire::test(KnowledgeBaseItemNotes::class, ['knowledgeBaseItem' => $article]);

        $component->assertViewHas('notesCount', 1)->assertViewHas('canCreateNotes', false);

        expect(htmlText($component->html(), '//form'))->toBe('');
    });

    it('cannot add, edit, or delete notes with only the `knowledge_base_item.*.view` permission', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo('knowledge_base_item.*.view');

        actingAs($user);

        $article = KnowledgeBaseItem::factory()->create();
        $note = KnowledgeBaseItemNote::factory()->for($article, 'knowledgeBaseItem')->create(['content' => 'Original content.']);

        Livewire::test(KnowledgeBaseItemNotes::class, ['knowledgeBaseItem' => $article])
            ->assertActionHidden(TestAction::make('editNote')->arguments(['note' => $note->getKey()]))
            ->assertActionHidden(TestAction::make('deleteNote')->arguments(['note' => $note->getKey()]));

        Livewire::test(KnowledgeBaseItemNotes::class, ['knowledgeBaseItem' => $article])
            ->set('data.content', 'Sneaky note.')
            ->call('create')
            ->assertForbidden();

        expect($article->itemNotes()->count())->toBe(1)
            ->and($note->refresh()->content)->toBe('Original content.');
    });

    it('can add notes with the `knowledge_base_item.*.update` permission', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo(['knowledge_base_item.*.view', 'knowledge_base_item.*.update']);

        actingAs($user);

        $article = KnowledgeBaseItem::factory()->create();

        Livewire::test(KnowledgeBaseItemNotes::class, ['knowledgeBaseItem' => $article])
            ->assertViewHas('canCreateNotes', true)
            ->fillForm(['content' => 'Allowed note.'])
            ->call('create')
            ->assertHasNoFormErrors();

        assertDatabaseHas(KnowledgeBaseItemNote::class, ['content' => 'Allowed note.', 'created_by_id' => $user->getKey()]);
    });

    it('allows a super admin to add notes', function (): void {
        asSuperAdmin();

        $article = KnowledgeBaseItem::factory()->create();

        Livewire::test(KnowledgeBaseItemNotes::class, ['knowledgeBaseItem' => $article])
            ->assertViewHas('canCreateNotes', true);
    });
});

it('loads the feed with a fixed number of queries regardless of how many notes and authors it shows', function (): void {
    asSuperAdmin();

    $article = KnowledgeBaseItem::factory()->create();

    $queryCount = function (int $notes) use ($article): int {
        $article->itemNotes()->forceDelete();

        KnowledgeBaseItemNote::factory()->count($notes)->for($article, 'knowledgeBaseItem')->create();

        $connection = (new KnowledgeBaseItemNote())->getConnection();
        $connection->enableQueryLog();
        $connection->flushQueryLog();

        Livewire::test(KnowledgeBaseItemNotes::class, ['knowledgeBaseItem' => $article->fresh()]);

        $count = count($connection->getQueryLog());
        $connection->disableQueryLog();

        return $count;
    };

    $queryCount(1);

    expect($queryCount(8))->toBe($queryCount(2));
});
