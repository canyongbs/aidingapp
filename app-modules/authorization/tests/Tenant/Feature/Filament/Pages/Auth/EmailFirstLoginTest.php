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
use AidingApp\Authorization\Listeners\RememberLastLoginEmail;
use AidingApp\Authorization\Settings\AzureSsoSettings;
use AidingApp\Authorization\Settings\GoogleSsoSettings;
use AidingApp\Contact\Models\Contact;
use AidingApp\Portal\Actions\RequestKnowledgeManagementPortalAuthentication;
use AidingApp\Portal\Models\PortalAuthentication;
use AidingApp\Portal\Notifications\AuthenticatePortalNotification;
use AidingApp\Portal\Settings\PortalSettings;
use AidingApp\Portal\Support\PendingKnowledgeManagementPortalAuthentication;
use App\Models\User;
use CanyonGBS\Common\Support\ClientIp;
use Dom\HTMLDocument;
use Filament\Facades\Filament;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\travel;

$enablePortal = function (bool $isEnabled): void {
    $portalSettings = app(PortalSettings::class);
    $portalSettings->knowledge_management_portal_enabled = $isEnabled;
    $portalSettings->save();
};

$configureSso = function (bool $isAzureEnabled, bool $isGoogleEnabled): void {
    $azureSsoSettings = app(AzureSsoSettings::class);
    $azureSsoSettings->is_enabled = $isAzureEnabled;
    $azureSsoSettings->client_id = 'azure-client-id';
    $azureSsoSettings->save();

    $googleSsoSettings = app(GoogleSsoSettings::class);
    $googleSsoSettings->is_enabled = $isGoogleEnabled;
    $googleSsoSettings->client_id = 'google-client-id';
    $googleSsoSettings->save();
};

$testInMobileApp = function (): Testable {
    $userAgent = 'Mozilla/5.0 ' . EmailFirstLogin::MOBILE_APP_USER_AGENT_TOKEN . '/1.0';

    // Livewire only applies these headers to the initial render, so later calls need the request rebound.
    app()->rebinding('request', function (Application $app, Request $request) use ($userAgent): void {
        $request->headers->set('User-Agent', $userAgent);
    });

    return Livewire::withHeaders(['User-Agent' => $userAgent])->test(EmailFirstLogin::class);
};

it('can render the login page', function (): void {
    get(route('filament.admin.auth.login'))
        ->assertSuccessful()
        ->assertSeeLivewire(EmailFirstLogin::class);
});

it('starts on the email step', function (): void {
    Livewire::test(EmailFirstLogin::class)
        ->assertSet('step', 'email')
        ->assertSchemaComponentVisible('email')
        ->assertSchemaComponentHidden('password');
});

describe('remembered email', function (): void {
    it('prefills the email from the remembered login email cookie', function (): void {
        Livewire::withCookie(RememberLastLoginEmail::COOKIE_NAME, 'previous@example.com')
            ->test(EmailFirstLogin::class)
            ->assertSchemaStateSet(['email' => 'previous@example.com']);
    });

    it('remembers the email after a successful login', function (): void {
        $user = User::factory()->create();

        expect(Cookie::queued(RememberLastLoginEmail::COOKIE_NAME))->toBeNull();

        Livewire::test(EmailFirstLogin::class)
            ->set('data.email', $user->email)
            ->call('continue')
            ->set('data.password', 'password')
            ->call('authenticate')
            ->assertHasNoFormErrors();

        expect(Cookie::queued(RememberLastLoginEmail::COOKIE_NAME)?->getValue())->toBe($user->email);
    });

    it('does not remember the email when the password is wrong', function (): void {
        $user = User::factory()->create();

        Livewire::test(EmailFirstLogin::class)
            ->set('data.email', $user->email)
            ->call('continue')
            ->set('data.password', 'not-the-password')
            ->call('authenticate')
            ->assertHasErrors('data.password');

        expect(Cookie::queued(RememberLastLoginEmail::COOKIE_NAME))->toBeNull();
    });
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

it('rejects a tampered non-string email on the password step without an error', function (): void {
    Livewire::test(EmailFirstLogin::class)
        ->set('data.email', 'user@example.com')
        ->call('continue')
        ->set('data.email', ['user@example.com'])
        ->set('data.password', 'password')
        ->call('authenticate')
        ->assertHasErrors();

    assertGuest();
});

it('rate limits repeated calls to continue', function (): void {
    $component = Livewire::test(EmailFirstLogin::class)
        ->set('data.email', 'user@example.com');

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $component->call('continue')->assertNotNotified();
    }

    $component->call('continue')->assertNotified('Too many login attempts');
});

describe('visitor IP address', function (): void {
    // Requests arrive through Cloudflare: the last X-Forwarded-For hop is the Cloudflare edge,
    // and CF-Connecting-IP is the visitor.
    $throughCloudflare = function (string $visitorIp, string $edgeIp): void {
        Cache::put(ClientIp::CACHE_KEY, ClientIp::CLOUDFLARE_IP_RANGES);

        // Livewire only applies test headers to the initial render, so later calls need the request rebound.
        app()->rebinding('request', function (Application $app, Request $request) use ($visitorIp, $edgeIp): void {
            $request->headers->set('X-Forwarded-For', $edgeIp);
            $request->headers->set('CF-Connecting-IP', $visitorIp);
        });
    };

    $continueToPasswordStep = fn (): Testable => Livewire::test(EmailFirstLogin::class)
        ->set('data.email', 'nobody@example.com')
        ->call('continue');

    // A throttled Continue stays on the email step and a throttled password attempt is told to wait;
    // an unthrottled password attempt gets the usual failed-credentials error.
    it('gives visitors behind the same Cloudflare edge separate limits on continuing', function () use ($throughCloudflare, $continueToPasswordStep): void {
        $throughCloudflare(visitorIp: '203.0.113.10', edgeIp: '104.16.0.1');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $continueToPasswordStep()->assertSet('step', 'password');
        }

        $continueToPasswordStep()->assertSet('step', 'email');

        $throughCloudflare(visitorIp: '203.0.113.20', edgeIp: '104.16.0.1');

        $continueToPasswordStep()->assertSet('step', 'password');
    });

    it('keeps a visitor limited on continuing when their requests arrive through a different Cloudflare edge', function () use ($throughCloudflare, $continueToPasswordStep): void {
        $throughCloudflare(visitorIp: '203.0.113.10', edgeIp: '104.16.0.1');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $continueToPasswordStep()->assertSet('step', 'password');
        }

        $throughCloudflare(visitorIp: '203.0.113.10', edgeIp: '172.64.0.1');

        $continueToPasswordStep()->assertSet('step', 'email');
    });

    it('gives visitors behind the same Cloudflare edge separate limits on password attempts', function () use ($throughCloudflare, $continueToPasswordStep): void {
        $throughCloudflare(visitorIp: '203.0.113.10', edgeIp: '104.16.0.1');

        $component = $continueToPasswordStep()->set('data.password', 'not-the-password');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $component->call('authenticate')->assertHasErrors('data.password');
        }

        $component->call('authenticate')->assertNotified('Too many login attempts');

        $throughCloudflare(visitorIp: '203.0.113.20', edgeIp: '104.16.0.1');

        $continueToPasswordStep()
            ->set('data.password', 'not-the-password')
            ->call('authenticate')
            ->assertHasErrors('data.password');
    });

    it('keeps a visitor limited on password attempts when their requests arrive through a different Cloudflare edge', function () use ($throughCloudflare, $continueToPasswordStep): void {
        $throughCloudflare(visitorIp: '203.0.113.10', edgeIp: '104.16.0.1');

        $component = $continueToPasswordStep()->set('data.password', 'not-the-password');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $component->call('authenticate')->assertHasErrors('data.password');
        }

        $throughCloudflare(visitorIp: '203.0.113.10', edgeIp: '172.64.0.1');

        $component->call('authenticate')->assertNotified('Too many login attempts');
    });
});

describe('failed attempts per email', function (): void {
    $failPasswordAttempts = function (Testable $component, int $attempts): void {
        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            $component->set('data.password', 'not-the-password')
                ->call('authenticate')
                ->assertHasErrors('data.password');

            // Stay under the per-IP limit of 5 attempts a minute, as a slow or distributed guess would.
            if ($attempt % 5 === 0) {
                travel(61)->seconds();
            }
        }
    };

    it('pauses signing in to an account after too many failed password attempts', function () use ($failPasswordAttempts): void {
        $user = User::factory()->create();

        $component = Livewire::test(EmailFirstLogin::class)
            ->set('data.email', $user->email)
            ->call('continue');

        $failPasswordAttempts($component, EmailFirstLogin::MAX_FAILED_ATTEMPTS_PER_EMAIL);

        $component->set('data.password', 'password')
            ->call('authenticate')
            ->assertNotified('Too many login attempts');

        assertGuest();

        travel(EmailFirstLogin::FAILED_ATTEMPTS_PER_EMAIL_DECAY_SECONDS)->seconds();

        $component->set('data.password', 'password')
            ->call('authenticate')
            ->assertHasNoFormErrors();

        assertAuthenticatedAs($user);
    });

    it('resets the failed password attempts after a successful sign-in', function () use ($failPasswordAttempts): void {
        $user = User::factory()->create();

        $component = Livewire::test(EmailFirstLogin::class)
            ->set('data.email', $user->email)
            ->call('continue');

        $failPasswordAttempts($component, EmailFirstLogin::MAX_FAILED_ATTEMPTS_PER_EMAIL - 1);

        $component->set('data.password', 'password')
            ->call('authenticate')
            ->assertHasNoFormErrors();

        Filament::auth()->logout();

        travel(61)->seconds();

        $component = Livewire::test(EmailFirstLogin::class)
            ->set('data.email', $user->email)
            ->call('continue');

        $failPasswordAttempts($component, 1);

        $component->set('data.password', 'password')
            ->call('authenticate')
            ->assertNotNotified()
            ->assertHasNoFormErrors();

        assertAuthenticatedAs($user);
    });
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

describe('single sign-on', function () use ($configureSso): void {
    it('routes an external user based on the available single sign-on providers', function (bool $isAzureEnabled, bool $isGoogleEnabled, Closure $assertRouting) use ($configureSso): void {
        $configureSso($isAzureEnabled, $isGoogleEnabled);

        $user = User::factory()->external()->create();

        $component = Livewire::test(EmailFirstLogin::class)
            ->set('data.email', $user->email)
            ->call('continue');

        $assertRouting($component, $user);

        assertGuest();
    })->with([
        'azure only redirects to azure' => [
            true,
            false,
            fn (Testable $component, User $user) => $component
                ->assertRedirect(route('socialite.redirect', ['provider' => 'azure', 'login_hint' => $user->email])),
        ],
        'google only redirects to google' => [
            false,
            true,
            fn (Testable $component, User $user) => $component
                ->assertRedirect(route('socialite.redirect', ['provider' => 'google', 'login_hint' => $user->email])),
        ],
        'azure and google offers a choice' => [
            true,
            true,
            fn (Testable $component, User $user) => $component
                ->assertNoRedirect()
                ->assertSet('step', 'sso')
                ->assertSchemaComponentHidden('password')
                ->assertSchemaComponentHidden('remember')
                ->assertActionVisible('azureSso')
                ->assertActionHasUrl('azureSso', route('socialite.redirect', ['provider' => 'azure', 'login_hint' => $user->email]))
                ->assertActionVisible('googleSso')
                ->assertActionHasUrl('googleSso', route('socialite.redirect', ['provider' => 'google', 'login_hint' => $user->email])),
        ],
        'no provider says single sign-on is unavailable' => [
            false,
            false,
            fn (Testable $component) => $component
                ->assertNoRedirect()
                ->assertSet('step', 'email')
                ->assertNotified('Single sign-on is unavailable'),
        ],
    ]);

    it('treats an enabled single sign-on provider without a client id as unavailable', function (string $settingsClass): void {
        $settings = app($settingsClass);
        $settings->is_enabled = true;
        $settings->client_id = null;
        $settings->save();

        $user = User::factory()->external()->create();

        Livewire::test(EmailFirstLogin::class)
            ->set('data.email', $user->email)
            ->call('continue')
            ->assertNoRedirect()
            ->assertSet('step', 'email')
            ->assertNotified('Single sign-on is unavailable');
    })->with([
        'azure' => [AzureSsoSettings::class],
        'google' => [GoogleSsoSettings::class],
    ]);

    it('matches an external user by email regardless of case and hints the stored email', function () use ($configureSso): void {
        $configureSso(isAzureEnabled: true, isGoogleEnabled: false);

        $user = User::factory()->external()->create();

        Livewire::test(EmailFirstLogin::class)
            ->set('data.email', Str::upper($user->email))
            ->call('continue')
            ->assertRedirect(route('socialite.redirect', ['provider' => 'azure', 'login_hint' => $user->email]));
    });

    it('still sends a local user to the password step when single sign-on is available', function () use ($configureSso): void {
        $configureSso(isAzureEnabled: true, isGoogleEnabled: true);

        $user = User::factory()->create();

        Livewire::test(EmailFirstLogin::class)
            ->set('data.email', $user->email)
            ->call('continue')
            ->assertNoRedirect()
            ->assertSet('step', 'password');
    });

    it('returns to the email step from the single sign-on choice when choosing to use a different email', function () use ($configureSso): void {
        $configureSso(isAzureEnabled: true, isGoogleEnabled: true);

        $user = User::factory()->external()->create();

        Livewire::test(EmailFirstLogin::class)
            ->set('data.email', $user->email)
            ->call('continue')
            ->assertSet('step', 'sso')
            ->call('backToEmailStep')
            ->assertSet('step', 'email')
            ->assertSet('ssoLoginHint', null);
    });
});

describe('portal handoff', function () use ($enablePortal): void {
    it('sends a contact a portal sign-in code and hands them off to the portal', function () use ($enablePortal): void {
        Notification::fake();

        $enablePortal(true);

        $contact = Contact::factory()->create(['email' => 'contact@example.com']);

        expect(PortalAuthentication::query()->count())->toBe(0)
            ->and(session()->has(PendingKnowledgeManagementPortalAuthentication::SESSION_KEY))->toBeFalse();

        Livewire::test(EmailFirstLogin::class)
            ->set('data.email', 'contact@example.com')
            ->call('continue')
            ->assertHasNoFormErrors()
            ->assertRedirect(route('portal.show'));

        $authentication = PortalAuthentication::query()->sole();

        expect($authentication->educatable_id)->toBe($contact->getKey())
            ->and(session(PendingKnowledgeManagementPortalAuthentication::SESSION_KEY))->toMatchArray([
                'email' => 'contact@example.com',
                'message' => "We've sent an authentication code to contact@example.com.",
            ])
            ->and(parse_url(session(PendingKnowledgeManagementPortalAuthentication::SESSION_KEY)['url'], PHP_URL_PATH))
            ->toBe("/api/portal/authenticate/{$authentication->getKey()}");

        Notification::assertSentOnDemandTimes(AuthenticatePortalNotification::class, 1);

        assertGuest();
    });

    it('sends a contact to the password step when the portal is disabled', function () use ($enablePortal): void {
        Notification::fake();

        $enablePortal(false);

        Contact::factory()->create(['email' => 'contact@example.com']);

        Livewire::test(EmailFirstLogin::class)
            ->set('data.email', 'contact@example.com')
            ->call('continue')
            ->assertNoRedirect()
            ->assertSet('step', 'password');

        expect(PortalAuthentication::query()->count())->toBe(0)
            ->and(session()->has(PendingKnowledgeManagementPortalAuthentication::SESSION_KEY))->toBeFalse();

        Notification::assertNothingSent();
    });

    it('keeps a contact on the email step when a code was recently sent', function () use ($enablePortal): void {
        Notification::fake();

        $enablePortal(true);

        $contact = Contact::factory()->create(['email' => 'contact@example.com']);

        app(RequestKnowledgeManagementPortalAuthentication::class)($contact, $contact->email);

        Livewire::test(EmailFirstLogin::class)
            ->set('data.email', 'contact@example.com')
            ->call('continue')
            ->assertHasErrors(['data.email' => 'A code was recently sent to this email address. Please wait a moment before requesting another.'])
            ->assertNoRedirect()
            ->assertSet('step', 'email');

        expect(PortalAuthentication::query()->count())->toBe(1)
            ->and(session()->has(PendingKnowledgeManagementPortalAuthentication::SESSION_KEY))->toBeFalse();

        Notification::assertSentOnDemandTimes(AuthenticatePortalNotification::class, 1);
    });

    it('takes a contact already signed in to the portal straight there without sending a code', function () use ($enablePortal): void {
        Notification::fake();

        $enablePortal(true);

        $contact = Contact::factory()->create(['email' => 'contact@example.com']);

        actingAs($contact, 'contact');

        Livewire::test(EmailFirstLogin::class)
            ->set('data.email', 'contact@example.com')
            ->call('continue')
            ->assertRedirect(route('portal.show'));

        expect(PortalAuthentication::query()->count())->toBe(0)
            ->and(session()->has(PendingKnowledgeManagementPortalAuthentication::SESSION_KEY))->toBeFalse()
            ->and(auth('contact')->user()?->is($contact))->toBeTrue();

        Notification::assertNothingSent();
    });

    it('signs out a different contact signed in to the portal before handing off', function () use ($enablePortal): void {
        Notification::fake();

        $enablePortal(true);

        $signedInContact = Contact::factory()->create();
        $signedInContact->createToken('knowledge-management-portal-access-token');

        $contact = Contact::factory()->create(['email' => 'contact@example.com']);

        actingAs($signedInContact, 'contact');

        Livewire::test(EmailFirstLogin::class)
            ->set('data.email', 'contact@example.com')
            ->call('continue')
            ->assertRedirect(route('portal.show'));

        expect(auth('contact')->check())->toBeFalse()
            ->and($signedInContact->tokens()->count())->toBe(0)
            ->and(PortalAuthentication::query()->sole()->educatable_id)->toBe($contact->getKey())
            ->and(session(PendingKnowledgeManagementPortalAuthentication::SESSION_KEY)['email'] ?? null)->toBe('contact@example.com');

        Notification::assertSentOnDemandTimes(AuthenticatePortalNotification::class, 1);
    });

    it('keeps a different contact signed in when a code was recently sent', function () use ($enablePortal): void {
        Notification::fake();

        $enablePortal(true);

        $signedInContact = Contact::factory()->create();
        $signedInContact->createToken('knowledge-management-portal-access-token');

        $contact = Contact::factory()->create(['email' => 'contact@example.com']);

        app(RequestKnowledgeManagementPortalAuthentication::class)($contact, $contact->email);

        actingAs($signedInContact, 'contact');

        Livewire::test(EmailFirstLogin::class)
            ->set('data.email', 'contact@example.com')
            ->call('continue')
            ->assertHasErrors('data.email')
            ->assertNoRedirect();

        expect(auth('contact')->user()?->is($signedInContact))->toBeTrue()
            ->and($signedInContact->tokens()->count())->toBe(1);
    });

    it('signs in a user rather than a contact with the same email', function () use ($enablePortal): void {
        Notification::fake();

        $enablePortal(true);

        $user = User::factory()->create(['email' => 'shared@example.com']);
        Contact::factory()->create(['email' => 'shared@example.com']);

        Livewire::test(EmailFirstLogin::class)
            ->set('data.email', $user->email)
            ->call('continue')
            ->assertNoRedirect()
            ->assertSet('step', 'password');

        expect(PortalAuthentication::query()->count())->toBe(0);

        Notification::assertNothingSent();
    });
});

describe('mobile app', function () use ($configureSso, $testInMobileApp): void {
    it('shows the switch tenant control on the login page in the mobile app', function (): void {
        $page = HTMLDocument::createFromString(
            (string) get(route('filament.admin.auth.login'), ['User-Agent' => 'Mozilla/5.0 ' . EmailFirstLogin::MOBILE_APP_USER_AGENT_TOKEN . '/1.0'])
                ->assertSuccessful()
                ->getContent(),
            LIBXML_NOERROR,
        );

        $switchTenantLink = $page->querySelector('a[href="' . EmailFirstLogin::SWITCH_TENANT_URL . '"]');

        expect(trim((string) $switchTenantLink?->textContent))->toBe('Switch tenant');
    });

    it('does not show the switch tenant control on the login page in a browser', function (): void {
        $page = HTMLDocument::createFromString(
            (string) get(route('filament.admin.auth.login'), ['User-Agent' => 'Mozilla/5.0'])
                ->assertSuccessful()
                ->getContent(),
            LIBXML_NOERROR,
        );

        expect($page->querySelector('a[href="' . EmailFirstLogin::SWITCH_TENANT_URL . '"]'))->toBeNull();
    });

    it('redirects an external user to azure when google is also available', function () use ($configureSso, $testInMobileApp): void {
        $configureSso(isAzureEnabled: true, isGoogleEnabled: true);

        $user = User::factory()->external()->create();

        $testInMobileApp()
            ->set('data.email', $user->email)
            ->call('continue')
            ->assertRedirect(route('socialite.redirect', ['provider' => 'azure', 'login_hint' => $user->email]));
    });

    it('tells an external user that google sign-in is unavailable when it is the only provider', function () use ($configureSso, $testInMobileApp): void {
        $configureSso(isAzureEnabled: false, isGoogleEnabled: true);

        $user = User::factory()->external()->create();

        $testInMobileApp()
            ->assertDontSee(EmailFirstLogin::GOOGLE_SSO_UNAVAILABLE_IN_MOBILE_APP_MESSAGE)
            ->set('data.email', $user->email)
            ->call('continue')
            ->assertNoRedirect()
            ->assertNotNotified()
            ->assertSet('step', 'email')
            ->assertSee(EmailFirstLogin::GOOGLE_SSO_UNAVAILABLE_IN_MOBILE_APP_MESSAGE);
    });
});
