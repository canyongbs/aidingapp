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

use AidingApp\Department\Models\Department;
use AidingApp\Group\Models\Group;
use AidingApp\ServiceManagement\Enums\ServiceRequestTypeAssignmentTypes;
use AidingApp\ServiceManagement\Filament\Resources\ServiceRequestTypes\Pages\ManageServiceRequestTypeManagers;
use AidingApp\ServiceManagement\Filament\Resources\ServiceRequestTypes\ServiceRequestTypeResource;
use AidingApp\ServiceManagement\Models\ServiceRequestType;
use App\Features\AutomatedAssignmentExclusionsFeature;
use App\Filament\Forms\Components\UserSelect;
use App\Models\Authenticatable;
use App\Models\User;
use App\Settings\LicenseSettings;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Tests\asSuperAdmin;

test('A successful action on the ManageServiceRequestTypeManagers page', function (): void {
    $serviceRequestType = ServiceRequestType::factory()->create();

    asSuperAdmin()
        ->get(
            ServiceRequestTypeResource::getUrl('service-request-type-managers', [
                'record' => $serviceRequestType->getRouteKey(),
            ])
        )
        ->assertSuccessful();
});

it('can attach manager users to a service request type', function (): void {
    $serviceRequestType = ServiceRequestType::factory()->create();

    $user = User::factory()->create();

    asSuperAdmin();

    Livewire::test(ManageServiceRequestTypeManagers::class, [
        'record' => $serviceRequestType->getRouteKey(),
    ])
        ->fillForm([
            'managerUsers' => [$user->getKey()],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($serviceRequestType->refresh()->managerUsers->pluck('id'))
        ->toContain($user->getKey());
});

it('can attach manager departments to a service request type', function (): void {
    $serviceRequestType = ServiceRequestType::factory()->create();

    $department = Department::factory()->create();

    asSuperAdmin();

    Livewire::test(ManageServiceRequestTypeManagers::class, [
        'record' => $serviceRequestType->getRouteKey(),
    ])
        ->fillForm([
            'managerDepartments' => [$department->getKey()],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($serviceRequestType->refresh()->managerDepartments->pluck('id'))
        ->toContain($department->getKey());
});

it('can attach manager groups to a service request type', function (): void {
    $serviceRequestType = ServiceRequestType::factory()->create();
    $group = Group::factory()->create();

    asSuperAdmin();

    Livewire::test(ManageServiceRequestTypeManagers::class, [
        'record' => $serviceRequestType->getRouteKey(),
    ])
        ->fillForm([
            'managerGroups' => [$group->getKey()],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($serviceRequestType->refresh()->managerGroups->pluck('id'))
        ->toContain($group->getKey());
});

it('can attach manager users, departments, and groups to a service request type', function (): void {
    $serviceRequestType = ServiceRequestType::factory()->create();

    $user = User::factory()->create();
    $department = Department::factory()->create();
    $group = Group::factory()->create();

    asSuperAdmin();

    Livewire::test(ManageServiceRequestTypeManagers::class, [
        'record' => $serviceRequestType->getRouteKey(),
    ])
        ->fillForm([
            'managerUsers' => [$user->getKey()],
            'managerDepartments' => [$department->getKey()],
            'managerGroups' => [$group->getKey()],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $serviceRequestType->refresh();

    expect($serviceRequestType->managerUsers->pluck('id'))->toContain($user->getKey())
        ->and($serviceRequestType->managerDepartments->pluck('id'))->toContain($department->getKey())
        ->and($serviceRequestType->managerGroups->pluck('id'))->toContain($group->getKey());
});

test('ManageServiceRequestTypeManagers is gated with proper access control', function (): void {
    $user = User::factory()->create();

    $serviceRequestType = ServiceRequestType::factory()->create();

    actingAs($user)
        ->get(
            ServiceRequestTypeResource::getUrl('service-request-type-managers', [
                'record' => $serviceRequestType->getRouteKey(),
            ])
        )->assertForbidden();

    Livewire::test(ManageServiceRequestTypeManagers::class, [
        'record' => $serviceRequestType->getRouteKey(),
    ])
        ->assertForbidden();

    $user->givePermissionTo('settings.view-any');
    $user->givePermissionTo('settings.*.update');

    actingAs($user)
        ->get(
            ServiceRequestTypeResource::getUrl('service-request-type-managers', [
                'record' => $serviceRequestType->getRouteKey(),
            ])
        )->assertSuccessful();

    $managerUser = User::factory()->create();

    Livewire::test(ManageServiceRequestTypeManagers::class, [
        'record' => $serviceRequestType->getRouteKey(),
    ])
        ->fillForm([
            'managerUsers' => [$managerUser->getKey()],
            'managerDepartments' => [],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($serviceRequestType->refresh()->managerUsers->pluck('id'))
        ->toContain($managerUser->getKey());
});

test('ManageServiceRequestTypeManagers is gated with proper feature access control', function (): void {
    $settings = app(LicenseSettings::class);

    $settings->data->addons->serviceManagement = false;

    $settings->save();

    $user = User::factory()->create();

    $user->givePermissionTo('settings.view-any');
    $user->givePermissionTo('settings.*.update');

    $serviceRequestType = ServiceRequestType::factory()->create();

    actingAs($user)
        ->get(
            ServiceRequestTypeResource::getUrl('service-request-type-managers', [
                'record' => $serviceRequestType->getRouteKey(),
            ])
        )->assertForbidden();

    Livewire::test(ManageServiceRequestTypeManagers::class, [
        'record' => $serviceRequestType->getRouteKey(),
    ])
        ->assertForbidden();

    $settings->data->addons->serviceManagement = true;

    $settings->save();

    actingAs($user)
        ->get(
            ServiceRequestTypeResource::getUrl('service-request-type-managers', [
                'record' => $serviceRequestType->getRouteKey(),
            ])
        )->assertSuccessful();

    $managerDepartment = Department::factory()->create();

    Livewire::test(ManageServiceRequestTypeManagers::class, [
        'record' => $serviceRequestType->getRouteKey(),
    ])
        ->fillForm([
            'managerUsers' => [],
            'managerDepartments' => [$managerDepartment->getKey()],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($serviceRequestType->refresh()->managerDepartments->pluck('id'))
        ->toContain($managerDepartment->getKey());
});

// UserSelect (managerUsers field) admin-filtering tests

it('managerUsers UserSelect does not show admin users in options by default', function (): void {
    asSuperAdmin();

    $serviceRequestType = ServiceRequestType::factory()->create();
    $regularUser = User::factory()->create();
    $adminUser = User::factory()->create();
    $adminUser->assignRole(Authenticatable::SUPER_ADMIN_ROLE);

    Livewire::test(ManageServiceRequestTypeManagers::class, ['record' => $serviceRequestType->getRouteKey()])
        ->assertSuccessful()
        ->assertFormFieldExists('managerUsers', function (UserSelect $field) use ($regularUser, $adminUser): bool {
            return ! empty($field->getSearchResults($regularUser->full_name))
                && empty($field->getSearchResults($adminUser->full_name));
        });
});

it('managerUsers UserSelect shows a pre-selected admin user so they can be deselected', function (): void {
    asSuperAdmin();

    $serviceRequestType = ServiceRequestType::factory()->create();
    $adminUser = User::factory()->create();
    $adminUser->assignRole(Authenticatable::SUPER_ADMIN_ROLE);
    $serviceRequestType->managerUsers()->attach($adminUser);

    Livewire::test(ManageServiceRequestTypeManagers::class, ['record' => $serviceRequestType->getRouteKey()])
        ->assertSuccessful()
        ->assertFormFieldExists('managerUsers', function (UserSelect $field) use ($adminUser): bool {
            return ! empty($field->getSearchResults($adminUser->full_name));
        });
});

it('managerUsers UserSelect shows all users when filter_admins_from_selection config is false', function (): void {
    Config::set('app.filter_admins_from_selection', false);
    asSuperAdmin();

    $serviceRequestType = ServiceRequestType::factory()->create();
    $adminUser = User::factory()->create();
    $adminUser->assignRole(Authenticatable::SUPER_ADMIN_ROLE);

    Livewire::test(ManageServiceRequestTypeManagers::class, ['record' => $serviceRequestType->getRouteKey()])
        ->assertSuccessful()
        ->assertFormFieldExists('managerUsers', function (UserSelect $field) use ($adminUser): bool {
            return ! empty($field->getSearchResults($adminUser->full_name));
        });
});

describe('no eligible assignee warning', function (): void {
    beforeEach(function (): void {
        AutomatedAssignmentExclusionsFeature::activate();
    });

    $title = 'No one is eligible for automatic assignment';

    it('warns when removing the last manager leaves no eligible user', function () use ($title): void {
        asSuperAdmin();

        $serviceRequestType = ServiceRequestType::factory()->create(['assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin]);
        $serviceRequestType->managerUsers()->attach(User::factory()->create());

        Livewire::test(ManageServiceRequestTypeManagers::class, ['record' => $serviceRequestType->getRouteKey()])
            ->fillForm(['managerUsers' => []])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified($title);
    });

    it('does not warn when managers remain', function () use ($title): void {
        asSuperAdmin();

        $serviceRequestType = ServiceRequestType::factory()->create(['assignment_type' => ServiceRequestTypeAssignmentTypes::Workload]);
        $serviceRequestType->managerUsers()->attach(User::factory()->create());

        Livewire::test(ManageServiceRequestTypeManagers::class, ['record' => $serviceRequestType->getRouteKey()])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotNotified($title);
    });

    it('warns when the only manager department has no members', function () use ($title): void {
        asSuperAdmin();

        $serviceRequestType = ServiceRequestType::factory()->create(['assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin]);
        $serviceRequestType->managerDepartments()->attach(Department::factory()->create());

        Livewire::test(ManageServiceRequestTypeManagers::class, ['record' => $serviceRequestType->getRouteKey()])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified($title);
    });

    it('warns when the only manager department member is excluded', function () use ($title): void {
        asSuperAdmin();

        $serviceRequestType = ServiceRequestType::factory()->create(['assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin]);
        $department = Department::factory()->create();
        $member = User::factory()->create(['department_id' => $department->getKey()]);
        $serviceRequestType->managerDepartments()->attach($department);
        $serviceRequestType->excludedUsers()->attach($member);

        Livewire::test(ManageServiceRequestTypeManagers::class, ['record' => $serviceRequestType->getRouteKey()])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified($title);
    });

    it('does not warn when a manager department member is eligible', function () use ($title): void {
        asSuperAdmin();

        $serviceRequestType = ServiceRequestType::factory()->create(['assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin]);
        $department = Department::factory()->create();
        User::factory()->create(['department_id' => $department->getKey()]);
        $serviceRequestType->managerDepartments()->attach($department);

        Livewire::test(ManageServiceRequestTypeManagers::class, ['record' => $serviceRequestType->getRouteKey()])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotNotified($title);
    });
});
