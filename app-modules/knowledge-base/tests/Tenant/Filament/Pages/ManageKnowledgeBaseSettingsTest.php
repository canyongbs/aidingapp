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

use AidingApp\KnowledgeBase\Enums\KnowledgeBaseCategoryTabOrder;
use AidingApp\KnowledgeBase\Filament\Pages\ManageKnowledgeBaseSettings;
use AidingApp\KnowledgeBase\Filament\Resources\KnowledgeBaseCategories\KnowledgeBaseCategoryResource;
use AidingApp\KnowledgeBase\Filament\Resources\KnowledgeBaseItems\KnowledgeBaseItemResource;
use AidingApp\KnowledgeBase\Filament\Resources\KnowledgeBaseStatuses\KnowledgeBaseStatusResource;
use AidingApp\KnowledgeBase\Livewire\KnowledgeBaseCategoriesTable;
use AidingApp\KnowledgeBase\Livewire\KnowledgeBaseStatusesTable;
use AidingApp\KnowledgeBase\Livewire\KnowledgeBaseTagsTable;
use AidingApp\KnowledgeBase\Settings\KnowledgeBasePortalSettings;
use App\Filament\Resources\Tags\TagResource;
use App\Models\User;
use App\Settings\LicenseSettings;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\XPath;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Str;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Tests\asSuperAdmin;

it('shows every tab in order to a user with the `settings.view-any` permission', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('settings.view-any');

    actingAs($user);

    $component = Livewire::test(ManageKnowledgeBaseSettings::class)
        ->assertOk();

    $document = HTMLDocument::createFromString($component->html(), LIBXML_NOERROR);
    $tabs = (new XPath($document))->query('(//*[contains(concat(" ", normalize-space(@class), " "), " fi-tabs ")])[1]//*[@role="tab"]');

    expect(array_map(fn (Node $tab): string => trim($tab->textContent), iterator_to_array($tabs)))
        ->toBe(['Categories', 'Statuses', 'Tags', 'Portal']);
});

it('opens the first visible tab when no tab is requested', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('settings.view-any');

    actingAs($user);

    Livewire::test(ManageKnowledgeBaseSettings::class)
        ->assertSet('activeTab', 'categories');
});

it('opens the requested tab', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('settings.view-any');

    actingAs($user);

    Livewire::withQueryParams(['tab' => 'portal'])
        ->test(ManageKnowledgeBaseSettings::class)
        ->assertSet('activeTab', 'portal');
});

it('opens the first visible tab when the requested tab does not exist', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('settings.view-any');

    actingAs($user);

    Livewire::withQueryParams(['tab' => 'unknown'])
        ->test(ManageKnowledgeBaseSettings::class)
        ->assertSet('activeTab', 'categories');
});

it('only renders the table of the selected tab', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('settings.view-any');

    actingAs($user);

    Livewire::withQueryParams(['tab' => 'statuses'])
        ->test(ManageKnowledgeBaseSettings::class)
        ->assertSeeLivewire(KnowledgeBaseStatusesTable::class)
        ->assertDontSeeLivewire(KnowledgeBaseCategoriesTable::class)
        ->assertDontSeeLivewire(KnowledgeBaseTagsTable::class);
});

it('loads the saved portal settings into the portal form', function (): void {
    $settings = app(KnowledgeBasePortalSettings::class);
    $settings->category_tab_order = KnowledgeBaseCategoryTabOrder::FeaturedMostViewedAllArticles;
    $settings->save();

    $user = User::factory()->create();
    $user->givePermissionTo(['settings.view-any', 'settings.*.update']);

    actingAs($user);

    Livewire::withQueryParams(['tab' => 'portal'])
        ->test(ManageKnowledgeBaseSettings::class)
        ->assertSchemaStateSet(['category_tab_order' => KnowledgeBaseCategoryTabOrder::FeaturedMostViewedAllArticles], 'portalForm');
});

it('updates the category tab order', function (): void {
    expect(app(KnowledgeBasePortalSettings::class)->category_tab_order)
        ->not->toBe(KnowledgeBaseCategoryTabOrder::FeaturedMostViewedAllArticles);

    $user = User::factory()->create();
    $user->givePermissionTo(['settings.view-any', 'settings.*.update']);

    actingAs($user);

    Livewire::withQueryParams(['tab' => 'portal'])
        ->test(ManageKnowledgeBaseSettings::class)
        ->fillForm(['category_tab_order' => KnowledgeBaseCategoryTabOrder::FeaturedMostViewedAllArticles->value], 'portalForm')
        ->call('savePortal')
        ->assertHasNoFormErrors()
        ->assertNotified();

    expect(app(KnowledgeBasePortalSettings::class)->category_tab_order)
        ->toBe(KnowledgeBaseCategoryTabOrder::FeaturedMostViewedAllArticles);
});

it('validates the category tab order', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo(['settings.view-any', 'settings.*.update']);

    actingAs($user);

    Livewire::withQueryParams(['tab' => 'portal'])
        ->test(ManageKnowledgeBaseSettings::class)
        ->fillForm(['category_tab_order' => null], 'portalForm')
        ->call('savePortal')
        ->assertHasFormErrors(['category_tab_order' => 'required'], 'portalForm');
});

it('highlights the navigation item on the create and edit pages of the folded-in resources', function (): void {
    $patterns = ManageKnowledgeBaseSettings::getNavigationItemActiveRoutePattern();

    $matchesPattern = fn (string $routeName): bool => collect($patterns)->contains(fn (string $pattern): bool => Str::is($pattern, $routeName));

    expect($matchesPattern(ManageKnowledgeBaseSettings::getRouteName()))->toBeTrue()
        ->and($matchesPattern(KnowledgeBaseCategoryResource::getRouteBaseName() . '.create'))->toBeTrue()
        ->and($matchesPattern(KnowledgeBaseCategoryResource::getRouteBaseName() . '.edit'))->toBeTrue()
        ->and($matchesPattern(KnowledgeBaseStatusResource::getRouteBaseName() . '.create'))->toBeTrue()
        ->and($matchesPattern(KnowledgeBaseStatusResource::getRouteBaseName() . '.edit'))->toBeTrue()
        ->and($matchesPattern(TagResource::getRouteBaseName() . '.create'))->toBeTrue()
        ->and($matchesPattern(TagResource::getRouteBaseName() . '.edit'))->toBeTrue()
        ->and($matchesPattern(KnowledgeBaseItemResource::getRouteBaseName() . '.index'))->toBeFalse();
});

describe('authorization', function (): void {
    it('denies access to the page without the `settings.view-any` permission', function (): void {
        actingAs(User::factory()->create());

        get(ManageKnowledgeBaseSettings::getUrl())->assertForbidden();
    });

    it('allows access to the page with the `settings.view-any` permission', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        get(ManageKnowledgeBaseSettings::getUrl())->assertSuccessful();
    });

    it('allows a super admin to access the page', function (): void {
        asSuperAdmin();

        get(ManageKnowledgeBaseSettings::getUrl())->assertSuccessful();
    });

    it('denies access to the page when the knowledge management feature is disabled', function (): void {
        $settings = app(LicenseSettings::class);
        $settings->data->addons->knowledgeManagement = false;
        $settings->save();

        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        get(ManageKnowledgeBaseSettings::getUrl())->assertForbidden();

        $settings->data->addons->knowledgeManagement = true;
        $settings->save();

        get(ManageKnowledgeBaseSettings::getUrl())->assertSuccessful();
    });

    it('disables the portal form for a user without the `settings.*.update` permission', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        Livewire::withQueryParams(['tab' => 'portal'])
            ->test(ManageKnowledgeBaseSettings::class)
            ->assertFormFieldIsDisabled('category_tab_order', 'portalForm');
    });

    it('shows the portal save action to a user with the `settings.*.update` permission', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any', 'settings.*.update');

        actingAs($user);

        Livewire::withQueryParams(['tab' => 'portal'])
            ->test(ManageKnowledgeBaseSettings::class)
            ->assertActionVisible(TestAction::make('savePortal')->schemaComponent('portal.savePortalActions', schema: 'content'));
    });

    it('hides the portal save action from a user without the `settings.*.update` permission', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        Livewire::withQueryParams(['tab' => 'portal'])
            ->test(ManageKnowledgeBaseSettings::class)
            ->assertActionDoesNotExist(TestAction::make('savePortal')->schemaComponent('portal.savePortalActions', schema: 'content'));
    });

    it('does not save the portal settings without the `settings.*.update` permission', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);

        $original = app(KnowledgeBasePortalSettings::class)->category_tab_order;

        Livewire::withQueryParams(['tab' => 'portal'])
            ->test(ManageKnowledgeBaseSettings::class)
            ->set('portalData.category_tab_order', KnowledgeBaseCategoryTabOrder::FeaturedMostViewedAllArticles->value)
            ->call('savePortal')
            ->assertForbidden();

        expect(app(KnowledgeBasePortalSettings::class)->category_tab_order)->toBe($original);
    });
});
