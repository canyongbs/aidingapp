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

use AidingApp\KnowledgeBase\Filament\Pages\ManageKnowledgeBaseSettings;
use AidingApp\KnowledgeBase\Filament\Resources\KnowledgeBaseCategories\KnowledgeBaseCategoryResource;
use AidingApp\KnowledgeBase\Filament\Resources\KnowledgeBaseCategories\Pages\EditKnowledgeBaseCategory;
use AidingApp\KnowledgeBase\Filament\Resources\KnowledgeBaseCategories\RelationManagers\SubCategoriesRelationManager;
use AidingApp\KnowledgeBase\Models\KnowledgeBaseCategory;
use AidingApp\KnowledgeBase\Tests\Tenant\Filament\Resources\KnowledgeBaseCategories\RequestFactories\EditKnowledgeBaseCategoryRequestFactory;
use App\Models\User;
use App\Settings\LicenseSettings;
use Filament\Actions\AssociateAction;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Select;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertSoftDeleted;
use function PHPUnit\Framework\assertEquals;
use function Tests\asSuperAdmin;

// TODO: Write EditKnowledgeBaseCategory tests
//test('A successful action on the EditKnowledgeBaseCategory page', function () {});
//
//test('EditKnowledgeBaseCategory requires valid data', function ($data, $errors) {})->with([]);

// Permission Tests

test('EditKnowledgeBaseCategory is gated with proper access control', function (): void {
    $user = User::factory()->create();

    $knowledgeBaseCategory = KnowledgeBaseCategory::factory()->create();

    actingAs($user)
        ->get(
            KnowledgeBaseCategoryResource::getUrl('edit', [
                'record' => $knowledgeBaseCategory,
            ])
        )->assertForbidden();

    Livewire::test(EditKnowledgeBaseCategory::class, [
        'record' => $knowledgeBaseCategory->getRouteKey(),
    ])
        ->assertForbidden();

    $user->givePermissionTo('settings.view-any');
    $user->givePermissionTo('settings.*.update');

    actingAs($user)
        ->get(
            KnowledgeBaseCategoryResource::getUrl('edit', [
                'record' => $knowledgeBaseCategory,
            ])
        )->assertSuccessful();

    $request = collect(EditKnowledgeBaseCategoryRequestFactory::new()->create());

    Livewire::test(EditKnowledgeBaseCategory::class, [
        'record' => $knowledgeBaseCategory->getRouteKey(),
    ])
        ->fillForm($request->toArray())
        ->call('save')
        ->assertHasNoFormErrors();

    assertEquals($request['name'], $knowledgeBaseCategory->fresh()->name);
});

test('EditKnowledgeBaseCategory is gated with proper feature access control', function (): void {
    $settings = app(LicenseSettings::class);

    $settings->data->addons->knowledgeManagement = false;

    $settings->save();

    $user = User::factory()->create();

    $user->givePermissionTo('settings.view-any');
    $user->givePermissionTo('settings.*.update');

    $knowledgeBaseCategory = KnowledgeBaseCategory::factory()->create();

    actingAs($user)
        ->get(
            KnowledgeBaseCategoryResource::getUrl('edit', [
                'record' => $knowledgeBaseCategory,
            ])
        )->assertForbidden();

    Livewire::test(EditKnowledgeBaseCategory::class, [
        'record' => $knowledgeBaseCategory->getRouteKey(),
    ])
        ->assertForbidden();

    $settings->data->addons->knowledgeManagement = true;

    $settings->save();

    actingAs($user)
        ->get(
            KnowledgeBaseCategoryResource::getUrl('edit', [
                'record' => $knowledgeBaseCategory,
            ])
        )->assertSuccessful();

    $request = collect(EditKnowledgeBaseCategoryRequestFactory::new()->create());

    Livewire::test(EditKnowledgeBaseCategory::class, [
        'record' => $knowledgeBaseCategory->getRouteKey(),
    ])
        ->fillForm($request->toArray())
        ->call('save')
        ->assertHasNoFormErrors();

    assertEquals($request['name'], $knowledgeBaseCategory->fresh()->name);
});

test('can create subcategory', function (): void {
    $user = User::factory()->create();

    $user->givePermissionTo('settings.view-any');
    $user->givePermissionTo('settings.create');
    $user->givePermissionTo('settings.*.update');

    actingAs($user);

    $knowledgeBaseCategory = KnowledgeBaseCategory::factory()->create();

    $knowledgeBaseSubCategory = KnowledgeBaseCategory::factory()->state([
        'parent_id' => $knowledgeBaseCategory->getKey(),
    ])->make();

    Livewire::test(SubCategoriesRelationManager::class, [
        'ownerRecord' => $knowledgeBaseCategory,
        'pageClass' => EditKnowledgeBaseCategory::class,
    ])
        ->callTableAction(
            CreateAction::class,
            data: $knowledgeBaseSubCategory->toArray()
        )
        ->assertHasNoTableActionErrors();

    expect($knowledgeBaseCategory->fresh()->subCategories()->count())
        ->toEqual(1);
});

test('exclude already attached subcategories in search', function (): void {
    $user = User::factory()->create();

    $user->givePermissionTo('settings.view-any');
    $user->givePermissionTo('settings.*.update');

    actingAs($user);

    $knowledgeBaseCategory = KnowledgeBaseCategory::factory()->create();

    $knowledgeBaseSubCategory = KnowledgeBaseCategory::factory()->state([
        'parent_id' => $knowledgeBaseCategory->getKey(),
    ])->create();

    expect($knowledgeBaseCategory->subCategories()->exists())->toBeTrue();

    $newknowledgeBaseCategory = KnowledgeBaseCategory::factory()->create();

    Livewire::test(SubCategoriesRelationManager::class, [
        'ownerRecord' => $knowledgeBaseCategory,
        'pageClass' => EditKnowledgeBaseCategory::class,
    ])
        ->mountTableAction(AssociateAction::class)
        ->assertFormFieldExists('recordId', 'mountedActionSchema0', function (Select $select) use ($knowledgeBaseSubCategory, $newknowledgeBaseCategory): bool {
            $options = $select->getOptions();

            return in_array($newknowledgeBaseCategory->getKey(), array_keys($options)) && ! in_array($knowledgeBaseSubCategory->getKey(), array_keys($options));
        });
});

test('can attach subcategories into categories', function (): void {
    $user = User::factory()->create();

    $user->givePermissionTo('settings.view-any');
    $user->givePermissionTo('settings.*.update');

    actingAs($user);

    $knowledgeBaseCategory = KnowledgeBaseCategory::factory()->create();

    $knowledgeBaseSubCategory = KnowledgeBaseCategory::factory()->create();

    expect($knowledgeBaseCategory->subCategories)
        ->toBeEmpty();

    Livewire::test(SubCategoriesRelationManager::class, [
        'ownerRecord' => $knowledgeBaseCategory,
        'pageClass' => EditKnowledgeBaseCategory::class,
    ])
        ->callTableAction(
            AssociateAction::class,
            data: ['recordId' => $knowledgeBaseSubCategory->getKey()]
        )->assertSuccessful();

    expect($knowledgeBaseCategory->refresh()->subCategories->pluck('id'))->toContain($knowledgeBaseSubCategory->getKey());
});

test('only shows the subcategories bulk delete action to a user with the settings delete permission', function (): void {
    $user = User::factory()->create();

    $user->givePermissionTo('settings.view-any', 'settings.*.update');

    actingAs($user);

    $knowledgeBaseCategory = KnowledgeBaseCategory::factory()->create();

    KnowledgeBaseCategory::factory()
        ->count(3)
        ->state(['parent_id' => $knowledgeBaseCategory->getKey()])
        ->create();

    Livewire::test(SubCategoriesRelationManager::class, [
        'ownerRecord' => $knowledgeBaseCategory,
        'pageClass' => EditKnowledgeBaseCategory::class,
    ])
        ->assertActionHidden(TestAction::make('delete')->table()->bulk());

    $user->givePermissionTo('settings.*.delete');

    Livewire::test(SubCategoriesRelationManager::class, [
        'ownerRecord' => $knowledgeBaseCategory,
        'pageClass' => EditKnowledgeBaseCategory::class,
    ])
        ->assertActionVisible(TestAction::make('delete')->table()->bulk());
});

it('does not allow updating a knowledge base category to a name matching another category case-insensitively', function (): void {
    asSuperAdmin();

    KnowledgeBaseCategory::factory()->create(['name' => 'Getting Started']);
    $knowledgeBaseCategory = KnowledgeBaseCategory::factory()->create(['name' => 'Billing']);

    Livewire::test(EditKnowledgeBaseCategory::class, [
        'record' => $knowledgeBaseCategory->getRouteKey(),
    ])
        ->fillForm(['name' => 'getting started'])
        ->call('save')
        ->assertHasFormErrors(['name' => 'unique']);
});

it('allows updating a knowledge base category to a name freed up by a soft-deleted category case-insensitively', function (): void {
    asSuperAdmin();

    KnowledgeBaseCategory::factory()->create(['name' => 'Getting Started'])->delete();
    $knowledgeBaseCategory = KnowledgeBaseCategory::factory()->create(['name' => 'Billing']);

    Livewire::test(EditKnowledgeBaseCategory::class, [
        'record' => $knowledgeBaseCategory->getRouteKey(),
    ])
        ->fillForm(['name' => 'getting started'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($knowledgeBaseCategory->refresh()->name)->toBe('getting started');
});

it('returns to the categories tab after deleting a category', function (): void {
    asSuperAdmin();

    $knowledgeBaseCategory = KnowledgeBaseCategory::factory()->create();

    Livewire::test(EditKnowledgeBaseCategory::class, [
        'record' => $knowledgeBaseCategory->getRouteKey(),
    ])
        ->callAction(DeleteAction::class)
        ->assertRedirect(ManageKnowledgeBaseSettings::getUrl(['tab' => 'categories']));

    assertSoftDeleted($knowledgeBaseCategory);
});

it('links back to the categories tab', function (): void {
    asSuperAdmin();

    $category = KnowledgeBaseCategory::factory()->create();

    $tabUrl = ManageKnowledgeBaseSettings::getUrl(['tab' => 'categories']);

    expect(KnowledgeBaseCategoryResource::getUrl())->toBe($tabUrl)
        ->and(array_key_first(Livewire::test(EditKnowledgeBaseCategory::class, ['record' => $category->getRouteKey()])->instance()->getBreadcrumbs()))->toBe($tabUrl);
});
