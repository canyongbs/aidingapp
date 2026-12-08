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

use AidingApp\ServiceManagement\Filament\Resources\ServiceMonitorings\Pages\ListServiceMonitorings;
use AidingApp\ServiceManagement\Models\ServiceMonitoringTarget;
use App\Models\User;
use App\Settings\LicenseSettings;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\Testing\TestAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertSoftDeleted;
use function Pest\Laravel\get;
use function Tests\asSuperAdmin;

it('is gated with proper access control', function (): void {
    $settings = app(LicenseSettings::class);

    $settings->data->addons->serviceMonitoring = false;
    $settings->save();

    $user = User::factory()->create();

    $user->givePermissionTo('service_monitoring.view-any');

    actingAs($user);

    get(ListServiceMonitorings::getUrl())->assertForbidden();

    $settings->data->addons->serviceMonitoring = true;
    $settings->save();

    $user->revokePermissionTo('service_monitoring.view-any');

    get(ListServiceMonitorings::getUrl())->assertForbidden();

    $user->givePermissionTo('service_monitoring.view-any');

    get(ListServiceMonitorings::getUrl())->assertSuccessful();
});

test('can list records', function (): void {
    asSuperAdmin();

    $records = ServiceMonitoringTarget::factory()->count(5)->create();

    Livewire::test(ListServiceMonitorings::class)
        ->assertCountTableRecords(5)
        ->assertCanSeeTableRecords($records)
        ->assertSuccessful();
});

test('bulk delete ServiceMonitorings', function (): void {
    asSuperAdmin();

    $serviceMonitoringTargets = ServiceMonitoringTarget::factory()->count(10)->create();

    Livewire::test(ListServiceMonitorings::class)
        ->callTableBulkAction(DeleteBulkAction::class, $serviceMonitoringTargets);

    foreach ($serviceMonitoringTargets as $serviceMonitoringTarget) {
        assertSoftDeleted($serviceMonitoringTarget);
    }
});

it('only shows the bulk delete action to a user with the service_monitoring.delete permission', function (): void {
    ServiceMonitoringTarget::factory(15)->create();

    $user = User::factory()
        ->create()
        ->givePermissionTo('service_monitoring.view-any', 'service_monitoring.*.view');

    actingAs($user);

    Livewire::test(ListServiceMonitorings::class)
        ->assertActionHidden(TestAction::make('delete')->table()->bulk());

    $user->givePermissionTo('service_monitoring.*.delete');

    Livewire::test(ListServiceMonitorings::class)
        ->assertActionVisible(TestAction::make('delete')->table()->bulk());
});

test('a confidential service monitoring is still listed for an admin', function (): void {
    asSuperAdmin();

    $serviceMonitoringTarget = ServiceMonitoringTarget::factory()->confidential()->create();

    Livewire::test(ListServiceMonitorings::class)
        ->assertCanSeeTableRecords([$serviceMonitoringTarget])
        ->assertSuccessful();
});

test('a confidential service monitoring is hidden from the list for a non-granted, non-admin user', function (): void {
    $creator = User::factory()->create();
    $publicTarget = ServiceMonitoringTarget::factory()->for($creator, 'createdBy')->create(['is_confidential' => false]);
    $confidentialTarget = ServiceMonitoringTarget::factory()->confidential()->for($creator, 'createdBy')->create();

    $user = User::factory()->create();
    $user->givePermissionTo('service_monitoring.view-any');
    $user->givePermissionTo('service_monitoring.*.view');
    actingAs($user);

    Livewire::test(ListServiceMonitorings::class)
        ->assertCanSeeTableRecords([$publicTarget])
        ->assertCanNotSeeTableRecords([$confidentialTarget])
        ->assertSuccessful();

    $confidentialTarget->confidentialUsers()->attach($user->getKey());

    Livewire::test(ListServiceMonitorings::class)
        ->assertCanSeeTableRecords([$publicTarget, $confidentialTarget])
        ->assertSuccessful();
});

test('the name column shows a lock icon and tooltip only for confidential service monitors', function (): void {
    asSuperAdmin();

    $publicTarget = ServiceMonitoringTarget::factory()->create(['is_confidential' => false]);
    $confidentialTarget = ServiceMonitoringTarget::factory()->confidential()->create();

    $listServiceMonitorings = Livewire::test(ListServiceMonitorings::class)->instance();
    assert($listServiceMonitorings instanceof ListServiceMonitorings);

    $column = $listServiceMonitorings
        ->getTable()
        ->getColumn('name');
    assert($column instanceof TextColumn);

    expect($column->record($confidentialTarget)->getIcon($confidentialTarget->name))->toBe(Heroicon::LockClosed);
    expect($column->getTooltip($confidentialTarget->name))->toBe('This service monitor is confidential and only visible to admins, its creator, and permitted users, departments, and contacts.');

    expect($column->record($publicTarget)->getIcon($publicTarget->name))->toBeNull();
    expect($column->getTooltip($publicTarget->name))->toBeNull();
});
