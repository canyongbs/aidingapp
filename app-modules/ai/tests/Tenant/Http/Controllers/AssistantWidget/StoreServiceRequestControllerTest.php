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
use AidingApp\Form\Filament\Blocks\PasswordFormFieldBlock;
use AidingApp\Form\Filament\Blocks\UploadFormFieldBlock;
use AidingApp\Portal\Jobs\PersistServiceRequestUpload;
use AidingApp\Portal\Settings\PortalSettings;
use AidingApp\ServiceManagement\Actions\ResolveServiceRequestSecretEncrypter;
use AidingApp\ServiceManagement\Enums\ServiceRequestFileUploadType;
use AidingApp\ServiceManagement\Models\Secret;
use AidingApp\ServiceManagement\Models\ServiceRequest;
use AidingApp\ServiceManagement\Models\ServiceRequestForm;
use AidingApp\ServiceManagement\Models\ServiceRequestFormField;
use AidingApp\ServiceManagement\Models\ServiceRequestFormStep;
use AidingApp\ServiceManagement\Models\ServiceRequestPriority;
use AidingApp\ServiceManagement\Models\ServiceRequestStatus;
use AidingApp\ServiceManagement\Models\ServiceRequestType;
use App\Models\Media;
use Illuminate\Bus\PendingBatch;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;

use Symfony\Component\HttpFoundation\Response;

/**
 * @param array<string, mixed> $data
 *
 * @return TestResponse<Response>
 */
$postAssistantServiceRequest = function (Contact $contact, ServiceRequestType $type, array $data): TestResponse {
    $contact->createToken('assistant-widget-access-token');

    return actingAs($contact, 'contact')->postJson(
        route('widgets.assistant.api.service-request.store', ['type' => $type]),
        $data,
        ['Origin' => config('app.url')],
    );
};

beforeEach(function (): void {
    $portalSettings = app(PortalSettings::class);
    $portalSettings->knowledge_management_portal_enabled = true;
    $portalSettings->ai_support_assistant = true;
    $portalSettings->save();

    ServiceRequestStatus::firstOrCreate(
        ['name' => 'New'],
        ServiceRequestStatus::factory()->open()->systemProtected()->make()->getAttributes(),
    );
});

it('assigns the configured default priority when no priority is submitted', function () use ($postAssistantServiceRequest): void {
    $type = ServiceRequestType::factory()->create();
    $defaultPriority = ServiceRequestPriority::factory()->for($type, 'type')->create();
    $type->update(['default_priority_id' => $defaultPriority->getKey()]);
    $contact = Contact::factory()->create();

    $response = $postAssistantServiceRequest($contact, $type, [
        'title' => 'Assistant priority test',
        'description' => 'Configured priority should be assigned.',
    ]);

    $response->assertOk();

    assertDatabaseHas(ServiceRequest::class, [
        'priority_id' => $defaultPriority->getKey(),
        'respondent_id' => $contact->getKey(),
    ]);
});

it('prohibits a submitted priority when a default priority is configured', function () use ($postAssistantServiceRequest): void {
    $type = ServiceRequestType::factory()->create();
    $defaultPriority = ServiceRequestPriority::factory()->for($type, 'type')->create();
    $submittedPriority = ServiceRequestPriority::factory()->for($type, 'type')->create();
    $type->update(['default_priority_id' => $defaultPriority->getKey()]);
    $contact = Contact::factory()->create();

    $response = $postAssistantServiceRequest($contact, $type, [
        'title' => 'Assistant priority test',
        'description' => 'Configured priority should be enforced.',
        'priority_id' => $submittedPriority->getKey(),
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors('priority_id');

    expect(ServiceRequest::query()->count())->toBe(0);
});

it('requires a priority when no default priority is configured', function () use ($postAssistantServiceRequest): void {
    $type = ServiceRequestType::factory()->create();
    $contact = Contact::factory()->create();

    $response = $postAssistantServiceRequest($contact, $type, [
        'title' => 'Assistant priority test',
        'description' => 'A priority is required.',
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors('priority_id');

    expect(ServiceRequest::query()->count())->toBe(0);
});

it('assigns the submitted priority when no default priority is configured', function () use ($postAssistantServiceRequest): void {
    $type = ServiceRequestType::factory()->create();
    $priority = ServiceRequestPriority::factory()->for($type, 'type')->create();
    $contact = Contact::factory()->create();

    $response = $postAssistantServiceRequest($contact, $type, [
        'title' => 'Assistant priority test',
        'description' => 'Submitted priority should be assigned.',
        'priority_id' => $priority->getKey(),
    ]);

    $response->assertOk();

    assertDatabaseHas(ServiceRequest::class, [
        'priority_id' => $priority->getKey(),
        'respondent_id' => $contact->getKey(),
    ]);
});

it('requires password fields in assistant submissions', function () use ($postAssistantServiceRequest): void {
    $type = ServiceRequestType::factory()->create();
    $priority = ServiceRequestPriority::factory()->for($type, 'type')->create();
    $type->update(['default_priority_id' => $priority->getKey()]);
    $form = ServiceRequestForm::factory()->wizard()->for($type, 'type')->create();
    $step = new ServiceRequestFormStep(['label' => 'Details', 'sort' => 1]);
    $step->submissible()->associate($form);
    $step->save();
    $field = new ServiceRequestFormField([
        'label' => 'Private credential',
        'type' => PasswordFormFieldBlock::type(),
        'is_required' => true,
        'config' => [],
    ]);
    $field->submissible()->associate($form);
    $field->step()->associate($step);
    $field->save();
    $contact = Contact::factory()->create();

    $postAssistantServiceRequest($contact, $type, [
        'title' => 'Assistant password test',
        'description' => 'Password fields are required.',
        'custom_fields' => [],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field->getKey());

    expect(ServiceRequest::query()->exists())->toBeFalse();
});

it('securely attaches password fields submitted by assistant clients', function () use ($postAssistantServiceRequest): void {
    $type = ServiceRequestType::factory()->create();
    $priority = ServiceRequestPriority::factory()->for($type, 'type')->create();
    $type->update(['default_priority_id' => $priority->getKey()]);
    $form = ServiceRequestForm::factory()->wizard()->for($type, 'type')->create();
    $step = new ServiceRequestFormStep(['label' => 'Details', 'sort' => 1]);
    $step->submissible()->associate($form);
    $step->save();
    $field = new ServiceRequestFormField([
        'label' => 'Private credential',
        'type' => PasswordFormFieldBlock::type(),
        'is_required' => true,
        'config' => [],
    ]);
    $field->submissible()->associate($form);
    $field->step()->associate($step);
    $field->save();
    $contact = Contact::factory()->create();
    $secret = Secret::factory()->for($contact, 'author')->create([
        'value' => Crypt::encryptString('service-request-password'),
    ]);

    $postAssistantServiceRequest($contact, $type, [
        'title' => 'Assistant password test',
        'description' => 'Password fields are supported.',
        'custom_fields' => [
            $field->getKey() => $secret->getKey(),
        ],
    ])->assertOk();

    $serviceRequest = ServiceRequest::query()->sole();
    $submittedField = $serviceRequest->serviceRequestFormSubmission->fields()->whereKey($field)->firstOrFail();
    $secret->refresh();

    expect($secret->related->is($serviceRequest))->toBeTrue()
        ->and($submittedField->pivot->getAttribute('response'))->toBe($secret->getKey())
        ->and(app(ResolveServiceRequestSecretEncrypter::class)($serviceRequest)->decryptString($secret->value))
        ->toBe('service-request-password');
});

it('rejects password fields owned by another contact', function () use ($postAssistantServiceRequest): void {
    $type = ServiceRequestType::factory()->create();
    $priority = ServiceRequestPriority::factory()->for($type, 'type')->create();
    $type->update(['default_priority_id' => $priority->getKey()]);
    $form = ServiceRequestForm::factory()->wizard()->for($type, 'type')->create();
    $step = new ServiceRequestFormStep(['label' => 'Details', 'sort' => 1]);
    $step->submissible()->associate($form);
    $step->save();
    $field = new ServiceRequestFormField([
        'label' => 'Private credential',
        'type' => PasswordFormFieldBlock::type(),
        'is_required' => true,
        'config' => [],
    ]);
    $field->submissible()->associate($form);
    $field->step()->associate($step);
    $field->save();
    $contact = Contact::factory()->create();
    $secret = Secret::factory()->for(Contact::factory(), 'author')->create();

    $postAssistantServiceRequest($contact, $type, [
        'title' => 'Assistant password test',
        'description' => 'Password ownership is enforced.',
        'custom_fields' => [
            $field->getKey() => $secret->getKey(),
        ],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('passwords');

    expect(ServiceRequest::query()->exists())->toBeFalse()
        ->and($secret->refresh()->related_id)->toBeNull();
});

it('records files submitted through upload fields as request submissions uploaded by the contact', function (string $originalFileName, string $temporaryExtension) use ($postAssistantServiceRequest): void {
    Storage::fake('s3');

    $type = ServiceRequestType::factory()->create();
    $priority = ServiceRequestPriority::factory()->for($type, 'type')->create();
    $type->update(['default_priority_id' => $priority->getKey()]);
    $form = ServiceRequestForm::factory()->wizard()->for($type, 'type')->create();
    $step = new ServiceRequestFormStep(['label' => 'Details', 'sort' => 1]);
    $step->submissible()->associate($form);
    $step->save();
    $field = new ServiceRequestFormField([
        'label' => 'Screenshot',
        'type' => UploadFormFieldBlock::type(),
        'is_required' => false,
        'config' => [],
    ]);
    $field->submissible()->associate($form);
    $field->step()->associate($step);
    $field->save();
    $contact = Contact::factory()->create();
    $path = 'tmp/' . Str::uuid() . $temporaryExtension;
    Storage::disk('s3')->put($path, UploadedFile::fake()->image('screenshot.png')->getContent());

    $postAssistantServiceRequest($contact, $type, [
        'title' => 'Assistant upload test',
        'description' => 'Upload fields are supported.',
        'custom_fields' => [
            $field->getKey() => [
                ['path' => $path, 'originalFileName' => $originalFileName],
            ],
        ],
    ])->assertOk();

    $media = ServiceRequest::query()->sole()->getFirstMedia('uploads');

    expect(ServiceRequestFileUploadType::fromMedia($media))->toBe(ServiceRequestFileUploadType::RequestSubmission)
        ->and($media->createdBy->is($contact))->toBeTrue()
        ->and($media->getDownloadFilename())->toBe($originalFileName);

    Storage::disk('s3')->assertMissing($path);
})->with([
    'ordinary extension' => ['screenshot.png', '.png'],
    'hyphenated extension' => ['report.v2-final', ''],
]);

it('rejects a disallowed file type on an upload field and saves nothing', function () use ($postAssistantServiceRequest): void {
    Storage::fake('s3');

    $type = ServiceRequestType::factory()->create();
    $priority = ServiceRequestPriority::factory()->for($type, 'type')->create();
    $type->update(['default_priority_id' => $priority->getKey()]);
    $form = ServiceRequestForm::factory()->wizard()->for($type, 'type')->create();
    $step = new ServiceRequestFormStep(['label' => 'Details', 'sort' => 1]);
    $step->submissible()->associate($form);
    $step->save();
    $field = new ServiceRequestFormField([
        'label' => 'Screenshot',
        'type' => UploadFormFieldBlock::type(),
        'is_required' => false,
        'config' => [],
    ]);
    $field->submissible()->associate($form);
    $field->step()->associate($step);
    $field->save();
    $contact = Contact::factory()->create();

    $allowedPath = 'tmp/' . Str::uuid() . '.png';
    Storage::disk('s3')->put($allowedPath, UploadedFile::fake()->image('screenshot.png')->getContent());
    $disallowedPath = 'tmp/' . Str::uuid() . '.zip';
    $emptyZipArchive = "PK\x05\x06" . str_repeat("\x00", 18);
    Storage::disk('s3')->put($disallowedPath, $emptyZipArchive);

    $postAssistantServiceRequest($contact, $type, [
        'title' => 'Assistant upload test',
        'description' => 'Disallowed file types are rejected.',
        'custom_fields' => [
            $field->getKey() => [
                ['path' => $allowedPath, 'originalFileName' => 'screenshot.png'],
                ['path' => $disallowedPath, 'originalFileName' => 'archive.zip'],
            ],
        ],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field->getKey());

    expect(ServiceRequest::query()->exists())->toBeFalse()
        ->and(Media::query()->exists())->toBeFalse();

    Storage::disk('s3')->assertExists([$allowedPath, $disallowedPath]);
});

it('rejects upload entries that are not temporary uploads', function (string $path) use ($postAssistantServiceRequest): void {
    Storage::fake('s3');

    $type = ServiceRequestType::factory()->create();
    $priority = ServiceRequestPriority::factory()->for($type, 'type')->create();
    $type->update(['default_priority_id' => $priority->getKey()]);
    $form = ServiceRequestForm::factory()->wizard()->for($type, 'type')->create();
    $step = new ServiceRequestFormStep(['label' => 'Details', 'sort' => 1]);
    $step->submissible()->associate($form);
    $step->save();
    $field = new ServiceRequestFormField([
        'label' => 'Screenshot',
        'type' => UploadFormFieldBlock::type(),
        'is_required' => false,
        'config' => [],
    ]);
    $field->submissible()->associate($form);
    $field->step()->associate($step);
    $field->save();
    $contact = Contact::factory()->create();
    Storage::disk('s3')->put($path, UploadedFile::fake()->image('screenshot.png')->getContent());

    $postAssistantServiceRequest($contact, $type, [
        'title' => 'Assistant upload test',
        'description' => 'Only temporary uploads are accepted.',
        'custom_fields' => [
            $field->getKey() => [
                ['path' => $path, 'originalFileName' => 'screenshot.png'],
            ],
        ],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors("{$field->getKey()}.0.path");

    Storage::disk('s3')->assertExists($path);

    expect(ServiceRequest::query()->exists())->toBeFalse()
        ->and(Media::query()->exists())->toBeFalse();
})->with([
    'other stored file' => fn (): string => 'uploads/' . Str::uuid() . '.png',
    'uppercase temporary directory' => fn (): string => 'TMP/' . Str::uuid() . '.pdf',
]);

it('rejects an upload entry whose temporary file no longer exists', function () use ($postAssistantServiceRequest): void {
    Storage::fake('s3');

    $type = ServiceRequestType::factory()->create();
    $priority = ServiceRequestPriority::factory()->for($type, 'type')->create();
    $type->update(['default_priority_id' => $priority->getKey()]);
    $form = ServiceRequestForm::factory()->wizard()->for($type, 'type')->create();
    $step = new ServiceRequestFormStep(['label' => 'Details', 'sort' => 1]);
    $step->submissible()->associate($form);
    $step->save();
    $field = new ServiceRequestFormField([
        'label' => 'Screenshot',
        'type' => UploadFormFieldBlock::type(),
        'is_required' => false,
        'config' => [],
    ]);
    $field->submissible()->associate($form);
    $field->step()->associate($step);
    $field->save();
    $contact = Contact::factory()->create();

    $postAssistantServiceRequest($contact, $type, [
        'title' => 'Assistant upload test',
        'description' => 'A missing temporary file fails the field.',
        'custom_fields' => [
            $field->getKey() => [
                ['path' => 'tmp/' . Str::uuid() . '.png', 'originalFileName' => 'screenshot.png'],
            ],
        ],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field->getKey());

    expect(ServiceRequest::query()->exists())->toBeFalse()
        ->and(Media::query()->exists())->toBeFalse();
});

it('rejects more files in total than a service request keeps', function () use ($postAssistantServiceRequest): void {
    Storage::fake('s3');
    Bus::fake();

    $type = ServiceRequestType::factory()->create();
    $priority = ServiceRequestPriority::factory()->for($type, 'type')->create();
    $type->update(['default_priority_id' => $priority->getKey()]);
    $form = ServiceRequestForm::factory()->wizard()->for($type, 'type')->create();
    $step = new ServiceRequestFormStep(['label' => 'Details', 'sort' => 1]);
    $step->submissible()->associate($form);
    $step->save();
    $field = new ServiceRequestFormField([
        'label' => 'Screenshot',
        'type' => UploadFormFieldBlock::type(),
        'is_required' => false,
        'config' => [],
    ]);
    $field->submissible()->associate($form);
    $field->step()->associate($step);
    $field->save();
    $contact = Contact::factory()->create();
    $path = 'tmp/' . Str::uuid() . '.png';
    Storage::disk('s3')->put($path, UploadedFile::fake()->image('screenshot.png')->getContent());

    $postAssistantServiceRequest($contact, $type, [
        'title' => 'Assistant limit test',
        'description' => 'Files are limited in total.',
        'attachments' => array_map(
            fn (): array => ['path' => 'tmp/' . Str::uuid() . '.png', 'original_file_name' => 'attachment.png'],
            range(1, 6),
        ),
        'custom_fields' => [
            $field->getKey() => [['path' => $path, 'originalFileName' => 'screenshot.png']],
        ],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['attachments', $field->getKey()]);

    expect(ServiceRequest::query()->exists())->toBeFalse()
        ->and(Media::query()->exists())->toBeFalse();

    Bus::assertNothingBatched();
});

it('rejects too many attachments for a type without a custom form', function () use ($postAssistantServiceRequest): void {
    Bus::fake();

    $type = ServiceRequestType::factory()->create();
    $priority = ServiceRequestPriority::factory()->for($type, 'type')->create();
    $type->update(['default_priority_id' => $priority->getKey()]);
    $contact = Contact::factory()->create();

    $postAssistantServiceRequest($contact, $type, [
        'title' => 'Assistant limit test',
        'description' => 'Attachments are limited.',
        'attachments' => array_map(
            fn (): array => ['path' => 'tmp/' . Str::uuid() . '.png', 'original_file_name' => 'attachment.png'],
            range(1, 7),
        ),
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('attachments');

    expect(ServiceRequest::query()->exists())->toBeFalse();

    Bus::assertNothingBatched();
});

it('accepts temporary attachment entries', function (string $path) use ($postAssistantServiceRequest): void {
    Bus::fake();

    $type = ServiceRequestType::factory()->create();
    $priority = ServiceRequestPriority::factory()->for($type, 'type')->create();
    $type->update(['default_priority_id' => $priority->getKey()]);
    $contact = Contact::factory()->create();

    $postAssistantServiceRequest($contact, $type, [
        'title' => 'Assistant attachment test',
        'description' => 'Temporary uploads are accepted.',
        'attachments' => [
            ['path' => $path, 'original_file_name' => 'document.pdf'],
        ],
    ])->assertOk();

    expect(ServiceRequest::query()->exists())->toBeTrue();

    Bus::assertBatched(fn (PendingBatch $batch): bool => $batch->jobs->count() === 1
        && $batch->jobs->first() instanceof PersistServiceRequestUpload);
})->with([
    'lowercase hex' => 'tmp/0b0f8f4e-6f3e-4a8b-9c1d-2e3f4a5b6c7d.pdf',
    'uppercase hex' => 'tmp/0B0F8F4E-6F3E-4A8B-9C1D-2E3F4A5B6C7D.pdf',
    'no extension' => 'tmp/0b0f8f4e-6f3e-4a8b-9c1d-2e3f4a5b6c7d',
]);

it('rejects attachment entries that are not temporary uploads', function (string $path) use ($postAssistantServiceRequest): void {
    Bus::fake();

    $type = ServiceRequestType::factory()->create();
    $priority = ServiceRequestPriority::factory()->for($type, 'type')->create();
    $type->update(['default_priority_id' => $priority->getKey()]);
    $contact = Contact::factory()->create();

    $postAssistantServiceRequest($contact, $type, [
        'title' => 'Assistant attachment test',
        'description' => 'Only temporary uploads are accepted.',
        'attachments' => [
            ['path' => $path, 'original_file_name' => 'document.pdf'],
        ],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('attachments.0.path');

    expect(ServiceRequest::query()->exists())->toBeFalse();

    Bus::assertNothingBatched();
})->with([
    'other stored file' => 'uploads/0b0f8f4e-6f3e-4a8b-9c1d-2e3f4a5b6c7d.pdf',
    'uppercase temporary directory' => 'TMP/0b0f8f4e-6f3e-4a8b-9c1d-2e3f4a5b6c7d.pdf',
]);

it('rejects a boolean answer for a checkboxes field that was not migrated', function () use ($postAssistantServiceRequest): void {
    $type = ServiceRequestType::factory()->create();
    $priority = ServiceRequestPriority::factory()->for($type, 'type')->create();
    $type->update(['default_priority_id' => $priority->getKey()]);
    $form = ServiceRequestForm::factory()->wizard()->for($type, 'type')->create();
    $step = new ServiceRequestFormStep(['label' => 'Details', 'sort' => 1]);
    $step->submissible()->associate($form);
    $step->save();
    $field = new ServiceRequestFormField([
        'label' => 'Colors',
        'type' => 'checkboxes',
        'is_required' => false,
        'config' => ['hasOtherOption' => false, 'options' => [['label' => 'Red', 'value' => 'red']]],
    ]);
    $field->submissible()->associate($form);
    $field->step()->associate($step);
    $field->save();
    $contact = Contact::factory()->create();

    $postAssistantServiceRequest($contact, $type, [
        'title' => 'Boolean answer',
        'description' => 'Booleans are invalid for new checkboxes fields.',
        'custom_fields' => [$field->getKey() => true],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field->getKey());

    expect(ServiceRequest::query()->exists())->toBeFalse();
});
