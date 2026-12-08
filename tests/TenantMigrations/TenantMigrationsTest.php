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

use AidingApp\Authorization\Models\Permission;
use AidingApp\Authorization\Models\PermissionGroup;
use AidingApp\Authorization\Models\Role;
use AidingApp\Contact\Models\Contact;
use AidingApp\Notification\Models\EmailMessage;
use AidingApp\Notification\Models\EmailMessageEvent;
use App\Models\SystemUser;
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

describe('2026_12_07_234802_seed_permissions_prune_unused_api_permissions', function (): void {
    it('keeps only permissions used by registered API endpoints and preserves web permissions', function (): void {
        isolatedMigration('2026_12_07_234802_seed_permissions_prune_unused_api_permissions', function (): void {
            $expectedApiPermissions = [
                'advisories.view-any',
                'advisories.create',
                'advisories.*.view',
                'advisories.*.update',
                'advisories.*.delete',
                'contacts.view-any',
                'contacts.create',
                'contacts.*.view',
                'contacts.*.update',
                'contacts.*.delete',
                'organization.view-any',
                'organization.create',
                'organization.*.view',
                'organization.*.update',
                'organization.*.delete',
                'service_request.view-any',
                'service_request.*.view',
                'service_request.*.update',
                'settings.view-any',
                'settings.create',
                'settings.*.view',
                'settings.*.update',
                'settings.*.delete',
                'user.view-any',
                'user.create',
                'user.*.view',
                'user.*.update',
                'user.*.delete',
            ];

            foreach ($expectedApiPermissions as $name) {
                assertDatabaseHas('permissions', ['name' => $name, 'guard_name' => 'api']);
            }

            $permissionGroup = PermissionGroup::query()->firstOrCreate(['name' => 'Assets']);
            $orphanedPermissionGroup = PermissionGroup::query()->firstOrCreate(['name' => 'Legacy Assets']);
            $apiPermission = Permission::query()->firstOrCreate(
                ['name' => 'assets.view-any', 'guard_name' => 'api'],
                ['group_id' => $permissionGroup->getKey()],
            );
            Permission::query()->firstOrCreate(
                ['name' => 'legacy_asset.view-any', 'guard_name' => 'api'],
                ['group_id' => $orphanedPermissionGroup->getKey()],
            );
            $webPermission = Permission::query()->firstOrCreate(
                ['name' => 'assets.view-any', 'guard_name' => 'web'],
                ['group_id' => $permissionGroup->getKey()],
            );
            $systemUser = SystemUser::factory()->create();

            DB::table('permission_system_user')->insert([
                [
                    'system_user_id' => $systemUser->getKey(),
                    'permission_id' => $apiPermission->getKey(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'system_user_id' => $systemUser->getKey(),
                    'permission_id' => $webPermission->getKey(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);

            expect(Artisan::call('migrate', [
                '--path' => 'database/migrations/2026_12_07_234802_seed_permissions_prune_unused_api_permissions.php',
            ]))->toBe(Command::SUCCESS);

            $actualApiPermissions = Permission::query()
                ->where('guard_name', 'api')
                ->pluck('name')
                ->all();
            sort($expectedApiPermissions);
            sort($actualApiPermissions);

            expect($actualApiPermissions)->toBe($expectedApiPermissions);

            assertDatabaseMissing('permissions', ['name' => 'assets.view-any', 'guard_name' => 'api']);
            assertDatabaseMissing('permissions', ['name' => 'legacy_asset.view-any', 'guard_name' => 'api']);
            assertDatabaseHas('permissions', ['name' => 'assets.view-any', 'guard_name' => 'web']);
            assertDatabaseHas('permission_groups', ['name' => 'Assets']);
            assertDatabaseMissing('permission_groups', ['name' => 'Legacy Assets']);
            assertDatabaseMissing('permission_system_user', [
                'system_user_id' => $systemUser->getKey(),
                'permission_id' => $apiPermission->getKey(),
            ]);
            assertDatabaseHas('permission_system_user', [
                'system_user_id' => $systemUser->getKey(),
                'permission_id' => $webPermission->getKey(),
            ]);
        });
    });

    it('clears the permission registrar cache after pruning permissions', function (): void {
        isolatedMigration('2026_12_07_234802_seed_permissions_prune_unused_api_permissions', function (): void {
            $cacheStore = app(PermissionRegistrar::class)->getCacheStore();
            $cacheStore->forever('spatie.permission.cache', 'stale');

            expect(Artisan::call('migrate', [
                '--path' => 'database/migrations/2026_12_07_234802_seed_permissions_prune_unused_api_permissions.php',
            ]))->toBe(Command::SUCCESS);

            expect($cacheStore->get('spatie.permission.cache'))->toBeNull();
        });
    });
});
