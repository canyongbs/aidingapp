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

use AidingApp\Authorization\Models\Role;
use AidingApp\Department\Models\Department;
use AidingApp\Group\Models\Group;
use App\Models\Authenticatable;
use App\Models\SystemUser;
use App\Models\User;
use App\Notifications\SetPasswordNotification;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\postJson;
use function Tests\actingAsApiUser;

beforeEach(function (): void {
    Queue::fake();
});

it('is gated with proper access control', function (): void {
    $payload = [
        'first_name' => 'Test',
        'last_name' => 'User',
        'email' => 'test@example.com',
        'is_external' => false,
    ];

    postJson(route('api.v1.users.store', absolute: false), $payload)
        ->assertUnauthorized();

    $user = SystemUser::factory()->create();
    actingAsApiUser($user);
    postJson(route('api.v1.users.store', absolute: false), $payload)
        ->assertForbidden();

    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.create');
    actingAsApiUser($user);
    postJson(route('api.v1.users.store', absolute: false), $payload)
        ->assertCreated();
});

it('creates a user and returns a 201 response with required fields', function (): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.create');
    actingAsApiUser($user);

    $payload = [
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'email' => 'jane.doe@example.com',
        'is_external' => false,
    ];

    $response = postJson(route('api.v1.users.store', absolute: false), $payload);

    $response->assertCreated();
    $response->assertJsonStructure(['data' => ['id', 'name', 'email', 'roles', 'department', 'permissions']]);

    expect($response['data']['name'])->toBe('Jane Doe');
    expect($response['data']['email'])->toBe('jane.doe@example.com');
    expect($response['data']['department'])->toBeNull();
    expect($response['data']['roles'])->toBeEmpty();
    expect(User::where('email', 'jane.doe@example.com')->exists())->toBeTrue();
});

it('creates a user with all optional fields', function (): void {
    $department = Department::factory()->create(['name' => 'Engineering']);
    $role = Role::factory()->create(['name' => 'custom-role', 'guard_name' => 'web']);

    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.create');
    actingAsApiUser($user);

    $response = postJson(route('api.v1.users.store', absolute: false), [
        'first_name' => 'Full',
        'last_name' => 'User',
        'email' => 'full@example.com',
        'is_external' => false,
        'job_title' => 'Engineer',
        'phone_number' => '555-1234',
        'work_number' => '555-5678',
        'work_extension' => 101,
        'mobile' => '555-9999',
        'department' => 'Engineering',
        'roles' => ['custom-role'],
    ]);

    $response->assertCreated();

    $created = User::where('email', 'full@example.com')->firstOrFail();

    expect($created->job_title)->toBe('Engineer');
    expect($created->phone_number)->toBe('555-1234');
    expect($created->work_number)->toBe('555-5678');
    expect($created->work_extension)->toBe(101);
    expect($created->mobile)->toBe('555-9999');
    expect($created->department_id)->toBe($department->id);
    expect($created->hasRole($role))->toBeTrue();
});

it('creates a user with all newly added demographic and address fields', function (): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.create');
    actingAsApiUser($user);

    $payload = [
        'first_name' => 'Demographic',
        'last_name' => 'Fields',
        'email' => 'demographic.fields@example.com',
        'is_external' => false,
        'preferred_name' => 'Demo',
        'employee_id' => 'EMP-1001',
        'student_id' => 'STU-1001',
        'school' => 'College of Engineering',
        'academic_department' => 'Computer Science',
        'program' => 'Bachelor of Science',
        'address' => '123 Main St',
        'address_2' => 'Suite 100',
        'city' => 'Springfield',
        'state' => 'IL',
        'postal_code' => '62701',
        'country' => 'United States',
    ];

    $response = postJson(route('api.v1.users.store', absolute: false), $payload);

    $response->assertCreated();
    $response->assertJsonStructure(['data' => [
        'id',
        'name',
        'first_name',
        'last_name',
        'preferred_name',
        'employee_id',
        'student_id',
        'school',
        'academic_department',
        'program',
        'address',
        'address_2',
        'city',
        'state',
        'postal_code',
        'country',
        'email',
        'roles',
        'department',
        'permissions',
    ]]);

    foreach (Arr::except($payload, ['email', 'is_external']) as $key => $value) {
        expect($response['data'][$key])->toBe($value);
    }

    $created = User::where('email', 'demographic.fields@example.com')->firstOrFail();

    expect($created->preferred_name)->toBe('Demo');
    expect($created->employee_id)->toBe('EMP-1001');
    expect($created->student_id)->toBe('STU-1001');
    expect($created->school)->toBe('College of Engineering');
    expect($created->academic_department)->toBe('Computer Science');
    expect($created->program)->toBe('Bachelor of Science');
    expect($created->address)->toBe('123 Main St');
    expect($created->address_2)->toBe('Suite 100');
    expect($created->city)->toBe('Springfield');
    expect($created->state)->toBe('IL');
    expect($created->postal_code)->toBe('62701');
    expect($created->country)->toBe('United States');
});

it('sends SetPasswordNotification only to non-external users', function (bool $isExternal, bool $shouldSend): void {
    Notification::fake();

    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.create');
    actingAsApiUser($user);

    postJson(route('api.v1.users.store', absolute: false), [
        'first_name' => 'Test',
        'last_name' => 'User',
        'email' => 'notifytest@example.com',
        'is_external' => $isExternal,
    ])->assertCreated();

    $created = User::where('email', 'notifytest@example.com')->firstOrFail();

    if ($shouldSend) {
        Notification::assertSentTo($created, SetPasswordNotification::class);
    } else {
        Notification::assertNotSentTo($created, SetPasswordNotification::class);
    }
})->with([
    'internal user receives notification' => [false, true],
    'external user does not receive notification' => [true, false],
]);

it('resolves department case-insensitively', function (string $departmentName, string $input): void {
    $department = Department::factory()->create(['name' => $departmentName]);

    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.create');
    actingAsApiUser($user);

    $response = postJson(route('api.v1.users.store', absolute: false), [
        'first_name' => 'HR',
        'last_name' => 'User',
        'email' => 'hr@example.com',
        'is_external' => false,
        'department' => $input,
    ]);

    $response->assertCreated();
    expect($response['data']['department']['id'])->toBe($department->id);
})->with([
    'ASCII' => ['Human Resources', 'human resources'],
    'multibyte uppercase' => ["\u{00E9}ducation", "\u{00C9}DUCATION"],
]);

it('resolves department case-insensitively for multibyte characters', function (string $departmentName, string $input): void {
    $department = Department::factory()->create(['name' => $departmentName]);

    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.create');
    actingAsApiUser($user);

    $response = postJson(route('api.v1.users.store', absolute: false), [
        'first_name' => 'Team',
        'last_name' => 'User',
        'email' => 'team@example.com',
        'is_external' => false,
        'department' => $input,
    ]);

    $response->assertCreated();
    expect($response['data']['department']['id'])->toBe($department->id);
})->with([
    'ASCII' => ['Human Resources', 'human resources'],
    'multibyte uppercase' => ["\u{00E9}ducation", "\u{00C9}DUCATION"],
]);

it('does not resolve department by partial name', function (): void {
    Department::factory()->create(['name' => 'Accounting']);

    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.create');
    actingAsApiUser($user);

    postJson(route('api.v1.users.store', absolute: false), [
        'first_name' => 'Partial',
        'last_name' => 'Department',
        'email' => 'partial.department@example.com',
        'is_external' => false,
        'department' => 'Acc',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['department']);
});

it('resolves role names case-insensitively', function (string $roleName, string $input): void {
    $role = Role::factory()->create(['name' => $roleName, 'guard_name' => 'web']);

    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.create');
    actingAsApiUser($user);

    $response = postJson(route('api.v1.users.store', absolute: false), [
        'first_name' => 'Agent',
        'last_name' => 'User',
        'email' => 'agent@example.com',
        'is_external' => false,
        'roles' => [$input],
    ]);

    $response->assertCreated();

    $created = User::where('email', 'agent@example.com')->firstOrFail();
    expect($created->hasRole($role))->toBeTrue();
})->with([
    'ASCII' => ['Support Agent', 'support agent'],
    'multibyte uppercase' => ["\u{00E9}quipe Support", "\u{00C9}QUIPE SUPPORT"],
]);

it('creates a user with groups', function (): void {
    $group = Group::factory()->create(['name' => 'Advising Team']);

    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.create');
    actingAsApiUser($user);

    $response = postJson(route('api.v1.users.store', absolute: false), [
        'first_name' => 'Grouped',
        'last_name' => 'User',
        'email' => 'grouped@example.com',
        'is_external' => false,
        'groups' => ['Advising Team'],
    ]);

    $response->assertCreated();
    expect($response['data']['groups'])->toBe([
        ['id' => $group->id, 'name' => $group->name],
    ]);

    $created = User::where('email', 'grouped@example.com')->firstOrFail();
    expect($created->groups()->pluck('groups.id')->all())->toBe([$group->id]);
});

it('resolves group names case-insensitively', function (string $groupName, string $input): void {
    $group = Group::factory()->create(['name' => $groupName]);

    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.create');
    actingAsApiUser($user);

    $response = postJson(route('api.v1.users.store', absolute: false), [
        'first_name' => 'Agent',
        'last_name' => 'User',
        'email' => 'groupagent@example.com',
        'is_external' => false,
        'groups' => [$input],
    ]);

    $response->assertCreated();

    $created = User::where('email', 'groupagent@example.com')->firstOrFail();
    expect($created->groups()->pluck('groups.id')->all())->toBe([$group->id]);
})->with([
    'ASCII' => ['Support Agents', 'support agents'],
    'multibyte uppercase' => ["\u{00E9}quipe Support", "\u{00C9}QUIPE SUPPORT"],
]);

it('returns 422 when a group name does not exist', function (): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.create');
    actingAsApiUser($user);

    postJson(route('api.v1.users.store', absolute: false), [
        'first_name' => 'Bad',
        'last_name' => 'Group User',
        'email' => 'badgroup@example.com',
        'is_external' => false,
        'groups' => ['nonexistent-group'],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['groups.0']);

    expect(User::where('email', 'badgroup@example.com')->exists())->toBeFalse();
});

it('treats an archived group as not found', function (): void {
    Group::factory()->archived()->create(['name' => 'Archived Team']);

    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.create');
    actingAsApiUser($user);

    postJson(route('api.v1.users.store', absolute: false), [
        'first_name' => 'Archived',
        'last_name' => 'Group User',
        'email' => 'archivedgroup@example.com',
        'is_external' => false,
        'groups' => ['Archived Team'],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['groups.0']);

    expect(User::where('email', 'archivedgroup@example.com')->exists())->toBeFalse();
});

it('rejects a non-array groups payload instead of erroring', function (): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.create');
    actingAsApiUser($user);

    postJson(route('api.v1.users.store', absolute: false), [
        'first_name' => 'Bad',
        'last_name' => 'Groups Type',
        'email' => 'badgroupstype@example.com',
        'is_external' => false,
        'groups' => 'Support',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['groups']);

    expect(User::where('email', 'badgroupstype@example.com')->exists())->toBeFalse();
});

it('rejects more than the allowed number of groups', function (): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.create');
    actingAsApiUser($user);

    postJson(route('api.v1.users.store', absolute: false), [
        'first_name' => 'Too',
        'last_name' => 'Many Groups',
        'email' => 'toomanygroups@example.com',
        'is_external' => false,
        'groups' => array_map(fn (int $index): string => "group-{$index}", range(1, 101)),
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['groups']);

    expect(User::where('email', 'toomanygroups@example.com')->exists())->toBeFalse();
});

it('rejects a duplicate email address', function (): void {
    User::factory()->create(['email' => 'taken@example.com']);

    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.create');
    actingAsApiUser($user);

    postJson(route('api.v1.users.store', absolute: false), [
        'first_name' => 'Dup',
        'last_name' => 'Licate',
        'email' => 'taken@example.com',
        'is_external' => false,
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);
});

it('rejects the email of a soft-deleted user', function (): void {
    $deleted = User::factory()->create(['email' => 'archived@example.com']);
    $deleted->delete();

    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.create');
    actingAsApiUser($user);

    postJson(route('api.v1.users.store', absolute: false), [
        'first_name' => 'Archived',
        'last_name' => 'Duplicate',
        'email' => 'archived@example.com',
        'is_external' => false,
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);
});

it('returns 422 when department name does not exist', function (): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.create');
    actingAsApiUser($user);

    postJson(route('api.v1.users.store', absolute: false), [
        'first_name' => 'No',
        'last_name' => 'Dept User',
        'email' => 'nodept@example.com',
        'is_external' => false,
        'department' => 'Nonexistent Department',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['department']);
});

it('returns 422 when a role name does not exist', function (): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.create');
    actingAsApiUser($user);

    postJson(route('api.v1.users.store', absolute: false), [
        'first_name' => 'Bad',
        'last_name' => 'Role User',
        'email' => 'badrole@example.com',
        'is_external' => false,
        'roles' => ['nonexistent-role'],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['roles.0']);
});

it('reports only the missing role when a multibyte role also resolves', function (): void {
    Role::factory()->create(['name' => "\u{00E9}quipe Support", 'guard_name' => 'web']);

    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.create');
    Sanctum::actingAs($user, ['api']);

    postJson(route('api.v1.users.store', absolute: false), [
        'first_name' => 'Mixed',
        'last_name' => 'Roles',
        'email' => 'mixedroles@example.com',
        'is_external' => false,
        'roles' => ["\u{00C9}QUIPE SUPPORT", 'nonexistent-role'],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['roles.1'])
        ->assertJsonMissingValidationErrors(['roles.0']);
});

it('rejects admin roles', function (string $roleToCreate, string $roleNameToSend): void {
    Role::firstOrCreate(['name' => $roleToCreate, 'guard_name' => 'web']);

    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.create');
    actingAsApiUser($user);

    postJson(route('api.v1.users.store', absolute: false), [
        'first_name' => 'Admin',
        'last_name' => 'Attempt',
        'email' => 'adminattempt@example.com',
        'is_external' => false,
        'roles' => [$roleNameToSend],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['roles.0']);
})->with([
    'SaaS Global Admin' => [Authenticatable::SUPER_ADMIN_ROLE, Authenticatable::SUPER_ADMIN_ROLE],
    'Partner Admin' => [Authenticatable::PARTNER_ADMIN_ROLE, Authenticatable::PARTNER_ADMIN_ROLE],
    'AI Admin' => [Authenticatable::AI_ADMIN_ROLE, Authenticatable::AI_ADMIN_ROLE],
    'SaaS Global Admin (lowercase)' => [Authenticatable::SUPER_ADMIN_ROLE, 'saas global admin'],
]);

it('requires first_name, last_name, email, and is_external fields', function (): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.create');
    actingAsApiUser($user);

    postJson(route('api.v1.users.store', absolute: false), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['first_name', 'last_name', 'email', 'is_external']);
});

it('rejects an invalid email format', function (): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.create');
    actingAsApiUser($user);

    postJson(route('api.v1.users.store', absolute: false), [
        'first_name' => 'Bad',
        'last_name' => 'Email',
        'email' => 'not-an-email',
        'is_external' => false,
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);
});

it('does not set a password on the created user', function (): void {
    $user = SystemUser::factory()->create();
    $user->givePermissionTo('user.create');
    actingAsApiUser($user);

    postJson(route('api.v1.users.store', absolute: false), [
        'first_name' => 'No Password',
        'last_name' => 'User',
        'email' => 'nopassword@example.com',
        'is_external' => false,
    ])->assertCreated();

    $created = User::where('email', 'nopassword@example.com')->firstOrFail();

    expect($created->password)->toBeNull();
});
