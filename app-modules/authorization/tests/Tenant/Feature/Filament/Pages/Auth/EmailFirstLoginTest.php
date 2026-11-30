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

use AidingApp\Authorization\Filament\Pages\Auth\EmailFirstLogin;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Cookie;
use Livewire\Livewire;

use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;

it('starts on the email step', function (): void {
    Livewire::test(EmailFirstLogin::class)
        ->assertSet('step', 'email')
        ->assertSchemaComponentVisible('email')
        ->assertSchemaComponentHidden('password');
});

it('validates the email on the email step', function (string $email, string $rule): void {
    Livewire::test(EmailFirstLogin::class)
        ->set('data.email', $email)
        ->call('continue')
        ->assertHasFormErrors(['email' => $rule])
        ->assertSet('step', 'email');
})->with([
    'email required' => ['', 'required'],
    'email email' => ['not-an-email', 'email'],
]);

it('advances to the password step for a local user and logs them in', function (): void {
    $user = User::factory()->create();

    $component = Livewire::test(EmailFirstLogin::class)
        ->set('data.email', $user->email)
        ->call('continue')
        ->assertSet('step', 'password')
        ->assertSchemaComponentHidden('email')
        ->assertSchemaComponentVisible('password');

    assertGuest();

    $component
        ->set('data.password', 'password')
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertRedirect();

    assertAuthenticatedAs($user);
});

it('advances to the password step for an unknown email without revealing it is unknown', function (): void {
    Livewire::test(EmailFirstLogin::class)
        ->set('data.email', 'nobody@example.com')
        ->call('continue')
        ->assertSet('step', 'password')
        ->assertNotNotified()
        ->set('data.password', 'password')
        ->call('authenticate')
        ->assertHasErrors(['data.password' => __('filament-panels::auth/pages/login.messages.failed')])
        ->assertNotNotified();

    assertGuest();
});

it('shows the generic failure on the password field for an incorrect password', function (): void {
    $user = User::factory()->create();

    Livewire::test(EmailFirstLogin::class)
        ->set('data.email', $user->email)
        ->call('continue')
        ->set('data.password', 'not-the-password')
        ->call('authenticate')
        ->assertHasErrors(['data.password' => __('filament-panels::auth/pages/login.messages.failed')]);

    assertGuest();
});

it('does not let an external user sign in with a password', function (): void {
    $component = Livewire::test(EmailFirstLogin::class)
        ->set('data.email', 'external@example.com')
        ->call('continue')
        ->assertSet('step', 'password');

    // Created after the email step, which would otherwise route an external user to single sign-on.
    User::factory()->external()->create(['email' => 'external@example.com']);

    $component
        ->set('data.password', 'password')
        ->call('authenticate')
        ->assertHasErrors('data.password');

    assertGuest();
});

it('returns to the email step when choosing to use a different email', function (): void {
    $user = User::factory()->create();

    Livewire::test(EmailFirstLogin::class)
        ->set('data.email', $user->email)
        ->call('continue')
        ->set('data.password', 'password')
        ->set('data.remember', true)
        ->call('backToEmailStep')
        ->assertSet('step', 'email')
        ->assertSet('data.email', $user->email)
        ->assertSet('data.password', null)
        ->assertSet('data.remember', true);
});

it('rate limits repeated calls to continue', function (): void {
    $component = Livewire::test(EmailFirstLogin::class)
        ->set('data.email', 'user@example.com');

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $component->call('continue')->assertNotNotified();
    }

    $component->call('continue')->assertNotified('Too many login attempts');
});

describe('remember me', function (): void {
    it('checks remember me by default', function (): void {
        Livewire::test(EmailFirstLogin::class)
            ->assertSet('data.remember', true);
    });

    it('only shows remember me on the password step', function (): void {
        Livewire::test(EmailFirstLogin::class)
            ->assertSchemaComponentHidden('remember')
            ->set('data.email', 'user@example.com')
            ->call('continue')
            ->assertSchemaComponentVisible('remember');
    });

    it('remembers the user when remember me is left checked', function (): void {
        $user = User::factory()->create();

        $guard = Filament::auth();
        assert($guard instanceof SessionGuard);

        expect(Cookie::queued($guard->getRecallerName()))->toBeNull();

        Livewire::test(EmailFirstLogin::class)
            ->set('data.email', $user->email)
            ->call('continue')
            ->set('data.password', 'password')
            ->call('authenticate')
            ->assertHasNoFormErrors();

        expect(Cookie::queued($guard->getRecallerName()))->not->toBeNull();
    });

    it('does not remember the user when remember me is unchecked', function (): void {
        $user = User::factory()->create();

        $guard = Filament::auth();
        assert($guard instanceof SessionGuard);

        Livewire::test(EmailFirstLogin::class)
            ->set('data.email', $user->email)
            ->call('continue')
            ->set('data.password', 'password')
            ->set('data.remember', false)
            ->call('authenticate')
            ->assertHasNoFormErrors();

        expect(Cookie::queued($guard->getRecallerName()))->toBeNull();
    });
});

describe('mobile app', function (): void {
    it('shows the switch tenant control in the mobile app', function (): void {
        Livewire::withHeaders(['User-Agent' => 'Mozilla/5.0 AidingAppMobile/1.0'])
            ->test(EmailFirstLogin::class)
            ->assertSeeHtml('href="' . EmailFirstLogin::SWITCH_TENANT_URL . '"');
    });

    it('does not show the switch tenant control in a browser', function (): void {
        Livewire::withHeaders(['User-Agent' => 'Mozilla/5.0'])
            ->test(EmailFirstLogin::class)
            ->assertDontSeeHtml(EmailFirstLogin::SWITCH_TENANT_URL);
    });
});
