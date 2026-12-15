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

use AidingApp\ContractManagement\Filament\Pages\ManageContractManagement;
use AidingApp\ContractManagement\Filament\Resources\ContractTypes\ContractTypeResource;
use AidingApp\ContractManagement\Models\ContractType;
use App\Models\User;
use App\Settings\LicenseSettings;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('renders the contract types tab', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('settings.view-any');

    actingAs($user);

    $response = get(ManageContractManagement::getUrl())
        ->assertSuccessful();

    expect($response->getContent())
        ->toContain('role="tab"')
        ->toContain('Contract Types');
});

it('falls back to the first visible tab when the requested tab is unknown', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('settings.view-any');

    actingAs($user);

    Livewire::withQueryParams(['tab' => 'unknown'])
        ->test(ManageContractManagement::class)
        ->assertSet('activeTab', 'contract-types');
});

it('can list contract types', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('settings.view-any');

    actingAs($user);

    $records = ContractType::factory()->count(5)->create();

    Livewire::test(ManageContractManagement::class)
        ->assertCountTableRecords(5)
        ->assertCanSeeTableRecords($records)
        ->assertSuccessful();
});

it('does not reorder contract types without the `settings.*.update` permission', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('settings.view-any');

    actingAs($user);

    $first = ContractType::factory()->create(['order' => 1]);
    $second = ContractType::factory()->create(['order' => 2]);

    Livewire::test(ManageContractManagement::class)
        ->call('reorderTable', [$second->getKey(), $first->getKey()]);

    expect($first->refresh()->order)->toBe(1)
        ->and($second->refresh()->order)->toBe(2);
});

it('reorders contract types with the `settings.*.update` permission', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('settings.view-any', 'settings.*.update');

    actingAs($user);

    $first = ContractType::factory()->create(['order' => 1]);
    $second = ContractType::factory()->create(['order' => 2]);

    Livewire::test(ManageContractManagement::class)
        ->call('reorderTable', [$second->getKey(), $first->getKey()]);

    expect($second->refresh()->order)->toBe(1)
        ->and($first->refresh()->order)->toBe(2);
});

it('routes contract type resource index links to the tabbed page with query tabs', function (): void {
    expect(ContractTypeResource::getIndexUrl())
        ->toBe(ManageContractManagement::getUrl(['tab' => 'contract-types']));
});

describe('authorization', function (): void {
    it('shows the table actions only to users with the corresponding permissions', function (): void {
        $record = ContractType::factory()->create();

        $user = User::factory()->create()->givePermissionTo('settings.view-any', 'settings.*.view');

        actingAs($user);

        Livewire::test(ManageContractManagement::class)
            ->assertActionHidden(TestAction::make('create')->table())
            ->assertActionHidden(TestAction::make('edit')->table($record))
            ->assertActionHidden(TestAction::make('delete')->table($record))
            ->assertActionHidden(TestAction::make('delete')->table()->bulk());

        $user->givePermissionTo('settings.create', 'settings.*.update', 'settings.*.delete');
        Livewire::test(ManageContractManagement::class)
            ->assertActionVisible(TestAction::make('create')->table())
            ->assertActionVisible(TestAction::make('edit')->table($record))
            ->assertActionVisible(TestAction::make('delete')->table($record))
            ->assertActionVisible(TestAction::make('delete')->table()->bulk());
    });

    it('falls back to forbidden when the requested tab is hidden and no other tab is visible', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        Gate::before(function (User $authenticatable, string $ability, array $arguments): ?bool {
            if ($ability !== 'viewAny') {
                return null;
            }

            if (($arguments[0] ?? null) === ContractType::class) {
                return false;
            }

            return null;
        });

        actingAs($user);

        Livewire::withQueryParams(['tab' => 'contract-types'])
            ->test(ManageContractManagement::class)
            ->assertForbidden();
    });

    it('is forbidden when contract management feature is disabled', function (): void {
        $settings = app(LicenseSettings::class);
        $settings->data->addons->contractManagement = false;
        $settings->save();

        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        get(ManageContractManagement::getUrl())->assertForbidden();
    });
});
