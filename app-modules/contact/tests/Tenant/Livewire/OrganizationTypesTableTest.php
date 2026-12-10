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

use AidingApp\Contact\Filament\Resources\OrganizationTypeResource;
use AidingApp\Contact\Livewire\OrganizationTypesTable;
use AidingApp\Contact\Models\OrganizationType;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertSoftDeleted;

use Spatie\Permission\PermissionRegistrar;

use function Tests\asSuperAdmin;

it('can list organization types', function (): void {
    $organizationTypes = OrganizationType::factory()->count(10)->create();

    asSuperAdmin();

    $component = Livewire::test(OrganizationTypesTable::class)
        ->assertSuccessful()
        ->assertCanSeeTableRecords($organizationTypes)
        ->assertCountTableRecords(10);

    $organizationTypes->each(
        fn (OrganizationType $organizationType) => $component
            ->assertTableColumnStateSet('id', $organizationType->id, $organizationType)
            ->assertTableColumnStateSet('name', $organizationType->name, $organizationType)
            ->assertTableColumnStateSet('is_default', $organizationType->is_default, $organizationType)
    );
});

it('lists no records when there are no organization types', function (): void {
    asSuperAdmin();

    Livewire::test(OrganizationTypesTable::class)
        ->assertCountTableRecords(0);
});

it('uses the model labels of the resource', function (): void {
    asSuperAdmin();

    $table = Livewire::test(OrganizationTypesTable::class)->instance()->getTable();

    expect($table->getModelLabel())->toBe(OrganizationTypeResource::getModelLabel())
        ->and($table->getPluralModelLabel())->toBe(OrganizationTypeResource::getPluralModelLabel());
});

it('can search by name', function (): void {
    $matching = OrganizationType::factory()->create(['name' => 'Vendor']);
    $other = OrganizationType::factory()->create(['name' => 'Partner']);

    asSuperAdmin();

    Livewire::test(OrganizationTypesTable::class)
        ->searchTable('Vendor')
        ->assertCanSeeTableRecords([$matching])
        ->assertCanNotSeeTableRecords([$other]);
});

it('can sort by name', function (): void {
    $partner = OrganizationType::factory()->create(['name' => 'Partner']);
    $vendor = OrganizationType::factory()->create(['name' => 'Vendor']);

    asSuperAdmin();

    Livewire::test(OrganizationTypesTable::class)
        ->sortTable('name')
        ->assertCanSeeTableRecords([$partner, $vendor], inOrder: true)
        ->sortTable('name', 'desc')
        ->assertCanSeeTableRecords([$vendor, $partner], inOrder: true);
});

it('links the actions to the resource pages', function (): void {
    $organizationType = OrganizationType::factory()->create();

    asSuperAdmin();

    Livewire::test(OrganizationTypesTable::class)
        ->assertActionHasUrl(TestAction::make('create')->table(), OrganizationTypeResource::getUrl('create'))
        ->assertActionHasUrl(TestAction::make('view')->table($organizationType), OrganizationTypeResource::getUrl('view', ['record' => $organizationType]))
        ->assertActionHasUrl(TestAction::make('edit')->table($organizationType), OrganizationTypeResource::getUrl('edit', ['record' => $organizationType]));
});

it('can bulk delete organization types', function (): void {
    $organizationTypes = OrganizationType::factory()->count(3)->create();

    asSuperAdmin();

    Livewire::test(OrganizationTypesTable::class)
        ->selectTableRecords($organizationTypes)
        ->callAction(TestAction::make('delete')->table()->bulk());

    $organizationTypes->each(fn (OrganizationType $organizationType) => assertSoftDeleted($organizationType));
});

describe('row links', function (): void {
    it('links a row to the right page for the user\'s permissions', function (array $permissions, ?string $page): void {
        $record = OrganizationType::factory()->create();

        $user = User::factory()->create();
        $user->givePermissionTo(['settings.view-any', ...$permissions]);

        actingAs($user);

        $recordUrl = Livewire::test(OrganizationTypesTable::class)->instance()->getTable()->getRecordUrl($record);

        expect($recordUrl)->toBe($page === null ? null : OrganizationTypeResource::getUrl($page, ['record' => $record]));
    })->with([
        'view access' => [['settings.*.view'], 'view'],
        'view access takes precedence over edit access' => [['settings.*.view', 'settings.*.update'], 'view'],
        'edit access only' => [['settings.*.update'], 'edit'],
        'neither access' => [[], null],
    ]);
});

describe('authorization', function (): void {
    it('denies access to the table without the `settings.view-any` permission', function (): void {
        actingAs(User::factory()->create());

        Livewire::test(OrganizationTypesTable::class)->assertForbidden();
    });

    it('allows access to the table with the `settings.view-any` permission', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        Livewire::test(OrganizationTypesTable::class)->assertSuccessful();
    });

    it('allows a super admin to access the table', function (): void {
        asSuperAdmin();

        Livewire::test(OrganizationTypesTable::class)->assertSuccessful();
    });

    it('denies later requests once the `settings.view-any` permission is revoked', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        $component = Livewire::test(OrganizationTypesTable::class)->assertSuccessful();

        $user->revokePermissionTo('settings.view-any');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $component->call('$refresh')->assertForbidden();
    });

    it('hides every action from a user who can only list organization types', function (): void {
        $organizationType = OrganizationType::factory()->create();

        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        Livewire::test(OrganizationTypesTable::class)
            ->assertActionHidden(TestAction::make('create')->table())
            ->assertActionHidden(TestAction::make('view')->table($organizationType))
            ->assertActionHidden(TestAction::make('edit')->table($organizationType))
            ->assertActionHidden(TestAction::make('delete')->table()->bulk());
    });

    it('only shows the view action to a view-only user', function (): void {
        $organizationType = OrganizationType::factory()->create();

        $user = User::factory()->create();
        $user->givePermissionTo(['settings.view-any', 'settings.*.view']);

        actingAs($user);

        Livewire::test(OrganizationTypesTable::class)
            ->assertActionVisible(TestAction::make('view')->table($organizationType))
            ->assertActionHidden(TestAction::make('create')->table())
            ->assertActionHidden(TestAction::make('edit')->table($organizationType))
            ->assertActionHidden(TestAction::make('delete')->table()->bulk());
    });

    it('shows the `create` action with the `settings.create` permission', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo(['settings.view-any', 'settings.create']);

        actingAs($user);

        Livewire::test(OrganizationTypesTable::class)
            ->assertActionVisible(TestAction::make('create')->table());
    });

    it('shows the `edit` action with the `settings.*.update` permission', function (): void {
        $organizationType = OrganizationType::factory()->create();

        $user = User::factory()->create();
        $user->givePermissionTo(['settings.view-any', 'settings.*.update']);

        actingAs($user);

        Livewire::test(OrganizationTypesTable::class)
            ->assertActionVisible(TestAction::make('edit')->table($organizationType));
    });

    it('only shows the bulk delete action with the `settings.*.delete` permission', function (): void {
        OrganizationType::factory(3)->create();

        $user = User::factory()->create();
        $user->givePermissionTo(['settings.view-any', 'settings.*.view']);

        actingAs($user);

        Livewire::test(OrganizationTypesTable::class)
            ->assertActionHidden(TestAction::make('delete')->table()->bulk());

        $user->givePermissionTo('settings.*.delete');

        Livewire::test(OrganizationTypesTable::class)
            ->assertActionVisible(TestAction::make('delete')->table()->bulk());
    });
});
