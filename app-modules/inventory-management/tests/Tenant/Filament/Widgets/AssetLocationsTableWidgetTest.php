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

use AidingApp\InventoryManagement\Filament\Resources\AssetLocations\AssetLocationResource;
use AidingApp\InventoryManagement\Filament\Widgets\AssetLocationsTableWidget;
use AidingApp\InventoryManagement\Models\AssetLocation;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Tests\asSuperAdmin;

it('can list asset locations', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('assets.view-any');

    actingAs($user);

    $records = AssetLocation::factory()->count(3)->create();

    Livewire::test(AssetLocationsTableWidget::class)
        ->assertSuccessful()
        ->assertCanSeeTableRecords($records);
});

it('links each asset location to its view page', function (): void {
    $assetLocation = AssetLocation::factory()->create();

    $user = User::factory()->create();
    $user->givePermissionTo(['assets.view-any', 'assets.*.view']);

    actingAs($user);

    expect(Livewire::test(AssetLocationsTableWidget::class)->instance()->getTable()->getRecordUrl($assetLocation))
        ->toBe(AssetLocationResource::getUrl('view', ['record' => $assetLocation]));
});

describe('edit action', function (): void {
    it('can update an asset location', function (): void {
        asSuperAdmin();

        $assetLocation = AssetLocation::factory()->create(['name' => 'Main Library']);

        Livewire::test(AssetLocationsTableWidget::class)
            ->callAction(TestAction::make('edit')->table($assetLocation), ['name' => 'Science Lab'])
            ->assertHasNoActionErrors();

        expect($assetLocation->refresh()->name)->toBe('Science Lab');
    });

    it('validates the inputs', function (array $data, array $errors): void {
        asSuperAdmin();

        AssetLocation::factory()->create(['name' => 'Main Library']);
        $assetLocation = AssetLocation::factory()->create();

        Livewire::test(AssetLocationsTableWidget::class)
            ->callAction(TestAction::make('edit')->table($assetLocation), $data)
            ->assertHasActionErrors($errors);
    })->with([
        'name required' => [['name' => null], ['name' => 'required']],
        'name max' => [['name' => str()->random(256)], ['name' => 'max']],
        'name unique' => [['name' => 'Main Library'], ['name' => 'unique']],
        'name unique case insensitive' => [['name' => 'MAIN LIBRARY'], ['name' => 'unique']],
    ]);

    it('allows keeping its own name with a different case', function (): void {
        asSuperAdmin();

        $assetLocation = AssetLocation::factory()->create(['name' => 'Main Library']);

        Livewire::test(AssetLocationsTableWidget::class)
            ->callAction(TestAction::make('edit')->table($assetLocation), ['name' => 'MAIN LIBRARY'])
            ->assertHasNoActionErrors();

        expect($assetLocation->refresh()->name)->toBe('MAIN LIBRARY');
    });

    it('allows the name of a soft deleted asset location', function (): void {
        asSuperAdmin();

        AssetLocation::factory()->create(['name' => 'Main Library'])->delete();
        $assetLocation = AssetLocation::factory()->create(['name' => 'Science Lab']);

        Livewire::test(AssetLocationsTableWidget::class)
            ->callAction(TestAction::make('edit')->table($assetLocation), ['name' => 'Main Library'])
            ->assertHasNoActionErrors();

        expect($assetLocation->refresh()->name)->toBe('Main Library');
    });
});

describe('authorization', function (): void {
    it('denies access to the widget without the `assets.view-any` permission', function (): void {
        actingAs(User::factory()->create());

        Livewire::test(AssetLocationsTableWidget::class)
            ->assertForbidden();
    });

    it('only shows the locations bulk delete action to a user with the `assets.*.delete` permission', function (): void {
        AssetLocation::factory(3)->create();

        $user = User::factory()->create();
        $user->givePermissionTo(['assets.view-any', 'assets.*.view']);

        actingAs($user);

        Livewire::test(AssetLocationsTableWidget::class)
            ->assertActionHidden(TestAction::make('delete')->table()->bulk());

        $user->givePermissionTo('assets.*.delete');

        Livewire::test(AssetLocationsTableWidget::class)
            ->assertActionVisible(TestAction::make('delete')->table()->bulk());
    });

    it('hides locations create, edit, and delete actions for a view-only user', function (): void {
        $location = AssetLocation::factory()->create();

        $user = User::factory()->create();
        $user->givePermissionTo(['assets.view-any', 'assets.*.view']);

        actingAs($user);

        Livewire::test(AssetLocationsTableWidget::class)
            ->assertActionHidden(TestAction::make('create')->table())
            ->assertActionHidden(TestAction::make('edit')->table($location))
            ->assertActionHidden(TestAction::make('delete')->table($location));
    });

    it('shows locations create, view, edit, and delete actions for a user with matching permissions', function (): void {
        $location = AssetLocation::factory()->create();

        $user = User::factory()->create();
        $user->givePermissionTo(['assets.view-any', 'assets.*.view', 'assets.create', 'assets.*.update', 'assets.*.delete']);

        actingAs($user);

        Livewire::test(AssetLocationsTableWidget::class)
            ->assertActionVisible(TestAction::make('create')->table())
            ->assertActionVisible(TestAction::make('view')->table($location))
            ->assertActionVisible(TestAction::make('edit')->table($location))
            ->assertActionVisible(TestAction::make('delete')->table($location))
            ->assertActionVisible(TestAction::make('delete')->table()->bulk());
    });

    it('hides locations view, create, edit, and delete actions when their permissions are missing', function (): void {
        $location = AssetLocation::factory()->create();

        $user = User::factory()->create();
        $user->givePermissionTo('assets.view-any');

        actingAs($user);

        Livewire::test(AssetLocationsTableWidget::class)
            ->assertActionHidden(TestAction::make('view')->table($location))
            ->assertActionHidden(TestAction::make('create')->table())
            ->assertActionHidden(TestAction::make('edit')->table($location))
            ->assertActionHidden(TestAction::make('delete')->table($location))
            ->assertActionHidden(TestAction::make('delete')->table()->bulk());
    });
});
