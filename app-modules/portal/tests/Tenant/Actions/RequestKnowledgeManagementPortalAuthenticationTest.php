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
use AidingApp\Portal\Actions\RequestKnowledgeManagementPortalAuthentication;
use AidingApp\Portal\Models\PortalAuthentication;
use AidingApp\Portal\Notifications\AuthenticatePortalNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

it('sends a contact a code and returns the url to submit it to', function (bool $isSpa, string $expectedPath): void {
    Notification::fake();

    $contact = Contact::factory()->create(['email' => 'contact@example.com']);

    expect(PortalAuthentication::query()->count())->toBe(0);

    $url = app(RequestKnowledgeManagementPortalAuthentication::class)($contact, $contact->email, $isSpa);

    $authentication = PortalAuthentication::query()->sole();

    expect($authentication->educatable_id)->toBe($contact->getKey())
        ->and(parse_url($url, PHP_URL_PATH))->toBe("{$expectedPath}/{$authentication->getKey()}")
        ->and(parse_url($url, PHP_URL_QUERY))->toContain('signature=');

    Notification::assertSentOnDemand(
        AuthenticatePortalNotification::class,
        fn (AuthenticatePortalNotification $notification): bool => $notification->authentication->is($authentication),
    );
})->with([
    'embedded' => [false, '/api/portal/authenticate'],
    'spa' => [true, '/portal/authenticate'],
]);

it('sends a code for registering with an organization and returns the url to submit it to', function (bool $isSpa, string $expectedPath): void {
    Notification::fake();

    $organization = Organization::factory()->create();

    $url = app(RequestKnowledgeManagementPortalAuthentication::class)($organization, 'new.user@example.com', $isSpa);

    $authentication = PortalAuthentication::query()->sole();

    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    expect($authentication->educatable_id)->toBeNull()
        ->and(parse_url($url, PHP_URL_PATH))->toBe("{$expectedPath}/{$authentication->getKey()}")
        ->and($query['email'] ?? null)->toBe('new.user@example.com');

    Notification::assertSentOnDemand(AuthenticatePortalNotification::class);
})->with([
    'embedded' => [false, '/api/portal/register'],
    'spa' => [true, '/portal/register'],
]);

it('does not send another code when one was recently requested', function (): void {
    Notification::fake();

    $contact = Contact::factory()->create();

    $requestAuthentication = app(RequestKnowledgeManagementPortalAuthentication::class);

    $requestAuthentication($contact, $contact->email);

    expect(fn () => $requestAuthentication($contact, $contact->email))
        ->toThrow(ValidationException::class);

    expect(PortalAuthentication::query()->count())->toBe(1);

    Notification::assertSentOnDemandTimes(AuthenticatePortalNotification::class, 1);
});
