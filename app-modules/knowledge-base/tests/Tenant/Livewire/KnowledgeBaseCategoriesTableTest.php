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

use AidingApp\KnowledgeBase\Livewire\KnowledgeBaseCategoriesTable;
use AidingApp\KnowledgeBase\Models\KnowledgeBaseCategory;
use App\Models\User;
use App\Settings\LicenseSettings;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertNotSoftDeleted;
use function Pest\Laravel\assertSoftDeleted;

use Spatie\Permission\PermissionRegistrar;

use function Tests\asSuperAdmin;

it('lists only top level categories', function (): void {
    asSuperAdmin();

    $parent = KnowledgeBaseCategory::factory()->create();
    $child = KnowledgeBaseCategory::factory()->create(['parent_id' => $parent->getKey()]);

    Livewire::test(KnowledgeBaseCategoriesTable::class)
        ->assertCanSeeTableRecords([$parent])
        ->assertCanNotSeeTableRecords([$child]);
});

it('can sort by column', function (): void {
    asSuperAdmin();

    $categories = KnowledgeBaseCategory::factory()
        ->count(3)
        ->sequence(['name' => 'Alpha'], ['name' => 'Bravo'], ['name' => 'Charlie'])
        ->create();

    Livewire::test(KnowledgeBaseCategoriesTable::class)
        ->sortTable('name')
        ->assertCanSeeTableRecords($categories->sortBy('name'), inOrder: true)
        ->sortTable('name', 'desc')
        ->assertCanSeeTableRecords($categories->sortByDesc('name'), inOrder: true);
});

it('can search by column', function (): void {
    asSuperAdmin();

    $alpha = KnowledgeBaseCategory::factory()->create(['name' => 'Alpha']);
    $bravo = KnowledgeBaseCategory::factory()->create(['name' => 'Bravo']);

    Livewire::test(KnowledgeBaseCategoriesTable::class)
        ->searchTable('Alpha')
        ->assertCanSeeTableRecords([$alpha])
        ->assertCanNotSeeTableRecords([$bravo]);
});

it('can bulk delete categories', function (): void {
    asSuperAdmin();

    $categories = KnowledgeBaseCategory::factory()->count(2)->create();

    Livewire::test(KnowledgeBaseCategoriesTable::class)
        ->selectTableRecords($categories)
        ->callAction(TestAction::make('delete')->table()->bulk());

    $categories->each(fn (KnowledgeBaseCategory $category) => assertSoftDeleted($category));
});

it('can reorder categories', function (): void {
    asSuperAdmin();

    $first = KnowledgeBaseCategory::factory()->create(['sort' => 1]);
    $second = KnowledgeBaseCategory::factory()->create(['sort' => 2]);

    Livewire::test(KnowledgeBaseCategoriesTable::class)
        ->call('reorderTable', [$second->getKey(), $first->getKey()]);

    expect($second->refresh()->sort)->toBe(1)
        ->and($first->refresh()->sort)->toBe(2);
});

describe('authorization', function (): void {
    it('denies access to the table without the `settings.view-any` permission', function (): void {
        actingAs(User::factory()->create());

        Livewire::test(KnowledgeBaseCategoriesTable::class)->assertForbidden();
    });

    it('allows access to the table with the `settings.view-any` permission', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        Livewire::test(KnowledgeBaseCategoriesTable::class)->assertSuccessful();
    });

    it('allows a super admin to access the table', function (): void {
        asSuperAdmin();

        Livewire::test(KnowledgeBaseCategoriesTable::class)->assertSuccessful();
    });

    it('denies access to the table when the knowledge management feature is disabled', function (): void {
        $settings = app(LicenseSettings::class);
        $settings->data->addons->knowledgeManagement = false;
        $settings->save();

        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        Livewire::test(KnowledgeBaseCategoriesTable::class)->assertForbidden();
    });

    it('denies further requests once the `settings.view-any` permission is revoked', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        $component = Livewire::test(KnowledgeBaseCategoriesTable::class)->assertSuccessful();

        $user->revokePermissionTo('settings.view-any');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $component->call('$refresh')->assertForbidden();
    });

    it('only shows the bulk delete action to a user with the `settings.*.delete` permission', function (): void {
        KnowledgeBaseCategory::factory()->count(3)->create();

        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any', 'settings.*.view');

        actingAs($user);

        Livewire::test(KnowledgeBaseCategoriesTable::class)
            ->assertActionHidden(TestAction::make('delete')->table()->bulk());

        $user->givePermissionTo('settings.*.delete');

        Livewire::test(KnowledgeBaseCategoriesTable::class)
            ->assertActionVisible(TestAction::make('delete')->table()->bulk());
    });

    it('does not delete categories for a user without the `settings.*.delete` permission', function (): void {
        $categories = KnowledgeBaseCategory::factory()->count(2)->create();

        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any', 'settings.*.view');

        actingAs($user);

        Livewire::test(KnowledgeBaseCategoriesTable::class)
            ->set('selectedTableRecords', $categories->map->getKey()->all())
            ->call('mountAction', 'delete', [], ['table' => true, 'bulk' => true])
            ->call('callMountedAction');

        $categories->each(fn (KnowledgeBaseCategory $category) => assertNotSoftDeleted($category));
    });

    it('deletes with the same call sequence once the `settings.*.delete` permission is granted', function (): void {
        $categories = KnowledgeBaseCategory::factory()->count(2)->create();

        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any', 'settings.*.view', 'settings.*.delete');

        actingAs($user);

        Livewire::test(KnowledgeBaseCategoriesTable::class)
            ->set('selectedTableRecords', $categories->map->getKey()->all())
            ->call('mountAction', 'delete', [], ['table' => true, 'bulk' => true])
            ->call('callMountedAction');

        $categories->each(fn (KnowledgeBaseCategory $category) => assertSoftDeleted($category));
    });

    it('does not reorder categories for a user without the `settings.*.update` permission', function (): void {
        $first = KnowledgeBaseCategory::factory()->create(['sort' => 1]);
        $second = KnowledgeBaseCategory::factory()->create(['sort' => 2]);

        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any', 'settings.*.view');

        actingAs($user);

        Livewire::test(KnowledgeBaseCategoriesTable::class)
            ->call('reorderTable', [$second->getKey(), $first->getKey()]);

        expect($first->refresh()->sort)->toBe(1)
            ->and($second->refresh()->sort)->toBe(2);
    });

    it('reorders categories for a user with the `settings.*.update` permission', function (): void {
        $first = KnowledgeBaseCategory::factory()->create(['sort' => 1]);
        $second = KnowledgeBaseCategory::factory()->create(['sort' => 2]);

        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any', 'settings.*.view', 'settings.*.update');

        actingAs($user);

        Livewire::test(KnowledgeBaseCategoriesTable::class)
            ->call('reorderTable', [$second->getKey(), $first->getKey()]);

        expect($second->refresh()->sort)->toBe(1)
            ->and($first->refresh()->sort)->toBe(2);
    });

    it('only shows the create action to a user with the `settings.create` permission', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        Livewire::test(KnowledgeBaseCategoriesTable::class)
            ->assertActionHidden(TestAction::make('create')->table());

        $user->givePermissionTo('settings.create');

        Livewire::test(KnowledgeBaseCategoriesTable::class)
            ->assertActionVisible(TestAction::make('create')->table());
    });

    it('only shows the view and edit actions to users with the matching permissions', function (): void {
        $category = KnowledgeBaseCategory::factory()->create();

        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        Livewire::test(KnowledgeBaseCategoriesTable::class)
            ->assertActionHidden(TestAction::make('view')->table($category))
            ->assertActionHidden(TestAction::make('edit')->table($category));

        $user->givePermissionTo('settings.*.view', 'settings.*.update');

        Livewire::test(KnowledgeBaseCategoriesTable::class)
            ->assertActionVisible(TestAction::make('view')->table($category))
            ->assertActionVisible(TestAction::make('edit')->table($category));
    });
});
