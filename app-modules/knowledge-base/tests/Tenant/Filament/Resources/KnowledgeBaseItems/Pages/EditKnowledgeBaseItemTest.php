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

use AidingApp\KnowledgeBase\Filament\Resources\KnowledgeBaseItems\KnowledgeBaseItemResource;
use AidingApp\KnowledgeBase\Filament\Resources\KnowledgeBaseItems\Pages\EditKnowledgeBaseItem;
use AidingApp\KnowledgeBase\Models\KnowledgeBaseItem;
use App\Features\KnowledgeBaseArticleExpirationFeature;
use App\Features\KnowledgeBaseItemNotesFeature;
use App\Filament\Forms\Components\UserSelect;
use App\Models\Authenticatable;
use App\Models\User;
use App\Settings\LicenseSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Tests\asSuperAdmin;

// TODO: Write EditKnowledgeBaseItem tests
//test('A successful action on the EditKnowledgeBaseItem page', function () {});
//
//test('EditKnowledgeBaseItem requires valid data', function ($data, $errors) {})->with([]);

// Permission Tests

test('EditKnowledgeBaseItem is gated with proper access control', function (): void {
    $user = User::factory()->create();

    actingAs($user);

    $knowledgeBaseItem = KnowledgeBaseItem::factory()->create();

    get(
        KnowledgeBaseItemResource::getUrl('edit', [
            'record' => $knowledgeBaseItem,
        ])
    )->assertForbidden();

    Livewire::test(EditKnowledgeBaseItem::class, [
        'record' => $knowledgeBaseItem->getRouteKey(),
    ])
        ->assertForbidden();

    $user->givePermissionTo('knowledge_base_item.view-any');
    $user->givePermissionTo('knowledge_base_item.*.update');

    get(
        KnowledgeBaseItemResource::getUrl('edit', [
            'record' => $knowledgeBaseItem,
        ])
    )->assertSuccessful();

    // TODO Restore testing the edit form
});

test('EditKnowledgeBaseItem is gated with proper feature access control', function (): void {
    $settings = app(LicenseSettings::class);

    $settings->data->addons->knowledgeManagement = false;

    $settings->save();

    $user = User::factory()->create();

    actingAs($user);

    $user->givePermissionTo('knowledge_base_item.view-any');
    $user->givePermissionTo('knowledge_base_item.*.update');

    $knowledgeBaseItem = KnowledgeBaseItem::factory()->create();

    get(
        KnowledgeBaseItemResource::getUrl('edit', [
            'record' => $knowledgeBaseItem,
        ])
    )->assertForbidden();

    Livewire::test(EditKnowledgeBaseItem::class, [
        'record' => $knowledgeBaseItem->getRouteKey(),
    ])
        ->assertForbidden();

    $settings->data->addons->knowledgeManagement = true;

    $settings->save();

    get(
        KnowledgeBaseItemResource::getUrl('edit', [
            'record' => $knowledgeBaseItem,
        ])
    )->assertSuccessful();

    // TODO Restore testing the edit form
});

test('managers UserSelect does not show admin users in options by default', function (): void {
    $actor = User::factory()->create();
    $actor->givePermissionTo('knowledge_base_item.view-any');
    $actor->givePermissionTo('knowledge_base_item.*.update');
    actingAs($actor);

    $settings = app(LicenseSettings::class);
    $settings->data->addons->knowledgeManagement = true;
    $settings->save();

    $regularUser = User::factory()->create();
    $adminUser = User::factory()->create();
    $adminUser->assignRole(Authenticatable::SUPER_ADMIN_ROLE);

    $knowledgeBaseItem = KnowledgeBaseItem::factory()->create();

    Livewire::test(EditKnowledgeBaseItem::class, ['record' => $knowledgeBaseItem->getRouteKey()])
        ->assertSuccessful()
        ->assertFormFieldExists('properties.manager_ids', function (UserSelect $field) use ($regularUser, $adminUser): bool {
            $options = $field->getSearchResults($regularUser->full_name);
            $adminOptions = $field->getSearchResults($adminUser->full_name);

            return ! empty($options) && empty($adminOptions);
        });
});

test('managers UserSelect shows a pre-selected admin user so they can be deselected', function (): void {
    $actor = User::factory()->create();
    $actor->givePermissionTo('knowledge_base_item.view-any');
    $actor->givePermissionTo('knowledge_base_item.*.update');
    actingAs($actor);

    $settings = app(LicenseSettings::class);
    $settings->data->addons->knowledgeManagement = true;
    $settings->save();

    $adminUser = User::factory()->create();
    $adminUser->assignRole(Authenticatable::SUPER_ADMIN_ROLE);

    $knowledgeBaseItem = KnowledgeBaseItem::factory()->create();
    $knowledgeBaseItem->managers()->attach($adminUser);

    Livewire::test(EditKnowledgeBaseItem::class, ['record' => $knowledgeBaseItem->getRouteKey()])
        ->assertSuccessful()
        ->assertFormFieldExists('properties.manager_ids', function (UserSelect $field) use ($adminUser): bool {
            $options = $field->getSearchResults($adminUser->full_name);

            return ! empty($options);
        });
});

test('managers UserSelect shows all users including admins when filter_admins_from_selection config is false', function (): void {
    Config::set('app.filter_admins_from_selection', false);

    $actor = User::factory()->create();
    $actor->givePermissionTo('knowledge_base_item.view-any');
    $actor->givePermissionTo('knowledge_base_item.*.update');
    actingAs($actor);

    $settings = app(LicenseSettings::class);
    $settings->data->addons->knowledgeManagement = true;
    $settings->save();

    $adminUser = User::factory()->create();
    $adminUser->assignRole(Authenticatable::SUPER_ADMIN_ROLE);

    $knowledgeBaseItem = KnowledgeBaseItem::factory()->create();

    Livewire::test(EditKnowledgeBaseItem::class, ['record' => $knowledgeBaseItem->getRouteKey()])
        ->assertSuccessful()
        ->assertFormFieldExists('properties.manager_ids', function (UserSelect $field) use ($adminUser): bool {
            $options = $field->getSearchResults($adminUser->full_name);

            return ! empty($options);
        });
});

test('managers UserSelect shows all users including admins when withoutAdminFilter is used', function (): void {
    $adminUser = User::factory()->create();
    $adminUser->assignRole(Authenticatable::SUPER_ADMIN_ROLE);

    User::factory()->create();

    KnowledgeBaseItem::factory()->create();

    $field = UserSelect::make('manager_ids')
        ->withoutAdminFilter()
        ->relationship('managers', 'name');

    expect(invade($field)->__get('filterAdmins'))->toBeFalse();
});

test('file attachments can be uploaded and saved on the edit page', function (): void {
    Storage::fake('s3');

    $settings = app(LicenseSettings::class);
    $settings->data->addons->knowledgeManagement = true;
    $settings->save();

    $user = User::factory()->create();
    $user->givePermissionTo('knowledge_base_item.view-any');
    $user->givePermissionTo('knowledge_base_item.*.update');

    actingAs($user);

    $knowledgeBaseItem = KnowledgeBaseItem::factory()->create();

    Livewire::test(EditKnowledgeBaseItem::class, ['record' => $knowledgeBaseItem->getRouteKey()])
        ->fillForm([
            'article_attachments' => [
                UploadedFile::fake()->create('test-document.pdf', 100),
                UploadedFile::fake()->create('spreadsheet.xlsx', 200),
            ],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $knowledgeBaseItem->refresh();

    $media = $knowledgeBaseItem->getMedia('article_attachments');

    expect($media)->toHaveCount(2);
    expect($media->pluck('file_name')->sort()->values()->all())->toBe(['spreadsheet.xlsx', 'test-document.pdf']);
});

// TODO: Cleanup Task (knowledge-base-item-notes): Delete this test; the legacy notes column is dropped when the flag is removed.
it('shows the legacy notes field on EditKnowledgeBaseItem only while the notes feature is inactive', function (bool $isFeatureActive): void {
    if (! $isFeatureActive) {
        KnowledgeBaseItemNotesFeature::deactivate();
    }

    $user = User::factory()->create();
    $user->givePermissionTo('knowledge_base_item.view-any');
    $user->givePermissionTo('knowledge_base_item.*.update');

    actingAs($user);

    $knowledgeBaseItem = KnowledgeBaseItem::factory()->create(['notes' => 'Legacy notes.']);

    $component = Livewire::test(EditKnowledgeBaseItem::class, ['record' => $knowledgeBaseItem->getRouteKey()])
        ->assertSuccessful();

    $isFeatureActive
        ? $component->assertFormFieldHidden('properties.notes')
        : $component->assertFormFieldVisible('properties.notes');
})->with([
    'feature active' => true,
    'feature inactive' => false,
]);

// TODO: Cleanup Task (knowledge-base-item-notes): Delete this test; the legacy notes column is dropped when the flag is removed.
it('leaves the legacy notes column untouched when saving while the notes feature is active', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('knowledge_base_item.view-any');
    $user->givePermissionTo('knowledge_base_item.*.update');

    actingAs($user);

    $knowledgeBaseItem = KnowledgeBaseItem::factory()->create(['notes' => 'Legacy notes.']);

    Livewire::test(EditKnowledgeBaseItem::class, ['record' => $knowledgeBaseItem->getRouteKey()])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($knowledgeBaseItem->refresh()->notes)->toBe('Legacy notes.');
});

describe('expiration date', function (): void {
    it('hides the expiration date field while the feature is inactive', function (): void {
        KnowledgeBaseArticleExpirationFeature::deactivate();

        asSuperAdmin();

        $knowledgeBaseItem = KnowledgeBaseItem::factory()->create();

        Livewire::test(EditKnowledgeBaseItem::class, ['record' => $knowledgeBaseItem->getRouteKey()])
            ->assertFormFieldHidden('properties.expires_at');
    });

    it('can update the expiration date', function (): void {
        KnowledgeBaseArticleExpirationFeature::activate();

        asSuperAdmin();

        $knowledgeBaseItem = KnowledgeBaseItem::factory()->create();
        $expiresAt = now()->addWeek()->startOfMinute();

        expect($knowledgeBaseItem->expires_at)->toBeNull();

        Livewire::test(EditKnowledgeBaseItem::class, ['record' => $knowledgeBaseItem->getRouteKey()])
            ->assertFormFieldVisible('properties.expires_at')
            ->fillForm(['expires_at' => $expiresAt->toDateTimeString()])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($knowledgeBaseItem->refresh()->expires_at->toDateTimeString())->toBe($expiresAt->toDateTimeString());
    });

    it('does not allow changing the expiration date to the past', function (): void {
        KnowledgeBaseArticleExpirationFeature::activate();

        asSuperAdmin();

        $expiresAt = now()->addWeek()->startOfMinute();
        $knowledgeBaseItem = KnowledgeBaseItem::factory()->create(['expires_at' => $expiresAt]);

        Livewire::test(EditKnowledgeBaseItem::class, ['record' => $knowledgeBaseItem->getRouteKey()])
            ->fillForm(['expires_at' => now()->subHour()->startOfMinute()->toDateTimeString()])
            ->call('save')
            ->assertHasFormErrors(['expires_at' => 'after_or_equal']);

        expect($knowledgeBaseItem->refresh()->expires_at->toDateTimeString())->toBe($expiresAt->toDateTimeString());
    });

    it('does not allow changing a past expiration date to another past date', function (): void {
        KnowledgeBaseArticleExpirationFeature::activate();

        asSuperAdmin();

        $expiresAt = now()->subDay()->startOfMinute();
        $knowledgeBaseItem = KnowledgeBaseItem::factory()->create(['expires_at' => $expiresAt]);

        Livewire::test(EditKnowledgeBaseItem::class, ['record' => $knowledgeBaseItem->getRouteKey()])
            ->fillForm(['expires_at' => now()->subHour()->startOfMinute()->toDateTimeString()])
            ->call('save')
            ->assertHasFormErrors(['expires_at' => 'after_or_equal']);

        expect($knowledgeBaseItem->refresh()->expires_at->toDateTimeString())->toBe($expiresAt->toDateTimeString());
    });

    it('allows saving other changes when the expiration date has already passed', function (): void {
        KnowledgeBaseArticleExpirationFeature::activate();

        asSuperAdmin(User::factory()->create(['timezone' => 'America/New_York']));

        $expiresAt = now()->subDay()->startOfMinute();
        $knowledgeBaseItem = KnowledgeBaseItem::factory()->create(['expires_at' => $expiresAt]);

        Livewire::test(EditKnowledgeBaseItem::class, ['record' => $knowledgeBaseItem->getRouteKey()])
            ->fillForm(['is_featured' => true])
            ->call('save')
            ->assertHasNoFormErrors();

        $knowledgeBaseItem->refresh();

        expect($knowledgeBaseItem->is_featured)->toBeTrue()
            ->and($knowledgeBaseItem->expires_at->toDateTimeString())->toBe($expiresAt->toDateTimeString());
    });
});
