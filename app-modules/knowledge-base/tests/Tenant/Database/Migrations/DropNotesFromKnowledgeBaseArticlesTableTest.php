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

use AidingApp\KnowledgeBase\Models\KnowledgeBaseItem;
use AidingApp\KnowledgeBase\Models\KnowledgeBaseItemNote;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

use function Pest\Laravel\actingAs;

$migrationPath = 'app-modules/knowledge-base/database/migrations/2026_12_30_141520_drop_notes_from_knowledge_base_articles_table.php';

$runMigration = function () use ($migrationPath): void {
    $migration = require base_path($migrationPath);
    $migration->up();
};

beforeEach(function () use ($migrationPath): void {
    // Restore the column so that each test starts from the state before the migration.
    $migration = require base_path($migrationPath);
    $migration->down();
});

$setLegacyNotes = function (KnowledgeBaseItem $article, string $notes): void {
    DB::table('knowledge_base_articles')->where('id', $article->getKey())->update(['notes' => $notes]);
};

it('copies text that no note holds into a note before dropping the column', function () use ($runMigration, $setLegacyNotes): void {
    $updatedAt = now()->subDays(3)->startOfSecond();

    $article = KnowledgeBaseItem::factory()->create(['updated_at' => $updatedAt]);
    $trashedArticle = KnowledgeBaseItem::factory()->create(['deleted_at' => now()]);
    $blankArticle = KnowledgeBaseItem::factory()->create();
    KnowledgeBaseItem::factory()->create();

    KnowledgeBaseItemNote::factory()->for($article, 'knowledgeBaseItem')->create(['content' => 'Another note.']);

    $setLegacyNotes($article, 'Missed notes.');
    $setLegacyNotes($trashedArticle, 'Trashed notes.');
    $setLegacyNotes($blankArticle, "  \n ");

    $runMigration();

    $copiedNote = KnowledgeBaseItemNote::query()->where('content', 'Missed notes.')->sole();

    expect($copiedNote->knowledge_base_item_id)->toBe($article->getKey())
        ->and($copiedNote->created_by_id)->toBeNull()
        ->and($copiedNote->created_at->equalTo($updatedAt))->toBeTrue()
        ->and(KnowledgeBaseItemNote::query()->where('content', 'Trashed notes.')->sole()->knowledge_base_item_id)->toBe($trashedArticle->getKey())
        ->and(KnowledgeBaseItemNote::query()->count())->toBe(3)
        ->and(Schema::hasColumn('knowledge_base_articles', 'notes'))->toBeFalse();
});

it('does not copy text that a note already holds, even a deleted one', function () use ($runMigration, $setLegacyNotes): void {
    $article = KnowledgeBaseItem::factory()->create();

    KnowledgeBaseItemNote::factory()->for($article, 'knowledgeBaseItem')->create(['content' => 'Copied notes.'])->delete();

    $setLegacyNotes($article, 'Copied notes.');

    $runMigration();

    expect(KnowledgeBaseItemNote::query()->withTrashed()->count())->toBe(1);
});

it('does not copy text that a user has since edited out of a note', function () use ($runMigration, $setLegacyNotes): void {
    $article = KnowledgeBaseItem::factory()->create();

    $note = KnowledgeBaseItemNote::factory()->for($article, 'knowledgeBaseItem')->create(['content' => 'Copied notes.']);
    $note->update(['content' => 'Edited by a user.']);

    $setLegacyNotes($article, 'Copied notes.');

    $runMigration();

    expect(KnowledgeBaseItemNote::query()->sole()->content)->toBe('Edited by a user.');
});

it('does not copy text when a user has edited a backfilled note that has no audit history', function () use ($runMigration, $setLegacyNotes): void {
    $article = KnowledgeBaseItem::factory()->create();

    $note = KnowledgeBaseItemNote::factory()->for($article, 'knowledgeBaseItem')->create(['content' => 'Copied notes.', 'created_by_id' => null]);

    actingAs(User::factory()->create());

    $note->update(['content' => 'Edited by a user.']);

    DB::table('audits')->where('auditable_id', $note->getKey())->delete();

    $setLegacyNotes($article, 'Copied notes.');

    $runMigration();

    expect(KnowledgeBaseItemNote::query()->sole()->content)->toBe('Edited by a user.');
});
