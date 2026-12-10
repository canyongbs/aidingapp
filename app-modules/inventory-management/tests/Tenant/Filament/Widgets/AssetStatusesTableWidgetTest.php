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

use AidingApp\InventoryManagement\Filament\Resources\AssetStatuses\AssetStatusResource;
use AidingApp\InventoryManagement\Filament\Widgets\AssetStatusesTableWidget;
use AidingApp\InventoryManagement\Models\AssetStatus;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Tests\asSuperAdmin;

it('can list asset statuses', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('assets.view-any');

    actingAs($user);

    $records = AssetStatus::factory()->count(3)->create();

    Livewire::test(AssetStatusesTableWidget::class)
        ->assertSuccessful()
        ->assertCanSeeTableRecords($records);
});

it('links each asset status to its view page', function (): void {
    $assetStatus = AssetStatus::factory()->create();

    $user = User::factory()->create();
    $user->givePermissionTo(['assets.view-any', 'assets.*.view']);

    actingAs($user);

    expect(Livewire::test(AssetStatusesTableWidget::class)->instance()->getTable()->getRecordUrl($assetStatus))
        ->toBe(AssetStatusResource::getUrl('view', ['record' => $assetStatus]));
});

describe('edit action', function (): void {
    it('can update an asset status', function (): void {
        asSuperAdmin();

        $assetStatus = AssetStatus::factory()->create(['name' => 'Reserved']);

        Livewire::test(AssetStatusesTableWidget::class)
            ->callAction(TestAction::make('edit')->table($assetStatus), ['name' => 'Retired'])
            ->assertHasNoActionErrors();

        expect($assetStatus->refresh()->name)->toBe('Retired');
    });

    it('validates the inputs', function (array $data, array $errors): void {
        asSuperAdmin();

        AssetStatus::factory()->create(['name' => 'Reserved']);
        $assetStatus = AssetStatus::factory()->create();

        Livewire::test(AssetStatusesTableWidget::class)
            ->callAction(TestAction::make('edit')->table($assetStatus), $data)
            ->assertHasActionErrors($errors);
    })->with([
        'name required' => [['name' => null], ['name' => 'required']],
        'name max' => [['name' => str()->random(256)], ['name' => 'max']],
        'name unique' => [['name' => 'Reserved'], ['name' => 'unique']],
        'name unique case insensitive' => [['name' => 'RESERVED'], ['name' => 'unique']],
    ]);

    it('allows keeping its own name with a different case', function (): void {
        asSuperAdmin();

        $assetStatus = AssetStatus::factory()->create(['name' => 'Reserved']);

        Livewire::test(AssetStatusesTableWidget::class)
            ->callAction(TestAction::make('edit')->table($assetStatus), ['name' => 'RESERVED'])
            ->assertHasNoActionErrors();

        expect($assetStatus->refresh()->name)->toBe('RESERVED');
    });

    it('allows the name of a soft deleted asset status', function (): void {
        asSuperAdmin();

        AssetStatus::factory()->create(['name' => 'Reserved'])->delete();
        $assetStatus = AssetStatus::factory()->create(['name' => 'Retired']);

        Livewire::test(AssetStatusesTableWidget::class)
            ->callAction(TestAction::make('edit')->table($assetStatus), ['name' => 'Reserved'])
            ->assertHasNoActionErrors();

        expect($assetStatus->refresh()->name)->toBe('Reserved');
    });
});

describe('authorization', function (): void {
    it('denies access to the widget without the `assets.view-any` permission', function (): void {
        actingAs(User::factory()->create());

        Livewire::test(AssetStatusesTableWidget::class)
            ->assertForbidden();
    });

    it('only shows the statuses bulk delete action to a user with the `assets.*.delete` permission', function (): void {
        AssetStatus::factory(3)->create();

        $user = User::factory()->create();
        $user->givePermissionTo(['assets.view-any', 'assets.*.view']);

        actingAs($user);

        Livewire::test(AssetStatusesTableWidget::class)
            ->assertActionHidden(TestAction::make('delete')->table()->bulk());

        $user->givePermissionTo('assets.*.delete');

        Livewire::test(AssetStatusesTableWidget::class)
            ->assertActionVisible(TestAction::make('delete')->table()->bulk());
    });

    it('hides statuses create and delete actions for a view-only user', function (): void {
        $status = AssetStatus::factory()->create();

        $user = User::factory()->create();
        $user->givePermissionTo(['assets.view-any', 'assets.*.view']);

        actingAs($user);

        Livewire::test(AssetStatusesTableWidget::class)
            ->assertActionHidden(TestAction::make('create')->table())
            ->assertActionHidden(TestAction::make('delete')->table($status));
    });

    it('shows statuses create, view, edit, and delete actions for a user with matching permissions', function (): void {
        $status = AssetStatus::factory()->create();

        $user = User::factory()->create();
        $user->givePermissionTo(['assets.view-any', 'assets.*.view', 'assets.create', 'assets.*.update', 'assets.*.delete']);

        actingAs($user);

        Livewire::test(AssetStatusesTableWidget::class)
            ->assertActionVisible(TestAction::make('create')->table())
            ->assertActionVisible(TestAction::make('view')->table($status))
            ->assertActionVisible(TestAction::make('edit')->table($status))
            ->assertActionVisible(TestAction::make('delete')->table($status))
            ->assertActionVisible(TestAction::make('delete')->table()->bulk());
    });

    it('hides statuses view, create, edit, and delete actions when their permissions are missing', function (): void {
        $status = AssetStatus::factory()->create();

        $user = User::factory()->create();
        $user->givePermissionTo('assets.view-any');

        actingAs($user);

        Livewire::test(AssetStatusesTableWidget::class)
            ->assertActionHidden(TestAction::make('view')->table($status))
            ->assertActionHidden(TestAction::make('create')->table())
            ->assertActionHidden(TestAction::make('edit')->table($status))
            ->assertActionHidden(TestAction::make('delete')->table($status))
            ->assertActionHidden(TestAction::make('delete')->table()->bulk());
    });
});
