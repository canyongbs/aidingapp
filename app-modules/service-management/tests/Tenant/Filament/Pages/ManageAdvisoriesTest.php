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
use AidingApp\ServiceManagement\Filament\Widgets\AdvisorySeveritiesTableWidget;
use AidingApp\ServiceManagement\Filament\Widgets\AdvisoryStatusesTableWidget;
use AidingApp\ServiceManagement\Models\AdvisoryStatus;
use App\Models\User;
use App\Settings\LicenseSettings;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\XPath;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

$getTabLabels = function (string $html): array {
    $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
    $tabs = (new XPath($document))->query('(//*[contains(concat(" ", normalize-space(@class), " "), " fi-tabs ")])[1]//*[@role="tab"]');

    return array_map(fn (Node $tab): string => trim($tab->textContent), iterator_to_array($tabs));
};

// Both tabs are gated by the same permission, so hiding one needs its policy to deny it directly.
$hideStatusesTab = function (): void {
    Gate::before(fn (User $user, string $ability, array $arguments): ?bool => (($ability === 'viewAny') && (($arguments[0] ?? null) === AdvisoryStatus::class)) ? false : null);
};

it('can render the manage advisories page', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('settings.view-any');

    actingAs($user);

    get(ManageAdvisories::getUrl())
        ->assertSuccessful()
        ->assertSeeLivewire(AdvisorySeveritiesTableWidget::class)
        ->assertDontSeeLivewire(AdvisoryStatusesTableWidget::class);
});

it('renders the table of the requested tab', function (string $tab, string $table, string $otherTable): void {
    $user = User::factory()->create();
    $user->givePermissionTo('settings.view-any');

    actingAs($user);

    get(ManageAdvisories::getUrl(['tab' => $tab]))
        ->assertSuccessful()
        ->assertSeeLivewire($table)
        ->assertDontSeeLivewire($otherTable);
})->with([
    'severities' => ['severities', AdvisorySeveritiesTableWidget::class, AdvisoryStatusesTableWidget::class],
    'statuses' => ['statuses', AdvisoryStatusesTableWidget::class, AdvisorySeveritiesTableWidget::class],
]);

it('links the advisory severities and statuses back to their tabs', function (): void {
    expect(AdvisorySeverityResource::getIndexUrl())->toBe(ManageAdvisories::getUrl(['tab' => 'severities']))
        ->and(AdvisoryStatusResource::getIndexUrl())->toBe(ManageAdvisories::getUrl(['tab' => 'statuses']));
});

describe('tab visibility', function () use ($getTabLabels, $hideStatusesTab): void {
    it('shows the severities and statuses tabs to a user who can view both', function () use ($getTabLabels): void {
        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        $component = Livewire::test(ManageAdvisories::class)
            ->assertOk();

        expect($getTabLabels($component->html()))->toBe(['Severities', 'Statuses']);
    });

    it('does not show a tab the user cannot access', function () use ($getTabLabels, $hideStatusesTab): void {
        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        $hideStatusesTab();

        $component = Livewire::test(ManageAdvisories::class)
            ->assertOk();

        expect($getTabLabels($component->html()))->toBe(['Severities']);

        get(ManageAdvisories::getUrl(['tab' => 'statuses']))
            ->assertSuccessful()
            ->assertDontSeeLivewire(AdvisoryStatusesTableWidget::class);
    });
});

describe('active tab fallback', function () use ($hideStatusesTab): void {
    it('falls back to the first visible tab when the requested tab is unknown', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        Livewire::withQueryParams(['tab' => 'unknown'])
            ->test(ManageAdvisories::class)
            ->assertSet('activeTab', 'severities');
    });

    it('falls back to the first visible tab when the requested tab is hidden', function () use ($hideStatusesTab): void {
        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        $hideStatusesTab();

        Livewire::withQueryParams(['tab' => 'statuses'])
            ->test(ManageAdvisories::class)
            ->assertSet('activeTab', 'severities');
    });
});

describe('authorization', function (): void {
    it('denies access to the manage advisories page without the `settings.view-any` permission', function (): void {
        actingAs(User::factory()->create());

        get(ManageAdvisories::getUrl())
            ->assertForbidden();
    });

    it('denies access to the manage advisories page when the advisory management addon is disabled', function (): void {
        $settings = app(LicenseSettings::class);
        $settings->data->addons->advisoryManagement = false;
        $settings->save();

        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        get(ManageAdvisories::getUrl())
            ->assertForbidden();
    });

    it('allows access to the manage advisories page with the `settings.view-any` permission', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        get(ManageAdvisories::getUrl())
            ->assertSuccessful();
    });
});
