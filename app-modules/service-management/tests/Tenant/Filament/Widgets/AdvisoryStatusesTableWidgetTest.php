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

use AidingApp\ServiceManagement\Filament\Resources\AdvisoryStatuses\AdvisoryStatusResource;
use AidingApp\ServiceManagement\Filament\Widgets\AdvisoryStatusesTableWidget;
use AidingApp\ServiceManagement\Models\Advisory;
use AidingApp\ServiceManagement\Models\AdvisoryStatus;
use App\Models\User;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertNotSoftDeleted;
use function Pest\Laravel\assertSoftDeleted;
use function Pest\Laravel\get;

it('can list advisory statuses', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('settings.view-any');

    actingAs($user);

    $records = AdvisoryStatus::factory()->count(5)->create();

    Livewire::test(AdvisoryStatusesTableWidget::class)
        ->assertSuccessful()
        ->assertCountTableRecords(5)
        ->assertCanSeeTableRecords($records);
});

it('links each advisory status to its view page, or its edit page when it cannot be viewed', function (): void {
    $advisoryStatus = AdvisoryStatus::factory()->create();

    $user = User::factory()->create();
    $user->givePermissionTo('settings.view-any', 'settings.*.view');

    actingAs($user);

    expect(Livewire::test(AdvisoryStatusesTableWidget::class)->instance()->getTable()->getRecordUrl($advisoryStatus))
        ->toBe(AdvisoryStatusResource::getUrl('view', ['record' => $advisoryStatus]));

    $user->revokePermissionTo('settings.*.view');
    $user->givePermissionTo('settings.*.update');

    expect(Livewire::test(AdvisoryStatusesTableWidget::class)->instance()->getTable()->getRecordUrl($advisoryStatus))
        ->toBe(AdvisoryStatusResource::getUrl('edit', ['record' => $advisoryStatus]));
});

describe('deletion', function (): void {
    it('bulk deletes advisory statuses', function (): void {
        $user = User::factory()->create()->givePermissionTo('settings.view-any', 'settings.*.delete');

        actingAs($user);

        $advisoryStatuses = AdvisoryStatus::factory()->count(10)->create();

        Livewire::test(AdvisoryStatusesTableWidget::class)
            ->callTableBulkAction(DeleteBulkAction::class, $advisoryStatuses);

        foreach ($advisoryStatuses as $advisoryStatus) {
            assertSoftDeleted($advisoryStatus);
        }
    });

    it('does not bulk delete advisory statuses that have advisories', function (): void {
        $user = User::factory()->create()->givePermissionTo('settings.view-any', 'settings.*.delete');

        actingAs($user);

        $advisoryStatuses = AdvisoryStatus::factory()
            ->has(Advisory::factory(), 'advisories')
            ->count(2)
            ->create();

        Livewire::test(AdvisoryStatusesTableWidget::class)
            ->callTableBulkAction(DeleteBulkAction::class, $advisoryStatuses);

        foreach ($advisoryStatuses as $advisoryStatus) {
            assertNotSoftDeleted($advisoryStatus);
        }
    });
});

describe('authorization', function (): void {
    it('denies access to the widget without the `settings.view-any` permission', function (): void {
        actingAs(User::factory()->create());

        Livewire::test(AdvisoryStatusesTableWidget::class)
            ->assertForbidden();
    });

    it('hides create, edit, and bulk delete actions for a view-only user', function (): void {
        $record = AdvisoryStatus::factory()->create();

        $user = User::factory()->create()->givePermissionTo('settings.view-any', 'settings.*.view');

        actingAs($user);

        Livewire::test(AdvisoryStatusesTableWidget::class)
            ->assertActionHidden(TestAction::make('create')->table())
            ->assertActionVisible(TestAction::make('view')->table($record))
            ->assertActionHidden(TestAction::make('edit')->table($record))
            ->assertActionHidden(TestAction::make('delete')->table()->bulk());
    });

    it('rejects unauthorized create and edit page access and delete abilities', function (): void {
        $record = AdvisoryStatus::factory()->create();

        $user = User::factory()->create()->givePermissionTo('settings.view-any', 'settings.*.view');

        actingAs($user);

        get(AdvisoryStatusResource::getUrl('create'))->assertForbidden();
        get(AdvisoryStatusResource::getUrl('edit', ['record' => $record]))->assertForbidden();

        expect($user->can('deleteAny', AdvisoryStatus::class))->toBeFalse()
            ->and($user->can('delete', $record))->toBeFalse();
    });
});
