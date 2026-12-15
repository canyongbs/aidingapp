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
use AidingApp\Contact\Models\ContactType;
use AidingApp\Contact\Models\Organization;
use AidingApp\Portal\Models\PortalAuthentication;
use AidingApp\Portal\Notifications\AuthenticatePortalNotification;
use AidingApp\Portal\Settings\PortalSettings;
use App\Support\AuthenticationCodeRateLimiter;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;

use function Pest\Laravel\postJson;

beforeEach(function (): void {
    $settings = app(PortalSettings::class);
    $settings->knowledge_management_portal_enabled = true;
    $settings->save();
});

test('it sends authentication for an existing contact', function (): void {
    Notification::fake();

    $contact = Contact::factory()->create([
        'email' => 'contact@example.com',
    ]);

    $url = URL::signedRoute(name: 'api.portal.request-authentication', absolute: false);

    $response = postJson($url, [
        'email' => $contact->email,
    ]);

    $response
        ->assertOk()
        ->assertJsonPath('message', "We've sent an authentication code to {$contact->email}.")
        ->assertJsonStructure([
            'message',
            'authentication_url',
        ]);

    $authentication = PortalAuthentication::query()->latest('id')->first();

    expect($authentication)
        ->not->toBeNull()
        ->and($authentication?->educatable_id)->toBe($contact->getKey());

    Notification::assertSentOnDemand(AuthenticatePortalNotification::class, function (AuthenticatePortalNotification $notification, array $channels, object $notifiable) use ($contact, $authentication): bool {
        $mailRoute = $notifiable->routes['mail'];

        // When a Contact exists, the mail route is ['email@example.com' => 'Display Name']
        $emailMatches = is_array($mailRoute)
            ? array_key_exists($contact->email, $mailRoute)
            : $mailRoute === $contact->email;

        return $notification->authentication->is($authentication) && $emailMatches;
    });
});

test('it resolves an existing contact when the email case differs', function (): void {
    Notification::fake();

    $contact = Contact::factory()->create([
        'email' => 'Contact@Example.com',
    ]);

    $url = URL::signedRoute(name: 'api.portal.request-authentication', absolute: false);

    $response = postJson($url, [
        'email' => 'contact@example.com',
    ]);

    $response
        ->assertOk()
        ->assertJsonPath('message', "We've sent an authentication code to contact@example.com.");

    $authentication = PortalAuthentication::query()->latest('id')->first();

    expect($authentication)
        ->not->toBeNull()
        ->and($authentication?->educatable_id)->toBe($contact->getKey());
});

test('it allows registration flow when email domain matches an organization domain', function (): void {
    Organization::factory()->create([
        'is_contact_generation_enabled' => true,
        'domains' => [
            ['domain' => 'www.Example.com'],
        ],
    ]);

    $url = URL::signedRoute(name: 'api.portal.request-authentication', absolute: false);

    $response = postJson($url, [
        'email' => 'new.user@EXAMPLE.com',
    ]);

    $response
        ->assertStatus(404)
        ->assertJsonPath('registrationAllowed', true)
        ->assertJsonPath('message', "We've sent an authentication code to new.user@EXAMPLE.com.");

    expect($response->json('authentication_url'))->toContain('/api/portal/register/');

    parse_str((string) parse_url($response->json('authentication_url'), PHP_URL_QUERY), $query);

    expect($query['email'] ?? null)->toBe('new.user@EXAMPLE.com');

    $authentication = PortalAuthentication::query()->latest('id')->first();

    expect($authentication)
        ->not->toBeNull()
        ->and($authentication?->educatable_id)->toBeNull();
});

test('it offers registration to an archived contact when the organization domain matches', function (): void {
    Organization::factory()->create([
        'is_contact_generation_enabled' => true,
        'domains' => [
            ['domain' => 'example.com'],
        ],
    ]);

    Contact::factory()->archived()->create(['email' => 'archived@example.com']);

    $url = URL::signedRoute(name: 'api.portal.request-authentication', absolute: false);

    $response = postJson($url, [
        'email' => 'archived@example.com',
    ]);

    $response
        ->assertStatus(404)
        ->assertJsonPath('registrationAllowed', true);

    expect($response->json('authentication_url'))->toContain('/api/portal/register/');

    $authentication = PortalAuthentication::query()->latest('id')->first();

    expect($authentication)
        ->not->toBeNull()
        ->and($authentication?->educatable_id)->toBeNull();
});

test('it generates spa registration url when requested for unknown contact', function (): void {
    Organization::factory()->create([
        'is_contact_generation_enabled' => true,
        'domains' => [
            ['domain' => 'example.com'],
        ],
    ]);

    $url = URL::signedRoute(name: 'api.portal.request-authentication', absolute: false);

    $response = postJson($url, [
        'email' => 'spa.user@example.com',
        'isSpa' => true,
    ]);

    $response
        ->assertStatus(404)
        ->assertJsonPath('registrationAllowed', true);

    expect($response->json('authentication_url'))->toContain('/portal/register/');
});

test('it returns validation error when contact and organization domain are not found', function (): void {
    $url = URL::signedRoute(name: 'api.portal.request-authentication', absolute: false);

    $response = postJson($url, [
        'email' => 'missing@unknown-domain.test',
    ]);

    $response
        ->assertStatus(422)
        ->assertJsonValidationErrors(['email']);
});

test('it throttles repeated authentication requests for the same contact', function (): void {
    $contact = Contact::factory()->create([
        'email' => 'contact@example.com',
    ]);

    $url = URL::signedRoute(name: 'api.portal.request-authentication', absolute: false);

    postJson($url, ['email' => $contact->email])->assertOk();

    postJson($url, ['email' => $contact->email])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['email']);

    expect(PortalAuthentication::query()->count())->toBe(1);
});

test('it invalidates a contact\'s prior authentication when a new code is requested', function (): void {
    Notification::fake();

    $contact = Contact::factory()->create([
        'email' => 'contact@example.com',
    ]);

    $url = URL::signedRoute(name: 'api.portal.request-authentication', absolute: false);

    postJson($url, ['email' => $contact->email])->assertOk();

    $firstAuthentication = PortalAuthentication::query()->latest('id')->first();

    expect($firstAuthentication)->not->toBeNull();

    // Clear the per-target mint cooldown so a second request is allowed.
    RateLimiter::clear(app(AuthenticationCodeRateLimiter::class)->codeRequestKey($contact, 'km-portal'));

    postJson($url, ['email' => $contact->email])->assertOk();

    $authentications = PortalAuthentication::query()->where('educatable_id', $contact->getKey())->get();

    expect($authentications)->toHaveCount(1)
        ->and($authentications->first()->id)->not->toBe($firstAuthentication?->id);
});

it('rejects an unsigned request', function (): void {
    postJson(route('api.portal.request-authentication', absolute: false), ['email' => 'contact@example.com'])
        ->assertForbidden();

    expect(PortalAuthentication::query()->count())->toBe(0);
});

it('throttles the requests made from one client', function (): void {
    $url = URL::signedRoute(name: 'api.portal.request-authentication', absolute: false);

    foreach (range(1, 10) as $attempt) {
        postJson($url, [])->assertUnprocessable();
    }

    postJson($url, [])->assertTooManyRequests();
});

it('validates the inputs', function (array $payload, string $errorKey): void {
    $url = URL::signedRoute(name: 'api.portal.request-authentication', absolute: false);

    postJson($url, $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$errorKey]);

    expect(PortalAuthentication::query()->count())->toBe(0);
})->with([
    'email required' => [[], 'email'],
    'email email' => [['email' => 'not-an-email'], 'email'],
    'isSpa boolean' => [['email' => 'contact@example.com', 'isSpa' => 'maybe'], 'isSpa'],
]);

it('does not offer registration when the organization cannot generate contacts', function (Factory $organization, string $email): void {
    Notification::fake();

    $organization->create(['domains' => [['domain' => 'example.com']]]);

    $url = URL::signedRoute(name: 'api.portal.request-authentication', absolute: false);

    postJson($url, ['email' => $email])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'email' => 'A contact with that email address could not be found. Please contact your system administrator.',
        ]);

    expect(PortalAuthentication::query()->count())->toBe(0);

    Notification::assertNothingSent();
})->with([
    'contact generation disabled' => fn (): array => [
        Organization::factory()->state(['is_contact_generation_enabled' => false]),
        'new.user@example.com',
    ],
    'archived organization' => fn (): array => [
        Organization::factory()->archived()->state(['is_contact_generation_enabled' => true]),
        'new.user@example.com',
    ],
]);

it('limits how often a registration code is sent to one address', function (string $secondEmail, bool $blocked): void {
    Notification::fake();

    Organization::factory()->create([
        'is_contact_generation_enabled' => true,
        'domains' => [['domain' => 'example.com']],
    ]);

    $url = URL::signedRoute(name: 'api.portal.request-authentication', absolute: false);

    postJson($url, ['email' => 'new.user@example.com'])
        ->assertNotFound()
        ->assertJsonPath('registrationAllowed', true);

    $response = postJson($url, ['email' => $secondEmail]);

    if ($blocked) {
        $response->assertUnprocessable()->assertJsonValidationErrors(['email']);
    } else {
        $response->assertNotFound()->assertJsonPath('registrationAllowed', true);
    }

    expect(PortalAuthentication::query()->count())->toBe($blocked ? 1 : 2);

    Notification::assertSentOnDemandTimes(AuthenticatePortalNotification::class, $blocked ? 1 : 2);
})->with([
    'the same address' => ['new.user@example.com', true],
    'the same address in a different case' => ['New.User@Example.com', true],
    'a different address' => ['another.user@example.com', false],
]);

describe('completing the flow with the emailed code', function (): void {
    it('signs an existing contact in', function (bool $isSpa): void {
        Notification::fake();

        $contact = Contact::factory()->create(['email' => 'contact@example.com']);

        $response = postJson(
            URL::signedRoute(name: 'api.portal.request-authentication', absolute: false),
            ['email' => 'contact@example.com', 'isSpa' => $isSpa],
        )->assertOk();

        $code = null;

        Notification::assertSentOnDemand(AuthenticatePortalNotification::class, function (AuthenticatePortalNotification $notification) use (&$code): bool {
            $code = $notification->code;

            return true;
        });

        expect(auth('contact')->check())->toBeFalse();

        postJson($response->json('authentication_url'), ['code' => $code])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('user.id', $contact->getKey());

        expect(auth('contact')->id())->toBe($contact->getKey());
    })->with([
        'embedded' => [false],
        'spa' => [true],
    ]);

    it('registers a new contact', function (bool $isSpa): void {
        Notification::fake();

        ContactType::factory()->create(['is_default' => true]);

        $organization = Organization::factory()->create([
            'is_contact_generation_enabled' => true,
            'domains' => [['domain' => 'example.com']],
        ]);

        $response = postJson(
            URL::signedRoute(name: 'api.portal.request-authentication', absolute: false),
            ['email' => 'new.user@example.com', 'isSpa' => $isSpa],
        )->assertNotFound();

        $code = null;

        Notification::assertSentOnDemand(AuthenticatePortalNotification::class, function (AuthenticatePortalNotification $notification) use (&$code): bool {
            $code = $notification->code;

            return true;
        });

        expect(Contact::query()->where('email', 'new.user@example.com')->exists())->toBeFalse();

        postJson($response->json('authentication_url'), [
            'email' => 'new.user@example.com',
            'first_name' => 'New',
            'last_name' => 'User',
            'mobile' => '+15550001111',
            'code' => $code,
        ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $contact = Contact::query()->where('email', 'new.user@example.com')->sole();

        expect($contact->organization_id)->toBe($organization->getKey())
            ->and(auth('contact')->id())->toBe($contact->getKey());
    })->with([
        'embedded' => [false],
        'spa' => [true],
    ]);
});
