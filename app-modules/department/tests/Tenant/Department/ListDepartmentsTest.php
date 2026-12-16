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

use AidingApp\Department\Filament\Resources\Departments\DepartmentResource;
use AidingApp\Department\Filament\Resources\Departments\Pages\ListDepartments;
use AidingApp\Department\Models\Department;
use AidingApp\ServiceManagement\Models\Advisory;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\Notification;
use Filament\Notifications\NotificationMailbox;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertModelExists;
use function Pest\Laravel\assertModelMissing;

// Permission Tests

test('ListDepartments is gated with proper access control', function (): void {
    $user = User::factory()->create();

    actingAs($user)
        ->get(
            DepartmentResource::getUrl('index')
        )->assertForbidden();

    $user->givePermissionTo('department.view-any');

    actingAs($user)
        ->get(
            DepartmentResource::getUrl('index')
        )->assertSuccessful();
});

it('only shows the bulk delete action to a user with the department.delete permission', function (): void {
    Department::factory(15)->create();

    $user = User::factory()
        ->create()
        ->givePermissionTo('department.view-any', 'department.*.view');

    actingAs($user);

    Livewire::test(ListDepartments::class)
        ->assertActionHidden(TestAction::make('delete')->table()->bulk());

    $user->givePermissionTo('department.*.delete');

    Livewire::test(ListDepartments::class)
        ->assertActionVisible(TestAction::make('delete')->table()->bulk());
});

it('hides the row delete action for an in-use department', function (): void {
    $actingUser = User::factory()->create();
    $actingUser->givePermissionTo(['department.view-any', 'department.*.delete']);
    actingAs($actingUser);

    $department = Department::factory()->create();
    User::factory()->create(['department_id' => $department->getKey()]);

    Livewire::test(ListDepartments::class)
        ->assertActionHidden(TestAction::make('delete')->table($department));

    assertModelExists($department);
});

it('bulk delete skips in-use departments and deletes allowed ones', function (): void {
    $actingUser = User::factory()->create();
    $actingUser->givePermissionTo(['department.view-any', 'department.*.delete']);
    actingAs($actingUser);

    $deletableDepartment = Department::factory()->create();
    $departmentAssignedToUser = Department::factory()->create();
    $departmentAssignedToAdvisory = Department::factory()->create();

    User::factory()->create(['department_id' => $departmentAssignedToUser->getKey()]);
    Advisory::factory()->create(['assigned_department_id' => $departmentAssignedToAdvisory->getKey()]);

    Livewire::test(ListDepartments::class)
        ->selectTableRecords([
            $deletableDepartment->getKey(),
            $departmentAssignedToUser->getKey(),
            $departmentAssignedToAdvisory->getKey(),
        ])
        ->callAction(TestAction::make('delete')->table()->bulk());

    app(NotificationMailbox::class)->flush();

    $notifications = new Notifications();
    $notifications->mount();
    $notifications->pullNotificationsFromSession();

    expect($notifications->notifications->map(fn (Notification $notification): string => (string) $notification->getBody())->all())
        ->toContain('<p>2 of the selected departments cannot be deleted because they are associated with users or advisories.</p>');

    assertModelMissing($deletableDepartment);
    assertModelExists($departmentAssignedToUser);
    assertModelExists($departmentAssignedToAdvisory);
});
