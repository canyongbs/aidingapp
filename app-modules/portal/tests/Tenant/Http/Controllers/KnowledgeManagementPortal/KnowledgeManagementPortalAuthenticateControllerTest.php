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

use AidingApp\Ai\Settings\AiSupportAssistantSettings;
use AidingApp\Contact\Models\Contact;
use AidingApp\InventoryManagement\Models\Asset;
use AidingApp\InventoryManagement\Models\AssetCheckIn;
use AidingApp\InventoryManagement\Models\AssetCheckOut;
use AidingApp\LicenseManagement\Models\ProductLicense;
use AidingApp\Portal\Enums\PortalType;
use AidingApp\Portal\Models\PortalAuthentication;
use AidingApp\Portal\Models\PortalGuest;
use AidingApp\Portal\Settings\PortalSettings;
use App\Settings\LicenseSettings;
use App\Support\AuthenticationCodeRateLimiter;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;

use function Pest\Laravel\postJson;
use function Pest\Laravel\withHeader;

beforeEach(function (): void {
    $portalSettings = app(PortalSettings::class);
    $portalSettings->knowledge_management_portal_enabled = true;
    $portalSettings->knowledge_management_portal_service_management = false;
    $portalSettings->ai_support_assistant = false;
    $portalSettings->save();

    $assistantSettings = app(AiSupportAssistantSettings::class);
    $assistantSettings->is_enabled = false;
    $assistantSettings->save();
});

$createAuthenticationUrl = function (Contact $contact, string $routeName = 'api.portal.authenticate.embedded', ?CarbonInterface $createdAt = null): string {
    $authentication = PortalAuthentication::factory()->create([
        'portal_type' => PortalType::KnowledgeManagement,
        'code' => Hash::make('654321'),
        'created_at' => $createdAt ?? now(),
    ]);
    $authentication->educatable()->associate($contact);
    $authentication->save();

    return URL::signedRoute(
        name: $routeName,
        parameters: ['authentication' => $authentication],
        absolute: false,
    );
};

$authenticate = fn (Contact $contact): TestResponse => postJson($createAuthenticationUrl($contact), ['code' => 654321]);

$setAddons = function (array $addons): void {
    $licenseSettings = app(LicenseSettings::class);

    foreach ($addons as $addon => $enabled) {
        $licenseSettings->data->addons->{$addon} = $enabled;
    }

    $licenseSettings->save();
};

test('it returns expired and creates guest session when authentication is expired', function (): void {
    $plainCode = 123456;

    $authentication = PortalAuthentication::factory()->create([
        'portal_type' => PortalType::KnowledgeManagement,
        'code' => Hash::make((string) $plainCode),
        'created_at' => now()->subDay()->subMinute(),
    ]);

    $url = URL::signedRoute(
        name: 'api.portal.authenticate.embedded',
        parameters: ['authentication' => $authentication],
        absolute: false,
    );

    $response = postJson($url, [
        'code' => $plainCode,
    ]);

    $response
        ->assertOk()
        ->assertJsonPath('is_expired', true)
        ->assertSessionHas('guest_id');

    expect(PortalGuest::query()->count())->toBe(1);
});

test('it reuses existing guest session for expired authentication', function (): void {
    $existingGuest = PortalGuest::factory()->create();

    $plainCode = 223344;

    $authentication = PortalAuthentication::factory()->create([
        'portal_type' => PortalType::KnowledgeManagement,
        'code' => Hash::make((string) $plainCode),
        'created_at' => now()->subDay()->subMinute(),
    ]);

    $url = URL::signedRoute(
        name: 'api.portal.authenticate.embedded',
        parameters: ['authentication' => $authentication],
        absolute: false,
    );

    session(['guest_id' => $existingGuest->getKey()]);

    $response = postJson($url, ['code' => $plainCode]);

    $response
        ->assertOk()
        ->assertJsonPath('is_expired', true)
        ->assertSessionHas('guest_id', $existingGuest->getKey());

    expect(PortalGuest::query()->count())->toBe(1);
});

test('it authenticates contact and clears guest session when code is valid', function (): void {
    $contact = Contact::factory()->create();
    $existingGuest = PortalGuest::factory()->create();

    $plainCode = 654321;

    $authentication = PortalAuthentication::factory()->create([
        'portal_type' => PortalType::KnowledgeManagement,
        'code' => Hash::make((string) $plainCode),
        'created_at' => now(),
    ]);
    $authentication->educatable()->associate($contact);
    $authentication->save();

    $url = URL::signedRoute(
        name: 'api.portal.authenticate.embedded',
        parameters: ['authentication' => $authentication],
        absolute: false,
    );

    session(['guest_id' => $existingGuest->getKey()]);

    $response = postJson($url, ['code' => $plainCode]);

    $response
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('user.id', $contact->getKey())
        ->assertJsonPath('assistant_enabled', false)
        ->assertJsonPath('assistant_widget_loader_url', null)
        ->assertJsonPath('assistant_widget_config_url', null)
        ->assertSessionMissing('guest_id');

    expect($response->json('token'))->not()->toBeEmpty()
        ->and(auth('contact')->check())->toBeTrue();
});

test('it does not accept the same code twice', function (): void {
    $contact = Contact::factory()->create();

    $plainCode = 654321;

    $authentication = PortalAuthentication::factory()->create([
        'portal_type' => PortalType::KnowledgeManagement,
        'code' => Hash::make((string) $plainCode),
        'created_at' => now(),
    ]);
    $authentication->educatable()->associate($contact);
    $authentication->save();

    $url = URL::signedRoute(
        name: 'api.portal.authenticate.embedded',
        parameters: ['authentication' => $authentication],
        absolute: false,
    );

    postJson($url, ['code' => $plainCode])->assertOk()->assertJsonPath('success', true);

    expect($contact->tokens()->count())->toBe(1);

    postJson($url, ['code' => $plainCode])->assertOk()->assertExactJson(['is_expired' => true]);

    expect($contact->tokens()->count())->toBe(1);
});

test('it does not authenticate an archived contact', function (): void {
    $contact = Contact::factory()->create();

    $plainCode = 654321;

    $authentication = PortalAuthentication::factory()->create([
        'portal_type' => PortalType::KnowledgeManagement,
        'code' => Hash::make((string) $plainCode),
        'created_at' => now(),
    ]);
    $authentication->educatable()->associate($contact);
    $authentication->save();

    $contact->archive();

    $url = URL::signedRoute(
        name: 'api.portal.authenticate.embedded',
        parameters: ['authentication' => $authentication],
        absolute: false,
    );

    postJson($url, ['code' => $plainCode])
        ->assertOk()
        ->assertJsonPath('is_expired', true)
        ->assertSessionHas('guest_id');

    expect(auth('contact')->guest())->toBeTrue()
        ->and($contact->tokens()->doesntExist())->toBeTrue();
});

test('it does not rotate the csrf token shared with the admin panel', function (): void {
    $contact = Contact::factory()->create();

    $plainCode = 654321;

    $authentication = PortalAuthentication::factory()->create([
        'portal_type' => PortalType::KnowledgeManagement,
        'code' => Hash::make((string) $plainCode),
        'created_at' => now(),
    ]);
    $authentication->educatable()->associate($contact);
    $authentication->save();

    $url = URL::signedRoute(
        name: 'api.portal.authenticate.embedded',
        parameters: ['authentication' => $authentication],
        absolute: false,
    );

    $host = parse_url(route('api.portal.define'), PHP_URL_HOST);

    config(['sanctum.stateful' => [$host]]);

    session()->start();

    $token = session()->token();

    expect($token)->not()->toBeEmpty();

    withHeader('Referer', 'https://' . $host)
        ->postJson($url, ['code' => $plainCode])
        ->assertOk();

    expect(session()->token())->toBe($token)
        ->and(auth('contact')->check())->toBeTrue();
});

test('it returns validation error when code is invalid', function (): void {
    $contact = Contact::factory()->create();

    $authentication = PortalAuthentication::factory()->create([
        'portal_type' => PortalType::KnowledgeManagement,
        'code' => Hash::make((string) 112233),
        'created_at' => now(),
    ]);
    $authentication->educatable()->associate($contact);
    $authentication->save();

    $url = URL::signedRoute(
        name: 'api.portal.authenticate.embedded',
        parameters: ['authentication' => $authentication],
        absolute: false,
    );

    $response = postJson($url, [
        'code' => 999999,
    ]);

    $response
        ->assertStatus(422)
        ->assertJsonValidationErrors(['code']);
});

test('it returns validation error when code is missing', function (): void {
    $contact = Contact::factory()->create();

    $authentication = PortalAuthentication::factory()->create([
        'portal_type' => PortalType::KnowledgeManagement,
        'code' => Hash::make((string) 445566),
        'created_at' => now(),
    ]);
    $authentication->educatable()->associate($contact);
    $authentication->save();

    $url = URL::signedRoute(
        name: 'api.portal.authenticate.embedded',
        parameters: ['authentication' => $authentication],
        absolute: false,
    );

    $response = postJson($url, []);

    $response
        ->assertStatus(422)
        ->assertJsonValidationErrors(['code']);
});

test('it locks the authentication after too many invalid code attempts and rejects even the correct code', function (): void {
    $contact = Contact::factory()->create();

    $plainCode = 778899;

    $authentication = PortalAuthentication::factory()->create([
        'portal_type' => PortalType::KnowledgeManagement,
        'code' => Hash::make((string) $plainCode),
        'created_at' => now(),
    ]);
    $authentication->educatable()->associate($contact);
    $authentication->save();

    $url = URL::signedRoute(
        name: 'api.portal.authenticate.embedded',
        parameters: ['authentication' => $authentication],
        absolute: false,
    );

    foreach (range(1, AuthenticationCodeRateLimiter::MAX_ATTEMPTS) as $attempt) {
        postJson($url, ['code' => 999999])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['code' => 'The provided code is invalid.']);
    }

    postJson($url, ['code' => $plainCode])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['code' => 'Too many invalid attempts. Please request a new code.']);

    expect(auth('contact')->check())->toBeFalse();
});

test('it issues an access token that belongs to the authenticated contact', function () use ($authenticate): void {
    $contact = Contact::factory()->create();

    $response = $authenticate($contact)->assertOk();

    $token = PersonalAccessToken::findToken($response->json('token'));

    expect($token?->tokenable?->is($contact))->toBeTrue()
        ->and($token?->name)->toBe('knowledge-management-portal-access-token');
});

test('it enables service management only when the portal setting and the add-on are both enabled', function (bool $portalSetting, bool $addon, bool $expected) use ($authenticate, $setAddons): void {
    $portalSettings = app(PortalSettings::class);
    $portalSettings->knowledge_management_portal_service_management = $portalSetting;
    $portalSettings->save();

    $setAddons(['serviceManagement' => $addon]);

    $authenticate(Contact::factory()->create())
        ->assertOk()
        ->assertJsonPath('service_management_enabled', $expected);
})->with([
    'setting and add-on enabled' => [true, true, true],
    'add-on disabled' => [true, false, false],
    'setting disabled' => [false, true, false],
]);

test('it reports which licensed add-ons are enabled', function (?string $enabledAddon, array $expectedFlags) use ($authenticate, $setAddons): void {
    $setAddons([
        'serviceMonitoring' => false,
        'advisoryManagement' => false,
        'assetManagement' => false,
        'licenseManagement' => false,
        ...($enabledAddon ? [$enabledAddon => true] : []),
    ]);

    $response = $authenticate(Contact::factory()->create())->assertOk();

    foreach ($expectedFlags as $flag => $expected) {
        $response->assertJsonPath($flag, $expected);
    }
})->with([
    'none enabled' => [null, [
        'service_monitoring_enabled' => false,
        'advisory_management_enabled' => false,
        'asset_management_enabled' => false,
        'license_management_enabled' => false,
    ]],
    'only service monitoring' => ['serviceMonitoring', [
        'service_monitoring_enabled' => true,
        'advisory_management_enabled' => false,
        'asset_management_enabled' => false,
        'license_management_enabled' => false,
    ]],
    'only advisory management' => ['advisoryManagement', [
        'service_monitoring_enabled' => false,
        'advisory_management_enabled' => true,
        'asset_management_enabled' => false,
        'license_management_enabled' => false,
    ]],
    'only asset management' => ['assetManagement', [
        'service_monitoring_enabled' => false,
        'advisory_management_enabled' => false,
        'asset_management_enabled' => true,
        'license_management_enabled' => false,
    ]],
    'only license management' => ['licenseManagement', [
        'service_monitoring_enabled' => false,
        'advisory_management_enabled' => false,
        'asset_management_enabled' => false,
        'license_management_enabled' => true,
    ]],
]);

test('it reports whether the contact has assets or licenses', function (?Closure $arrange, bool $hasAssets, bool $hasLicense) use ($authenticate): void {
    $contact = Contact::factory()->create();

    if ($arrange) {
        $arrange($contact);
    }

    $authenticate($contact)
        ->assertOk()
        ->assertJsonPath('has_assets', $hasAssets)
        ->assertJsonPath('has_license', $hasLicense);
})->with([
    'nothing assigned' => [null, false, false],
    'an asset check in' => [
        function (Contact $contact): void {
            $asset = Asset::factory()->create();

            AssetCheckOut::factory()->for($asset, 'asset')->create();
            AssetCheckIn::factory()->for($asset, 'asset')->create(['checked_in_from_id' => $contact->getKey()]);
        },
        true,
        false,
    ],
    'an asset check out' => [
        fn (Contact $contact) => AssetCheckOut::factory()->create(['checked_out_to_id' => $contact->getKey()]),
        true,
        false,
    ],
    'a product license' => [
        fn (Contact $contact) => ProductLicense::factory()->create(['assigned_to' => $contact->getKey()]),
        false,
        true,
    ],
]);

describe('support assistant', function () use ($authenticate): void {
    it('returns the widget urls when the assistant is enabled in both settings', function () use ($authenticate): void {
        Storage::fake('public');
        Storage::disk('public')->put('widgets/assistant/.vite/manifest.json', json_encode(['src/loader.js' => ['file' => 'assets/loader-abc123.js']]));

        $portalSettings = app(PortalSettings::class);
        $portalSettings->ai_support_assistant = true;
        $portalSettings->save();

        $assistantSettings = app(AiSupportAssistantSettings::class);
        $assistantSettings->is_enabled = true;
        $assistantSettings->save();

        $authenticate(Contact::factory()->create())
            ->assertOk()
            ->assertJsonPath('assistant_enabled', true)
            ->assertJsonPath('assistant_widget_loader_url', url('widgets/assistant/assets/loader-abc123.js'))
            ->assertJsonPath('assistant_widget_config_url', route('widgets.assistant.api.config'));
    });

    it('does not return the widget urls when only one of the settings is enabled', function (bool $portalSetting, bool $assistantSetting) use ($authenticate): void {
        $portalSettings = app(PortalSettings::class);
        $portalSettings->ai_support_assistant = $portalSetting;
        $portalSettings->save();

        $assistantSettings = app(AiSupportAssistantSettings::class);
        $assistantSettings->is_enabled = $assistantSetting;
        $assistantSettings->save();

        $authenticate(Contact::factory()->create())
            ->assertOk()
            ->assertJsonPath('assistant_enabled', false)
            ->assertJsonPath('assistant_widget_loader_url', null)
            ->assertJsonPath('assistant_widget_config_url', null);
    })->with([
        'only the portal setting' => [true, false],
        'only the assistant setting' => [false, true],
    ]);
});

describe('the spa route', function () use ($createAuthenticationUrl): void {
    it('authenticates the contact', function () use ($createAuthenticationUrl): void {
        $contact = Contact::factory()->create();

        postJson($createAuthenticationUrl($contact, 'portal.authenticate'), ['code' => 654321])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('user.id', $contact->getKey());

        expect(auth('contact')->id())->toBe($contact->getKey());
    });

    it('returns a validation error when the code is invalid', function () use ($createAuthenticationUrl): void {
        postJson($createAuthenticationUrl(Contact::factory()->create(), 'portal.authenticate'), ['code' => 111111])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code' => 'The provided code is invalid.']);

        expect(auth('contact')->check())->toBeFalse();
    });

    it('returns the expired flag when the code has expired', function () use ($createAuthenticationUrl): void {
        postJson($createAuthenticationUrl(Contact::factory()->create(), 'portal.authenticate', now()->subDay()->subMinute()), ['code' => 654321])
            ->assertOk()
            ->assertJsonPath('is_expired', true);

        expect(auth('contact')->check())->toBeFalse();
    });
});

it('rejects a request that is not signed or has been tampered with', function (string $routeName) use ($createAuthenticationUrl): void {
    $contact = Contact::factory()->create();

    $signedUrl = $createAuthenticationUrl($contact, $routeName);

    $unsignedUrl = strtok($signedUrl, '?');

    postJson($unsignedUrl, ['code' => 654321])->assertForbidden();
    postJson($signedUrl . '&extra=1', ['code' => 654321])->assertForbidden();

    expect(auth('contact')->check())->toBeFalse()
        ->and(PortalAuthentication::query()->count())->toBe(1);
})->with([
    'embedded' => ['api.portal.authenticate.embedded'],
    'spa' => ['portal.authenticate'],
]);

it('throttles the code submissions made from one client', function (string $routeName) use ($createAuthenticationUrl): void {
    $url = $createAuthenticationUrl(Contact::factory()->create(), $routeName);

    foreach (range(1, 10) as $attempt) {
        postJson($url, [])->assertUnprocessable();
    }

    postJson($url, [])->assertTooManyRequests();
})->with([
    'embedded' => ['api.portal.authenticate.embedded'],
    'spa' => ['portal.authenticate'],
]);
