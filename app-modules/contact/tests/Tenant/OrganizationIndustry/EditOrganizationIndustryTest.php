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

use AidingApp\Contact\Filament\Pages\ManageContactManagement;
use AidingApp\Contact\Filament\Resources\OrganizationIndustryResource;
use AidingApp\Contact\Filament\Resources\OrganizationIndustryResource\Pages\EditOrganizationIndustry;
use AidingApp\Contact\Models\Contact;
use AidingApp\Contact\Models\OrganizationIndustry;
use AidingApp\Contact\Tests\Tenant\OrganizationIndustry\RequestFactories\EditOrganizationIndustryRequestFactory;
use App\Features\OrganizationTypeAndIndustryNameUniquenessFeature;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Illuminate\Database\UniqueConstraintViolationException;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertSoftDeleted;
use function Tests\asSuperAdmin;

test('Edit Organization Industry is gated with proper access control', function (): void {
    $user = User::factory()->create();
    $organizationIndustry = OrganizationIndustry::factory()->create();

    actingAs($user)
        ->get(
            OrganizationIndustryResource::getUrl('edit', [
                'record' => $organizationIndustry,
            ])
        )->assertForbidden();

    Livewire::test(EditOrganizationIndustry::class, [
        'record' => $organizationIndustry->getRouteKey(),
    ])
        ->assertForbidden();

    $user->givePermissionTo('settings.view-any');
    $user->givePermissionTo('settings.*.update');

    actingAs($user)
        ->get(
            OrganizationIndustryResource::getUrl('edit', [
                'record' => $organizationIndustry,
            ])
        )->assertSuccessful();
    Livewire::test(EditOrganizationIndustry::class, [
        'record' => $organizationIndustry->getRouteKey(),
    ])
        ->assertSuccessful();
});
test('Edit Organization Industry Record', function (): void {
    $user = User::factory()->create();
    $organizationIndustry = OrganizationIndustry::factory()->create();

    $user->givePermissionTo('settings.view-any');
    $user->givePermissionTo('settings.*.update');

    actingAs($user);

    $request = collect(EditOrganizationIndustryRequestFactory::new()->create());

    Livewire::test(EditOrganizationIndustry::class, [
        'record' => $organizationIndustry->getRouteKey(),
    ])
        ->fillForm($request->toArray())
        ->call('save')
        ->assertHasNoFormErrors();

    $organizationIndustry->refresh();

    expect($organizationIndustry->name)->toEqual($request->get('name'));
});

test('the organization industry name must be unique among other non-trashed industries', function (): void {
    $user = User::factory()->create();

    $user->givePermissionTo('settings.view-any');
    $user->givePermissionTo('settings.*.update');

    OrganizationIndustry::factory()->create(['name' => 'Technology']);
    $organizationIndustry = OrganizationIndustry::factory()->create(['name' => 'Finance']);

    actingAs($user);

    Livewire::test(EditOrganizationIndustry::class, [
        'record' => $organizationIndustry->getRouteKey(),
    ])
        ->fillForm(['name' => 'Technology'])
        ->call('save')
        ->assertHasFormErrors(['name' => 'unique']);
});

test('an organization industry can keep its own name when editing', function (): void {
    $user = User::factory()->create();

    $user->givePermissionTo('settings.view-any');
    $user->givePermissionTo('settings.*.update');

    $organizationIndustry = OrganizationIndustry::factory()->create(['name' => 'Technology']);

    actingAs($user);

    Livewire::test(EditOrganizationIndustry::class, [
        'record' => $organizationIndustry->getRouteKey(),
    ])
        ->fillForm(['name' => 'Technology'])
        ->call('save')
        ->assertHasNoFormErrors();
});

test('does not apply the unique form rule when the feature is disabled', function (): void {
    OrganizationTypeAndIndustryNameUniquenessFeature::deactivate();

    $user = User::factory()->create();

    $user->givePermissionTo('settings.view-any');
    $user->givePermissionTo('settings.*.update');

    OrganizationIndustry::factory()->create(['name' => 'Technology']);
    $organizationIndustry = OrganizationIndustry::factory()->create(['name' => 'Finance']);

    actingAs($user);

    expect(fn () => Livewire::test(EditOrganizationIndustry::class, [
        'record' => $organizationIndustry->getRouteKey(),
    ])
        ->fillForm(['name' => 'Technology'])
        ->call('save'))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('returns to the organization industries tab after deleting an organization industry', function (): void {
    asSuperAdmin();

    $organizationIndustry = OrganizationIndustry::factory()->create();

    Livewire::test(EditOrganizationIndustry::class, [
        'record' => $organizationIndustry->getRouteKey(),
    ])
        ->callAction(DeleteAction::class)
        ->assertRedirect(ManageContactManagement::getUrl(['tab' => 'organization-industries']));

    assertSoftDeleted($organizationIndustry);
});
