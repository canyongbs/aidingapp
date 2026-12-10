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
use AidingApp\Contact\Filament\Resources\OrganizationTypeResource;
use AidingApp\Contact\Filament\Resources\OrganizationTypeResource\Pages\EditOrganizationType;
use AidingApp\Contact\Models\Contact;
use AidingApp\Contact\Models\OrganizationType;
use AidingApp\Contact\Tests\Tenant\OrganizationType\RequestFactories\EditOrganizationTypeRequestFactory;
use App\Features\OrganizationTypeAndIndustryNameUniquenessFeature;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Illuminate\Database\UniqueConstraintViolationException;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertSoftDeleted;
use function Tests\asSuperAdmin;

test('Edit Organization Type is gated with proper access control', function (): void {
    $user = User::factory()->create();
    $organizationType = OrganizationType::factory()->create();

    actingAs($user)
        ->get(
            OrganizationTypeResource::getUrl('edit', [
                'record' => $organizationType,
            ])
        )->assertForbidden();

    Livewire::test(EditOrganizationType::class, [
        'record' => $organizationType->getRouteKey(),
    ])
        ->assertForbidden();

    $user->givePermissionTo('settings.view-any');
    $user->givePermissionTo('settings.*.update');

    actingAs($user)
        ->get(
            OrganizationTypeResource::getUrl('edit', [
                'record' => $organizationType,
            ])
        )->assertSuccessful();

    Livewire::test(EditOrganizationType::class, [
        'record' => $organizationType->getRouteKey(),
    ])->assertSuccessful();
});

test('Edit Organization Type Record', function (): void {
    $user = User::factory()->create();
    $organizationType = OrganizationType::factory()->create();

    $user->givePermissionTo('settings.view-any');
    $user->givePermissionTo('settings.*.update');

    actingAs($user);

    $request = collect(EditOrganizationTypeRequestFactory::new()->create());

    Livewire::test(EditOrganizationType::class, [
        'record' => $organizationType->getRouteKey(),
    ])
        ->fillForm($request->toArray())
        ->call('save')
        ->assertHasNoFormErrors();

    $organizationType->refresh();

    expect($organizationType->name)->toEqual($request->get('name'));
});

test('the organization type name must be unique among other non-trashed types', function (): void {
    $user = User::factory()->create();

    $user->givePermissionTo('settings.view-any');
    $user->givePermissionTo('settings.*.update');

    OrganizationType::factory()->create(['name' => 'Vendor']);
    $organizationType = OrganizationType::factory()->create(['name' => 'Partner']);

    actingAs($user);

    Livewire::test(EditOrganizationType::class, [
        'record' => $organizationType->getRouteKey(),
    ])
        ->fillForm(['name' => 'Vendor'])
        ->call('save')
        ->assertHasFormErrors(['name' => 'unique']);
});

test('an organization type can keep its own name when editing', function (): void {
    $user = User::factory()->create();

    $user->givePermissionTo('settings.view-any');
    $user->givePermissionTo('settings.*.update');

    $organizationType = OrganizationType::factory()->create(['name' => 'Vendor']);

    actingAs($user);

    Livewire::test(EditOrganizationType::class, [
        'record' => $organizationType->getRouteKey(),
    ])
        ->fillForm(['name' => 'Vendor'])
        ->call('save')
        ->assertHasNoFormErrors();
});

test('does not apply the unique form rule when the feature is disabled', function (): void {
    OrganizationTypeAndIndustryNameUniquenessFeature::deactivate();

    $user = User::factory()->create();

    $user->givePermissionTo('settings.view-any');
    $user->givePermissionTo('settings.*.update');

    OrganizationType::factory()->create(['name' => 'Vendor']);
    $organizationType = OrganizationType::factory()->create(['name' => 'Partner']);

    actingAs($user);

    expect(fn () => Livewire::test(EditOrganizationType::class, [
        'record' => $organizationType->getRouteKey(),
    ])
        ->fillForm(['name' => 'Vendor'])
        ->call('save'))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('returns to the organization types tab after deleting an organization type', function (): void {
    asSuperAdmin();

    $organizationType = OrganizationType::factory()->create();

    Livewire::test(EditOrganizationType::class, [
        'record' => $organizationType->getRouteKey(),
    ])
        ->callAction(DeleteAction::class)
        ->assertRedirect(ManageContactManagement::getUrl(['tab' => 'organization-types']));

    assertSoftDeleted($organizationType);
});
