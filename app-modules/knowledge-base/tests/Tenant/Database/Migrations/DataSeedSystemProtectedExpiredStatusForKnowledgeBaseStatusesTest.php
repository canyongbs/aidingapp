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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$runMigration = function (): void {
    $migration = require base_path('app-modules/knowledge-base/database/migrations/2026_12_15_113303_data_seed_system_protected_expired_status_for_knowledge_base_statuses.php');

    $migration->up();
};

$removeExpiredStatuses = function (): void {
    DB::statement('ALTER TABLE knowledge_base_statuses DISABLE TRIGGER prevent_modification_of_system_protected_rows');
    DB::table('knowledge_base_statuses')->where('name', 'Expired')->delete();
    DB::statement('ALTER TABLE knowledge_base_statuses ENABLE TRIGGER prevent_modification_of_system_protected_rows');
};

it('inserts a system protected Expired status and activates the feature', function () use ($runMigration, $removeExpiredStatuses): void {
    $removeExpiredStatuses();
    KnowledgeBaseArticleExpirationFeature::deactivate();

    expect(DB::table('knowledge_base_statuses')->where('name', 'Expired')->exists())->toBeFalse()
        ->and(KnowledgeBaseArticleExpirationFeature::active())->toBeFalse();

    $runMigration();

    expect(DB::table('knowledge_base_statuses')->where('name', 'Expired')->where('is_system_protected', true)->count())->toBe(1)
        ->and(KnowledgeBaseArticleExpirationFeature::active())->toBeTrue();
});

it('protects an existing Expired status instead of inserting another', function () use ($runMigration, $removeExpiredStatuses): void {
    $removeExpiredStatuses();

    $existingStatusId = (string) Str::uuid();

    DB::table('knowledge_base_statuses')->insert([
        'id' => $existingStatusId,
        'name' => 'expired',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $runMigration();

    expect(DB::table('knowledge_base_statuses')->whereNull('deleted_at')->where('name', 'Expired')->pluck('id')->all())->toBe([$existingStatusId])
        ->and(DB::table('knowledge_base_statuses')->where('id', $existingStatusId)->value('is_system_protected'))->toBeTrue();
});
