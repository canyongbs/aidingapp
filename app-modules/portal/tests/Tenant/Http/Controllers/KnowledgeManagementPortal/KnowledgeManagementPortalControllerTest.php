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
use AidingApp\KnowledgeBase\Enums\KnowledgeBaseCategoryTabOrder;
use AidingApp\KnowledgeBase\Settings\KnowledgeBasePortalSettings;
use AidingApp\Portal\Settings\PortalSettings;
use AidingApp\Portal\Support\PendingKnowledgeManagementPortalAuthentication;
use App\Features\PortalHomepageRedesignFeature;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

$enablePortal = function (): void {
    $portalSettings = app(PortalSettings::class);
    $portalSettings->knowledge_management_portal_enabled = true;
    $portalSettings->save();
};

it('returns the configured category tab order', function (): void {
    $portalSettings = app(PortalSettings::class);
    $portalSettings->knowledge_management_portal_enabled = true;
    $portalSettings->save();

    $knowledgeBasePortalSettings = app(KnowledgeBasePortalSettings::class);
    $knowledgeBasePortalSettings->category_tab_order = KnowledgeBaseCategoryTabOrder::MostViewedFeaturedAllArticles;
    $knowledgeBasePortalSettings->save();

    $response = getJson(route('api.portal.define'));

    $response->assertOk();

    expect($response->json('category_tab_order'))->toBe(['most-viewed', 'featured', 'all-articles']);
});

describe('pending authentication', function () use ($enablePortal): void {
    it('returns a sign-in handed off from the staff sign-in page only once', function () use ($enablePortal): void {
        $enablePortal();

        PendingKnowledgeManagementPortalAuthentication::put('contact@example.com', '/api/portal/authenticate/1?signature=abc');

        expect(getJson(route('api.portal.define'))->assertOk()->json('pending_authentication'))->toBe([
            'email' => 'contact@example.com',
            'url' => '/api/portal/authenticate/1?signature=abc',
            'message' => "We've sent an authentication code to contact@example.com.",
        ]);

        expect(getJson(route('api.portal.define'))->assertOk()->json('pending_authentication'))->toBeNull();
    });

    it('does not return a handed off sign-in to a contact who is already signed in', function () use ($enablePortal): void {
        $enablePortal();

        PendingKnowledgeManagementPortalAuthentication::put('contact@example.com', '/api/portal/authenticate/1?signature=abc');

        actingAs(Contact::factory()->create(), 'contact');

        expect(getJson(route('api.portal.define'))->assertOk()->json('pending_authentication'))->toBeNull()
            ->and(session()->has(PendingKnowledgeManagementPortalAuthentication::SESSION_KEY))->toBeFalse();
    });
});

describe('homepage redesign', function () use ($enablePortal): void {
    $addOrganizationImage = function (): void {
        PortalSettings::getSettingsPropertyModel('portal.organization_image')
            ->addMedia(UploadedFile::fake()->image('campus.jpg', 1600, 900))
            ->toMediaCollection('organization_image');
    };

    $fakeTemporaryUrls = function (): void {
        Storage::disk('s3')->buildTemporaryUrlsUsing(
            fn (string $path, DateTimeInterface $expiration, array $options): string => "https://media.test/{$path}",
        );
    };

    it('does not return the organization image while the portal homepage redesign is inactive', function () use ($enablePortal, $addOrganizationImage): void {
        Storage::fake('s3');

        PortalHomepageRedesignFeature::deactivate();

        $enablePortal();
        $addOrganizationImage();

        $response = getJson(route('api.portal.define'))->assertOk();

        expect($response->json('homepage_redesign_enabled'))->toBeFalse()
            ->and($response->json('organization_image'))->toBeNull();
    });

    it('returns the organization image while the portal homepage redesign is active', function () use ($enablePortal, $addOrganizationImage, $fakeTemporaryUrls): void {
        Storage::fake('s3');
        $fakeTemporaryUrls();

        PortalHomepageRedesignFeature::activate();

        $enablePortal();
        $addOrganizationImage();

        $organizationImage = PortalSettings::getSettingsPropertyModel('portal.organization_image')->getFirstMedia('organization_image');

        expect($organizationImage->hasGeneratedConversion('organization_image'))->toBeTrue();

        $response = getJson(route('api.portal.define'))->assertOk();

        expect($response->json('homepage_redesign_enabled'))->toBeTrue()
            ->and($response->json('organization_image'))->toBe('https://media.test/' . $organizationImage->getPathRelativeToRoot('organization_image'));
    });

    it('returns the original organization image until its conversion is generated', function () use ($enablePortal, $addOrganizationImage, $fakeTemporaryUrls): void {
        Storage::fake('s3');
        $fakeTemporaryUrls();

        PortalHomepageRedesignFeature::activate();

        $enablePortal();
        $addOrganizationImage();

        $organizationImage = PortalSettings::getSettingsPropertyModel('portal.organization_image')->getFirstMedia('organization_image');
        $organizationImage->markAsConversionNotGenerated('organization_image')->save();

        expect(getJson(route('api.portal.define'))->assertOk()->json('organization_image'))
            ->toBe('https://media.test/' . $organizationImage->getPathRelativeToRoot());
    });

    it('returns no organization image when none has been uploaded', function () use ($enablePortal): void {
        PortalHomepageRedesignFeature::activate();

        $enablePortal();

        $response = getJson(route('api.portal.define'))->assertOk();

        expect($response->json('homepage_redesign_enabled'))->toBeTrue()
            ->and($response->json('organization_image'))->toBeNull();
    });
});
