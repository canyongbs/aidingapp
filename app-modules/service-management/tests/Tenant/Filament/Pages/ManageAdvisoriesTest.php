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

use AidingApp\ServiceManagement\Filament\Pages\ManageAdvisories;
use AidingApp\ServiceManagement\Filament\Resources\AdvisorySeverities\AdvisorySeverityResource;
use AidingApp\ServiceManagement\Filament\Resources\AdvisoryStatuses\AdvisoryStatusResource;
use AidingApp\ServiceManagement\Models\AdvisoryStatus;
use App\Models\User;
use App\Settings\LicenseSettings;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('renders the severities and statuses tabs', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('settings.view-any');

    actingAs($user);

    $response = get(ManageAdvisories::getUrl())
        ->assertSuccessful();

    expect($response->getContent())
        ->toContain('role="tab"')
        ->toContain('Severities')
        ->toContain('Statuses');
});

it('falls back to the first visible tab when the requested tab is unknown', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('settings.view-any');

    actingAs($user);

    Livewire::withQueryParams(['tab' => 'unknown'])
        ->test(ManageAdvisories::class)
        ->assertSet('activeTab', 'severities');
});

it('falls back to the first visible tab when the requested tab is hidden', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('settings.view-any');

    Gate::before(function (User $authenticatable, string $ability, array $arguments): ?bool {
        if ($ability !== 'viewAny') {
            return null;
        }

        if (($arguments[0] ?? null) === AdvisoryStatus::class) {
            return false;
        }

        return null;
    });

    actingAs($user);

    Livewire::withQueryParams(['tab' => 'statuses'])
        ->test(ManageAdvisories::class)
        ->assertSet('activeTab', 'severities');
});

it('returns forbidden when no tab is visible', function (): void {
    $user = User::factory()->create();

    actingAs($user);

    Livewire::test(ManageAdvisories::class)->assertForbidden();
});

it('is forbidden when advisory management feature is disabled', function (): void {
    $settings = app(LicenseSettings::class);
    $settings->data->addons->advisoryManagement = false;
    $settings->save();

    $user = User::factory()->create();
    $user->givePermissionTo('settings.view-any');

    actingAs($user);

    get(ManageAdvisories::getUrl())->assertForbidden();
});

it('routes advisory resource index links to the tabbed page with query tabs', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('settings.view-any');

    actingAs($user);

    expect(AdvisorySeverityResource::getIndexUrl())
        ->toBe(ManageAdvisories::getUrl(['tab' => 'severities']))
        ->and(AdvisoryStatusResource::getIndexUrl())
        ->toBe(ManageAdvisories::getUrl(['tab' => 'statuses']));

    get(AdvisorySeverityResource::getUrl('index'))
        ->assertRedirect(AdvisorySeverityResource::getIndexUrl());

    get(AdvisoryStatusResource::getUrl('index'))
        ->assertRedirect(AdvisoryStatusResource::getIndexUrl());
});
