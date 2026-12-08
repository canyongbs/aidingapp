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
use AidingApp\Contact\Models\Organization;
use AidingApp\Portal\Enums\PortalType;
use AidingApp\Portal\Models\PortalAuthentication;
use AidingApp\Portal\Settings\PortalSettings;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

$setPortalEnabled = function (bool $enabled): void {
    $settings = app(PortalSettings::class);
    $settings->knowledge_management_portal_enabled = $enabled;
    $settings->save();
};

it('allows requests when the portal is enabled', function () use ($setPortalEnabled): void {
    $setPortalEnabled(true);

    getJson(route('api.portal.define'))->assertOk();
    get(route('portal.show'))->assertOk();
});

describe('when the portal is disabled', function () use ($setPortalEnabled): void {
    beforeEach(function () use ($setPortalEnabled): void {
        $setPortalEnabled(false);
    });

    it('returns a json error for api requests', function (): void {
        getJson(route('api.portal.define'))
            ->assertForbidden()
            ->assertExactJson(['error' => 'The Knowledge Management Portal is not enabled.']);

        get(route('api.portal.resources'))
            ->assertForbidden()
            ->assertExactJson(['error' => 'The Knowledge Management Portal is not enabled.']);
    });

    it('forbids page requests', function (): void {
        get(route('portal.show'))->assertForbidden();
    });

    it('forbids the sign-in and registration endpoints', function (string $routeName): void {
        // Registration is otherwise allowed for this address, so only the middleware can refuse the request.
        Organization::factory()->create([
            'is_contact_generation_enabled' => true,
            'domains' => [['domain' => 'example.com']],
        ]);

        $authentication = PortalAuthentication::factory()->create([
            'portal_type' => PortalType::KnowledgeManagement,
            'code' => Hash::make('123456'),
            'created_at' => now(),
        ]);
        $authentication->educatable()->associate(Contact::factory()->create());
        $authentication->save();

        $url = $routeName === 'api.portal.request-authentication'
            ? URL::signedRoute($routeName, absolute: false)
            : URL::signedRoute($routeName, ['authentication' => $authentication, 'email' => 'contact@example.com'], absolute: false);

        postJson($url, ['email' => 'contact@example.com', 'code' => 123456])
            ->assertForbidden()
            ->assertExactJson(['error' => 'The Knowledge Management Portal is not enabled.']);

        expect($authentication->fresh())->not->toBeNull();
    })->with([
        'request a code' => ['api.portal.request-authentication'],
        'embedded sign in' => ['api.portal.authenticate.embedded'],
        'embedded registration' => ['api.portal.authenticate.register.embedded'],
        'spa sign in' => ['portal.authenticate'],
        'spa registration' => ['portal.register'],
    ]);
});
