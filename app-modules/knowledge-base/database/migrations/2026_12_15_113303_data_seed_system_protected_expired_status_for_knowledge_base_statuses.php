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

use App\Features\KnowledgeBaseArticleExpirationFeature;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class () extends Migration {
    public function up(): void
    {
        DB::transaction(function (): void {
            $status = DB::table('knowledge_base_statuses')
                ->where('name', 'Expired')
                ->whereNull('deleted_at')
                ->first();

            if (! $status) {
                DB::table('knowledge_base_statuses')->insert([
                    'id' => Str::uuid(),
                    'name' => 'Expired',
                    'is_system_protected' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } elseif (! $status->is_system_protected) {
                DB::table('knowledge_base_statuses')
                    ->where('id', $status->id)
                    ->update(['is_system_protected' => true]);
            }

            KnowledgeBaseArticleExpirationFeature::activate();
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            KnowledgeBaseArticleExpirationFeature::deactivate();

            DB::statement('ALTER TABLE knowledge_base_statuses DISABLE TRIGGER prevent_modification_of_system_protected_rows');

            DB::table('knowledge_base_statuses')
                ->where('name', 'Expired')
                ->whereNull('deleted_at')
                ->update(['is_system_protected' => false]);

            DB::statement('ALTER TABLE knowledge_base_statuses ENABLE TRIGGER prevent_modification_of_system_protected_rows');
        });
    }
};
