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
use AidingApp\Portal\Enums\PortalType;
use AidingApp\Portal\Http\Requests\KnowledgeManagementPortalRegisterRequest;
use AidingApp\Portal\Models\PortalAuthentication;
use AidingApp\Portal\Settings\PortalSettings;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\PersonalAccessToken;

use function Pest\Laravel\postJson;
use function Pest\Laravel\withHeader;

beforeEach(function (): void {
    $settings = app(PortalSettings::class);
    $settings->knowledge_management_portal_enabled = true;
    $settings->save();
});

$createAuthentication = fn (int | string $code = 123456): PortalAuthentication => PortalAuthentication::factory()->create([
    'portal_type' => PortalType::KnowledgeManagement,
    'code' => Hash::make((string) $code),
    'created_at' => now(),
]);

$signedRegistrationUrl = fn (PortalAuthentication $authentication, string $email, string $routeName = 'api.portal.authenticate.register.embedded'): string => URL::signedRoute(
    name: $routeName,
    parameters: ['authentication' => $authentication, 'email' => $email],
    absolute: false,
);

$createRegistrationOrganization = fn (array $attributes = []): Organization => Organization::factory()->create([
    'is_contact_generation_enabled' => true,
    'domains' => [['domain' => 'example.com']],
    ...$attributes,
]);

$registrationPayload = fn (array $overrides = []): array => [
    'email' => 'new.contact@example.com',
    'first_name' => 'New',
    'last_name' => 'Contact',
    'mobile' => '+15550001111',
    'code' => 123456,
    ...$overrides,
];

test('it registers a new portal contact for matching organization domain', function (): void {
    ContactType::factory()->create([
        'is_default' => true,
    ]);

    $organization = Organization::factory()->create([
        'is_contact_generation_enabled' => true,
        'domains' => [
            ['domain' => 'example.com'],
        ],
    ]);

    $plainCode = 123456;

    $authentication = PortalAuthentication::factory()->create([
        'portal_type' => PortalType::KnowledgeManagement,
        'code' => Hash::make((string) $plainCode),
        'created_at' => now(),
    ]);

    $url = URL::signedRoute(
        name: 'api.portal.authenticate.register.embedded',
        parameters: ['authentication' => $authentication, 'email' => 'new.contact@example.com'],
        absolute: false,
    );

    $response = postJson($url, [
        'email' => 'new.contact@example.com',
        'first_name' => 'New',
        'last_name' => 'Contact',
        'preferred' => 'Preferred Name',
        'mobile' => '+15550001111',
        'phone' => '+15550002222',
        'code' => $plainCode,
    ]);

    $response
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('user.email', 'new.contact@example.com');

    $contact = Contact::query()->where('email', 'new.contact@example.com')->first();

    expect($contact)
        ->not()->toBeNull()
        ->and($contact?->full_name)->toBe('New Contact')
        ->and($contact?->organization_id)->toBe($organization->id);

    expect($response->json('token'))->not()->toBeEmpty();
});

test('it does not accept the same registration code twice', function (): void {
    ContactType::factory()->create(['is_default' => true]);

    Organization::factory()->create([
        'is_contact_generation_enabled' => true,
        'domains' => [
            ['domain' => 'example.com'],
        ],
    ]);

    $plainCode = 123456;

    $authentication = PortalAuthentication::factory()->create([
        'portal_type' => PortalType::KnowledgeManagement,
        'code' => Hash::make((string) $plainCode),
        'created_at' => now(),
    ]);

    $url = URL::signedRoute(
        name: 'api.portal.authenticate.register.embedded',
        parameters: ['authentication' => $authentication, 'email' => 'new.contact@example.com'],
        absolute: false,
    );

    $data = [
        'email' => 'new.contact@example.com',
        'first_name' => 'New',
        'last_name' => 'Contact',
        'mobile' => '+15550001111',
        'code' => $plainCode,
    ];

    postJson($url, $data)->assertOk()->assertJsonPath('success', true);

    $contact = Contact::query()->where('email', 'new.contact@example.com')->sole();

    expect($contact->tokens()->count())->toBe(1);

    postJson($url, [...$data, 'first_name' => 'Changed'])->assertOk()->assertExactJson(['is_expired' => true]);

    expect($contact->refresh()->first_name)->toBe('New')
        ->and($contact->tokens()->count())->toBe(1);
});

it('unarchives and updates an archived contact with the same email', function (): void {
    ContactType::factory()->create([
        'is_default' => true,
    ]);

    Organization::factory()->create([
        'is_contact_generation_enabled' => true,
        'domains' => [
            ['domain' => 'example.com'],
        ],
    ]);

    $originalType = ContactType::factory()->create();

    $originalOrganization = Organization::factory()->create();

    $archivedContact = Contact::factory()->archived()->create([
        'email' => 'archived.contact@example.com',
        'type_id' => $originalType->getKey(),
        'organization_id' => $originalOrganization->getKey(),
        'preferred' => 'Original Preferred',
        'phone' => '+15550007777',
    ]);

    $plainCode = 123456;

    $authentication = PortalAuthentication::factory()->create([
        'portal_type' => PortalType::KnowledgeManagement,
        'code' => Hash::make((string) $plainCode),
        'created_at' => now(),
    ]);

    $url = URL::signedRoute(
        name: 'api.portal.authenticate.register.embedded',
        parameters: ['authentication' => $authentication, 'email' => 'archived.contact@example.com'],
        absolute: false,
    );

    $contactCount = Contact::query()->count();

    $response = postJson($url, [
        'email' => 'archived.contact@example.com',
        'first_name' => 'Returning',
        'last_name' => 'Contact',
        'mobile' => '+15550008888',
        'code' => $plainCode,
    ]);

    $response
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('user.id', $archivedContact->getKey());

    $archivedContact->refresh();

    expect(Contact::query()->count())->toBe($contactCount)
        ->and($archivedContact->isArchived())->toBeFalse()
        ->and($archivedContact->first_name)->toBe('Returning')
        ->and($archivedContact->last_name)->toBe('Contact')
        ->and($archivedContact->full_name)->toBe('Returning Contact')
        ->and($archivedContact->mobile)->toBe('+15550008888')
        ->and($archivedContact->type_id)->toBe($originalType->getKey())
        ->and($archivedContact->organization_id)->toBe($originalOrganization->getKey())
        ->and($archivedContact->preferred)->toBe('Original Preferred')
        ->and($archivedContact->phone)->toBe('+15550007777')
        ->and($archivedContact->audits()->where('event', 'unarchived')->exists())->toBeTrue()
        ->and(PersonalAccessToken::findToken($response->json('token'))?->tokenable?->is($archivedContact))->toBeTrue();
});

test('it does not rotate the csrf token shared with the admin panel', function (): void {
    ContactType::factory()->create([
        'is_default' => true,
    ]);

    Organization::factory()->create([
        'is_contact_generation_enabled' => true,
        'domains' => [
            ['domain' => 'example.com'],
        ],
    ]);

    $plainCode = 123456;

    $authentication = PortalAuthentication::factory()->create([
        'portal_type' => PortalType::KnowledgeManagement,
        'code' => Hash::make((string) $plainCode),
        'created_at' => now(),
    ]);

    $url = URL::signedRoute(
        name: 'api.portal.authenticate.register.embedded',
        parameters: ['authentication' => $authentication, 'email' => 'new.contact@example.com'],
        absolute: false,
    );

    $host = parse_url(route('api.portal.define'), PHP_URL_HOST);

    config(['sanctum.stateful' => [$host]]);

    session()->start();

    $token = session()->token();

    expect($token)->not()->toBeEmpty();

    withHeader('Referer', 'https://' . $host)
        ->postJson($url, [
            'email' => 'new.contact@example.com',
            'first_name' => 'New',
            'last_name' => 'Contact',
            'mobile' => '+15550001111',
            'code' => $plainCode,
        ])
        ->assertOk();

    expect(session()->token())->toBe($token)
        ->and(auth('contact')->check())->toBeTrue();
});

test('it returns expired flag when portal authentication is expired', function (): void {
    Organization::factory()->create([
        'is_contact_generation_enabled' => true,
        'domains' => [
            ['domain' => 'test.example.com'],
        ],
    ]);

    $plainCode = 222222;

    $authentication = PortalAuthentication::factory()->create([
        'portal_type' => PortalType::KnowledgeManagement,
        'code' => Hash::make((string) $plainCode),
        'created_at' => now()->subDay()->subMinute(),
    ]);

    $url = URL::signedRoute(
        name: 'api.portal.authenticate.register.embedded',
        parameters: ['authentication' => $authentication, 'email' => 'expired.user@test.example.com'],
        absolute: false,
    );

    $response = postJson($url, [
        'email' => 'expired.user@test.example.com',
        'first_name' => 'Expired',
        'last_name' => 'User',
        'mobile' => '+15550003333',
        'code' => $plainCode,
    ]);

    $response
        ->assertOk()
        ->assertJsonPath('is_expired', true);

    expect(Contact::query()->where('email', 'expired.user@test.example.com')->exists())->toBeFalse();
});

test('it forbids registration when email domain does not match an enabled organization', function (): void {
    Organization::factory()->create([
        'is_contact_generation_enabled' => true,
        'domains' => [
            ['domain' => 'allowed.com'],
        ],
    ]);

    $plainCode = 333333;

    $authentication = PortalAuthentication::factory()->create([
        'portal_type' => PortalType::KnowledgeManagement,
        'code' => Hash::make((string) $plainCode),
        'created_at' => now(),
    ]);

    $url = URL::signedRoute(
        name: 'api.portal.authenticate.register.embedded',
        parameters: ['authentication' => $authentication, 'email' => 'user@not-allowed.com'],
        absolute: false,
    );

    $response = postJson($url, [
        'email' => 'user@not-allowed.com',
        'first_name' => 'No',
        'last_name' => 'Match',
        'mobile' => '+15550004444',
        'code' => $plainCode,
    ]);

    $response->assertForbidden();
});

test('it normalizes stored www domain and allows only base-domain email registration', function (): void {
    ContactType::factory()->create([
        'is_default' => true,
    ]);

    Organization::factory()->create([
        'is_contact_generation_enabled' => true,
        'domains' => [
            ['domain' => 'www.example.com'],
        ],
    ]);

    $allowedCode = 987654;

    $allowedAuthentication = PortalAuthentication::factory()->create([
        'portal_type' => PortalType::KnowledgeManagement,
        'code' => Hash::make((string) $allowedCode),
        'created_at' => now(),
    ]);

    $allowedUrl = URL::signedRoute(
        name: 'api.portal.authenticate.register.embedded',
        parameters: ['authentication' => $allowedAuthentication, 'email' => 'myemail@example.com'],
        absolute: false,
    );

    $allowedResponse = postJson($allowedUrl, [
        'email' => 'myemail@example.com',
        'first_name' => 'My',
        'last_name' => 'Email',
        'mobile' => '+15550006666',
        'code' => $allowedCode,
    ]);

    $allowedResponse
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('user.email', 'myemail@example.com');

    $blockedCode = 876543;

    $blockedAuthentication = PortalAuthentication::factory()->create([
        'portal_type' => PortalType::KnowledgeManagement,
        'code' => Hash::make((string) $blockedCode),
        'created_at' => now(),
    ]);

    $blockedUrl = URL::signedRoute(
        name: 'api.portal.authenticate.register.embedded',
        parameters: ['authentication' => $blockedAuthentication, 'email' => 'myemail@www.example.com'],
        absolute: false,
    );

    $blockedResponse = postJson($blockedUrl, [
        'email' => 'myemail@www.example.com',
        'first_name' => 'My',
        'last_name' => 'Email',
        'mobile' => '+15550007777',
        'code' => $blockedCode,
    ]);

    $blockedResponse->assertForbidden();
});

test('it returns validation error when code is invalid', function (): void {
    Organization::factory()->create([
        'is_contact_generation_enabled' => true,
        'domains' => [
            ['domain' => 'example.com'],
        ],
    ]);

    $authentication = PortalAuthentication::factory()->create([
        'portal_type' => PortalType::KnowledgeManagement,
        'code' => Hash::make((string) 444444),
        'created_at' => now(),
    ]);

    $url = URL::signedRoute(
        name: 'api.portal.authenticate.register.embedded',
        parameters: ['authentication' => $authentication, 'email' => 'new.user@example.com'],
        absolute: false,
    );

    $response = postJson($url, [
        'email' => 'new.user@example.com',
        'first_name' => 'New',
        'last_name' => 'User',
        'mobile' => '+15550005555',
        'code' => 111111,
    ]);

    $response
        ->assertStatus(422)
        ->assertJsonValidationErrors(['code']);
});

it('does not register with an email other than the one the code was sent to', function (array $signedParameters): void {
    Organization::factory()->create([
        'is_contact_generation_enabled' => true,
        'domains' => [
            ['domain' => 'example.com'],
        ],
    ]);

    $archivedContact = Contact::factory()->archived()->create([
        'email' => 'archived.contact@example.com',
        'first_name' => 'Original',
    ]);

    $authentication = PortalAuthentication::factory()->create([
        'portal_type' => PortalType::KnowledgeManagement,
        'code' => Hash::make((string) 123456),
        'created_at' => now(),
    ]);

    $url = URL::signedRoute(
        name: 'api.portal.authenticate.register.embedded',
        parameters: ['authentication' => $authentication, ...$signedParameters],
        absolute: false,
    );

    $contactCount = Contact::query()->count();

    postJson($url, [
        'email' => 'archived.contact@example.com',
        'first_name' => 'Someone',
        'last_name' => 'Else',
        'mobile' => '+15550009999',
        'code' => 123456,
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['email' => 'The email must match the address the code was sent to.']);

    $archivedContact->refresh();

    expect(Contact::query()->count())->toBe($contactCount)
        ->and($archivedContact->isArchived())->toBeTrue()
        ->and($archivedContact->first_name)->toBe('Original');
})->with([
    'a different email' => [['email' => 'requester@example.com']],
    'no email' => [[]],
]);

it('assigns the default contact type and matched organization to a new contact', function () use ($createAuthentication, $signedRegistrationUrl, $createRegistrationOrganization, $registrationPayload): void {
    // The default type is the newest, so it is only chosen if the default flag is honored rather than the oldest-type fallback.
    $otherType = ContactType::factory()->create(['is_default' => false, 'created_at' => now()->subDays(2)]);
    $defaultType = ContactType::factory()->create(['is_default' => true, 'created_at' => now()->subDay()]);

    $organization = $createRegistrationOrganization();

    $otherOrganization = Organization::factory()->create();

    $url = $signedRegistrationUrl($createAuthentication(), 'new.contact@example.com');

    postJson($url, $registrationPayload([
        'type_id' => $otherType->getKey(),
        'organization_id' => $otherOrganization->getKey(),
    ]))
        ->assertOk()
        ->assertJsonPath('success', true);

    $contact = Contact::query()->where('email', 'new.contact@example.com')->sole();

    expect($contact->type_id)->toBe($defaultType->getKey())
        ->and($contact->organization_id)->toBe($organization->getKey());
});

it('assigns the oldest contact type to a new contact when none is marked as the default', function () use ($createAuthentication, $signedRegistrationUrl, $createRegistrationOrganization, $registrationPayload): void {
    $oldestType = ContactType::factory()->create(['is_default' => false, 'created_at' => now()->subDays(2)]);
    ContactType::factory()->create(['is_default' => false, 'created_at' => now()->subDay()]);

    $createRegistrationOrganization();

    postJson($signedRegistrationUrl($createAuthentication(), 'new.contact@example.com'), $registrationPayload())
        ->assertOk()
        ->assertJsonPath('success', true);

    $contact = Contact::query()->where('email', 'new.contact@example.com')->sole();

    expect($contact->type_id)->toBe($oldestType->getKey());
});

it('registers a contact without the optional fields', function () use ($createAuthentication, $signedRegistrationUrl, $createRegistrationOrganization, $registrationPayload): void {
    ContactType::factory()->create(['is_default' => true]);
    $createRegistrationOrganization();

    $url = $signedRegistrationUrl($createAuthentication(), 'new.contact@example.com');

    postJson($url, $registrationPayload(['preferred' => null, 'phone' => null]))->assertOk();

    $contact = Contact::query()->where('email', 'new.contact@example.com')->sole();

    expect($contact->preferred)->toBeNull()
        ->and($contact->phone)->toBeNull();
});

it('accepts an email that differs from the one the code was sent to only by case', function () use ($createAuthentication, $signedRegistrationUrl, $createRegistrationOrganization, $registrationPayload): void {
    ContactType::factory()->create(['is_default' => true]);
    $createRegistrationOrganization();

    $url = $signedRegistrationUrl($createAuthentication(), 'New.Contact@Example.com');

    postJson($url, $registrationPayload(['email' => 'new.contact@example.com']))
        ->assertOk()
        ->assertJsonPath('success', true);

    expect(Contact::query()->where('email', 'new.contact@example.com')->exists())->toBeTrue();
});

it('gives a restored archived contact without an organization the matched organization', function () use ($createAuthentication, $signedRegistrationUrl, $createRegistrationOrganization, $registrationPayload): void {
    $organization = $createRegistrationOrganization();

    $archivedContact = Contact::factory()->archived()->create([
        'email' => 'new.contact@example.com',
        'organization_id' => null,
    ]);

    $url = $signedRegistrationUrl($createAuthentication(), 'new.contact@example.com');

    postJson($url, $registrationPayload())->assertOk();

    expect($archivedContact->refresh()->organization_id)->toBe($organization->getKey());
});

it('validates the inputs', function (array $overrides, string $errorKey) use ($createAuthentication, $signedRegistrationUrl, $createRegistrationOrganization, $registrationPayload): void {
    $createRegistrationOrganization();

    $payload = $registrationPayload($overrides);

    // The code is hashed as submitted, so a malformed code can only be rejected by the format rules.
    $authentication = $createAuthentication($payload['code'] ?? 123456);

    postJson($signedRegistrationUrl($authentication, $payload['email']), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$errorKey]);

    expect(Contact::query()->where('email', $payload['email'])->exists())->toBeFalse()
        ->and($authentication->fresh())->not->toBeNull();
})->with([
    'first_name required' => [['first_name' => null], 'first_name'],
    'first_name max' => [['first_name' => str_repeat('a', 256)], 'first_name'],
    'last_name required' => [['last_name' => null], 'last_name'],
    'last_name max' => [['last_name' => str_repeat('a', 256)], 'last_name'],
    'preferred max' => [['preferred' => str_repeat('a', 256)], 'preferred'],
    'mobile required' => [['mobile' => null], 'mobile'],
    'mobile max' => [['mobile' => str_repeat('1', 256)], 'mobile'],
    'phone max' => [['phone' => str_repeat('1', 256)], 'phone'],
    'email max' => [['email' => str_repeat('a', 250) . '@example.com'], 'email'],
    'code required' => [['code' => null], 'code'],
    'code digits' => [['code' => 12345], 'code'],
    'code integer' => [['code' => 'abcdef'], 'code'],
]);

it('forbids registration unless the email domain belongs to an active organization with contact generation enabled', function (Factory $organization, string $email) use ($createAuthentication, $signedRegistrationUrl, $registrationPayload): void {
    $organization->create(['domains' => [['domain' => 'example.com']]]);

    $authentication = $createAuthentication();

    postJson($signedRegistrationUrl($authentication, $email), $registrationPayload(['email' => $email]))
        ->assertForbidden();

    expect(Contact::query()->where('email', $email)->exists())->toBeFalse()
        ->and($authentication->fresh())->not->toBeNull();
})->with([
    'contact generation disabled' => fn (): array => [
        Organization::factory()->state(['is_contact_generation_enabled' => false]),
        'new.contact@example.com',
    ],
    'archived organization' => fn (): array => [
        Organization::factory()->archived()->state(['is_contact_generation_enabled' => true]),
        'new.contact@example.com',
    ],
    'no email' => fn (): array => [
        Organization::factory()->state(['is_contact_generation_enabled' => true]),
        '',
    ],
]);

describe('the spa route', function () use ($createAuthentication, $signedRegistrationUrl, $createRegistrationOrganization, $registrationPayload): void {
    it('registers a new contact', function () use ($createAuthentication, $signedRegistrationUrl, $createRegistrationOrganization, $registrationPayload): void {
        ContactType::factory()->create(['is_default' => true]);
        $organization = $createRegistrationOrganization();

        $url = $signedRegistrationUrl($createAuthentication(), 'new.contact@example.com', 'portal.register');

        postJson($url, $registrationPayload())
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('user.email', 'new.contact@example.com');

        $contact = Contact::query()->where('email', 'new.contact@example.com')->sole();

        expect($contact->organization_id)->toBe($organization->getKey())
            ->and(auth('contact')->id())->toBe($contact->getKey());
    });

    it('returns a validation error when the code is invalid', function () use ($createAuthentication, $signedRegistrationUrl, $createRegistrationOrganization, $registrationPayload): void {
        $createRegistrationOrganization();

        $url = $signedRegistrationUrl($createAuthentication(), 'new.contact@example.com', 'portal.register');

        postJson($url, $registrationPayload(['code' => 111111]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code' => 'The provided code is invalid.']);

        expect(Contact::query()->where('email', 'new.contact@example.com')->exists())->toBeFalse();
    });
});

it('rejects a request that is not signed or has been tampered with', function (string $routeName) use ($createAuthentication, $signedRegistrationUrl, $createRegistrationOrganization, $registrationPayload): void {
    $createRegistrationOrganization();

    $authentication = $createAuthentication();

    $signedUrl = $signedRegistrationUrl($authentication, 'requester@example.com', $routeName);

    $tamperedUrl = str_replace('requester%40example.com', 'victim%40example.com', $signedUrl);

    expect($tamperedUrl)->not->toBe($signedUrl);

    $payload = $registrationPayload(['email' => 'victim@example.com']);

    postJson(strtok($signedUrl, '?'), $payload)->assertForbidden();
    postJson($tamperedUrl, $payload)->assertForbidden();

    expect(Contact::query()->where('email', 'victim@example.com')->exists())->toBeFalse()
        ->and($authentication->fresh())->not->toBeNull();
})->with([
    'embedded' => ['api.portal.authenticate.register.embedded'],
    'spa' => ['portal.register'],
]);

it('throttles the registration submissions made from one client', function (string $routeName) use ($createAuthentication, $signedRegistrationUrl): void {
    $url = $signedRegistrationUrl($createAuthentication(), 'new.contact@example.com', $routeName);

    foreach (range(1, 10) as $attempt) {
        postJson($url, [])->assertForbidden();
    }

    postJson($url, [])->assertTooManyRequests();
})->with([
    'embedded' => ['api.portal.authenticate.register.embedded'],
    'spa' => ['portal.register'],
]);

describe('email uniqueness', function () use ($createAuthentication, $signedRegistrationUrl, $createRegistrationOrganization, $registrationPayload): void {
    it('rejects an email that belongs to a soft-deleted staff user', function () use ($createAuthentication, $signedRegistrationUrl, $createRegistrationOrganization, $registrationPayload): void {
        $createRegistrationOrganization();

        User::factory()->create(['email' => 'new.contact@example.com'])->delete();

        $authentication = $createAuthentication();

        postJson($signedRegistrationUrl($authentication, 'new.contact@example.com'), $registrationPayload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => KnowledgeManagementPortalRegisterRequest::EMAIL_IN_USE_MESSAGE]);

        expect(Contact::query()->where('email', 'new.contact@example.com')->exists())->toBeFalse()
            ->and($authentication->fresh())->not->toBeNull();
    });

    it('rejects an email that belongs to an active contact', function (string $existingEmail) use ($createAuthentication, $signedRegistrationUrl, $createRegistrationOrganization, $registrationPayload): void {
        $createRegistrationOrganization();

        $existingContact = Contact::factory()->create(['email' => $existingEmail]);

        $authentication = $createAuthentication();

        postJson($signedRegistrationUrl($authentication, 'new.contact@example.com'), $registrationPayload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => KnowledgeManagementPortalRegisterRequest::EMAIL_IN_USE_MESSAGE]);

        expect(Contact::query()->where('email', 'new.contact@example.com')->count())->toBe(1)
            ->and($existingContact->refresh()->first_name)->not->toBe('New')
            ->and($existingContact->tokens()->doesntExist())->toBeTrue()
            ->and($authentication->fresh())->not->toBeNull();
    })->with([
        'the same email' => ['new.contact@example.com'],
        'the same email in a different case' => ['New.Contact@Example.com'],
    ]);

    it('registers a new contact when the only contact with the email is soft-deleted', function () use ($createAuthentication, $signedRegistrationUrl, $createRegistrationOrganization, $registrationPayload): void {
        ContactType::factory()->create(['is_default' => true]);
        $createRegistrationOrganization();

        $deletedContact = Contact::factory()->create(['email' => 'new.contact@example.com']);
        $deletedContact->delete();

        postJson($signedRegistrationUrl($createAuthentication(), 'new.contact@example.com'), $registrationPayload())
            ->assertOk()
            ->assertJsonPath('success', true);

        $contact = Contact::query()->where('email', 'new.contact@example.com')->sole();

        expect($contact->getKey())->not->toBe($deletedContact->getKey());
    });

    it('rejects the registration when an active contact takes the email after validation', function () use ($createAuthentication, $signedRegistrationUrl, $createRegistrationOrganization, $registrationPayload): void {
        ContactType::factory()->create(['is_default' => true]);
        $createRegistrationOrganization();

        $authentication = $createAuthentication();

        $url = $signedRegistrationUrl($authentication, 'new.contact@example.com');

        $payload = $registrationPayload();

        // Listeners cannot be removed, so the flag makes this one inert once it has run. The lookup of the
        // default contact type runs after the code is consumed and validation has passed, just before the save.
        $competingContactCreated = false;

        DB::listen(function (QueryExecuted $query) use (&$competingContactCreated): void {
            if ($competingContactCreated || ! str_contains($query->sql, 'contact_types')) {
                return;
            }

            $competingContactCreated = true;

            Contact::factory()->create(['email' => 'new.contact@example.com']);
        });

        postJson($url, $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => KnowledgeManagementPortalRegisterRequest::EMAIL_IN_USE_MESSAGE]);

        expect(Contact::query()->where('email', 'new.contact@example.com')->count())->toBe(1)
            ->and(auth('contact')->check())->toBeFalse();
    });
});

test('it generates registration url for unknown contact when organization domain matches', function (): void {
    Organization::factory()->create([
        'is_contact_generation_enabled' => true,
        'domains' => [
            ['domain' => 'example.com'],
        ],
    ]);

    $url = URL::signedRoute(name: 'api.portal.request-authentication', absolute: false);

    $response = postJson($url, [
        'email' => 'new.user@example.com',
    ]);

    $response
        ->assertStatus(404)
        ->assertJsonPath('registrationAllowed', true)
        ->assertJsonPath('message', "We've sent an authentication code to new.user@example.com.");

    expect($response->json('authentication_url'))->toContain('/api/portal/register/');

    $authentication = PortalAuthentication::query()->latest('id')->first();

    expect($authentication)->not()->toBeNull()
        ->and($authentication?->portal_type)->toBe(PortalType::KnowledgeManagement)
        ->and($authentication?->educatable_id)->toBeNull();
});

test('it generates spa registration url for unknown contact when organization domain matches', function (): void {
    Organization::factory()->create([
        'is_contact_generation_enabled' => true,
        'domains' => [
            ['domain' => 'example.com'],
        ],
    ]);

    $url = URL::signedRoute(name: 'api.portal.request-authentication', absolute: false);

    $response = postJson($url, [
        'email' => 'new.user@example.com',
    ]);

    $response
        ->assertStatus(404)
        ->assertJsonPath('registrationAllowed', true)
        ->assertJsonPath('message', "We've sent an authentication code to new.user@example.com.");

    expect($response->json('authentication_url'))->toContain('/api/portal/register/');

    $authentication = PortalAuthentication::query()->latest('id')->first();

    expect($authentication)->not()->toBeNull()
        ->and($authentication?->portal_type)->toBe(PortalType::KnowledgeManagement)
        ->and($authentication?->educatable_id)->toBeNull();
});
