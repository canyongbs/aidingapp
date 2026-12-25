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

use AidingApp\Ai\Enums\AiModel;
use AidingApp\Ai\Enums\AiModelApplicabilityFeature;
use AidingApp\Ai\Models\AiAssistant;
use AidingApp\Ai\Settings\AiIntegratedAssistantSettings;
use AidingApp\Ai\Settings\AiIntegrationsSettings;
use AidingApp\Ai\Settings\AiSettings;
use AidingApp\Audit\Models\Audit;
use AidingApp\Authorization\Models\Permission;
use AidingApp\Authorization\Models\PermissionGroup;
use AidingApp\Contact\Models\Contact;
use AidingApp\KnowledgeBase\Models\KnowledgeBaseItem;
use AidingApp\KnowledgeBase\Models\KnowledgeBaseItemNote;
use AidingApp\Notification\Models\EmailMessage;
use AidingApp\Notification\Models\EmailMessageEvent;
use App\Features\KnowledgeBaseItemNotesFeature;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;

use Spatie\Permission\PermissionRegistrar;

//describe('2025_01_01_165527_tmp_data_do_a_thing', function () {
//    it('properly changed the data', function () {
//        isolatedMigration(
//            '2025_01_01_165527_tmp_data_do_a_thing',
//            function () {
//                // Setup data before migration
//
//                // Run the migration
//                $migrate = Artisan::call('migrate', ['--path' => 'app/database/migrations/2025_01_01_165527_tmp_data_do_a_thing.php']);
//                // Confirm migration ran successfully
//                expect($migrate)->toBe(Command::SUCCESS);
//
//                // Add any assertions to verify the migration's effects
//            }
//        );
//    });
//});

describe('2026_10_15_101455_delete_role_group_and_interaction_import_permissions', function (): void {
    it('deletes the retired Role Group and interaction.import permissions and their emptied groups without touching unrelated permissions', function (): void {
        isolatedMigration('2026_10_15_101455_delete_role_group_and_interaction_import_permissions', function (): void {
            $roleGroupPermissionNames = [
                'role_group.view-any',
                'role_group.create',
                'role_group.*.view',
                'role_group.*.update',
                'role_group.*.delete',
                'role_group.*.restore',
                'role_group.*.force-delete',
            ];

            $retiredPermissionNames = [...$roleGroupPermissionNames, 'interaction.import'];

            // Simulate the orphaned data left behind by the removed Role Group feature and the Interaction module cleanup that missed `interaction.import`.
            $roleGroupGroup = PermissionGroup::create(['name' => 'Role Group']);
            $interactionGroup = PermissionGroup::create(['name' => 'Interaction']);

            foreach (['web', 'api'] as $guard) {
                foreach ($roleGroupPermissionNames as $name) {
                    Permission::factory()->create([
                        'name' => $name,
                        'guard_name' => $guard,
                        'group_id' => $roleGroupGroup->getKey(),
                    ]);
                }

                Permission::factory()->create([
                    'name' => 'interaction.import',
                    'guard_name' => $guard,
                    'group_id' => $interactionGroup->getKey(),
                ]);
            }

            // Run the migration
            $migrate = Artisan::call('migrate', ['--path' => 'database/migrations/2026_10_15_101455_delete_role_group_and_interaction_import_permissions.php']);
            // Confirm migration ran successfully
            expect($migrate)->toBe(Command::SUCCESS);

            foreach (['web', 'api'] as $guard) {
                foreach ($retiredPermissionNames as $name) {
                    assertDatabaseMissing('permissions', [
                        'name' => $name,
                        'guard_name' => $guard,
                    ]);
                }
            }

            assertDatabaseMissing('permission_groups', ['name' => 'Role Group']);
            assertDatabaseMissing('permission_groups', ['name' => 'Interaction']);

            // Unrelated permissions seeded by earlier migrations must survive the cleanup.
            assertDatabaseHas('permissions', ['name' => 'role.view-any', 'guard_name' => 'web']);
            assertDatabaseHas('permission_groups', ['name' => 'Role']);

            // Confirm the rollback restores the deleted permissions without duplicating any.
            $rollback = Artisan::call('migrate:rollback', ['--path' => 'database/migrations/2026_10_15_101455_delete_role_group_and_interaction_import_permissions.php']);
            expect($rollback)->toBe(Command::SUCCESS);

            foreach (['web', 'api'] as $guard) {
                foreach ($retiredPermissionNames as $name) {
                    expect(Permission::where('name', $name)->where('guard_name', $guard)->count())->toBe(1);
                }
            }
        });
    });
});

describe('2026_10_30_002949_increase_occurred_at_precision_on_email_message_events_table', function (): void {
    it('keeps fractional seconds on occurred_at', function (): void {
        isolatedMigration('2026_10_30_002949_increase_occurred_at_precision_on_email_message_events_table', function (): void {
            $message = EmailMessage::factory()->create();

            // New code writes microseconds before the migration has run; Postgres rounds them away.
            $eventBefore = $message->events()->save(EmailMessageEvent::factory()->make(['occurred_at' => '2026-01-01 10:00:00.123456']));

            expect($eventBefore->refresh()->occurred_at->format('Y-m-d H:i:s.u'))->toBe('2026-01-01 10:00:00.000000');

            $migrate = Artisan::call('migrate', [
                '--path' => 'app-modules/notification/database/migrations/2026_10_30_002949_increase_occurred_at_precision_on_email_message_events_table.php',
            ]);

            $eventAfter = $message->events()->save(EmailMessageEvent::factory()->make(['occurred_at' => '2026-01-01 10:00:00.123456']));

            expect($migrate)->toBe(Command::SUCCESS)
                ->and($eventAfter->refresh()->occurred_at->format('Y-m-d H:i:s.u'))->toBe('2026-01-01 10:00:00.123456');
        });
    });
});

describe('2026_11_11_120002_purge_unneeded_advisory_permissions', function (): void {
    $migrationName = '2026_11_11_120002_purge_unneeded_advisory_permissions';
    $migrationPath = "app-modules/service-management/database/migrations/{$migrationName}.php";

    $retiredNames = fn (): array => collect(['advisory', 'advisory_update'])
        ->flatMap(fn (string $prefix): array => array_map(
            fn (string $action): string => "{$prefix}.{$action}",
            ['view-any', 'create', '*.view', '*.update', '*.delete', '*.restore', '*.force-delete'],
        ))
        ->all();

    it('deletes the Advisory and Advisory Update permissions and groups without touching the Advisories group or unrelated permissions', function () use ($migrationName, $migrationPath, $retiredNames): void {
        isolatedMigration($migrationName, function () use ($migrationPath, $retiredNames): void {
            foreach (['web', 'api'] as $guard) {
                foreach ($retiredNames() as $name) {
                    assertDatabaseHas('permissions', ['name' => $name, 'guard_name' => $guard]);
                }
            }

            expect(Artisan::call('migrate', ['--path' => $migrationPath]))->toBe(Command::SUCCESS);

            foreach (['web', 'api'] as $guard) {
                foreach ($retiredNames() as $name) {
                    assertDatabaseMissing('permissions', ['name' => $name, 'guard_name' => $guard]);
                }

                assertDatabaseHas('permissions', ['name' => 'advisories.view-any', 'guard_name' => $guard]);
            }

            assertDatabaseMissing('permission_groups', ['name' => 'Advisory']);
            assertDatabaseMissing('permission_groups', ['name' => 'Advisory Update']);
            assertDatabaseHas('permission_groups', ['name' => 'Advisories']);
            assertDatabaseHas('permissions', ['name' => 'knowledge_base_item.view-any', 'guard_name' => 'web']);

            expect(Artisan::call('migrate:rollback', ['--path' => $migrationPath]))->toBe(Command::SUCCESS);

            foreach (['web', 'api'] as $guard) {
                foreach ($retiredNames() as $name) {
                    expect(Permission::where('name', $name)->where('guard_name', $guard)->count())->toBe(1);
                }
            }

            assertDatabaseHas('permission_groups', ['name' => 'Advisory']);
            assertDatabaseHas('permission_groups', ['name' => 'Advisory Update']);
        });
    });

    it('clears the permission registrar\'s cached permissions', function () use ($migrationName, $migrationPath): void {
        isolatedMigration($migrationName, function () use ($migrationPath): void {
            $cacheStore = app(PermissionRegistrar::class)->getCacheStore();

            $cacheStore->forever(config('permission.cache.key'), 'stale');

            expect(Artisan::call('migrate', ['--path' => $migrationPath]))->toBe(Command::SUCCESS);

            expect($cacheStore->get(config('permission.cache.key')))->toBeNull();
        });
    });
});

describe('2026_11_11_150003_purge_unneeded_license_permissions', function (): void {
    $migrationName = '2026_11_11_150003_purge_unneeded_license_permissions';
    $migrationPath = "app-modules/license-management/database/migrations/{$migrationName}.php";

    $retiredNames = fn (): array => collect(['product', 'product_license'])
        ->flatMap(fn (string $prefix): array => array_map(
            fn (string $action): string => "{$prefix}.{$action}",
            ['view-any', 'create', '*.view', '*.update', '*.delete', '*.restore', '*.force-delete'],
        ))
        ->all();

    it('deletes the Product and Product License permissions and groups without touching the Licenses group or unrelated permissions', function () use ($migrationName, $migrationPath, $retiredNames): void {
        isolatedMigration($migrationName, function () use ($migrationPath, $retiredNames): void {
            foreach (['web', 'api'] as $guard) {
                foreach ($retiredNames() as $name) {
                    assertDatabaseHas('permissions', ['name' => $name, 'guard_name' => $guard]);
                }
            }

            expect(Artisan::call('migrate', ['--path' => $migrationPath]))->toBe(Command::SUCCESS);

            foreach (['web', 'api'] as $guard) {
                foreach ($retiredNames() as $name) {
                    assertDatabaseMissing('permissions', ['name' => $name, 'guard_name' => $guard]);
                }

                assertDatabaseHas('permissions', ['name' => 'licenses.view-any', 'guard_name' => $guard]);
            }

            assertDatabaseMissing('permission_groups', ['name' => 'Product']);
            assertDatabaseMissing('permission_groups', ['name' => 'Product License']);
            assertDatabaseHas('permission_groups', ['name' => 'Licenses']);
            assertDatabaseHas('permissions', ['name' => 'knowledge_base_item.view-any', 'guard_name' => 'web']);

            expect(Artisan::call('migrate:rollback', ['--path' => $migrationPath]))->toBe(Command::SUCCESS);

            foreach (['web', 'api'] as $guard) {
                foreach ($retiredNames() as $name) {
                    expect(Permission::where('name', $name)->where('guard_name', $guard)->count())->toBe(1);
                }
            }

            assertDatabaseHas('permission_groups', ['name' => 'Product']);
            assertDatabaseHas('permission_groups', ['name' => 'Product License']);
        });
    });

    it('clears the permission registrar\'s cached permissions', function () use ($migrationName, $migrationPath): void {
        isolatedMigration($migrationName, function () use ($migrationPath): void {
            $cacheStore = app(PermissionRegistrar::class)->getCacheStore();

            $cacheStore->forever(config('permission.cache.key'), 'stale');

            expect(Artisan::call('migrate', ['--path' => $migrationPath]))->toBe(Command::SUCCESS);

            expect($cacheStore->get(config('permission.cache.key')))->toBeNull();
        });
    });
});

describe('2026_12_14_111102_tmp_backfill_knowledge_base_item_notes', function (): void {
    $migrationName = '2026_12_14_111102_tmp_backfill_knowledge_base_item_notes';
    $migrationPath = "app-modules/knowledge-base/database/migrations/{$migrationName}.php";

    it('converts existing notes into user-less notes posted at the article\'s last updated time and activates the feature', function () use ($migrationName, $migrationPath): void {
        isolatedMigration($migrationName, function () use ($migrationPath): void {
            $updatedAt = now()->subDays(3)->startOfSecond();

            $filled = KnowledgeBaseItem::factory()->create(['notes' => 'Filled notes.', 'updated_at' => $updatedAt]);
            $trashed = KnowledgeBaseItem::factory()->create(['notes' => 'Trashed notes.', 'updated_at' => $updatedAt, 'deleted_at' => now()]);
            $empty = KnowledgeBaseItem::factory()->create(['notes' => null]);
            $blank = KnowledgeBaseItem::factory()->create(['notes' => "  \n "]);

            expect(Artisan::call('migrate', ['--path' => $migrationPath]))->toBe(Command::SUCCESS);

            expect(KnowledgeBaseItemNote::query()->count())->toBe(2);

            foreach ([$filled, $trashed] as $article) {
                $note = KnowledgeBaseItemNote::query()->where('knowledge_base_item_id', $article->getKey())->sole();

                expect($note->content)->toBe($article->notes)
                    ->and($note->created_by_id)->toBeNull()
                    ->and($note->last_updated_by_id)->toBeNull()
                    ->and($note->created_at->equalTo($updatedAt))->toBeTrue()
                    ->and($note->updated_at->equalTo($updatedAt))->toBeTrue();
            }

            expect(KnowledgeBaseItemNote::query()->whereIn('knowledge_base_item_id', [$empty->getKey(), $blank->getKey()])->exists())->toBeFalse()
                ->and(KnowledgeBaseItemNotesFeature::active())->toBeTrue();

            $filled->refresh();

            expect($filled->notes)->toBe('Filled notes.')
                ->and(Audit::query()->where('auditable_type', (new KnowledgeBaseItemNote())->getMorphClass())->exists())->toBeFalse();
        });
    });

    it('does not duplicate notes when run again', function () use ($migrationName, $migrationPath): void {
        isolatedMigration($migrationName, function () use ($migrationPath): void {
            KnowledgeBaseItem::factory()->create(['notes' => 'Filled notes.']);

            expect(Artisan::call('migrate', ['--path' => $migrationPath]))->toBe(Command::SUCCESS);
            expect(Artisan::call('migrate:rollback', ['--path' => $migrationPath]))->toBe(Command::SUCCESS);

            expect(KnowledgeBaseItemNote::query()->count())->toBe(0)
                ->and(KnowledgeBaseItemNotesFeature::active())->toBeFalse();

            expect(Artisan::call('migrate', ['--path' => $migrationPath]))->toBe(Command::SUCCESS);

            expect(KnowledgeBaseItemNote::query()->count())->toBe(1);

            $migration = require base_path($migrationPath);
            $migration->up();

            expect(KnowledgeBaseItemNote::query()->count())->toBe(1);
        });
    });

    it('keeps notes written by users when rolled back', function () use ($migrationName, $migrationPath): void {
        isolatedMigration($migrationName, function () use ($migrationPath): void {
            $article = KnowledgeBaseItem::factory()->create(['notes' => 'Filled notes.']);

            expect(Artisan::call('migrate', ['--path' => $migrationPath]))->toBe(Command::SUCCESS);

            $userNote = KnowledgeBaseItemNote::factory()->for($article, 'knowledgeBaseItem')->create(['content' => 'Written by a user.']);

            $removedUser = User::factory()->create();
            $removedUserNote = KnowledgeBaseItemNote::factory()->for($article, 'knowledgeBaseItem')->create([
                'content' => $article->notes,
                'created_by_id' => $removedUser->getKey(),
            ]);
            $removedUser->forceDelete();

            expect($removedUserNote->refresh()->created_by_id)->toBeNull()
                ->and($removedUserNote->content)->toBe($article->notes);

            expect(Artisan::call('migrate:rollback', ['--path' => $migrationPath]))->toBe(Command::SUCCESS);

            expect(KnowledgeBaseItemNote::query()->pluck('id')->sort()->values()->all())
                ->toBe(collect([$userNote->getKey(), $removedUserNote->getKey()])->sort()->values()->all());
        });
    });

    it('keeps a backfilled note that a user edited when the editor has since been deleted', function () use ($migrationName, $migrationPath): void {
        isolatedMigration($migrationName, function () use ($migrationPath): void {
            $article = KnowledgeBaseItem::factory()->create(['notes' => 'Filled notes.']);

            expect(Artisan::call('migrate', ['--path' => $migrationPath]))->toBe(Command::SUCCESS);

            $editor = User::factory()->create();
            $note = KnowledgeBaseItemNote::query()->where('knowledge_base_item_id', $article->getKey())->sole();
            $note->update(['content' => 'Edited by a user.', 'last_updated_by_id' => $editor->getKey()]);
            $editor->forceDelete();

            expect($note->refresh()->last_updated_by_id)->toBeNull()
                ->and($note->content)->toBe('Edited by a user.');

            expect(Artisan::call('migrate:rollback', ['--path' => $migrationPath]))->toBe(Command::SUCCESS);

            expect(KnowledgeBaseItemNote::query()->whereKey($note->getKey())->exists())->toBeTrue();
        });
    });

    it('does not overwrite a backfilled note that a user has since edited when run again', function () use ($migrationName, $migrationPath): void {
        isolatedMigration($migrationName, function () use ($migrationPath): void {
            $article = KnowledgeBaseItem::factory()->create(['notes' => 'Filled notes.']);

            expect(Artisan::call('migrate', ['--path' => $migrationPath]))->toBe(Command::SUCCESS);

            $note = KnowledgeBaseItemNote::query()->where('knowledge_base_item_id', $article->getKey())->sole();
            $note->update(['content' => 'Edited by a user.']);

            $migration = require base_path($migrationPath);
            $migration->up();

            expect(KnowledgeBaseItemNote::query()->where('knowledge_base_item_id', $article->getKey())->sole()->content)->toBe('Edited by a user.');
        });
    });
});

// TODO: Cleanup Task - Deprecate Legacy LLM Cleanup - remove this describe and the tests within
describe('2026_12_24_224403_tmp_migration_ensure_retired_models_are_not_in_use', function (): void {
    $migrationName = '2026_12_24_224403_tmp_migration_ensure_retired_models_are_not_in_use';
    $migrationPath = "app-modules/ai/database/migrations/{$migrationName}.php";

    $setSetting = function (string $group, string $name, mixed $value): void {
        DB::table('settings')->where('group', $group)->where('name', $name)->update(['payload' => json_encode($value)]);
    };

    $getSetting = fn (string $group, string $name): mixed => json_decode(
        DB::table('settings')->where('group', $group)->where('name', $name)->value('payload'),
        true,
    );

    it('replaces retired default models with GPT 5.6 Luna', function () use ($migrationName, $migrationPath, $setSetting, $getSetting): void {
        isolatedMigration($migrationName, function () use ($migrationPath, $setSetting, $getSetting): void {
            $setSetting('ai', 'default_model', 'openai_gpt_5');
            $setSetting('ai-integrated-assistant', 'default_model', 'openai_gpt_54_nano');

            expect(Artisan::call('migrate', ['--path' => $migrationPath]))->toBe(Command::SUCCESS);

            expect($getSetting('ai', 'default_model'))->toBe('openai_gpt_56_luna')
                ->and($getSetting('ai-integrated-assistant', 'default_model'))->toBe('openai_gpt_56_luna');
        });
    });

    it('loads retired models as GPT 5.6 Luna before the migration runs', function () use ($migrationName, $setSetting): void {
        isolatedMigration($migrationName, function () use ($setSetting): void {
            $setSetting('ai', 'default_model', 'openai_gpt_5');
            $setSetting('ai-integrated-assistant', 'default_model', 'openai_gpt_54_nano');

            $assistant = AiAssistant::factory()->create(['model' => AiModel::OpenAiGpt6Luna]);

            DB::table('ai_assistants')
                ->where('id', $assistant->getKey())
                ->update(['model' => 'openai_gpt_5_mini']);

            app()->forgetInstance(AiSettings::class);
            app()->forgetInstance(AiIntegratedAssistantSettings::class);

            expect(app(AiSettings::class)->default_model)->toBe(AiModel::OpenAiGpt56Luna)
                ->and(app(AiIntegratedAssistantSettings::class)->default_model)->toBe(AiModel::OpenAiGpt56Luna)
                ->and($assistant->fresh()->model)->toBe(AiModel::OpenAiGpt56Luna);
        });
    });

    it('makes GPT 5.6 Luna applicable to the retired models\' features before the migration runs', function () use ($migrationName, $setSetting): void {
        isolatedMigration($migrationName, function () use ($setSetting): void {
            $setSetting('ai', 'open_ai_gpt_56_luna_applicable_features', []);
            $setSetting('ai', 'open_ai_gpt_54_nano_applicable_features', ['integrated_advisor']);

            app()->forgetInstance(AiIntegrationsSettings::class);

            expect(AiModelApplicabilityFeature::IntegratedAdvisor->getModels())->toContain(AiModel::OpenAiGpt56Luna);
        });
    });

    it('keeps default models that are not retired', function () use ($migrationName, $migrationPath, $setSetting, $getSetting): void {
        isolatedMigration($migrationName, function () use ($migrationPath, $setSetting, $getSetting): void {
            $setSetting('ai', 'default_model', 'openai_gpt_6_luna');
            $setSetting('ai-integrated-assistant', 'default_model', null);

            expect(Artisan::call('migrate', ['--path' => $migrationPath]))->toBe(Command::SUCCESS);

            expect($getSetting('ai', 'default_model'))->toBe('openai_gpt_6_luna')
                ->and($getSetting('ai-integrated-assistant', 'default_model'))->toBeNull();
        });
    });

    it('replaces retired models on assistants, including deleted ones', function () use ($migrationName, $migrationPath): void {
        isolatedMigration($migrationName, function () use ($migrationPath): void {
            $unaffected = AiAssistant::factory()->create(['model' => AiModel::OpenAiGpt6Luna]);
            $retired = AiAssistant::factory()->create(['model' => AiModel::OpenAiGpt6Luna]);
            $deleted = AiAssistant::factory()->create(['model' => AiModel::OpenAiGpt6Luna, 'deleted_at' => now()]);

            DB::table('ai_assistants')
                ->whereIn('id', [$retired->getKey(), $deleted->getKey()])
                ->update(['model' => 'openai_gpt_5_mini']);

            expect(Artisan::call('migrate', ['--path' => $migrationPath]))->toBe(Command::SUCCESS);

            $models = DB::table('ai_assistants')->pluck('model', 'id');

            expect($models[$retired->getKey()])->toBe('openai_gpt_56_luna')
                ->and($models[$deleted->getKey()])->toBe('openai_gpt_56_luna')
                ->and($models[$unaffected->getKey()])->toBe('openai_gpt_6_luna');
        });
    });

    it('adds the retired models\' enabled features to GPT 5.6 Luna\'s without duplicates', function () use ($migrationName, $migrationPath, $setSetting, $getSetting): void {
        isolatedMigration($migrationName, function () use ($migrationPath, $setSetting, $getSetting): void {
            $setSetting('ai', 'open_ai_gpt_56_luna_applicable_features', ['custom_advisors']);
            $setSetting('ai', 'open_ai_gpt_5_applicable_features', ['staff_advisor', 'custom_advisors']);
            $setSetting('ai', 'open_ai_gpt_54_nano_applicable_features', ['integrated_advisor']);

            expect(Artisan::call('migrate', ['--path' => $migrationPath]))->toBe(Command::SUCCESS);

            expect($getSetting('ai', 'open_ai_gpt_56_luna_applicable_features'))
                ->toBe(['custom_advisors', 'staff_advisor', 'integrated_advisor']);
        });
    });
});
