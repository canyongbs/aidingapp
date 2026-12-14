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
use AidingApp\ServiceManagement\Models\Scopes\AuditedServiceRequestTypes;
use AidingApp\ServiceManagement\Models\Scopes\ManagedServiceRequestTypes;
use AidingApp\ServiceManagement\Models\ServiceRequestType;
use App\Filament\Imports\UserImporter;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Authenticatable;
use App\Models\Import as AppImport;
use App\Models\User;
use Filament\Actions\ImportAction;
use Filament\Actions\Imports\Models\Import;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Select;
use Filament\Support\Enums\VerticalAlignment;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\get;

use STS\FilamentImpersonate\Actions\Impersonate;
use STS\FilamentImpersonate\Facades\Impersonation;

use function Tests\asSuperAdmin;

it('renders impersonate button for non super admin users when user is super admin', function (): void {
    asSuperAdmin();

    $user = User::factory()->create();

    $component = Livewire::test(ListUsers::class);

    $component
        ->assertSuccessful()
        ->assertCountTableRecords(2)
        ->assertTableActionVisible(Impersonate::class, $user);
});

it('does not render impersonate button for super admin users when user is not super admin', function (): void {
    $superAdmin = User::factory()->create();
    asSuperAdmin($superAdmin);

    $user = User::factory()
        ->create()
        ->givePermissionTo('user.view-any', 'user.*.view');
    actingAs($user);

    $component = Livewire::test(ListUsers::class);

    $component
        ->assertSuccessful()
        ->assertCountTableRecords(1)
        ->assertCanSeeTableRecords([$user])
        ->assertCanNotSeeTableRecords([$superAdmin]);
});

it('does not render impersonate button for super admin users at all', function (): void {
    $superAdmin = User::factory()->create();
    asSuperAdmin($superAdmin);

    $user = User::factory()->create();
    asSuperAdmin($user);

    $component = Livewire::test(ListUsers::class);

    $component
        ->assertSuccessful()
        ->assertCountTableRecords(2)
        ->assertTableActionHidden(Impersonate::class, $superAdmin);
});

it('does not render impersonate button for super admin users even if user is also a Super Admin', function (): void {
    $superAdmin = User::factory()->create();
    asSuperAdmin($superAdmin);

    $user = User::factory()
        ->create();

    $user->assignRole(Authenticatable::SUPER_ADMIN_ROLE);

    actingAs($user);

    $component = Livewire::test(ListUsers::class);

    $component
        ->assertSuccessful()
        ->assertCountTableRecords(2)
        ->assertTableActionHidden(Impersonate::class, $superAdmin);
});

it('allows super admin user to impersonate', function (): void {
    $superAdmin = User::factory()->create();
    asSuperAdmin($superAdmin);

    $user = User::factory()->create();

    $component = Livewire::test(ListUsers::class);

    $component
        ->assertSuccessful()
        ->assertCountTableRecords(2)
        ->callTableAction(Impersonate::class, $user);

    expect(Impersonation::isImpersonating())->toBeTrue()
        ->and(auth()->id())->toBe($user->id);
});

it('allows a user to leave impersonate', function (): void {
    $first = User::factory()->create();
    asSuperAdmin($first);

    $second = User::factory()->create();

    Impersonation::enter($first, $second);

    expect(Impersonation::isImpersonating())->toBeTrue()
        ->and(auth()->id())->toBe($second->id);

    Impersonation::leave();

    expect(Impersonation::isImpersonating())->toBeFalse()
        ->and(auth()->id())->toBe($first->id);
});

it('can filter users by departments', function (): void {
    asSuperAdmin();

    $department1 = Department::factory()->create();
    $department2 = Department::factory()->create();

    $userWithoutDepartment = User::factory()->count(5)->create();

    $userWithDepartment1 = User::factory()
        ->count(5)
        ->for($department1)
        ->create();

    $userWithDepartment2 = User::factory()
        ->count(5)
        ->for($department2)
        ->create();

    Livewire::test(ListUsers::class)
        ->set('tableRecordsPerPage', 16)
        ->assertCanSeeTableRecords($userWithoutDepartment->merge($userWithDepartment1)->merge($userWithDepartment2))
        ->filterTable('department', [$department1->getKey()])
        ->assertCanSeeTableRecords($userWithDepartment1)
        ->assertCanNotSeeTableRecords($userWithoutDepartment->merge($userWithDepartment2))
        ->filterTable('department', [$department2->getKey()])
        ->assertCanSeeTableRecords($userWithDepartment2)
        ->assertCanNotSeeTableRecords($userWithoutDepartment->merge($userWithDepartment1))
        ->filterTable('department', [$department2->getKey(), $department1->getKey()])
        ->assertCanSeeTableRecords($userWithDepartment1->merge($userWithDepartment2))
        ->assertCanNotSeeTableRecords($userWithoutDepartment);
});

it('shows the import and export header actions to a user with the user.import permission', function (): void {
    $user = User::factory()
        ->create()
        ->givePermissionTo('user.view-any', 'user.*.view', 'user.import');
    actingAs($user);

    Livewire::test(ListUsers::class)
        ->assertActionVisible('import')
        ->assertActionVisible('export');
});

it('hides the import and export header actions from a user without the user.import permission', function (): void {
    $user = User::factory()
        ->create()
        ->givePermissionTo('user.view-any', 'user.*.view');
    actingAs($user);

    Livewire::test(ListUsers::class)
        ->assertActionHidden('import')
        ->assertActionHidden('export');
});

it('archives uploaded import bytes under the import id and serves them from the signed download route', function (): void {
    Storage::fake('s3');

    $user = User::factory()
        ->create()
        ->givePermissionTo('user.view-any', 'user.*.view', 'user.import', 'import_export.import');
    actingAs($user);

    $uploadedCsv = "First Name,Last Name,Email address,Job title\nJohn,Doe,john@example.com,Advisor\n";

    $uploads = ImportAction::fake();
    $import = null;

    Livewire::test(ListUsers::class)
        ->mountAction('import')
        ->fillForm([
            'file' => UploadedFile::fake()->createWithContent('users.csv', $uploadedCsv),
        ])
        ->fillForm([
            'columnMap' => [
                'first_name' => 'First Name',
                'last_name' => 'Last Name',
                'email' => 'Email address',
                'job_title' => 'Job title',
            ],
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    $uploads->assertDispatched(UserImporter::class, function (Import $submittedImport, array $columnMap, array $options) use (&$import, $user): bool {
        if (! $submittedImport instanceof AppImport) {
            return false;
        }

        if (! $submittedImport->user->is($user)) {
            return false;
        }

        $import = $submittedImport;

        return true;
    });

    assert($import instanceof AppImport);

    $storedPath = "imports/{$import->getKey()}.csv";

    Storage::disk('s3')->assertExists($storedPath);
    expect(Storage::disk('s3')->get($storedPath))->toBe($uploadedCsv);

    get(URL::signedRoute('imports.download', ['import' => $import]))
        ->assertSuccessful()
        ->assertDownload('users.csv');
});

it('only shows the bulk delete action to a user with the user.delete permission', function (): void {
    User::factory(15)->create();

    $user = User::factory()
        ->create()
        ->givePermissionTo('user.view-any', 'user.*.view');

    actingAs($user);

    Livewire::test(ListUsers::class)
        ->assertActionHidden(TestAction::make('delete')->table()->bulk());

    $user->givePermissionTo('user.*.delete');

    Livewire::test(ListUsers::class)
        ->assertActionVisible(TestAction::make('delete')->table()->bulk());
});

it('can assign groups to multiple users via the bulk action', function (): void {
    asSuperAdmin();

    $existingGroup = Group::factory()->create();
    $newGroup = Group::factory()->create();

    $users = User::factory()->count(3)->create();
    $users->first()->groups()->attach($existingGroup);

    Livewire::test(ListUsers::class)
        ->assertTableBulkActionExists('assign_groups')
        ->callTableBulkAction('assign_groups', $users, [
            'replace' => false,
            'groups' => [$newGroup->getKey()],
        ])
        ->assertHasNoTableBulkActionErrors();

    $users->each(function (User $user) use ($newGroup): void {
        assertDatabaseHas('group_user', [
            'user_id' => $user->getKey(),
            'group_id' => $newGroup->getKey(),
        ]);
    });

    assertDatabaseHas('group_user', [
        'user_id' => $users->first()->getKey(),
        'group_id' => $existingGroup->getKey(),
    ]);
});

it('replaces existing group assignments when replace is enabled on the bulk action', function (): void {
    asSuperAdmin();

    $existingGroup = Group::factory()->create();
    $newGroup = Group::factory()->create();

    $user = User::factory()->create();
    $user->groups()->attach($existingGroup);

    Livewire::test(ListUsers::class)
        ->callTableBulkAction('assign_groups', [$user], [
            'replace' => true,
            'groups' => [$newGroup->getKey()],
        ])
        ->assertHasNoTableBulkActionErrors();

    assertDatabaseMissing('group_user', [
        'user_id' => $user->getKey(),
        'group_id' => $existingGroup->getKey(),
    ]);

    assertDatabaseHas('group_user', [
        'user_id' => $user->getKey(),
        'group_id' => $newGroup->getKey(),
    ]);
});

it('only shows the bulk assign groups action to a user with the user.*.update permission', function (): void {
    User::factory(5)->create();

    $user = User::factory()
        ->create()
        ->givePermissionTo('user.view-any', 'user.*.view');

    actingAs($user);

    Livewire::test(ListUsers::class)
        ->assertActionHidden(TestAction::make('assign_groups')->table()->bulk());

    $user->givePermissionTo('user.*.update');

    Livewire::test(ListUsers::class)
        ->assertActionVisible(TestAction::make('assign_groups')->table()->bulk());
});

it('excludes archived groups from the bulk assign groups selection', function (): void {
    asSuperAdmin();

    $activeGroup = Group::factory()->create();
    $archivedGroup = Group::factory()->create(['archived_at' => now()]);

    $users = User::factory()->count(2)->create();

    $component = Livewire::test(ListUsers::class);

    $component->mountTableBulkAction('assign_groups', $users->modelKeys());

    $groupsSelect = $component->instance()->getMountedTableBulkActionForm()?->getComponent('groups');

    assert($groupsSelect instanceof Select);

    expect($groupsSelect->getOptions())->toHaveKey($activeGroup->getKey());
    expect($groupsSelect->getOptions())->not()->toHaveKey($archivedGroup->getKey());
});

it('can search users by name', function (): void {
    asSuperAdmin();

    $matchingUser = User::factory()->create(['first_name' => 'John', 'last_name' => 'Doe']);
    $nonMatchingUser = User::factory()->create(['first_name' => 'Jane', 'last_name' => 'Smith']);

    Livewire::test(ListUsers::class)
        ->searchTable('John Doe')
        ->assertCanSeeTableRecords([$matchingUser])
        ->assertCanNotSeeTableRecords([$nonMatchingUser]);
});

it('can search users by email', function (): void {
    asSuperAdmin();

    $matchingUser = User::factory()->create(['email' => 'searchable@example.com']);
    $nonMatchingUser = User::factory()->create(['email' => 'other@example.com']);

    Livewire::test(ListUsers::class)
        ->searchTable('searchable@example.com')
        ->assertCanSeeTableRecords([$matchingUser])
        ->assertCanNotSeeTableRecords([$nonMatchingUser]);
});

describe('name column', function (): void {
    it('shows the Online presence label in the tooltip and aria-label for an active user', function (): void {
        asSuperAdmin();

        $user = User::factory()->create(['last_activity_at' => now()]);

        $component = Livewire::test(ListUsers::class)
            ->assertTableColumnHasExtraAttributes('full_name', [
                'aria-label' => "{$user->full_name} (Presence: Online)",
            ], $user);

        $column = $component->instance()->getTable()->getColumn('full_name');
        $column->record($user);

        expect($column->getTooltip())->toBe('Presence: Online');
    });

    it('shows the copy email tooltip and message on the email description', function (): void {
        asSuperAdmin();

        $user = User::factory()->create();

        $column = Livewire::test(ListUsers::class)->instance()->getTable()->getColumn('full_name');
        assert($column instanceof TextColumn);
        $column->record($user);

        $description = $column->getDescriptionBelow();
        assert($description instanceof View);

        expect($description->getData())->toMatchArray([
            'text' => $user->email,
            'tooltip' => 'Copy Email Address',
            'copyMessage' => 'Email address copied to clipboard',
        ]);
    });
});

describe('service details column', function (): void {
    it('shows the job title as the state when it is set', function (): void {
        asSuperAdmin();

        $user = User::factory()->create(['job_title' => 'Software Engineer']);

        Livewire::test(ListUsers::class)
            ->assertTableColumnStateSet('job_title', 'Software Engineer', $user)
            ->assertTableColumnFormattedStateSet('job_title', 'Software Engineer', $user)
            ->assertTableColumnHasDescription('job_title', null, $user);
    });

    it('shows the placeholder and does not center the column when the job title and service areas are both blank', function (): void {
        asSuperAdmin();

        $user = User::factory()->create(['job_title' => null]);

        Livewire::test(ListUsers::class)
            ->assertTableColumnStateSet('job_title', null, $user)
            ->assertTableColumnHasDescription('job_title', null, $user);

        $column = Livewire::test(ListUsers::class)->instance()->getTable()->getColumn('job_title');
        $column->record($user);

        expect($column->getPlaceholder())->toBe('—')
            ->and($column->getVerticalAlignment())->toBeNull();
    });

    it('renders the service details badge and centers the column when the job title is blank but service areas exist', function (): void {
        asSuperAdmin();

        $user = User::factory()->create(['job_title' => null]);

        $managedType = ServiceRequestType::factory()->create();
        $managedType->managerUsers()->attach($user);

        $column = Livewire::test(ListUsers::class)->instance()->getTable()->getColumn('job_title');
        assert($column instanceof TextColumn);
        $column->record($user);

        expect($column->formatState($column->getState()))->toBe('')
            ->and($column->getVerticalAlignment())->toBe(VerticalAlignment::Center);

        $description = $column->getDescriptionBelow();
        assert($description instanceof View);

        expect($description)->not()->toBeNull()
            ->and($description->getData()['label'])->toBe('1 Service Area');
    });

    it('renders the service details tooltip as HTML listing manager and auditor service areas', function (): void {
        asSuperAdmin();

        $user = User::factory()->create(['job_title' => null]);

        $managedType = ServiceRequestType::factory()->create(['name' => 'Manager <script>alert("xss")</script> & "Sons"']);
        $managedType->managerUsers()->attach($user);

        $auditedType = ServiceRequestType::factory()->create(['name' => 'Auditor <b>Team</b> & "Co"']);
        $auditedType->auditorUsers()->attach($user);

        $column = Livewire::test(ListUsers::class)->instance()->getTable()->getColumn('job_title');
        assert($column instanceof TextColumn);
        $column->record($user);

        $description = $column->getDescriptionBelow();
        assert($description instanceof View);

        $tooltip = $description->getData()['tooltip'];

        expect($tooltip)->toBeInstanceOf(Htmlable::class)
            ->and($tooltip->toHtml())->toBe('Manager (Agent): ' . e($managedType->name) . '<br />Auditor: ' . e($auditedType->name))
            ->and($tooltip->toHtml())->not()->toContain('<script>')
            ->and($tooltip->toHtml())->not()->toContain('<b>');
    });

    it('matches scoped service areas from direct, department, and group assignments without double counting', function (): void {
        asSuperAdmin();

        $department = Department::factory()->create();
        $group = Group::factory()->create();
        $user = User::factory()->for($department)->create(['job_title' => null]);
        $user->groups()->attach($group);

        $directType = ServiceRequestType::factory()->create(['name' => 'Direct']);
        $directType->managerUsers()->attach($user);

        $departmentType = ServiceRequestType::factory()->create(['name' => 'Department']);
        $departmentType->managerDepartments()->attach($department);

        $groupType = ServiceRequestType::factory()->create(['name' => 'Group']);
        $groupType->auditorGroups()->attach($group);

        $sharedType = ServiceRequestType::factory()->create(['name' => 'Shared']);
        $sharedType->managerGroups()->attach($group);
        $sharedType->auditorUsers()->attach($user);

        $managedNames = ServiceRequestType::query()
            ->tap(new ManagedServiceRequestTypes($user))
            ->pluck('name')
            ->sort()
            ->values()
            ->all();
        $auditedNames = ServiceRequestType::query()
            ->tap(new AuditedServiceRequestTypes($user))
            ->pluck('name')
            ->sort()
            ->values()
            ->all();

        expect($managedNames)->toBe(['Department', 'Direct', 'Shared'])
            ->and($auditedNames)->toBe(['Group', 'Shared']);

        $column = Livewire::test(ListUsers::class)->instance()->getTable()->getColumn('job_title');
        assert($column instanceof TextColumn);
        $column->record($user);

        $description = $column->getDescriptionBelow();
        assert($description instanceof View);

        expect($description->getData()['label'])->toBe('4 Service Areas')
            ->and($description->getData()['tooltip']->toHtml())->toBe('Manager (Agent): Direct, Department, Shared<br />Auditor: Shared, Group');
    });
});

describe('associations column', function (): void {
    it('shows the building icon only when the user has a department', function (): void {
        asSuperAdmin();

        $department = Department::factory()->create();
        $userWithDepartment = User::factory()->for($department)->create();
        $userWithoutDepartment = User::factory()->create(['department_id' => null]);

        $column = Livewire::test(ListUsers::class)->instance()->getTable()->getColumn('department.name');
        assert($column instanceof TextColumn);

        $column->record($userWithDepartment);
        expect($column->getIcon($column->getState()))->toBe('heroicon-o-building-office-2');

        $column->record($userWithoutDepartment);
        expect($column->getIcon($column->getState()))->toBeNull();
    });

    it('centers the column and shows the department tooltip when only the department is populated', function (): void {
        asSuperAdmin();

        $department = Department::factory()->create();
        $user = User::factory()->for($department)->create();

        $column = Livewire::test(ListUsers::class)->instance()->getTable()->getColumn('department.name');
        $column->record($user);

        expect($column->getVerticalAlignment())->toBe(VerticalAlignment::Center)
            ->and($column->getTooltip())->toBe("Department: {$department->name}");
    });

    it('renders the groups badge and centers the column when there is no department but groups exist', function (): void {
        asSuperAdmin();

        $group = Group::factory()->create(['name' => 'VIP']);
        $user = User::factory()->create(['department_id' => null]);
        $user->groups()->attach($group);

        $column = Livewire::test(ListUsers::class)->instance()->getTable()->getColumn('department.name');
        assert($column instanceof TextColumn);
        $column->record($user);

        expect($column->formatState($column->getState()))->toBe('')
            ->and($column->getVerticalAlignment())->toBe(VerticalAlignment::Center)
            ->and($column->getIcon($column->getState()))->toBeNull();

        $description = $column->getDescriptionBelow();
        assert($description instanceof View);

        expect($description)->not()->toBeNull()
            ->and($description->getData()['label'])->toBe('VIP');
    });

    it('does not center the column when both the department and groups are populated', function (): void {
        asSuperAdmin();

        $department = Department::factory()->create();
        $group = Group::factory()->create();
        $user = User::factory()->for($department)->create();
        $user->groups()->attach($group);

        $column = Livewire::test(ListUsers::class)->instance()->getTable()->getColumn('department.name');
        $column->record($user);

        expect($column->getVerticalAlignment())->toBeNull();
    });
});

describe('last login column', function (): void {
    it('shows Never as the placeholder when the user has never logged in', function (): void {
        asSuperAdmin();

        $user = User::factory()->create(['last_logged_in_at' => null]);

        Livewire::test(ListUsers::class)
            ->assertTableColumnStateSet('last_logged_in_at', null, $user);

        $column = Livewire::test(ListUsers::class)->instance()->getTable()->getColumn('last_logged_in_at');
        $column->record($user);

        expect($column->getPlaceholder())->toBe('Never');
    });

    it('shows the last login date and time in the display timezone', function (): void {
        asSuperAdmin();

        $user = User::factory()->create(['last_logged_in_at' => now()]);

        $column = Livewire::test(ListUsers::class)->instance()->getTable()->getColumn('last_logged_in_at');
        assert($column instanceof TextColumn);
        $column->record($user);

        $loggedInAt = $user->last_logged_in_at->clone()->timezone($column->getTimezone());

        $formattedState = (string) $column->formatState($column->getState());

        expect($column->isDateTime())->toBeTrue()
            ->and($formattedState)->toContain($loggedInAt->format('M j, Y'))
            ->and($formattedState)->toContain($loggedInAt->format('g:i a'));
    });
});

describe('hidden column search', function (): void {
    it('can search users by preferred name', function (): void {
        asSuperAdmin();

        $matchingUser = User::factory()->create(['preferred_name' => 'Qwertzuiop']);
        $nonMatchingUser = User::factory()->create(['preferred_name' => 'Zxcvbnmasd']);

        Livewire::test(ListUsers::class)
            ->searchTable('Qwertzuiop')
            ->assertCanSeeTableRecords([$matchingUser])
            ->assertCanNotSeeTableRecords([$nonMatchingUser]);
    });

    it('can search users by work extension', function (): void {
        asSuperAdmin();

        $matchingUser = User::factory()->create(['work_extension' => 12345]);
        $nonMatchingUser = User::factory()->create(['work_extension' => 98765]);

        Livewire::test(ListUsers::class)
            ->searchTable('12345')
            ->assertCanSeeTableRecords([$matchingUser])
            ->assertCanNotSeeTableRecords([$nonMatchingUser]);
    });
});
