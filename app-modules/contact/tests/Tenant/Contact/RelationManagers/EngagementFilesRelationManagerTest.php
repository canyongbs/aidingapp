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

use AidingApp\Contact\Filament\Resources\ContactResource\Pages\ViewContact;
use AidingApp\Contact\Models\Contact;
use AidingApp\Engagement\Filament\Resources\EngagementFiles\RelationManagers\EngagementFilesRelationManager;
use AidingApp\Engagement\Models\EngagementFile;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Tests\asSuperAdmin;

test('only shows the files bulk delete action to a user with the contacts delete permission', function (): void {
    $user = User::factory()
        ->create()
        ->givePermissionTo('contacts.view-any', 'contacts.*.view');

    actingAs($user);

    $contact = Contact::factory()->create();

    Livewire::test(EngagementFilesRelationManager::class, [
        'ownerRecord' => $contact,
        'pageClass' => ViewContact::class,
    ])
        ->assertActionHidden(TestAction::make('delete')->table()->bulk());

    $user->givePermissionTo('contacts.*.delete');

    Livewire::test(EngagementFilesRelationManager::class, [
        'ownerRecord' => $contact,
        'pageClass' => ViewContact::class,
    ])
        ->assertActionVisible(TestAction::make('delete')->table()->bulk());
});

test('hides the files create, edit and delete actions when read only while still listing files', function (): void {
    asSuperAdmin();

    $contact = Contact::factory()->create();

    $file = EngagementFile::factory()->create();
    $contact->engagementFiles()->attach($file);

    $component = Livewire::test(EngagementFilesRelationManager::class, [
        'ownerRecord' => $contact,
        'pageClass' => ViewContact::class,
        'readOnly' => true,
    ])
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$file])
        ->assertActionHidden(TestAction::make('create')->table())
        ->assertActionHidden(TestAction::make('edit')->table($file))
        ->assertActionHidden(TestAction::make('delete')->table($file))
        ->assertActionHidden(TestAction::make('delete')->table()->bulk());

    $engagementFilesRelationManager = $component->instance();
    assert($engagementFilesRelationManager instanceof EngagementFilesRelationManager);

    expect($engagementFilesRelationManager->isReadOnly())->toBeTrue();
});

test('shows the files create, edit and delete actions when not read only', function (): void {
    asSuperAdmin();

    $contact = Contact::factory()->create();

    $file = EngagementFile::factory()->create();
    $contact->engagementFiles()->attach($file);

    Livewire::test(EngagementFilesRelationManager::class, [
        'ownerRecord' => $contact,
        'pageClass' => ViewContact::class,
    ])
        ->assertCanSeeTableRecords([$file])
        ->assertActionVisible(TestAction::make('create')->table())
        ->assertActionVisible(TestAction::make('edit')->table($file))
        ->assertActionVisible(TestAction::make('delete')->table($file));
});
