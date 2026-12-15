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

use AidingApp\Portal\Settings\PortalSettings;

use function Pest\Laravel\getJson;

beforeEach(function (): void {
    $settings = app(PortalSettings::class);
    $settings->knowledge_management_portal_enabled = true;
    $settings->save();
});

it('allows requests to the application host without an origin or referer', function (): void {
    getJson(config('app.url') . '/api/portal')
        ->assertOk();
});

describe('requests to another host', function (): void {
    $otherHostUrl = 'https://help.customer.test/api/portal';

    it('returns 400 when there is no origin or referer header', function () use ($otherHostUrl): void {
        getJson($otherHostUrl)
            ->assertStatus(400)
            ->assertExactJson(['error' => 'Missing origin/referer header.']);
    });

    it('returns 403 when the origin is not the application host', function (string $header) use ($otherHostUrl): void {
        getJson($otherHostUrl, [$header => 'https://attacker.test/page'])
            ->assertForbidden()
            ->assertExactJson(['error' => 'Origin/Referer not allowed']);
    })->with([
        'origin header' => ['Origin'],
        'referer header' => ['Referer'],
    ]);

    it('allows the request when the origin or referer is the application host', function (string $header) use ($otherHostUrl): void {
        getJson($otherHostUrl, [$header => config('app.url') . '/page'])
            ->assertOk();
    })->with([
        'origin header' => ['Origin'],
        'referer header' => ['Referer'],
    ]);

    it('prefers the origin over the referer', function () use ($otherHostUrl): void {
        getJson($otherHostUrl, [
            'Origin' => 'https://attacker.test',
            'Referer' => config('app.url') . '/page',
        ])
            ->assertForbidden();
    });
});
