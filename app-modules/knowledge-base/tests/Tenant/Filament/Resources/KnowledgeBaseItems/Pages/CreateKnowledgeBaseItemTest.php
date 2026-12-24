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

use AidingApp\KnowledgeBase\Filament\Resources\KnowledgeBaseItems\Pages\CreateKnowledgeBaseItem;
use AidingApp\KnowledgeBase\Filament\Resources\KnowledgeBaseItems\Pages\ListKnowledgeBaseItems;
use AidingApp\KnowledgeBase\Models\KnowledgeBaseItem;
use AidingApp\KnowledgeBase\Tests\Tenant\Filament\Resources\KnowledgeBaseItems\RequestFactories\CreateKnowledgeBaseItemRequestFactory;
use App\Features\KnowledgeBaseArticleExpirationFeature;
use App\Features\KnowledgeBaseItemNotesFeature;
use App\Filament\Forms\Components\UserSelect;
use App\Models\Authenticatable;
use App\Models\User;
use App\Settings\LicenseSettings;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\travelTo;
use function Tests\asSuperAdmin;

// TODO: Write CreateKnowledgeBaseItem tests
//test('A successful action on the CreateKnowledgeBaseItem page', function () {});
//
//test('CreateKnowledgeBaseItem requires valid data', function ($data, $errors) {})->with([]);

// Permission Tests

test('CreateKnowledgeBaseItem is gated with proper access control', function (): void {
    $user = User::factory()->create();

    actingAs($user);

    $user->givePermissionTo('knowledge_base_item.view-any');

    Livewire::test(ListKnowledgeBaseItems::class)
        ->assertSuccessful()
        ->assertActionDisabled('create');

    $user->givePermissionTo('knowledge_base_item.create');

    Livewire::test(ListKnowledgeBaseItems::class)
        ->assertActionEnabled('create');

    $request = collect(CreateKnowledgeBaseItemRequestFactory::new()->create());

    Livewire::test(ListKnowledgeBaseItems::class)
        ->callAction('create', $request->toArray())
        ->assertHasNoActionErrors();

    assertDatabaseHas(KnowledgeBaseItem::class, $request->toArray());
});

test('CreateKnowledgeBaseItem is gated with proper feature access control', function (): void {
    $settings = app(LicenseSettings::class);

    $settings->data->addons->knowledgeManagement = false;

    $settings->save();

    $user = User::factory()->create();

    actingAs($user);

    $user->givePermissionTo('knowledge_base_item.view-any');
    $user->givePermissionTo('knowledge_base_item.create');

    Livewire::test(ListKnowledgeBaseItems::class)
        ->assertForbidden();

    $settings->data->addons->knowledgeManagement = true;

    $settings->save();

    Livewire::test(ListKnowledgeBaseItems::class)
        ->assertSuccessful();

    $request = collect(CreateKnowledgeBaseItemRequestFactory::new()->create());

    Livewire::test(ListKnowledgeBaseItems::class)
        ->callAction('create', $request->toArray())
        ->assertHasNoActionErrors();

    assertDatabaseHas(KnowledgeBaseItem::class, $request->toArray());
});

// UserSelect (manager_ids field) admin-filtering tests
// No pre-selected scenario on Create — no persisted record exists yet.

test('manager_ids UserSelect does not show admin users in options by default on CreateKnowledgeBaseItem', function (): void {
    $actor = User::factory()->create();
    $actor->givePermissionTo('knowledge_base_item.view-any');
    $actor->givePermissionTo('knowledge_base_item.create');
    actingAs($actor);

    $settings = app(LicenseSettings::class);
    $settings->data->addons->knowledgeManagement = true;
    $settings->save();

    $regularUser = User::factory()->create();
    $adminUser = User::factory()->create();
    $adminUser->assignRole(Authenticatable::SUPER_ADMIN_ROLE);

    Livewire::test(CreateKnowledgeBaseItem::class)
        ->assertSuccessful()
        ->assertFormFieldExists('manager_ids', function (UserSelect $field) use ($regularUser, $adminUser): bool {
            return ! empty($field->getSearchResults($regularUser->full_name))
                && empty($field->getSearchResults($adminUser->full_name));
        });
});

test('manager_ids UserSelect shows all users when filter_admins_from_selection config is false on CreateKnowledgeBaseItem', function (): void {
    Config::set('app.filter_admins_from_selection', false);

    $actor = User::factory()->create();
    $actor->givePermissionTo('knowledge_base_item.view-any');
    $actor->givePermissionTo('knowledge_base_item.create');
    actingAs($actor);

    $settings = app(LicenseSettings::class);
    $settings->data->addons->knowledgeManagement = true;
    $settings->save();

    $adminUser = User::factory()->create();
    $adminUser->assignRole(Authenticatable::SUPER_ADMIN_ROLE);

    Livewire::test(CreateKnowledgeBaseItem::class)
        ->assertSuccessful()
        ->assertFormFieldExists('manager_ids', function (UserSelect $field) use ($adminUser): bool {
            return ! empty($field->getSearchResults($adminUser->full_name));
        });
});

// TODO: Cleanup Task (knowledge-base-item-notes): Delete this test; the legacy notes column is dropped when the flag is removed.
it('shows the legacy notes field on CreateKnowledgeBaseItem only while the notes feature is inactive', function (bool $isFeatureActive): void {
    if (! $isFeatureActive) {
        KnowledgeBaseItemNotesFeature::deactivate();
    }

    $user = User::factory()->create();
    $user->givePermissionTo('knowledge_base_item.view-any');
    $user->givePermissionTo('knowledge_base_item.create');

    actingAs($user);

    $component = Livewire::test(CreateKnowledgeBaseItem::class)->assertSuccessful();

    $isFeatureActive
        ? $component->assertFormFieldHidden('notes')
        : $component->assertFormFieldVisible('notes');
})->with([
    'feature active' => true,
    'feature inactive' => false,
]);

describe('expiration date', function (): void {
    it('hides the expiration date field while the feature is inactive', function (): void {
        KnowledgeBaseArticleExpirationFeature::deactivate();

        asSuperAdmin();

        Livewire::test(CreateKnowledgeBaseItem::class)
            ->assertFormFieldHidden('expires_at');
    });

    it('can create an article with an expiration date', function (): void {
        KnowledgeBaseArticleExpirationFeature::activate();

        asSuperAdmin();

        $expiresAt = now()->addWeek()->startOfMinute();

        Livewire::test(CreateKnowledgeBaseItem::class)
            ->assertFormFieldVisible('expires_at')
            ->fillForm(CreateKnowledgeBaseItemRequestFactory::new()->create([
                'expires_at' => $expiresAt->toDateTimeString(),
            ]))
            ->call('create')
            ->assertHasNoFormErrors();

        expect(KnowledgeBaseItem::query()->sole()->expires_at->toDateTimeString())->toBe($expiresAt->toDateTimeString());
    });

    it('does not allow an expiration date in the past', function (string $timezone): void {
        KnowledgeBaseArticleExpirationFeature::activate();

        asSuperAdmin(User::factory()->create(['timezone' => $timezone]));

        Livewire::test(CreateKnowledgeBaseItem::class)
            ->fillForm(CreateKnowledgeBaseItemRequestFactory::new()->create([
                'expires_at' => now($timezone)->subHour()->format('Y-m-d H:i'),
            ]))
            ->call('create')
            ->assertHasFormErrors(['expires_at' => 'after_or_equal']);

        expect(KnowledgeBaseItem::query()->count())->toBe(0);
    })->with(['UTC', 'Asia/Kolkata', 'America/New_York']);

    it('does not allow an expiration time earlier in the current minute', function (): void {
        KnowledgeBaseArticleExpirationFeature::activate();

        asSuperAdmin(User::factory()->create(['timezone' => 'UTC']));

        travelTo(now()->setTime(14, 30, 45));

        Livewire::test(CreateKnowledgeBaseItem::class)
            ->fillForm(CreateKnowledgeBaseItemRequestFactory::new()->create([
                'expires_at' => now()->format('Y-m-d 14:30'),
            ]))
            ->call('create')
            ->assertHasFormErrors(['expires_at' => 'after_or_equal']);

        expect(KnowledgeBaseItem::query()->count())->toBe(0);
    });

    it('allows an expiration time from the next minute', function (): void {
        KnowledgeBaseArticleExpirationFeature::activate();

        asSuperAdmin(User::factory()->create(['timezone' => 'UTC']));

        travelTo(now()->setTime(14, 30, 45));

        Livewire::test(CreateKnowledgeBaseItem::class)
            ->fillForm(CreateKnowledgeBaseItemRequestFactory::new()->create([
                'expires_at' => now()->format('Y-m-d 14:31'),
            ]))
            ->call('create')
            ->assertHasNoFormErrors();

        expect(KnowledgeBaseItem::query()->count())->toBe(1);
    });

    it('allows an expiration date in the future in the user\'s timezone', function (string $timezone): void {
        KnowledgeBaseArticleExpirationFeature::activate();

        asSuperAdmin(User::factory()->create(['timezone' => $timezone]));

        $expiresAt = now($timezone)->addHour()->startOfMinute();

        Livewire::test(CreateKnowledgeBaseItem::class)
            ->fillForm(CreateKnowledgeBaseItemRequestFactory::new()->create([
                'expires_at' => $expiresAt->format('Y-m-d H:i'),
            ]))
            ->call('create')
            ->assertHasNoFormErrors();

        expect(KnowledgeBaseItem::query()->sole()->expires_at->equalTo($expiresAt))->toBeTrue();
    })->with(['Asia/Kolkata', 'America/New_York']);
});
