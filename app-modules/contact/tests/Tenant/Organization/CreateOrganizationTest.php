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

use AidingApp\Contact\Filament\Resources\OrganizationResource;
use AidingApp\Contact\Filament\Resources\OrganizationResource\Pages\CreateOrganization;
use AidingApp\Contact\Models\Contact;
use AidingApp\Contact\Models\Organization;
use AidingApp\Contact\Support\OrganizationDomainsLock;
use AidingApp\Contact\Tests\Tenant\Organization\RequestFactories\CreateOrganizationRequestFactory;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\mock;

test('Create Organization is gated with proper access control', function (): void {
    $user = User::factory()->create();

    actingAs($user)
        ->get(
            OrganizationResource::getUrl('create')
        )->assertForbidden();

    Livewire::test(CreateOrganization::class)
        ->assertForbidden();

    $user->givePermissionTo('organization.view-any');
    $user->givePermissionTo('organization.create');

    actingAs($user)
        ->get(
            OrganizationResource::getUrl('create')
        )->assertSuccessful();
});

test('validating that domain is required', function (): void {
    $undoRepeaterFake = Repeater::fake();

    $user = User::factory()->create();

    $user->givePermissionTo('organization.view-any');
    $user->givePermissionTo('organization.create');

    $request = collect(CreateOrganizationRequestFactory::new()->state([
        'domains' => [
            ['domain' => null],
        ]])->create());

    actingAs($user);

    Livewire::test(CreateOrganization::class)
        ->fillForm($request->toArray())
        ->call('create')
        ->assertHasFormErrors([
            'domains.0.domain' => 'required',
        ]);

    $undoRepeaterFake();
});

test('validating that distinct domain is allowed', function (): void {
    $undoRepeaterFake = Repeater::fake();

    $user = User::factory()->create();

    $user->givePermissionTo('organization.view-any');
    $user->givePermissionTo('organization.create');

    $request = collect(CreateOrganizationRequestFactory::new()->state([
        'domains' => [
            ['domain' => 'google.com'],
            ['domain' => 'google.com'],
        ]])->create());

    actingAs($user);

    Livewire::test(CreateOrganization::class)
        ->fillForm($request->toArray())
        ->call('create')
        ->assertHasFormErrors([
            'domains.0.domain',
        ]);

    $undoRepeaterFake();
});

it('asks to confirm moving domains held by other organizations and saves nothing until confirmed', function (): void {
    $undoRepeaterFake = Repeater::fake();

    $user = User::factory()->create();
    $user->givePermissionTo('organization.view-any');
    $user->givePermissionTo('organization.create');

    $archivedHolder = Organization::factory()->archived()->create(['name' => 'Archived College', 'domains' => [['domain' => 'archived.edu']]]);
    $activeHolder = Organization::factory()->create(['name' => 'Active College', 'domains' => [['domain' => 'Active.edu'], ['domain' => 'kept.edu']]]);

    $request = collect(CreateOrganizationRequestFactory::new()->state([
        'name' => 'New College',
        'domains' => [['domain' => 'archived.edu'], ['domain' => 'www.active.edu']],
    ])->create());

    actingAs($user);

    Livewire::test(CreateOrganization::class)
        ->fillForm($request->toArray())
        ->call('create')
        ->assertActionMounted(TestAction::make('confirmDomainTransfer')->arguments(['conflicts' => [
            ['domain' => 'Active.edu', 'organization_id' => $activeHolder->getKey(), 'organization_name' => 'Active College', 'is_archived' => false],
            ['domain' => 'archived.edu', 'organization_id' => $archivedHolder->getKey(), 'organization_name' => 'Archived College', 'is_archived' => true],
        ]]))
        ->assertMountedActionModalSee([
            'Reassign Domains?',
            'The following domains are already assigned to other organizations:',
            'Archived College',
            '(Archived)',
            'Reassign and Save',
        ])
        ->assertMountedActionModalSeeHtml('<strong>New College.</strong>');

    assertDatabaseMissing(Organization::class, ['name' => 'New College']);

    expect($archivedHolder->refresh()->domains)->toBe([['domain' => 'archived.edu']])
        ->and($activeHolder->refresh()->domains)->toBe([['domain' => 'Active.edu'], ['domain' => 'kept.edu']]);

    $undoRepeaterFake();
});

it('uses the singular wording when one domain is held by another organization', function (): void {
    $undoRepeaterFake = Repeater::fake();

    $user = User::factory()->create();
    $user->givePermissionTo('organization.view-any');
    $user->givePermissionTo('organization.create');

    Organization::factory()->create(['domains' => [['domain' => 'shared.edu']]]);

    $request = collect(CreateOrganizationRequestFactory::new()->state(['domains' => [['domain' => 'shared.edu']]])->create());

    actingAs($user);

    Livewire::test(CreateOrganization::class)
        ->fillForm($request->toArray())
        ->call('create')
        ->assertActionMounted('confirmDomainTransfer')
        ->assertMountedActionModalSee(['Reassign Domain?', 'This domain is already assigned to another organization:']);

    $undoRepeaterFake();
});

it('moves the domains and creates the organization once the move is confirmed', function (): void {
    $undoRepeaterFake = Repeater::fake();

    $user = User::factory()->create();
    $user->givePermissionTo('organization.view-any');
    $user->givePermissionTo('organization.create');

    $holder = Organization::factory()->archived()->create(['domains' => [['domain' => 'shared.edu']]]);

    $request = collect(CreateOrganizationRequestFactory::new()->state(['name' => 'New College'])->create())
        ->put('domains', [['domain' => 'shared.edu']]);

    actingAs($user);

    $component = Livewire::test(CreateOrganization::class)
        ->fillForm($request->toArray())
        ->call('create');

    assertDatabaseMissing(Organization::class, ['name' => 'New College']);

    $component
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertRedirect();

    expect(Organization::query()->where('name', 'New College')->firstOrFail()->domains)->toBe([['domain' => 'shared.edu']])
        ->and($holder->refresh()->domains)->toBeNull();

    $undoRepeaterFake();
});

it('keeps the create another choice when the move is confirmed', function (): void {
    $undoRepeaterFake = Repeater::fake();

    $user = User::factory()->create();
    $user->givePermissionTo('organization.view-any');
    $user->givePermissionTo('organization.create');

    $holder = Organization::factory()->create(['domains' => [['domain' => 'shared.edu']]]);

    $request = collect(CreateOrganizationRequestFactory::new()->state(['name' => 'New College'])->create())
        ->put('domains', [['domain' => 'shared.edu']]);

    actingAs($user);

    $component = Livewire::test(CreateOrganization::class)
        ->fillForm($request->toArray())
        ->call('create', true)
        ->assertActionMounted('confirmDomainTransfer');

    assertDatabaseMissing(Organization::class, ['name' => 'New College']);

    $component
        ->callMountedAction()
        ->assertNoRedirect()
        ->assertSchemaStateSet(['name' => null]);

    assertDatabaseHas(Organization::class, ['name' => 'New College']);

    expect($holder->refresh()->domains)->toBeNull();

    $undoRepeaterFake();
});

it('still asks to confirm when the confirmation flag is set without a confirmed dialog', function (): void {
    $undoRepeaterFake = Repeater::fake();

    $user = User::factory()->create();
    $user->givePermissionTo('organization.view-any');
    $user->givePermissionTo('organization.create');

    $holder = Organization::factory()->create(['domains' => [['domain' => 'shared.edu']]]);

    $request = collect(CreateOrganizationRequestFactory::new()->state(['name' => 'New College'])->create())
        ->put('domains', [['domain' => 'shared.edu']]);

    actingAs($user);

    Livewire::test(CreateOrganization::class)
        ->fillForm($request->toArray())
        ->set('hasConfirmedDomainTransfer', true)
        ->call('create')
        ->assertActionMounted('confirmDomainTransfer');

    assertDatabaseMissing(Organization::class, ['name' => 'New College']);

    expect($holder->refresh()->domains)->toBe([['domain' => 'shared.edu']]);

    $undoRepeaterFake();
});

it('changes nothing when the move is cancelled and asks again on the next save', function (): void {
    $undoRepeaterFake = Repeater::fake();

    $user = User::factory()->create();
    $user->givePermissionTo('organization.view-any');
    $user->givePermissionTo('organization.create');

    $holder = Organization::factory()->create(['domains' => [['domain' => 'shared.edu']]]);

    $request = collect(CreateOrganizationRequestFactory::new()->state(['name' => 'New College'])->create())
        ->put('domains', [['domain' => 'shared.edu']]);

    actingAs($user);

    Livewire::test(CreateOrganization::class)
        ->fillForm($request->toArray())
        ->call('create')
        ->unmountAction()
        ->assertActionNotMounted('confirmDomainTransfer')
        ->call('create')
        ->assertActionMounted('confirmDomainTransfer');

    assertDatabaseMissing(Organization::class, ['name' => 'New College']);

    expect($holder->refresh()->domains)->toBe([['domain' => 'shared.edu']]);

    $undoRepeaterFake();
});

it('asks again with the current domains when they changed before the move was confirmed', function (): void {
    $undoRepeaterFake = Repeater::fake();

    $user = User::factory()->create();
    $user->givePermissionTo('organization.view-any');
    $user->givePermissionTo('organization.create');

    $holder = Organization::factory()->create(['name' => 'First College', 'domains' => [['domain' => 'shared.edu']]]);

    $request = collect(CreateOrganizationRequestFactory::new()->state(['name' => 'New College'])->create())
        ->put('domains', [['domain' => 'shared.edu']]);

    actingAs($user);

    $component = Livewire::test(CreateOrganization::class)
        ->fillForm($request->toArray())
        ->call('create')
        ->assertActionMounted('confirmDomainTransfer');

    $holder->update(['domains' => null]);
    $newHolder = Organization::factory()->create(['name' => 'Second College', 'domains' => [['domain' => 'shared.edu']]]);

    $component
        ->callMountedAction()
        ->assertActionMounted(TestAction::make('confirmDomainTransfer')->arguments(['conflicts' => [
            ['domain' => 'shared.edu', 'organization_id' => $newHolder->getKey(), 'organization_name' => 'Second College', 'is_archived' => false],
        ]]))
        ->assertSet('domainTransferConflicts', [
            ['domain' => 'shared.edu', 'organization_id' => $newHolder->getKey(), 'organization_name' => 'Second College', 'is_archived' => false],
        ]);

    assertDatabaseMissing(Organization::class, ['name' => 'New College']);

    expect($newHolder->refresh()->domains)->toBe([['domain' => 'shared.edu']]);

    $component->callMountedAction();

    expect(Organization::query()->where('name', 'New College')->firstOrFail()->domains)->toBe([['domain' => 'shared.edu']])
        ->and($newHolder->refresh()->domains)->toBeNull();

    $undoRepeaterFake();
});

it('creates the organization without asking when no domain is held by another organization', function (): void {
    $undoRepeaterFake = Repeater::fake();

    $user = User::factory()->create();
    $user->givePermissionTo('organization.view-any');
    $user->givePermissionTo('organization.create');

    $request = collect(CreateOrganizationRequestFactory::new()->state([
        'name' => 'New College',
        'domains' => [['domain' => 'unheld.edu']],
    ])->create());

    actingAs($user);

    Livewire::test(CreateOrganization::class)
        ->fillForm($request->toArray())
        ->call('create')
        ->assertActionNotMounted('confirmDomainTransfer')
        ->assertRedirect();

    assertDatabaseHas(Organization::class, ['name' => 'New College']);

    $undoRepeaterFake();
});

it('looks up the holders of all the domains together when showing the helper text', function (): void {
    $undoRepeaterFake = Repeater::fake();

    $user = User::factory()->create();
    $user->givePermissionTo('organization.view-any');
    $user->givePermissionTo('organization.create');

    Organization::factory()->create(['name' => 'First College', 'domains' => [['domain' => 'first.edu']]]);
    Organization::factory()->archived()->create(['name' => 'Second College', 'domains' => [['domain' => 'second.edu']]]);

    actingAs($user);

    $component = Livewire::test(CreateOrganization::class);

    DB::connection()->flushQueryLog();
    DB::connection()->enableQueryLog();

    $component->fillForm(['domains' => [['domain' => 'first.edu'], ['domain' => 'www.second.edu'], ['domain' => 'unheld.edu']]]);

    $lookedUpDomainCounts = collect(DB::connection()->getQueryLog())
        ->filter(fn (array $query): bool => str_contains($query['query'], 'jsonb_array_elements_text'))
        ->map(fn (array $query): int => count(json_decode((string) $query['bindings'][0], true)));

    DB::connection()->disableQueryLog();

    expect($lookedUpDomainCounts)->not->toBeEmpty()
        ->and($lookedUpDomainCounts->every(fn (int $count): bool => $count > 1))->toBeTrue();

    $component
        ->assertFormFieldExists('domains.0.domain', fn (TextInput $field): bool => $field->getHelperText() === 'Currently assigned to First College')
        ->assertFormFieldExists('domains.1.domain', fn (TextInput $field): bool => $field->getHelperText() === 'Currently assigned to Second College (Archived)')
        ->assertFormFieldExists('domains.2.domain', fn (TextInput $field): bool => $field->getHelperText() === null);

    $undoRepeaterFake();
});

it('shows which organization currently holds a domain', function (): void {
    $undoRepeaterFake = Repeater::fake();

    $user = User::factory()->create();
    $user->givePermissionTo('organization.view-any');
    $user->givePermissionTo('organization.create');

    Organization::factory()->archived()->create(['name' => 'Archived College', 'domains' => [['domain' => 'shared.edu']]]);

    actingAs($user);

    Livewire::test(CreateOrganization::class)
        ->fillForm(['domains' => [['domain' => 'shared.edu']]])
        ->assertFormFieldExists('domains.0.domain', fn (TextInput $field): bool => $field->getHelperText() === 'Currently assigned to Archived College (Archived)');

    $undoRepeaterFake();
});

test('check if the provided domain is invalid', function (string $domain): void {
    $undoRepeaterFake = Repeater::fake();

    $user = User::factory()->create();

    $user->givePermissionTo('organization.view-any');
    $user->givePermissionTo('organization.create');

    $request = collect(CreateOrganizationRequestFactory::new()
        ->state([
            'domains' => [
                ['domain' => $domain],
            ]])
        ->create());

    actingAs($user);

    Livewire::test(CreateOrganization::class)
        ->fillForm($request->toArray())
        ->call('create')
        ->assertHasFormErrors([
            'domains.0.domain' => 'regex',
        ]);

    $undoRepeaterFake();
})
    ->with([
        'test example.com',
        '.example.com',
        'sub*domain.example.com',
        'subdomain!.example.com',
        'sub..domain.example.com',
        'example!.com',
        'localhost',
        'https://www.example.com',
        'example.com::8080',
        'mydomain.com/path',
        '-mydomain.com',
        'mydomain-.com',
        'sub.-domain.com',
        'sub-.domain.com',
    ]);

test('check if the provided domain is valid', function (string $domain): void {
    $undoRepeaterFake = Repeater::fake();

    $user = User::factory()->create();

    $user->givePermissionTo('organization.view-any');
    $user->givePermissionTo('organization.create');

    $request = collect(CreateOrganizationRequestFactory::new()
        ->state([
            'domains' => [
                ['domain' => $domain],
            ]])
        ->create());

    actingAs($user);

    Livewire::test(CreateOrganization::class)
        ->fillForm($request->toArray())
        ->call('create')
        ->assertHasNoFormErrors();

    $undoRepeaterFake();
})
    ->with([
        'www.example.com',
        'google.com',
        'example.co.uk',
        'test-domain-123.com',
        'subdomain.example.org',
    ]);

test('the organization domains lock is taken when domains are saved', function (): void {
    $undoRepeaterFake = Repeater::fake();

    $user = User::factory()->create();

    $user->givePermissionTo('organization.view-any');
    $user->givePermissionTo('organization.create');

    $request = collect(CreateOrganizationRequestFactory::new()->create());

    actingAs($user);

    mock(OrganizationDomainsLock::class)->shouldReceive('acquire')->once();

    Livewire::test(CreateOrganization::class)
        ->fillForm($request->toArray())
        ->call('create')
        ->assertHasNoFormErrors();

    $undoRepeaterFake();
});

test('the organization domains lock is not taken when no domains are saved', function (): void {
    $undoRepeaterFake = Repeater::fake();

    $user = User::factory()->create();

    $user->givePermissionTo('organization.view-any');
    $user->givePermissionTo('organization.create');

    $request = collect(CreateOrganizationRequestFactory::new()->create())->put('domains', []);

    actingAs($user);

    mock(OrganizationDomainsLock::class)->shouldNotReceive('acquire');

    Livewire::test(CreateOrganization::class)
        ->fillForm($request->toArray())
        ->call('create')
        ->assertHasNoFormErrors();

    $undoRepeaterFake();
});

test('the organization name must be unique among non-trashed organizations', function (): void {
    $undoRepeaterFake = Repeater::fake();

    $user = User::factory()->create();

    $user->givePermissionTo('organization.view-any');
    $user->givePermissionTo('organization.create');

    Organization::factory()->create(['name' => 'Acme Corporation']);

    $request = collect(CreateOrganizationRequestFactory::new()->state([
        'name' => 'Acme Corporation',
    ])->create());

    actingAs($user);

    Livewire::test(CreateOrganization::class)
        ->fillForm($request->toArray())
        ->call('create')
        ->assertHasFormErrors(['name' => 'unique']);

    $undoRepeaterFake();
});

test('the organization name uniqueness check is case-insensitive', function (): void {
    $undoRepeaterFake = Repeater::fake();

    $user = User::factory()->create();

    $user->givePermissionTo('organization.view-any');
    $user->givePermissionTo('organization.create');

    Organization::factory()->create(['name' => 'Acme Corporation']);

    $request = collect(CreateOrganizationRequestFactory::new()->state([
        'name' => 'ACME CORPORATION',
    ])->create());

    actingAs($user);

    Livewire::test(CreateOrganization::class)
        ->fillForm($request->toArray())
        ->call('create')
        ->assertHasFormErrors(['name' => 'unique']);

    $undoRepeaterFake();
});

test('the organization name of a soft-deleted organization can be reused', function (): void {
    $undoRepeaterFake = Repeater::fake();

    $user = User::factory()->create();

    $user->givePermissionTo('organization.view-any');
    $user->givePermissionTo('organization.create');

    Organization::factory()->create(['name' => 'Acme Corporation'])->delete();

    $request = collect(CreateOrganizationRequestFactory::new()->state([
        'name' => 'Acme Corporation',
    ])->create());

    actingAs($user);

    Livewire::test(CreateOrganization::class)
        ->fillForm($request->toArray())
        ->call('create')
        ->assertHasNoFormErrors();

    $undoRepeaterFake();
});

it('explains that an archived organization reserves the name', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('organization.view-any');
    $user->givePermissionTo('organization.create');

    Organization::factory()->archived()->create(['name' => 'Archived Org']);

    $request = collect(CreateOrganizationRequestFactory::new()->state(['name' => 'ARCHIVED ORG', 'domains' => null])->create());

    actingAs($user);

    $component = Livewire::test(CreateOrganization::class)
        ->fillForm($request->toArray())
        ->call('create')
        ->assertHasFormErrors(['name' => 'An archived organization with this name already exists.']);

    expect($component->errors()->get('data.name'))->toBe(['An archived organization with this name already exists.']);
});

it('keeps the unique message when an active organization has the name', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('organization.view-any');
    $user->givePermissionTo('organization.create');

    Organization::factory()->create(['name' => 'Active Org']);

    $request = collect(CreateOrganizationRequestFactory::new()->state(['name' => 'Active Org', 'domains' => null])->create());

    actingAs($user);

    $component = Livewire::test(CreateOrganization::class)
        ->fillForm($request->toArray())
        ->call('create')
        ->assertHasFormErrors(['name' => 'unique']);

    expect($component->errors()->get('data.name'))->not->toContain('An archived organization with this name already exists.');
});
