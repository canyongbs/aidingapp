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

use AidingApp\KnowledgeBase\Livewire\KnowledgeBaseTagsTable;
use AidingApp\KnowledgeBase\Models\KnowledgeBaseItem;
use App\Models\Tag;
use App\Models\User;
use App\Settings\LicenseSettings;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertModelExists;
use function Pest\Laravel\assertModelMissing;

use Spatie\Permission\PermissionRegistrar;

use function Tests\asSuperAdmin;

it('can list tags', function (): void {
    asSuperAdmin();

    $tags = Tag::factory()->forClass(new KnowledgeBaseItem())->count(3)->create();

    Livewire::test(KnowledgeBaseTagsTable::class)
        ->assertCanSeeTableRecords($tags);
});

it('displays the label of the tag type', function (): void {
    asSuperAdmin();

    $tag = Tag::factory()->forClass(new KnowledgeBaseItem())->create();

    Livewire::test(KnowledgeBaseTagsTable::class)
        ->assertTableColumnFormattedStateSet('type', KnowledgeBaseItem::getTagLabel(), record: $tag);
});

it('can bulk delete tags', function (): void {
    asSuperAdmin();

    $tags = Tag::factory()->forClass(new KnowledgeBaseItem())->count(2)->create();

    $tags->each(fn (Tag $tag) => assertModelExists($tag));

    Livewire::test(KnowledgeBaseTagsTable::class)
        ->selectTableRecords($tags)
        ->callAction(TestAction::make('delete')->table()->bulk());

    $tags->each(fn (Tag $tag) => assertModelMissing($tag));
});

describe('authorization', function (): void {
    it('denies access to the table without the `settings.view-any` permission', function (): void {
        actingAs(User::factory()->create());

        Livewire::test(KnowledgeBaseTagsTable::class)->assertForbidden();
    });

    it('allows access to the table with the `settings.view-any` permission', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        Livewire::test(KnowledgeBaseTagsTable::class)->assertSuccessful();
    });

    it('allows a super admin to access the table', function (): void {
        asSuperAdmin();

        Livewire::test(KnowledgeBaseTagsTable::class)->assertSuccessful();
    });

    it('denies access to the table when the knowledge management feature is disabled', function (): void {
        $settings = app(LicenseSettings::class);
        $settings->data->addons->knowledgeManagement = false;
        $settings->save();

        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        Livewire::test(KnowledgeBaseTagsTable::class)->assertForbidden();
    });

    it('denies further requests once the `settings.view-any` permission is revoked', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        $component = Livewire::test(KnowledgeBaseTagsTable::class)->assertSuccessful();

        $user->revokePermissionTo('settings.view-any');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $component->call('$refresh')->assertForbidden();
    });

    it('only shows the bulk delete action to a user with the `settings.*.delete` permission', function (): void {
        Tag::factory()->count(3)->create();

        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any', 'settings.*.view');

        actingAs($user);

        Livewire::test(KnowledgeBaseTagsTable::class)
            ->assertActionHidden(TestAction::make('delete')->table()->bulk());

        $user->givePermissionTo('settings.*.delete');

        Livewire::test(KnowledgeBaseTagsTable::class)
            ->assertActionVisible(TestAction::make('delete')->table()->bulk());
    });

    it('does not delete tags for a user without the `settings.*.delete` permission', function (): void {
        $tags = Tag::factory()->forClass(new KnowledgeBaseItem())->count(2)->create();

        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any', 'settings.*.view');

        actingAs($user);

        Livewire::test(KnowledgeBaseTagsTable::class)
            ->set('selectedTableRecords', $tags->map->getKey()->all())
            ->call('mountAction', 'delete', [], ['table' => true, 'bulk' => true])
            ->call('callMountedAction');

        $tags->each(fn (Tag $tag) => assertModelExists($tag));
    });

    it('deletes with the same call sequence once the `settings.*.delete` permission is granted', function (): void {
        $tags = Tag::factory()->forClass(new KnowledgeBaseItem())->count(2)->create();

        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any', 'settings.*.view', 'settings.*.delete');

        actingAs($user);

        Livewire::test(KnowledgeBaseTagsTable::class)
            ->set('selectedTableRecords', $tags->map->getKey()->all())
            ->call('mountAction', 'delete', [], ['table' => true, 'bulk' => true])
            ->call('callMountedAction');

        $tags->each(fn (Tag $tag) => assertModelMissing($tag));
    });

    it('only shows the create action to a user with the `settings.create` permission', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        Livewire::test(KnowledgeBaseTagsTable::class)
            ->assertActionHidden(TestAction::make('create')->table());

        $user->givePermissionTo('settings.create');

        Livewire::test(KnowledgeBaseTagsTable::class)
            ->assertActionVisible(TestAction::make('create')->table());
    });

    it('only shows the edit action to a user with the `settings.*.update` permission', function (): void {
        $tag = Tag::factory()->forClass(new KnowledgeBaseItem())->create();

        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        Livewire::test(KnowledgeBaseTagsTable::class)
            ->assertActionHidden(TestAction::make('edit')->table($tag));

        $user->givePermissionTo('settings.*.update');

        Livewire::test(KnowledgeBaseTagsTable::class)
            ->assertActionVisible(TestAction::make('edit')->table($tag));
    });
});
