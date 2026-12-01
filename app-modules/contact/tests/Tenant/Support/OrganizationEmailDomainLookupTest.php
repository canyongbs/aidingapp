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

use AidingApp\Contact\Models\Organization;
use AidingApp\Contact\Support\OrganizationEmailDomainLookup;

it('matches an exact email domain', function (): void {
    $organization = Organization::factory()->create([
        'domains' => [['domain' => 'example.com']],
    ]);

    $result = app(OrganizationEmailDomainLookup::class)->find('person@example.com');

    expect($result?->is($organization))->toBeTrue();
});

it('matches email domains without regard to case', function (): void {
    $organization = Organization::factory()->create([
        'domains' => [['domain' => 'example.com']],
    ]);

    $result = app(OrganizationEmailDomainLookup::class)->find('person@EXAMPLE.COM');

    expect($result?->is($organization))->toBeTrue();
});

it('normalizes stored www domains before matching', function (): void {
    $organization = Organization::factory()->create([
        'is_contact_generation_enabled' => false,
        'domains' => [['domain' => 'www.example.com']],
    ]);

    $result = app(OrganizationEmailDomainLookup::class)->find('person@example.com');

    expect($result?->is($organization))->toBeTrue();
});

it('normalizes stored URLs with a path and port before matching', function (): void {
    $organization = Organization::factory()->create([
        'domains' => [['domain' => 'https://www.example.com:8443/path']],
    ]);

    $result = app(OrganizationEmailDomainLookup::class)->find('person@example.com');

    expect($result?->is($organization))->toBeTrue();
});

it('returns no organization for an invalid email address', function (): void {
    $lookup = app(OrganizationEmailDomainLookup::class);

    expect($lookup->find('invalid-email'))->toBeNull()
        ->and($lookup->find('person@'))->toBeNull();
});

it('returns no organization when the email domain does not match', function (): void {
    Organization::factory()->create([
        'domains' => [['domain' => 'example.com']],
    ]);

    $result = app(OrganizationEmailDomainLookup::class)->find('person@other.com');

    expect($result)->toBeNull();
});

it('limits matching to the supplied organization', function (): void {
    $matchingOrganization = Organization::factory()->create([
        'domains' => [['domain' => 'example.com']],
    ]);
    $otherOrganization = Organization::factory()->create([
        'domains' => [['domain' => 'other.com']],
    ]);
    $lookup = app(OrganizationEmailDomainLookup::class);

    expect($lookup->find('person@example.com', $matchingOrganization)?->is($matchingOrganization))->toBeTrue()
        ->and($lookup->find('person@example.com', $otherOrganization))->toBeNull();
});

it('builds a normalized domain set from eligible organizations', function (): void {
    $organization = Organization::factory()->create([
        'is_contact_generation_enabled' => false,
        'domains' => [
            ['domain' => ' HTTPS://WWW.Example.COM:8443/path '],
            ['domain' => 'example.com'],
            ['domain' => ''],
            ['domain' => null],
        ],
    ]);
    Organization::factory()->create(['domains' => [['domain' => 'other.example']]]);
    $deletedOrganization = Organization::factory()->create(['domains' => [['domain' => 'deleted.example']]]);
    $deletedOrganization->delete();
    $lookup = app(OrganizationEmailDomainLookup::class);

    expect($lookup->domainSet())->toEqual(['example.com' => true, 'other.example' => true])
        ->and($lookup->domainSet($organization))->toBe(['example.com' => true]);
});

it('does not match an archived organization', function (): void {
    Organization::factory()->archived()->create([
        'domains' => [['domain' => 'example.com']],
    ]);

    expect(app(OrganizationEmailDomainLookup::class)->find('person@example.com'))->toBeNull();
});

it('omits archived organization domains from the domain set', function (): void {
    $archivedOrganization = Organization::factory()->archived()->create([
        'domains' => [['domain' => 'archived.example']],
    ]);
    Organization::factory()->create(['domains' => [['domain' => 'active.example']]]);
    $lookup = app(OrganizationEmailDomainLookup::class);

    expect($lookup->domainSet())->toBe(['active.example' => true])
        ->and($lookup->domainSet($archivedOrganization))->toBe([]);
});

it('lists a held domain that differs only by case, www, scheme, port or path', function (string $domain): void {
    $organization = Organization::factory()->create(['name' => 'Shared College', 'domains' => [['domain' => 'HTTPS://WWW.Shared.edu:8443/path']]]);

    expect(app(OrganizationEmailDomainLookup::class)->heldDomains([$domain])->all())->toBe([[
        'domain' => 'HTTPS://WWW.Shared.edu:8443/path',
        'organization_id' => $organization->getKey(),
        'organization_name' => 'Shared College',
        'is_archived' => false,
    ]]);
})->with([
    'same case' => 'shared.edu',
    'upper case' => 'SHARED.EDU',
    'www prefix' => 'www.shared.edu',
]);

it('lists the held domains of archived organizations', function (): void {
    Organization::factory()->archived()->create(['domains' => [['domain' => 'shared.edu']]]);

    expect(app(OrganizationEmailDomainLookup::class)->heldDomains(['shared.edu'])->pluck('is_archived')->all())->toBe([true]);
});

it('does not list unheld domains, the ignored organization or soft deleted organizations', function (): void {
    $ignored = Organization::factory()->create(['domains' => [['domain' => 'ignored.edu']]]);
    Organization::factory()->create(['domains' => [['domain' => 'deleted.edu']]])->delete();
    Organization::factory()->create(['domains' => [['domain' => 'other.edu']]]);

    expect(app(OrganizationEmailDomainLookup::class)->heldDomains(['ignored.edu', 'deleted.edu', 'unheld.edu'], $ignored))->toBeEmpty();
});

it('finds the holder of each given domain in one lookup, keyed by the domain as given', function (): void {
    $first = Organization::factory()->create(['name' => 'First College', 'domains' => [['domain' => 'WWW.First.edu']]]);
    $second = Organization::factory()->archived()->create(['name' => 'Second College', 'domains' => [['domain' => 'second.edu']]]);

    $held = app(OrganizationEmailDomainLookup::class)->heldDomainsByRequested(['first.edu', 'SECOND.edu', 'www.second.edu', 'unheld.edu']);

    expect($held->keys()->all())->toBe(['first.edu', 'SECOND.edu', 'www.second.edu'])
        ->and($held->get('first.edu'))->toBe(['domain' => 'WWW.First.edu', 'organization_id' => $first->getKey(), 'organization_name' => 'First College', 'is_archived' => false])
        ->and($held->get('SECOND.edu')['organization_id'])->toBe($second->getKey())
        ->and($held->get('www.second.edu')['is_archived'])->toBeTrue();
});
