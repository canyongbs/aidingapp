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
use AidingApp\KnowledgeBase\Filament\Resources\KnowledgeBaseStatuses\KnowledgeBaseStatusResource;
use AidingApp\KnowledgeBase\Filament\Resources\KnowledgeBaseStatuses\Pages\EditKnowledgeBaseStatus;
use AidingApp\KnowledgeBase\Models\KnowledgeBaseStatus;
use AidingApp\KnowledgeBase\Tests\Tenant\Filament\Resources\KnowledgeBaseStatuses\RequestFactories\EditKnowledgeBaseStatusRequestFactory;
use App\Models\User;
use App\Settings\LicenseSettings;
use Filament\Actions\DeleteAction;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertSoftDeleted;
use function PHPUnit\Framework\assertEquals;
use function Tests\asSuperAdmin;

// TODO: Write EditKnowledgeBaseStatus tests
//test('A successful action on the EditKnowledgeBaseStatus page', function () {});
//
//test('EditKnowledgeBaseStatus requires valid data', function ($data, $errors) {})->with([]);

// Permission Tests

test('EditKnowledgeBaseStatus is gated with proper access control', function (): void {
    $user = User::factory()->create();

    $knowledgeBaseStatus = KnowledgeBaseStatus::factory()->create();

    actingAs($user)
        ->get(
            KnowledgeBaseStatusResource::getUrl('edit', [
                'record' => $knowledgeBaseStatus,
            ])
        )->assertForbidden();

    Livewire::test(EditKnowledgeBaseStatus::class, [
        'record' => $knowledgeBaseStatus->getRouteKey(),
    ])
        ->assertForbidden();

    $user->givePermissionTo('settings.view-any');
    $user->givePermissionTo('settings.*.update');

    actingAs($user)
        ->get(
            KnowledgeBaseStatusResource::getUrl('edit', [
                'record' => $knowledgeBaseStatus,
            ])
        )->assertSuccessful();

    $request = collect(EditKnowledgeBaseStatusRequestFactory::new()->create());

    Livewire::test(EditKnowledgeBaseStatus::class, [
        'record' => $knowledgeBaseStatus->getRouteKey(),
    ])
        ->fillForm($request->toArray())
        ->call('save')
        ->assertHasNoFormErrors();

    assertEquals($request['name'], $knowledgeBaseStatus->fresh()->name);
});

test('EditKnowledgeBaseStatus is gated with proper feature access control', function (): void {
    $settings = app(LicenseSettings::class);

    $settings->data->addons->knowledgeManagement = false;

    $settings->save();

    $user = User::factory()->create();

    $user->givePermissionTo('settings.view-any');
    $user->givePermissionTo('settings.*.update');

    $knowledgeBaseStatus = KnowledgeBaseStatus::factory()->create();

    actingAs($user)
        ->get(
            KnowledgeBaseStatusResource::getUrl('edit', [
                'record' => $knowledgeBaseStatus,
            ])
        )->assertForbidden();

    Livewire::test(EditKnowledgeBaseStatus::class, [
        'record' => $knowledgeBaseStatus->getRouteKey(),
    ])
        ->assertForbidden();

    $settings->data->addons->knowledgeManagement = true;

    $settings->save();

    actingAs($user)
        ->get(
            KnowledgeBaseStatusResource::getUrl('edit', [
                'record' => $knowledgeBaseStatus,
            ])
        )->assertSuccessful();

    $request = collect(EditKnowledgeBaseStatusRequestFactory::new()->create());

    Livewire::test(EditKnowledgeBaseStatus::class, [
        'record' => $knowledgeBaseStatus->getRouteKey(),
    ])
        ->fillForm($request->toArray())
        ->call('save')
        ->assertHasNoFormErrors();

    assertEquals($request['name'], $knowledgeBaseStatus->fresh()->name);
});

test('EditKnowledgeBaseStatus prevents renaming to a case-insensitive duplicate name', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('settings.view-any');
    $user->givePermissionTo('settings.*.update');

    KnowledgeBaseStatus::factory()->create(['name' => 'Published']);
    $knowledgeBaseStatus = KnowledgeBaseStatus::factory()->create(['name' => 'Draft']);

    actingAs($user);

    Livewire::test(EditKnowledgeBaseStatus::class, [
        'record' => $knowledgeBaseStatus->getRouteKey(),
    ])
        ->fillForm(['name' => 'published'])
        ->call('save')
        ->assertHasFormErrors(['name' => 'unique']);

    expect($knowledgeBaseStatus->fresh()->name)->toBe('Draft');
});

test('EditKnowledgeBaseStatus allows saving a status without changing its name', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('settings.view-any');
    $user->givePermissionTo('settings.*.update');

    $knowledgeBaseStatus = KnowledgeBaseStatus::factory()->create(['name' => 'Published']);

    actingAs($user);

    Livewire::test(EditKnowledgeBaseStatus::class, [
        'record' => $knowledgeBaseStatus->getRouteKey(),
    ])
        ->fillForm(['name' => 'Published'])
        ->call('save')
        ->assertHasNoFormErrors();
});

it('returns to the statuses tab after deleting a status', function (): void {
    asSuperAdmin();

    $knowledgeBaseStatus = KnowledgeBaseStatus::factory()->create();

    Livewire::test(EditKnowledgeBaseStatus::class, [
        'record' => $knowledgeBaseStatus->getRouteKey(),
    ])
        ->callAction(DeleteAction::class)
        ->assertRedirect(ManageKnowledgeBaseSettings::getUrl(['tab' => 'statuses']));

    assertSoftDeleted($knowledgeBaseStatus);
});

it('links back to the statuses tab', function (): void {
    asSuperAdmin();

    $status = KnowledgeBaseStatus::factory()->create();

    $tabUrl = ManageKnowledgeBaseSettings::getUrl(['tab' => 'statuses']);

    expect(KnowledgeBaseStatusResource::getUrl())->toBe($tabUrl)
        ->and(array_key_first(Livewire::test(EditKnowledgeBaseStatus::class, ['record' => $status->getRouteKey()])->instance()->getBreadcrumbs()))->toBe($tabUrl);
});

it('denies access to the edit page for a system protected status', function (): void {
    $knowledgeBaseStatus = KnowledgeBaseStatus::factory()->systemProtected()->create();

    asSuperAdmin()
        ->get(KnowledgeBaseStatusResource::getUrl('edit', [
            'record' => $knowledgeBaseStatus,
        ]))
        ->assertForbidden();
});
