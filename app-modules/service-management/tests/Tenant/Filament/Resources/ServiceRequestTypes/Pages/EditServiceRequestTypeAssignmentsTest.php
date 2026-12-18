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

use AidingApp\Contact\Models\Contact;
use AidingApp\Department\Models\Department;
use AidingApp\Group\Models\Group;
use AidingApp\ServiceManagement\Enums\ServiceRequestTypeAssignmentTypes;
use AidingApp\ServiceManagement\Filament\Resources\ServiceRequestTypes\Pages\EditServiceRequestTypeAssignments;
use AidingApp\ServiceManagement\Models\ServiceRequestStatus;
use AidingApp\ServiceManagement\Models\ServiceRequestType;
use AidingApp\ServiceManagement\Rules\ServiceRequestTypeAssignmentsIndividualUserMustBeAManager;
use AidingApp\ServiceManagement\Tests\Tenant\RequestFactories\EditServiceRequestTypeAssignmentsRequestFactory;
use App\Features\AutomatedAssignmentExclusionsFeature;
use App\Models\User;
use App\Settings\LicenseSettings;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\Notification;
use Filament\Notifications\NotificationMailbox;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function PHPUnit\Framework\assertEquals;
use function Tests\asSuperAdmin;

test('A successful action on the EditServiceRequestTypeAssignments page', function (): void {
    $serviceRequestType = ServiceRequestType::factory()->create();

    asSuperAdmin()
        ->get(
            EditServiceRequestTypeAssignments::getUrl([
                'record' => $serviceRequestType->getRouteKey(),
            ])
        )
        ->assertSuccessful();

    $editRequest = EditServiceRequestTypeAssignmentsRequestFactory::new()->withRandomTypeNotIncludingIndividual()->create();

    Livewire::test(EditServiceRequestTypeAssignments::class, [
        'record' => $serviceRequestType->getRouteKey(),
    ])
        ->assertFormSet([
            'assignment_type' => ServiceRequestTypeAssignmentTypes::None,
        ])
        ->fillForm($editRequest)
        ->call('save')
        ->assertHasNoFormErrors();

    assertEquals($editRequest['assignment_type'], $serviceRequestType->fresh()->assignment_type->value);
});

test('A successful action on the EditServiceRequestTypeAssignments page when the type selected is Individual', function (): void {
    $managerDepartment = Department::factory()->create();

    $serviceRequestType = ServiceRequestType::factory()
        ->hasAttached(
            factory: $managerDepartment,
            relationship: 'managerDepartments'
        )
        ->create();

    asSuperAdmin()
        ->get(
            EditServiceRequestTypeAssignments::getUrl([
                'record' => $serviceRequestType->getRouteKey(),
            ])
        )
        ->assertSuccessful();

    $editRequest = EditServiceRequestTypeAssignmentsRequestFactory::new()
        ->withIndividualType()
        ->withIndividualId($managerDepartment)
        ->create();

    Livewire::test(EditServiceRequestTypeAssignments::class, [
        'record' => $serviceRequestType->getRouteKey(),
    ])
        ->fillForm($editRequest)
        ->call('save')
        ->assertHasNoFormErrors();

    assertEquals($editRequest['assignment_type'], $serviceRequestType->fresh()->assignment_type);
});

test('A successful action on the EditServiceRequestTypeAssignments page when the type selected is Individual and user is a direct manager', function (): void {
    $serviceRequestType = ServiceRequestType::factory()->create();

    $directManager = User::factory()->create();
    $serviceRequestType->managerUsers()->attach($directManager);

    asSuperAdmin()
        ->get(
            EditServiceRequestTypeAssignments::getUrl([
                'record' => $serviceRequestType->getRouteKey(),
            ])
        )
        ->assertSuccessful();

    Livewire::test(EditServiceRequestTypeAssignments::class, [
        'record' => $serviceRequestType->getRouteKey(),
    ])
        ->fillForm([
            'assignment_type' => ServiceRequestTypeAssignmentTypes::Individual,
            'assignment_type_individual_id' => $directManager->getKey(),
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    assertEquals(ServiceRequestTypeAssignmentTypes::Individual->value, $serviceRequestType->fresh()->assignment_type->value);
    assertEquals($directManager->getKey(), $serviceRequestType->fresh()->assignment_type_individual_id);
});

test('EditServiceRequestTypeAssignments requires valid data', function (EditServiceRequestTypeAssignmentsRequestFactory $data, array $errors): void {
    asSuperAdmin();

    $serviceRequestType = ServiceRequestType::factory()->create();

    Livewire::test(EditServiceRequestTypeAssignments::class, [
        'record' => $serviceRequestType->getRouteKey(),
    ])
        ->fillForm($data->create())
        ->call('save')
        ->assertHasFormErrors($errors);

    assertDatabaseHas(ServiceRequestType::class, $serviceRequestType->fresh()->toArray());
})->with(
    [
        'assignment_type is required' => [fn (): EditServiceRequestTypeAssignmentsRequestFactory => EditServiceRequestTypeAssignmentsRequestFactory::new()->state(['assignment_type' => null]), ['assignment_type' => 'required']],
        'assignment_type is not a valid enum value' => [fn (): EditServiceRequestTypeAssignmentsRequestFactory => EditServiceRequestTypeAssignmentsRequestFactory::new()->state(['assignment_type' => 'blah']), ['assignment_type' => 'in']],
        'assignment_type_individual_id is required when assignment_type is Individual' => [fn (): EditServiceRequestTypeAssignmentsRequestFactory => EditServiceRequestTypeAssignmentsRequestFactory::new()->withIndividualType()->state(['assignment_type_individual_id' => null]), ['assignment_type_individual_id' => 'required']],
        'assignment_type_individual_id must be a User in the ServiceRequestTypes managers' => [fn (): EditServiceRequestTypeAssignmentsRequestFactory => EditServiceRequestTypeAssignmentsRequestFactory::new()->withIndividualType()->state(['assignment_type_individual_id' => User::factory()]), ['assignment_type_individual_id' => ServiceRequestTypeAssignmentsIndividualUserMustBeAManager::class]],
    ]
);

// Permission Tests

test('EditServiceRequestTypeAssignments is gated with proper access control', function (): void {
    $user = User::factory()->create();

    $serviceRequestType = ServiceRequestType::factory()->create();

    actingAs($user)
        ->get(
            EditServiceRequestTypeAssignments::getUrl([
                'record' => $serviceRequestType,
            ])
        )->assertForbidden();

    Livewire::test(EditServiceRequestTypeAssignments::class, [
        'record' => $serviceRequestType->getRouteKey(),
    ])
        ->assertForbidden();

    $user->givePermissionTo('settings.view-any');
    $user->givePermissionTo('settings.*.update');

    actingAs($user)
        ->get(
            EditServiceRequestTypeAssignments::getUrl([
                'record' => $serviceRequestType,
            ])
        )->assertSuccessful();

    $request = collect(EditServiceRequestTypeAssignmentsRequestFactory::new()->withRandomTypeNotIncludingIndividual()->create());

    Livewire::test(EditServiceRequestTypeAssignments::class, [
        'record' => $serviceRequestType->getRouteKey(),
    ])
        ->fillForm($request->toArray())
        ->call('save')
        ->assertHasNoFormErrors();

    assertEquals($request['assignment_type'], $serviceRequestType->fresh()->assignment_type->value);
});

test('EditServiceRequestTypeAssignments is gated with proper feature access control', function (): void {
    $settings = app(LicenseSettings::class);

    $settings->data->addons->serviceManagement = false;

    $settings->save();

    $user = User::factory()->create();

    $user->givePermissionTo('settings.view-any');
    $user->givePermissionTo('settings.*.update');

    $serviceRequestType = ServiceRequestType::factory()->create();

    actingAs($user)
        ->get(
            EditServiceRequestTypeAssignments::getUrl([
                'record' => $serviceRequestType,
            ])
        )->assertForbidden();

    Livewire::test(EditServiceRequestTypeAssignments::class, [
        'record' => $serviceRequestType->getRouteKey(),
    ])
        ->assertForbidden();

    $settings->data->addons->serviceManagement = true;

    $settings->save();

    actingAs($user)
        ->get(
            EditServiceRequestTypeAssignments::getUrl([
                'record' => $serviceRequestType,
            ])
        )->assertSuccessful();

    $request = collect(EditServiceRequestTypeAssignmentsRequestFactory::new()->withRandomTypeNotIncludingIndividual()->create());

    Livewire::test(EditServiceRequestTypeAssignments::class, [
        'record' => $serviceRequestType->getRouteKey(),
    ])
        ->fillForm($request->toArray())
        ->call('save')
        ->assertHasNoFormErrors();

    assertEquals($request['assignment_type'], $serviceRequestType->fresh()->assignment_type->value);
});

test('the automated status change toggle is hidden when assignment type is None', function (): void {
    asSuperAdmin();

    $serviceRequestType = ServiceRequestType::factory()->create();

    Livewire::test(EditServiceRequestTypeAssignments::class, ['record' => $serviceRequestType->getRouteKey()])
        ->fillForm(['assignment_type' => ServiceRequestTypeAssignmentTypes::None->value])
        ->assertFormFieldExists('is_automated_status_change_enabled', fn (Toggle $field): bool => $field->isHidden());
});

test('the automated status change toggle is visible for an automated assignment type', function (): void {
    asSuperAdmin();

    $serviceRequestType = ServiceRequestType::factory()->create();

    Livewire::test(EditServiceRequestTypeAssignments::class, ['record' => $serviceRequestType->getRouteKey()])
        ->fillForm(['assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin->value])
        ->assertFormFieldExists('is_automated_status_change_enabled', fn (Toggle $field): bool => $field->isVisible());
});

test('the status picker is required when the automated status change toggle is on', function (): void {
    asSuperAdmin();

    $serviceRequestType = ServiceRequestType::factory()->create();

    Livewire::test(EditServiceRequestTypeAssignments::class, ['record' => $serviceRequestType->getRouteKey()])
        ->fillForm([
            'assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin->value,
            'is_automated_status_change_enabled' => true,
            'automated_status_id' => null,
        ])
        ->call('save')
        ->assertHasFormErrors(['automated_status_id' => 'required']);
});

test('the status picker pre-fills with the default open status when the toggle is switched on', function (): void {
    asSuperAdmin();

    // The tenant seeds a system-protected "New" Open status at sort 0 that cannot be modified or
    // deleted, so give this status a lower sort to make it deterministically the resolved default.
    $lowestSort = ServiceRequestStatus::query()->min('sort') ?? 0;

    $openStatus = ServiceRequestStatus::factory()->open()->create(['sort' => $lowestSort - 1]);
    $serviceRequestType = ServiceRequestType::factory()->create();

    Livewire::test(EditServiceRequestTypeAssignments::class, ['record' => $serviceRequestType->getRouteKey()])
        ->fillForm([
            'assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin->value,
            'is_automated_status_change_enabled' => true,
        ])
        ->assertFormSet(['automated_status_id' => $openStatus->getKey()]);
});

test('the status picker is hidden when assignment type is switched back to None even though the toggle was previously enabled', function (): void {
    asSuperAdmin();

    $status = ServiceRequestStatus::factory()->open()->create();
    $serviceRequestType = ServiceRequestType::factory()->create();

    Livewire::test(EditServiceRequestTypeAssignments::class, ['record' => $serviceRequestType->getRouteKey()])
        ->fillForm([
            'assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin->value,
            'is_automated_status_change_enabled' => true,
            'automated_status_id' => $status->getKey(),
        ])
        ->set('data.assignment_type', ServiceRequestTypeAssignmentTypes::None->value)
        ->assertFormFieldExists('automated_status_id', fn (Select $field): bool => $field->isHidden());
});

test('it persists the automated status change configuration', function (): void {
    asSuperAdmin();

    $status = ServiceRequestStatus::factory()->open()->create();
    $serviceRequestType = ServiceRequestType::factory()->create();

    Livewire::test(EditServiceRequestTypeAssignments::class, ['record' => $serviceRequestType->getRouteKey()])
        ->fillForm([
            'assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin->value,
            'is_automated_status_change_enabled' => true,
            'automated_status_id' => $status->getKey(),
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($serviceRequestType->fresh())
        ->automated_status_id->toBe($status->getKey());
});

test('the automated status change toggle is on when loading a type with an automated_status_id set', function (): void {
    asSuperAdmin();

    $status = ServiceRequestStatus::factory()->open()->create();
    $serviceRequestType = ServiceRequestType::factory()->create([
        'assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin,
        'automated_status_id' => $status->getKey(),
    ]);

    Livewire::test(EditServiceRequestTypeAssignments::class, ['record' => $serviceRequestType->getRouteKey()])
        ->assertFormSet([
            'is_automated_status_change_enabled' => true,
            'automated_status_id' => $status->getKey(),
        ]);
});

test('saving with the automated status change toggle off nulls the automated_status_id', function (): void {
    asSuperAdmin();

    $status = ServiceRequestStatus::factory()->open()->create();
    $serviceRequestType = ServiceRequestType::factory()->create([
        'assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin,
        'automated_status_id' => $status->getKey(),
    ]);

    expect($serviceRequestType->automated_status_id)->toBe($status->getKey());

    Livewire::test(EditServiceRequestTypeAssignments::class, ['record' => $serviceRequestType->getRouteKey()])
        ->fillForm([
            'assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin->value,
            'is_automated_status_change_enabled' => false,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($serviceRequestType->fresh()->automated_status_id)->toBeNull();
});

describe('archiving', function (): void {
    test('the status picker does not offer archived statuses', function (): void {
        asSuperAdmin();

        $activeStatus = ServiceRequestStatus::factory()->create();
        $archivedStatus = ServiceRequestStatus::factory()->archived()->create();

        $serviceRequestType = ServiceRequestType::factory()->create();

        Livewire::test(EditServiceRequestTypeAssignments::class, ['record' => $serviceRequestType->getRouteKey()])
            ->assertFormFieldExists('automated_status_id', function (Select $field) use ($activeStatus, $archivedStatus): bool {
                $optionIds = collect($field->getOptions())
                    ->flatMap(fn (mixed $group): array => collect($group)->keys()->all())
                    ->all();

                return in_array($activeStatus->getKey(), $optionIds, true)
                    && ! in_array($archivedStatus->getKey(), $optionIds, true);
            });
    });

    test('the status picker still offers the saved automated status when it is archived', function (): void {
        asSuperAdmin();

        $archivedStatus = ServiceRequestStatus::factory()->archived()->create();

        $serviceRequestType = ServiceRequestType::factory()
            ->for($archivedStatus, 'automatedStatus')
            ->create();

        Livewire::test(EditServiceRequestTypeAssignments::class, ['record' => $serviceRequestType->getRouteKey()])
            ->assertFormFieldExists('automated_status_id', function (Select $field) use ($archivedStatus): bool {
                $optionIds = collect($field->getOptions())
                    ->flatMap(fn (mixed $group): array => collect($group)->keys()->all())
                    ->all();

                return in_array($archivedStatus->getKey(), $optionIds, true);
            });
    });
});

describe('exclusion selectors', function (): void {
    beforeEach(function (): void {
        AutomatedAssignmentExclusionsFeature::activate();
    });

    $optionIds = fn (Select $field): array => collect($field->getOptions())
        ->flatMap(fn (mixed $option, string|int $key): array => is_array($option) ? array_keys($option) : [$key])
        ->all();

    it('offers only manager pool members, manager departments and manager groups for exclusion', function () use ($optionIds): void {
        asSuperAdmin();

        $serviceRequestType = ServiceRequestType::factory()->create();

        $managerUser = User::factory()->create();
        $nonManagerUser = User::factory()->create();
        $managerDepartment = Department::factory()->create();
        $otherDepartment = Department::factory()->create();
        $managerGroup = Group::factory()->create();
        $otherGroup = Group::factory()->create();

        $serviceRequestType->managerUsers()->attach($managerUser);
        $serviceRequestType->managerDepartments()->attach($managerDepartment);
        $serviceRequestType->managerGroups()->attach($managerGroup);

        Livewire::test(EditServiceRequestTypeAssignments::class, ['record' => $serviceRequestType->getRouteKey()])
            ->assertFormFieldExists('excludedUsers', fn (Select $field): bool => in_array($managerUser->getKey(), $optionIds($field), true)
                && ! in_array($nonManagerUser->getKey(), $optionIds($field), true))
            ->assertFormFieldExists('excludedDepartments', fn (Select $field): bool => in_array($managerDepartment->getKey(), $optionIds($field), true)
                && ! in_array($otherDepartment->getKey(), $optionIds($field), true))
            ->assertFormFieldExists('excludedGroups', fn (Select $field): bool => in_array($managerGroup->getKey(), $optionIds($field), true)
                && ! in_array($otherGroup->getKey(), $optionIds($field), true));
    });

    it('saves excluded users, departments and groups when the type is Round Robin', function (): void {
        asSuperAdmin();

        $serviceRequestType = ServiceRequestType::factory()->create();

        $user = User::factory()->create();
        $department = Department::factory()->create();
        $group = Group::factory()->create();

        $serviceRequestType->managerUsers()->attach($user);
        $serviceRequestType->managerDepartments()->attach($department);
        $serviceRequestType->managerGroups()->attach($group);

        Livewire::test(EditServiceRequestTypeAssignments::class, ['record' => $serviceRequestType->getRouteKey()])
            ->fillForm([
                'assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin->value,
                'excludedUsers' => [$user->getKey()],
                'excludedDepartments' => [$department->getKey()],
                'excludedGroups' => [$group->getKey()],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $serviceRequestType->refresh();

        expect($serviceRequestType->excludedUsers()->pluck('users.id')->all())->toBe([$user->getKey()])
            ->and($serviceRequestType->excludedDepartments()->pluck('departments.id')->all())->toBe([$department->getKey()])
            ->and($serviceRequestType->excludedGroups()->pluck('groups.id')->all())->toBe([$group->getKey()]);
    });

    it('shows the exclusion fields only for Round Robin and Workload', function (): void {
        asSuperAdmin();

        $serviceRequestType = ServiceRequestType::factory()->create();

        $component = Livewire::test(EditServiceRequestTypeAssignments::class, ['record' => $serviceRequestType->getRouteKey()]);

        foreach ([ServiceRequestTypeAssignmentTypes::RoundRobin, ServiceRequestTypeAssignmentTypes::Workload] as $type) {
            $component->fillForm(['assignment_type' => $type->value]);

            foreach (['excludedUsers', 'excludedDepartments', 'excludedGroups'] as $field) {
                $component->assertFormFieldExists($field, fn (Select $select): bool => $select->isVisible());
            }
        }

        foreach ([ServiceRequestTypeAssignmentTypes::None, ServiceRequestTypeAssignmentTypes::Individual] as $type) {
            $component->fillForm(['assignment_type' => $type->value]);

            foreach (['excludedUsers', 'excludedDepartments', 'excludedGroups'] as $field) {
                $component->assertFormFieldExists($field, fn (Select $select): bool => $select->isHidden());
            }
        }
    });

    it('drops excluded values that are no longer offered when the form loads', function (): void {
        asSuperAdmin();

        $serviceRequestType = ServiceRequestType::factory()->create([
            'assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin,
        ]);

        $validUser = User::factory()->create();
        $orphanUser = User::factory()->create();
        $serviceRequestType->managerUsers()->attach($validUser);
        $serviceRequestType->excludedUsers()->attach([$validUser->getKey(), $orphanUser->getKey()]);

        $orphanDepartment = Department::factory()->create();
        $serviceRequestType->excludedDepartments()->attach($orphanDepartment);

        $orphanGroup = Group::factory()->create();
        $serviceRequestType->excludedGroups()->attach($orphanGroup);

        Livewire::test(EditServiceRequestTypeAssignments::class, ['record' => $serviceRequestType->getRouteKey()])
            ->assertFormSet([
                'excludedUsers' => [$validUser->getKey()],
                'excludedDepartments' => [],
                'excludedGroups' => [],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $serviceRequestType->refresh();

        expect($serviceRequestType->excludedUsers()->pluck('users.id')->all())->toBe([$validUser->getKey()])
            ->and($serviceRequestType->excludedDepartments()->count())->toBe(0)
            ->and($serviceRequestType->excludedGroups()->count())->toBe(0);
    });

    it('still saves when the type is Individual and exclusions are stored', function (): void {
        asSuperAdmin();

        $serviceRequestType = ServiceRequestType::factory()->create([
            'assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin,
        ]);

        $manager = User::factory()->create();
        $serviceRequestType->managerUsers()->attach($manager);

        // Orphaned rows: if the hidden selectors saved, their load-time orphan filtering would wipe them.
        $excludedUser = User::factory()->create();
        $department = Department::factory()->create();
        $group = Group::factory()->create();

        $serviceRequestType->excludedUsers()->attach($excludedUser);
        $serviceRequestType->excludedDepartments()->attach($department);
        $serviceRequestType->excludedGroups()->attach($group);

        Livewire::test(EditServiceRequestTypeAssignments::class, ['record' => $serviceRequestType->getRouteKey()])
            ->fillForm([
                'assignment_type' => ServiceRequestTypeAssignmentTypes::Individual->value,
                'assignment_type_individual_id' => $manager->getKey(),
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $serviceRequestType->refresh();

        expect($serviceRequestType->assignment_type)->toBe(ServiceRequestTypeAssignmentTypes::Individual)
            ->and($serviceRequestType->excludedUsers()->count())->toBe(1)
            ->and($serviceRequestType->excludedDepartments()->count())->toBe(1)
            ->and($serviceRequestType->excludedGroups()->count())->toBe(1);
    });

    it('keeps a saved exclusion that is beyond the first 50 offered options', function (): void {
        asSuperAdmin();

        $serviceRequestType = ServiceRequestType::factory()->create([
            'assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin,
        ]);

        $managers = collect(range(1, 60))->map(fn (int $number): User => User::factory()->create([
            'first_name' => 'Manager',
            'last_name' => sprintf('Zz%03d', $number),
        ]));

        $serviceRequestType->managerUsers()->attach($managers->pluck('id')->all());

        $lastManager = $managers->last();
        $serviceRequestType->excludedUsers()->attach($lastManager);

        Livewire::test(EditServiceRequestTypeAssignments::class, ['record' => $serviceRequestType->getRouteKey()])
            ->assertFormSet(['excludedUsers' => [$lastManager->getKey()]])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($serviceRequestType->excludedUsers()->pluck('users.id')->all())->toBe([$lastManager->getKey()]);
    });

    describe('with the automated assignment exclusions feature inactive', function (): void {
        it('does not add the exclusion fields', function (): void {
            AutomatedAssignmentExclusionsFeature::deactivate();

            asSuperAdmin();

            $serviceRequestType = ServiceRequestType::factory()->create([
                'assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin,
            ]);

            Livewire::test(EditServiceRequestTypeAssignments::class, ['record' => $serviceRequestType->getRouteKey()])
                ->assertFormFieldDoesNotExist('excludedUsers')
                ->assertFormFieldDoesNotExist('excludedDepartments')
                ->assertFormFieldDoesNotExist('excludedGroups');
        });

        it('keeps stored exclusions when the page is saved', function (): void {
            AutomatedAssignmentExclusionsFeature::deactivate();

            asSuperAdmin();

            $serviceRequestType = ServiceRequestType::factory()->create([
                'assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin,
            ]);

            $serviceRequestType->excludedUsers()->attach(User::factory()->create());
            $serviceRequestType->excludedDepartments()->attach(Department::factory()->create());
            $serviceRequestType->excludedGroups()->attach(Group::factory()->create());

            Livewire::test(EditServiceRequestTypeAssignments::class, ['record' => $serviceRequestType->getRouteKey()])
                ->fillForm(['is_live_chat_enabled' => false])
                ->call('save')
                ->assertHasNoFormErrors();

            expect($serviceRequestType->excludedUsers()->count())->toBe(1)
                ->and($serviceRequestType->excludedDepartments()->count())->toBe(1)
                ->and($serviceRequestType->excludedGroups()->count())->toBe(1);
        });
    });
});

describe('no eligible assignee warning', function (): void {
    beforeEach(function (): void {
        AutomatedAssignmentExclusionsFeature::activate();
    });

    $title = 'No one is eligible for automatic assignment';

    $warningCount = function () use ($title): int {
        app(NotificationMailbox::class)->flush();

        $notifications = new Notifications();
        $notifications->mount();
        $notifications->pullNotifications();

        return $notifications->notifications->filter(fn (Notification $notification): bool => $notification->getTitle() === $title)->count();
    };

    it('warns when no one is eligible after saving', function () use ($title): void {
        asSuperAdmin();

        $serviceRequestType = ServiceRequestType::factory()->create(['assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin]);
        $manager = User::factory()->create();
        $serviceRequestType->managerUsers()->attach($manager);

        Livewire::test(EditServiceRequestTypeAssignments::class, ['record' => $serviceRequestType->getRouteKey()])
            ->fillForm([
                'assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin->value,
                'excludedUsers' => [$manager->getKey()],
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified($title);

        expect($serviceRequestType->excludedUsers()->count())->toBe(1);
    });

    it('does not warn when someone is eligible after saving', function () use ($title): void {
        asSuperAdmin();

        $serviceRequestType = ServiceRequestType::factory()->create(['assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin]);
        $serviceRequestType->managerUsers()->attach(User::factory()->create());

        Livewire::test(EditServiceRequestTypeAssignments::class, ['record' => $serviceRequestType->getRouteKey()])
            ->fillForm(['assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin->value])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotNotified($title);
    });

    it('warns when switching to Round Robin with every manager excluded', function () use ($title): void {
        asSuperAdmin();

        $serviceRequestType = ServiceRequestType::factory()->create(['assignment_type' => ServiceRequestTypeAssignmentTypes::None]);
        $manager = User::factory()->create();
        $serviceRequestType->managerUsers()->attach($manager);
        $serviceRequestType->excludedUsers()->attach($manager);

        Livewire::test(EditServiceRequestTypeAssignments::class, ['record' => $serviceRequestType->getRouteKey()])
            ->fillForm(['assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin->value])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified($title);
    });

    it('does not warn after switching to None', function () use ($title): void {
        asSuperAdmin();

        $serviceRequestType = ServiceRequestType::factory()->create(['assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin]);

        Livewire::test(EditServiceRequestTypeAssignments::class, ['record' => $serviceRequestType->getRouteKey()])
            ->fillForm(['assignment_type' => ServiceRequestTypeAssignmentTypes::None->value])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotNotified($title);
    });

    it('warns once when saving with no change and an empty pool', function () use ($warningCount): void {
        asSuperAdmin();

        $serviceRequestType = ServiceRequestType::factory()->create(['assignment_type' => ServiceRequestTypeAssignmentTypes::RoundRobin]);

        Livewire::test(EditServiceRequestTypeAssignments::class, ['record' => $serviceRequestType->getRouteKey()])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($warningCount())->toBe(1);
    });
});
