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

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Tpetry\PostgresqlEnhanced\Schema\Blueprint;
use Tpetry\PostgresqlEnhanced\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        DB::transaction(function (): void {
            DB::statement('LOCK TABLE knowledge_base_articles IN ACCESS EXCLUSIVE MODE');

            // Keep any text that no note holds, or held before an edit, as it is lost with the column.
            DB::statement(<<<'SQL'
                INSERT INTO knowledge_base_item_notes (id, knowledge_base_item_id, content, created_at, updated_at)
                SELECT gen_random_uuid(), articles.id, articles.notes, articles.updated_at, articles.updated_at
                FROM knowledge_base_articles AS articles
                WHERE articles.notes ~ '\S'
                    AND NOT EXISTS (
                        SELECT 1
                        FROM knowledge_base_item_notes AS item_notes
                        WHERE item_notes.knowledge_base_item_id = articles.id
                            AND (
                                item_notes.content = articles.notes
                                OR (item_notes.created_by_id IS NULL AND item_notes.last_updated_by_id IS NOT NULL)
                                OR EXISTS (
                                    SELECT 1
                                    FROM audits
                                    WHERE audits.auditable_type = 'knowledge_base_item_note'
                                        AND audits.auditable_id = item_notes.id
                                        AND audits.old_values->>'content' = articles.notes
                                )
                            )
                    )
                SQL);

            Schema::table('knowledge_base_articles', function (Blueprint $table): void {
                $table->dropColumn('notes');
            });
        });
    }

    public function down(): void
    {
        Schema::table('knowledge_base_articles', function (Blueprint $table): void {
            $table->longText('notes')->nullable();
        });
    }
};
