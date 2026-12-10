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

use AidingApp\Contact\Filament\Resources\OrganizationIndustryResource;
use AidingApp\Contact\Livewire\OrganizationIndustriesTable;
use AidingApp\Contact\Models\OrganizationIndustry;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertSoftDeleted;

use Spatie\Permission\PermissionRegistrar;

use function Tests\asSuperAdmin;

it('can list organization industries', function (): void {
    $organizationIndustries = OrganizationIndustry::factory()->count(10)->create();

    asSuperAdmin();

    $component = Livewire::test(OrganizationIndustriesTable::class)
        ->assertSuccessful()
        ->assertCanSeeTableRecords($organizationIndustries)
        ->assertCountTableRecords(10);

    $organizationIndustries->each(
        fn (OrganizationIndustry $organizationIndustry) => $component
            ->assertTableColumnStateSet('id', $organizationIndustry->id, $organizationIndustry)
            ->assertTableColumnStateSet('name', $organizationIndustry->name, $organizationIndustry)
            ->assertTableColumnStateSet('is_default', $organizationIndustry->is_default, $organizationIndustry)
    );
});

it('lists no records when there are no organization industries', function (): void {
    asSuperAdmin();

    Livewire::test(OrganizationIndustriesTable::class)
        ->assertCountTableRecords(0);
});

it('uses the model labels of the resource', function (): void {
    asSuperAdmin();

    $table = Livewire::test(OrganizationIndustriesTable::class)->instance()->getTable();

    expect($table->getModelLabel())->toBe(OrganizationIndustryResource::getModelLabel())
        ->and($table->getPluralModelLabel())->toBe(OrganizationIndustryResource::getPluralModelLabel());
});

it('can search by name', function (): void {
    $matching = OrganizationIndustry::factory()->create(['name' => 'Finance']);
    $other = OrganizationIndustry::factory()->create(['name' => 'Technology']);

    asSuperAdmin();

    Livewire::test(OrganizationIndustriesTable::class)
        ->searchTable('Finance')
        ->assertCanSeeTableRecords([$matching])
        ->assertCanNotSeeTableRecords([$other]);
});

it('can sort by name', function (): void {
    $finance = OrganizationIndustry::factory()->create(['name' => 'Finance']);
    $technology = OrganizationIndustry::factory()->create(['name' => 'Technology']);

    asSuperAdmin();

    Livewire::test(OrganizationIndustriesTable::class)
        ->sortTable('name')
        ->assertCanSeeTableRecords([$finance, $technology], inOrder: true)
        ->sortTable('name', 'desc')
        ->assertCanSeeTableRecords([$technology, $finance], inOrder: true);
});

it('links the actions to the resource pages', function (): void {
    $organizationIndustry = OrganizationIndustry::factory()->create();

    asSuperAdmin();

    Livewire::test(OrganizationIndustriesTable::class)
        ->assertActionHasUrl(TestAction::make('create')->table(), OrganizationIndustryResource::getUrl('create'))
        ->assertActionHasUrl(TestAction::make('view')->table($organizationIndustry), OrganizationIndustryResource::getUrl('view', ['record' => $organizationIndustry]))
        ->assertActionHasUrl(TestAction::make('edit')->table($organizationIndustry), OrganizationIndustryResource::getUrl('edit', ['record' => $organizationIndustry]));
});

it('can bulk delete organization industries', function (): void {
    $organizationIndustries = OrganizationIndustry::factory()->count(3)->create();

    asSuperAdmin();

    Livewire::test(OrganizationIndustriesTable::class)
        ->selectTableRecords($organizationIndustries)
        ->callAction(TestAction::make('delete')->table()->bulk());

    $organizationIndustries->each(fn (OrganizationIndustry $organizationIndustry) => assertSoftDeleted($organizationIndustry));
});

describe('row links', function (): void {
    it('links a row to the right page for the user\'s permissions', function (array $permissions, ?string $page): void {
        $record = OrganizationIndustry::factory()->create();

        $user = User::factory()->create();
        $user->givePermissionTo(['settings.view-any', ...$permissions]);

        actingAs($user);

        $recordUrl = Livewire::test(OrganizationIndustriesTable::class)->instance()->getTable()->getRecordUrl($record);

        expect($recordUrl)->toBe($page === null ? null : OrganizationIndustryResource::getUrl($page, ['record' => $record]));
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

        Livewire::test(OrganizationIndustriesTable::class)->assertForbidden();
    });

    it('allows access to the table with the `settings.view-any` permission', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        Livewire::test(OrganizationIndustriesTable::class)->assertSuccessful();
    });

    it('allows a super admin to access the table', function (): void {
        asSuperAdmin();

        Livewire::test(OrganizationIndustriesTable::class)->assertSuccessful();
    });

    it('denies later requests once the `settings.view-any` permission is revoked', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        $component = Livewire::test(OrganizationIndustriesTable::class)->assertSuccessful();

        $user->revokePermissionTo('settings.view-any');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $component->call('$refresh')->assertForbidden();
    });

    it('hides every action from a user who can only list organization industries', function (): void {
        $organizationIndustry = OrganizationIndustry::factory()->create();

        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        Livewire::test(OrganizationIndustriesTable::class)
            ->assertActionHidden(TestAction::make('create')->table())
            ->assertActionHidden(TestAction::make('view')->table($organizationIndustry))
            ->assertActionHidden(TestAction::make('edit')->table($organizationIndustry))
            ->assertActionHidden(TestAction::make('delete')->table()->bulk());
    });

    it('only shows the view action to a view-only user', function (): void {
        $organizationIndustry = OrganizationIndustry::factory()->create();

        $user = User::factory()->create();
        $user->givePermissionTo(['settings.view-any', 'settings.*.view']);

        actingAs($user);

        Livewire::test(OrganizationIndustriesTable::class)
            ->assertActionVisible(TestAction::make('view')->table($organizationIndustry))
            ->assertActionHidden(TestAction::make('create')->table())
            ->assertActionHidden(TestAction::make('edit')->table($organizationIndustry))
            ->assertActionHidden(TestAction::make('delete')->table()->bulk());
    });

    it('shows the `create` action with the `settings.create` permission', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo(['settings.view-any', 'settings.create']);

        actingAs($user);

        Livewire::test(OrganizationIndustriesTable::class)
            ->assertActionVisible(TestAction::make('create')->table());
    });

    it('shows the `edit` action with the `settings.*.update` permission', function (): void {
        $organizationIndustry = OrganizationIndustry::factory()->create();

        $user = User::factory()->create();
        $user->givePermissionTo(['settings.view-any', 'settings.*.update']);

        actingAs($user);

        Livewire::test(OrganizationIndustriesTable::class)
            ->assertActionVisible(TestAction::make('edit')->table($organizationIndustry));
    });

    it('only shows the bulk delete action with the `settings.*.delete` permission', function (): void {
        OrganizationIndustry::factory(3)->create();

        $user = User::factory()->create();
        $user->givePermissionTo(['settings.view-any', 'settings.*.view']);

        actingAs($user);

        Livewire::test(OrganizationIndustriesTable::class)
            ->assertActionHidden(TestAction::make('delete')->table()->bulk());

        $user->givePermissionTo('settings.*.delete');

        Livewire::test(OrganizationIndustriesTable::class)
            ->assertActionVisible(TestAction::make('delete')->table()->bulk());
    });
});
