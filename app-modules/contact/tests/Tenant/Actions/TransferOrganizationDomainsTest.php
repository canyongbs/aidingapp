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

use AidingApp\Contact\Actions\TransferOrganizationDomains;
use AidingApp\Contact\Models\Contact;
use AidingApp\Contact\Models\Organization;

it('removes the domains from the organization holding them', function (Organization $holder): void {
    app(TransferOrganizationDomains::class)(new Organization(), ['shared.edu']);

    expect($holder->refresh()->domains)->toBe([['domain' => 'kept.edu']]);
})->with([
    'active' => fn (): Organization => Organization::factory()->create(['domains' => [['domain' => 'shared.edu'], ['domain' => 'kept.edu']]]),
    'archived' => fn (): Organization => Organization::factory()->archived()->create(['domains' => [['domain' => 'shared.edu'], ['domain' => 'kept.edu']]]),
]);

it('matches the domains without regard to case or www', function (string $domain): void {
    $holder = Organization::factory()->create(['domains' => [['domain' => 'WWW.Shared.edu'], ['domain' => 'kept.edu']]]);

    app(TransferOrganizationDomains::class)(new Organization(), [$domain]);

    expect($holder->refresh()->domains)->toBe([['domain' => 'kept.edu']]);
})->with([
    'same case' => 'shared.edu',
    'upper case' => 'SHARED.EDU',
    'www prefix' => 'www.shared.edu',
]);

it('clears the domains of an organization that loses its last domain', function (): void {
    $holder = Organization::factory()->create(['domains' => [['domain' => 'shared.edu']]]);

    app(TransferOrganizationDomains::class)(new Organization(), ['shared.edu']);

    expect($holder->refresh()->domains)->toBeNull();
});

it('leaves the contacts of the organization that held the domain unchanged', function (): void {
    $holder = Organization::factory()->create(['domains' => [['domain' => 'shared.edu']]]);
    $contact = Contact::factory()->create(['email' => 'person@shared.edu', 'organization_id' => $holder->getKey()]);

    app(TransferOrganizationDomains::class)(new Organization(), ['shared.edu']);

    expect($contact->refresh()->organization_id)->toBe($holder->getKey());
});

it('records the removal in the audit history of the organization that held the domain', function (): void {
    $holder = Organization::factory()->create(['domains' => [['domain' => 'shared.edu']]]);

    app(TransferOrganizationDomains::class)(new Organization(), ['shared.edu']);

    expect($holder->audits()->where('event', 'updated')->exists())->toBeTrue();
});

it('removes several domains from one organization and keeps the rest', function (): void {
    $holder = Organization::factory()->create(['domains' => [['domain' => 'first.edu'], ['domain' => 'WWW.Second.edu'], ['domain' => 'kept.edu']]]);

    app(TransferOrganizationDomains::class)(new Organization(), ['first.edu', 'second.edu']);

    expect($holder->refresh()->domains)->toBe([['domain' => 'kept.edu']]);
});

it('removes domains from several organizations at once', function (): void {
    $activeHolder = Organization::factory()->create(['domains' => [['domain' => 'first.edu'], ['domain' => 'kept.edu']]]);
    $archivedHolder = Organization::factory()->archived()->create(['domains' => [['domain' => 'second.edu']]]);

    app(TransferOrganizationDomains::class)(new Organization(), ['first.edu', 'second.edu']);

    expect($activeHolder->refresh()->domains)->toBe([['domain' => 'kept.edu']])
        ->and($archivedHolder->refresh()->domains)->toBeNull();
});

it('leaves organizations alone when none of the domains are held, and keeps the receiving organization\'s own', function (): void {
    $other = Organization::factory()->create(['domains' => [['domain' => 'other.edu']]]);
    $organization = Organization::factory()->create(['domains' => [['domain' => 'mine.edu']]]);

    app(TransferOrganizationDomains::class)($organization, ['mine.edu', 'unheld.edu']);

    expect($other->refresh()->domains)->toBe([['domain' => 'other.edu']])
        ->and($organization->refresh()->domains)->toBe([['domain' => 'mine.edu']]);
});

it('does not touch a soft deleted organization that held the domain', function (): void {
    $deleted = Organization::factory()->create(['domains' => [['domain' => 'shared.edu']]]);
    $deleted->delete();

    app(TransferOrganizationDomains::class)(new Organization(), ['shared.edu']);

    expect(Organization::withTrashed()->findOrFail($deleted->getKey())->domains)->toBe([['domain' => 'shared.edu']]);
});
