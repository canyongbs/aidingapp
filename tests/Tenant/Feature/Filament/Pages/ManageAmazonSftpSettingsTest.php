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

use App\Filament\Pages\ManageAmazonSftpSettings;
use App\Models\User;
use App\Settings\AmazonSftpSettings;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Tests\asSuperAdmin;

it('denies access to the Amazon SFTP settings page for non-super-admin users', function (): void {
    $user = User::factory()->create();

    actingAs($user);

    get(ManageAmazonSftpSettings::getUrl())
        ->assertForbidden();
});

it('allows access to the Amazon SFTP settings page for super-admin users', function (): void {
    $user = User::factory()->create();

    asSuperAdmin($user);

    get(ManageAmazonSftpSettings::getUrl())
        ->assertOk();
});

it('loads the saved Amazon SFTP enabled state', function (): void {
    $user = User::factory()->create();

    asSuperAdmin($user);

    $settings = app(AmazonSftpSettings::class);
    $settings->is_enabled = true;
    $settings->save();

    Livewire::test(ManageAmazonSftpSettings::class)
        ->assertSchemaStateSet(['is_enabled' => true]);
});

it('persists Amazon SFTP enabled when saved as true', function (): void {
    $user = User::factory()->create();

    asSuperAdmin($user);

    Livewire::test(ManageAmazonSftpSettings::class)
        ->fillForm(['is_enabled' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(AmazonSftpSettings::class)->is_enabled)->toBeTrue();
});

it('persists Amazon SFTP enabled when saved as false', function (): void {
    $user = User::factory()->create();

    asSuperAdmin($user);

    $settings = app(AmazonSftpSettings::class);
    $settings->is_enabled = true;
    $settings->save();

    Livewire::test(ManageAmazonSftpSettings::class)
        ->fillForm(['is_enabled' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(AmazonSftpSettings::class)->is_enabled)->toBeFalse();
});
