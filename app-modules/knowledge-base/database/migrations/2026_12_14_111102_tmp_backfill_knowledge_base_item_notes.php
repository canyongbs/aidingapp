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
use App\Features\KnowledgeBaseItemNotesFeature;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

return new class () extends Migration {
    public function up(): void
    {
        DB::transaction(function (): void {
            KnowledgeBaseItemNote::withoutAuditing(function (): void {
                KnowledgeBaseItem::query()
                    ->withTrashed()
                    ->whereNotNull('notes')
                    ->whereRaw("notes ~ '\\S'")
                    ->lazyById()
                    ->each(function (KnowledgeBaseItem $article): void {
                        $noteId = $this->backfilledNoteId($article->getKey());

                        if (KnowledgeBaseItemNote::query()->withTrashed()->whereKey($noteId)->exists()) {
                            return;
                        }

                        $note = new KnowledgeBaseItemNote();
                        $note->id = $noteId;
                        $note->content = $article->notes;
                        $note->created_at = $article->updated_at;
                        $note->updated_at = $article->updated_at;
                        $note->knowledgeBaseItem()->associate($article);
                        $note->save();
                    });
            });

            KnowledgeBaseItemNotesFeature::activate();
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            KnowledgeBaseItemNotesFeature::deactivate();

            KnowledgeBaseItem::query()
                ->withTrashed()
                ->select('id')
                ->chunkById(200, function (Collection $articles): void {
                    KnowledgeBaseItemNote::query()
                        ->withTrashed()
                        ->whereKey($articles->map(fn (KnowledgeBaseItem $article): string => $this->backfilledNoteId($article->getKey()))->all())
                        ->whereNull('created_by_id')
                        ->whereNull('last_updated_by_id')
                        ->whereIn(
                            'knowledge_base_item_id',
                            KnowledgeBaseItem::query()
                                ->withTrashed()
                                ->select('id')
                                ->whereColumn(
                                    (new KnowledgeBaseItem())->qualifyColumn('notes'),
                                    (new KnowledgeBaseItemNote())->qualifyColumn('content'),
                                ),
                        )
                        ->forceDelete();
                });
        });
    }

    private function backfilledNoteId(mixed $articleId): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, "knowledge-base-item-notes-backfill:{$articleId}")->toString();
    }
};
