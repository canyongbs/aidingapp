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

use AidingApp\Ai\Settings\AiClarificationSettings;
use AidingApp\Form\Enums\Rounding;
use AidingApp\Portal\Actions\GeneratePortalServiceRequestFormKitSchema;
use AidingApp\Portal\Actions\GenerateServiceRequestForm;
use AidingApp\Portal\Settings\PortalSettings;
use AidingApp\ServiceManagement\Actions\ResolveUploadsMediaCollectionForServiceRequest;
use AidingApp\ServiceManagement\Models\ServiceRequestForm;
use AidingApp\ServiceManagement\Models\ServiceRequestType;
use App\Models\User;
use App\Settings\LicenseSettings;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function (): void {
    $settings = app(LicenseSettings::class);
    $settings->data->addons->serviceManagement = true;
    $settings->save();
});

it('redirects unauthenticated users to the login page when accessing the preview-entry endpoint', function (): void {
    $type = ServiceRequestType::factory()->create();

    $form = new ServiceRequestForm();
    $form->type()->associate($type);
    $form->save();

    get(route('service-request-forms.preview-entry', ['serviceRequestForm' => $form]))
        ->assertRedirect();
});

it('is forbidden when service management is not enabled on the preview-entry endpoint', function (): void {
    $settings = app(LicenseSettings::class);
    $settings->data->addons->serviceManagement = false;
    $settings->save();

    $user = User::factory()->create();

    $type = ServiceRequestType::factory()->create();

    $form = new ServiceRequestForm();
    $form->type()->associate($type);
    $form->save();

    actingAs($user)
        ->get(route('service-request-forms.preview-entry', ['serviceRequestForm' => $form]))
        ->assertForbidden();
});

it('always returns is_authenticated as false in preview mode regardless of the form setting', function (): void {
    $user = User::factory()->create();

    $type = ServiceRequestType::factory()->create();

    // Form explicitly requires authentication
    $form = new ServiceRequestForm([
        'is_authenticated' => true,
    ]);
    $form->type()->associate($type);
    $form->save();

    $response = actingAs($user)
        ->getJson(route('service-request-forms.preview-entry', ['serviceRequestForm' => $form]))
        ->assertSuccessful()
        ->assertJsonPath('is_authenticated', false);

    // The response must not contain an authentication_url because the widget
    // should not prompt for an email/code when rendering in preview mode.
    $response->assertJsonMissingPath('authentication_url');
});

it('does not include a submission_url in the preview-entry response', function (): void {
    $user = User::factory()->create();

    $type = ServiceRequestType::factory()->create();

    $form = new ServiceRequestForm();
    $form->type()->associate($type);
    $form->save();

    // No submission_url means the widget cannot POST a real submission,
    // which is the mechanism that blocks submissions in preview mode.
    actingAs($user)
        ->getJson(route('service-request-forms.preview-entry', ['serviceRequestForm' => $form]))
        ->assertSuccessful()
        ->assertJsonMissingPath('submission_url');
});

it('inherits the rounding from the portal settings in the preview', function (): void {
    $user = User::factory()->create();

    $type = ServiceRequestType::factory()->create();

    $form = new ServiceRequestForm();
    $form->type()->associate($type);
    $form->save();

    $portalSettings = app(PortalSettings::class);
    $portalSettings->knowledge_management_portal_rounding = Rounding::Full;
    $portalSettings->save();

    actingAs($user)
        ->getJson(route('service-request-forms.preview-entry', ['serviceRequestForm' => $form]))
        ->assertSuccessful()
        ->assertJsonPath('rounding', Rounding::Full->value);
});

it('falls back to a default rounding when the portal setting is not configured', function (): void {
    $user = User::factory()->create();

    $type = ServiceRequestType::factory()->create();

    $form = new ServiceRequestForm();
    $form->type()->associate($type);
    $form->save();

    $portalSettings = app(PortalSettings::class);
    $portalSettings->knowledge_management_portal_rounding = null;
    $portalSettings->save();

    actingAs($user)
        ->getJson(route('service-request-forms.preview-entry', ['serviceRequestForm' => $form]))
        ->assertSuccessful()
        ->assertJsonPath('rounding', 'md');
});

it('returns the schema in the preview-entry response and does not display the form name', function (): void {
    $user = User::factory()->create();

    $type = ServiceRequestType::factory()->create();

    $form = new ServiceRequestForm();
    $form->type()->associate($type);
    $form->save();

    // The form belongs to a type and no longer carries a meaningful name, so the preview
    // does not include one at all.
    actingAs($user)
        ->getJson(route('service-request-forms.preview-entry', ['serviceRequestForm' => $form]))
        ->assertSuccessful()
        ->assertJsonMissingPath('name')
        ->assertJsonStructure(['schema', 'primary_color']);
});

it('returns the same schema as the portal for the service request type', function (): void {
    $user = User::factory()->create();

    $type = ServiceRequestType::factory()->create();

    $form = ServiceRequestForm::factory()
        ->for($type, 'type')
        ->create(['is_wizard' => true, 'is_first_step_combined' => false]);

    $form->steps()->create(['label' => 'Personal details', 'description' => 'Tell us about yourself.', 'sort' => 0]);
    $form->steps()->create(['label' => 'Review', 'sort' => 1]);

    $portalSchema = app(GeneratePortalServiceRequestFormKitSchema::class)(
        app(GenerateServiceRequestForm::class)->execute(
            $type,
            app(ResolveUploadsMediaCollectionForServiceRequest::class)(),
            shouldCombineFirstStepIfEnabled: true,
        ),
    );

    $response = actingAs($user)
        ->getJson(route('service-request-forms.preview-entry', ['serviceRequestForm' => $form]))
        ->assertSuccessful();

    expect($response->json('schema'))->toEqual(json_decode(json_encode($portalSchema, JSON_THROW_ON_ERROR), true));
});

it('shows placeholder text in the clarifying questions step when AI clarification is enabled', function (): void {
    $settings = app(AiClarificationSettings::class);
    $settings->is_enabled = true;
    $settings->save();

    $user = User::factory()->create();

    $type = ServiceRequestType::factory()->create(['is_ai_clarification_enabled' => true]);

    $form = new ServiceRequestForm();
    $form->type()->associate($type);
    $form->save();

    $schema = actingAs($user)
        ->getJson(route('service-request-forms.preview-entry', ['serviceRequestForm' => $form]))
        ->assertSuccessful()
        ->json('schema');

    expect(json_encode($schema, JSON_THROW_ON_ERROR))
        ->toContain('"name":"Question"')
        ->toContain('Clarifying questions will be generated here based on the details provided in the previous steps.');
});

it('does not add a clarifying questions step unless AI clarification is enabled in the settings and for the type', function (bool $isEnabledInSettings, bool $isEnabledForType): void {
    $settings = app(AiClarificationSettings::class);
    $settings->is_enabled = $isEnabledInSettings;
    $settings->save();

    $user = User::factory()->create();

    $type = ServiceRequestType::factory()->create(['is_ai_clarification_enabled' => $isEnabledForType]);

    $form = new ServiceRequestForm();
    $form->type()->associate($type);
    $form->save();

    $schema = actingAs($user)
        ->getJson(route('service-request-forms.preview-entry', ['serviceRequestForm' => $form]))
        ->assertSuccessful()
        ->json('schema');

    $encodedSchema = json_encode($schema, JSON_THROW_ON_ERROR);

    expect($encodedSchema)->not->toContain('"name":"Question"')
        ->and($encodedSchema)->not->toContain('Clarifying questions will be generated here');
})->with([
    'disabled in settings' => [false, true],
    'disabled for type' => [true, false],
]);
