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
use AidingApp\Form\Filament\Blocks\UploadFormFieldBlock;
use AidingApp\Portal\Jobs\PersistServiceRequestUpload;
use AidingApp\Portal\Settings\PortalSettings;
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
use App\Settings\LicenseSettings;
use Illuminate\Bus\PendingBatch;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;

use Spatie\MediaLibrary\MediaCollections\Events\MediaHasBeenAddedEvent;

beforeEach(function (): void {
    $portalSettings = app(PortalSettings::class);
    $portalSettings->knowledge_management_portal_enabled = true;
    $portalSettings->knowledge_management_portal_service_management = true;
    $portalSettings->save();

    $licenseSettings = app(LicenseSettings::class);
    $licenseSettings->data->addons->serviceManagement = true;
    $licenseSettings->save();

    ServiceRequestStatus::firstOrCreate(
        ['name' => 'New'],
        ServiceRequestStatus::factory()->open()->systemProtected()->make()->getAttributes(),
    );
});

it('prohibits a submitted priority when a default priority is configured', function (): void {
    $type = ServiceRequestType::factory()->create();
    $defaultPriority = ServiceRequestPriority::factory()->for($type, 'type')->create();
    $submittedPriority = ServiceRequestPriority::factory()->for($type, 'type')->create();
    $type->update(['default_priority_id' => $defaultPriority->getKey()]);

    $contact = Contact::factory()->create();

    $response = actingAs($contact, 'contact')->postJson(
        route('api.portal.service-request.store', ['type' => $type]),
        [
            'Main' => [
                'title' => 'Portal priority test',
                'description' => 'Configured priority should be enforced.',
                'priority' => $submittedPriority->getKey(),
            ],
        ],
    );

    $response->assertUnprocessable()
        ->assertJsonValidationErrors('Main.priority');

    expect(ServiceRequest::query()->count())->toBe(0);
});

it('requires a submitted priority when the type has no configured default priority', function (): void {
    $type = ServiceRequestType::factory()->create();
    ServiceRequestPriority::factory()->for($type, 'type')->create();

    $contact = Contact::factory()->create();

    $response = actingAs($contact, 'contact')->postJson(
        route('api.portal.service-request.store', ['type' => $type]),
        [
            'Main' => [
                'title' => 'Portal priority test',
                'description' => 'A priority is required.',
            ],
        ],
    );

    $response->assertUnprocessable()
        ->assertJsonValidationErrors('Main.priority');

    expect(ServiceRequest::query()->count())->toBe(0);
});

it('assigns the configured default priority when no priority is submitted', function (): void {
    $type = ServiceRequestType::factory()->create();
    $priority = ServiceRequestPriority::factory()->for($type, 'type')->create();
    $type->update(['default_priority_id' => $priority->getKey()]);
    $contact = Contact::factory()->create();

    $response = actingAs($contact, 'contact')->postJson(
        route('api.portal.service-request.store', ['type' => $type]),
        ['Main' => ['title' => 'Portal priority test', 'description' => 'A priority is required.']],
    );

    $response->assertSuccessful();

    expect(ServiceRequest::query()->sole()->priority_id)->toBe($priority->getKey());
});

it('accepts temporary upload entries', function (string $path): void {
    Bus::fake();

    $type = ServiceRequestType::factory()->create();
    $priority = ServiceRequestPriority::factory()->for($type, 'type')->create();
    $type->update(['default_priority_id' => $priority->getKey()]);
    $contact = Contact::factory()->create();

    actingAs($contact, 'contact')->postJson(
        route('api.portal.service-request.store', ['type' => $type]),
        [
            'Main' => [
                'title' => 'Portal upload test',
                'description' => 'Temporary uploads are accepted.',
                'upload-file' => [
                    ['path' => $path, 'originalFileName' => 'document.pdf'],
                ],
            ],
        ],
    )->assertSuccessful();

    expect(ServiceRequest::query()->exists())->toBeTrue();

    Bus::assertBatched(fn (PendingBatch $batch): bool => $batch->jobs->count() === 1
        && $batch->jobs->first() instanceof PersistServiceRequestUpload);
})->with([
    'lowercase hex' => 'tmp/0b0f8f4e-6f3e-4a8b-9c1d-2e3f4a5b6c7d.pdf',
    'uppercase hex' => 'tmp/0B0F8F4E-6F3E-4A8B-9C1D-2E3F4A5B6C7D.pdf',
    'no extension' => 'tmp/0b0f8f4e-6f3e-4a8b-9c1d-2e3f4a5b6c7d',
]);

it('rejects upload entries that are not temporary uploads', function (string $path): void {
    Bus::fake();

    $type = ServiceRequestType::factory()->create();
    $priority = ServiceRequestPriority::factory()->for($type, 'type')->create();
    $type->update(['default_priority_id' => $priority->getKey()]);
    $contact = Contact::factory()->create();

    actingAs($contact, 'contact')->postJson(
        route('api.portal.service-request.store', ['type' => $type]),
        [
            'Main' => [
                'title' => 'Portal upload test',
                'description' => 'Only temporary uploads are accepted.',
                'upload-file' => [
                    ['path' => $path, 'originalFileName' => 'document.pdf'],
                ],
            ],
        ],
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('Main.upload-file.0.path');

    expect(ServiceRequest::query()->exists())->toBeFalse();

    Bus::assertNothingBatched();
})->with([
    'other stored file' => 'uploads/0b0f8f4e-6f3e-4a8b-9c1d-2e3f4a5b6c7d.pdf',
    'uppercase temporary directory' => 'TMP/0b0f8f4e-6f3e-4a8b-9c1d-2e3f4a5b6c7d.pdf',
]);

it('attaches submitted password secrets to the service request', function (): void {
    $type = ServiceRequestType::factory()->create();
    $priority = ServiceRequestPriority::factory()->for($type, 'type')->create();
    $contact = Contact::factory()->create();
    $field = new ServiceRequestFormField([
        'label' => 'Password',
        'type' => 'password',
        'is_required' => true,
        'config' => [],
    ]);
    $form = ServiceRequestForm::factory()->for($type, 'type')->create();
    $field->submissible()->associate($form);
    $field->save();

    $form->update([
        'content' => [
            'type' => 'doc',
            'content' => [[
                'type' => 'customBlock',
                'attrs' => [
                    'id' => 'password',
                    'config' => [
                        'fieldId' => $field->getKey(),
                        'label' => 'Password',
                        'isRequired' => true,
                    ],
                ],
            ]],
        ],
    ]);

    $secret = Secret::factory()
        ->for($contact, 'author')
        ->create(['value' => Crypt::encryptString('service-request-password')]);

    $response = actingAs($contact, 'contact')->postJson(
        route('api.portal.service-request.store', ['type' => $type]),
        [
            'Main' => [
                'title' => 'Password submission test',
                'description' => 'Testing secret attachment.',
                'priority' => $priority->getKey(),
            ],
            'Details' => [
                $field->getKey() => $secret->getKey(),
            ],
        ],
    );

    $response->assertSuccessful();

    $serviceRequest = ServiceRequest::query()->sole();

    expect($secret->refresh()->related->is($serviceRequest))->toBeTrue();
});

it('rejects a password secret owned by another contact', function (): void {
    $type = ServiceRequestType::factory()->create();
    $priority = ServiceRequestPriority::factory()->for($type, 'type')->create();
    $contact = Contact::factory()->create();
    $field = new ServiceRequestFormField([
        'label' => 'Password',
        'type' => 'password',
        'is_required' => true,
        'config' => [],
    ]);
    $form = ServiceRequestForm::factory()->for($type, 'type')->create();
    $field->submissible()->associate($form);
    $field->save();

    $form->update([
        'content' => [
            'type' => 'doc',
            'content' => [[
                'type' => 'customBlock',
                'attrs' => [
                    'id' => 'password',
                    'config' => [
                        'fieldId' => $field->getKey(),
                        'label' => 'Password',
                        'isRequired' => true,
                    ],
                ],
            ]],
        ],
    ]);

    $secret = Secret::factory()
        ->for(Contact::factory(), 'author')
        ->create();

    actingAs($contact, 'contact')->postJson(
        route('api.portal.service-request.store', ['type' => $type]),
        [
            'Main' => [
                'title' => 'Invalid password submission test',
                'description' => 'Testing secret ownership.',
                'priority' => $priority->getKey(),
            ],
            'Details' => [
                $field->getKey() => $secret->getKey(),
            ],
        ],
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors("Details.{$field->getKey()}");

    expect(ServiceRequest::query()->exists())->toBeFalse()
        ->and($secret->refresh()->related_id)->toBeNull();
});

describe('upload form fields', function (): void {
    $setUp = function (bool $isFirstStepCombined): array {
        $type = ServiceRequestType::factory()->create();
        $priority = ServiceRequestPriority::factory()->for($type, 'type')->create();
        $type->update(['default_priority_id' => $priority->getKey()]);
        $form = ServiceRequestForm::factory()->wizard()->for($type, 'type')->create(['is_first_step_combined' => $isFirstStepCombined]);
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
        $step->update(['content' => ['type' => 'doc', 'content' => [[
            'type' => 'customBlock',
            'attrs' => ['id' => UploadFormFieldBlock::type(), 'config' => ['fieldId' => $field->getKey(), 'label' => 'Screenshot', 'isRequired' => false]],
        ]]]]);

        return [$type, $field];
    };

    $emptyZipArchive = "PK\x05\x06" . str_repeat("\x00", 18);

    it('accepts an allowed file type on a custom upload field', function () use ($setUp): void {
        Storage::fake('s3');

        [$type, $field] = $setUp(false);
        $contact = Contact::factory()->create();
        $path = 'tmp/' . Str::uuid() . '.png';
        Storage::disk('s3')->put($path, UploadedFile::fake()->image('screenshot.png')->getContent());

        actingAs($contact, 'contact')->postJson(
            route('api.portal.service-request.store', ['type' => $type]),
            [
                'Main' => ['title' => 'Portal upload test', 'description' => 'Allowed file types are accepted.'],
                'Details' => [$field->getKey() => [['path' => $path, 'originalFileName' => 'screenshot.png']]],
            ],
        )->assertSuccessful();

        expect(ServiceRequest::query()->count())->toBe(1);
    });

    it('rejects a disallowed file type on a custom upload field and saves nothing', function (bool $isFirstStepCombined, string $stepKey) use ($setUp, $emptyZipArchive): void {
        Storage::fake('s3');

        [$type, $field] = $setUp($isFirstStepCombined);
        $contact = Contact::factory()->create();
        $path = 'tmp/' . Str::uuid() . '.zip';
        Storage::disk('s3')->put($path, $emptyZipArchive);

        $data = ['Main' => ['title' => 'Portal upload test', 'description' => 'Disallowed file types are rejected.']];
        $data[$stepKey][$field->getKey()] = [['path' => $path, 'originalFileName' => 'archive.zip']];

        actingAs($contact, 'contact')->postJson(route('api.portal.service-request.store', ['type' => $type]), $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors("{$stepKey}.{$field->getKey()}");

        expect(ServiceRequest::query()->exists())->toBeFalse();
    })->with([
        'separate step' => [false, 'Details'],
        'step combined with the main step' => [true, 'Main'],
    ]);

    it('does not apply the custom field file type check to the main upload field', function () use ($setUp, $emptyZipArchive): void {
        Bus::fake();
        Storage::fake('s3');

        [$type] = $setUp(false);
        $contact = Contact::factory()->create();
        $path = 'tmp/' . Str::uuid() . '.zip';
        Storage::disk('s3')->put($path, $emptyZipArchive);

        actingAs($contact, 'contact')->postJson(
            route('api.portal.service-request.store', ['type' => $type]),
            ['Main' => [
                'title' => 'Portal upload test',
                'description' => 'The main upload field is checked when its files are saved.',
                'upload-file' => [['path' => $path, 'originalFileName' => 'archive.zip']],
            ]],
        )->assertSuccessful();

        Bus::assertBatched(fn (PendingBatch $batch): bool => $batch->jobs->count() === 1);
    });

    it('saves files submitted through custom upload fields to the service request', function (bool $isFirstStepCombined, string $stepKey, string $originalFileName, string $temporaryExtension) use ($setUp): void {
        Storage::fake('s3');
        Bus::fake();

        [$type, $field] = $setUp($isFirstStepCombined);
        $contact = Contact::factory()->create();
        $path = 'tmp/' . Str::uuid() . $temporaryExtension;
        Storage::disk('s3')->put($path, UploadedFile::fake()->image('upload.png')->getContent());

        expect(Media::query()->exists())->toBeFalse();

        $data = ['Main' => ['title' => 'Portal custom upload test', 'description' => 'Custom upload files are saved.']];
        $data[$stepKey][$field->getKey()] = [['path' => $path, 'originalFileName' => $originalFileName]];

        actingAs($contact, 'contact')
            ->postJson(route('api.portal.service-request.store', ['type' => $type]), $data)
            ->assertSuccessful();

        $serviceRequest = ServiceRequest::query()->sole();
        $media = $serviceRequest->getFirstMedia('uploads');
        $response = $serviceRequest->serviceRequestFormSubmission
            ->fields()
            ->whereKey($field)
            ->firstOrFail()
            ->pivot
            ->getAttribute('response');

        expect($media->getDownloadFilename())->toBe($originalFileName)
            ->and($media->getCustomProperty(ServiceRequestFileUploadType::CUSTOM_PROPERTY))
            ->toBe(ServiceRequestFileUploadType::RequestSubmission->value)
            ->and($media->createdBy->is($contact))->toBeTrue()
            ->and(json_decode($response, true, flags: JSON_THROW_ON_ERROR))->toBe([$media->getKey()]);

        Storage::disk('s3')->assertMissing($path);

        $html = view('form::blocks.submissions.upload', [
            'response' => $response,
            'label' => 'Screenshot',
            'isRequired' => false,
        ])->render();

        expect($html)->toContain(route('service-request.media.download', ['media' => $media->getKey()]));
    })->with([
        'separate step' => [false, 'Details', 'original-screenshot.png', '.png'],
        'step combined with the main step' => [true, 'Main', 'original-screenshot.png', '.png'],
        'file without an extension' => [false, 'Details', 'my-file', ''],
    ]);

    it('rejects custom upload paths that are not temporary uploads', function (bool $isFirstStepCombined, string $stepKey) use ($setUp): void {
        Storage::fake('s3');
        Bus::fake();

        [$type, $field] = $setUp($isFirstStepCombined);
        $contact = Contact::factory()->create();
        $path = 'uploads/' . Str::uuid() . '.pdf';
        Storage::disk('s3')->put($path, UploadedFile::fake()->create('upload.pdf', 10, 'application/pdf')->getContent());

        $data = ['Main' => ['title' => 'Invalid upload test', 'description' => 'Only temporary upload paths are accepted.']];
        $data[$stepKey][$field->getKey()] = [['path' => $path, 'originalFileName' => 'upload.pdf']];

        actingAs($contact, 'contact')
            ->postJson(route('api.portal.service-request.store', ['type' => $type]), $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors("{$stepKey}.{$field->getKey()}.0.path");

        expect(ServiceRequest::query()->exists())->toBeFalse()
            ->and(Media::query()->exists())->toBeFalse();

        Storage::disk('s3')->assertExists($path);
    })->with([
        'separate step' => [false, 'Details'],
        'step combined with the main step' => [true, 'Main'],
    ]);

    it('saves every file of a multiple-file upload field in the order submitted', function () use ($setUp): void {
        Storage::fake('s3');
        Bus::fake();

        [$type, $field] = $setUp(false);
        $contact = Contact::factory()->create();
        $firstPath = 'tmp/' . Str::uuid() . '.png';
        $secondPath = 'tmp/' . Str::uuid() . '.png';
        Storage::disk('s3')->put($firstPath, UploadedFile::fake()->image('first.png')->getContent());
        Storage::disk('s3')->put($secondPath, UploadedFile::fake()->image('second.png')->getContent());

        actingAs($contact, 'contact')->postJson(
            route('api.portal.service-request.store', ['type' => $type]),
            [
                'Main' => [
                    'title' => 'Portal multiple upload test',
                    'description' => 'Every file is saved in order.',
                ],
                'Details' => [
                    $field->getKey() => [
                        ['path' => $firstPath, 'originalFileName' => 'first.png'],
                        ['path' => $secondPath, 'originalFileName' => 'second.png'],
                    ],
                ],
            ],
        )->assertSuccessful();

        $serviceRequest = ServiceRequest::query()->sole();
        $first = $serviceRequest->getMedia('uploads')->firstWhere('name', 'first');
        $second = $serviceRequest->getMedia('uploads')->firstWhere('name', 'second');
        $response = $serviceRequest->serviceRequestFormSubmission
            ->fields()
            ->whereKey($field)
            ->firstOrFail()
            ->pivot
            ->getAttribute('response');

        expect(json_decode($response, true, flags: JSON_THROW_ON_ERROR))->toBe([$first->getKey(), $second->getKey()]);

        Storage::disk('s3')->assertMissing([$firstPath, $secondPath]);
    });

    it('rejects a custom upload whose temporary file no longer exists and saves nothing', function () use ($setUp): void {
        Storage::fake('s3');
        Bus::fake();

        [$type, $field] = $setUp(false);
        $secondStep = new ServiceRequestFormStep(['label' => 'More', 'sort' => 2]);
        $secondStep->submissible()->associate($type->form);
        $secondStep->save();
        $secondField = new ServiceRequestFormField(['label' => 'Log', 'type' => UploadFormFieldBlock::type(), 'is_required' => false, 'config' => []]);
        $secondField->submissible()->associate($type->form);
        $secondField->step()->associate($secondStep);
        $secondField->save();
        $contact = Contact::factory()->create();
        $mainPath = 'tmp/' . Str::uuid() . '.png';
        $savedPath = 'tmp/' . Str::uuid() . '.png';
        $missingPath = 'tmp/' . Str::uuid() . '.png';
        Storage::disk('s3')->put($mainPath, UploadedFile::fake()->image('main.png')->getContent());
        Storage::disk('s3')->put($savedPath, UploadedFile::fake()->image('saved.png')->getContent());

        expect(Media::query()->exists())->toBeFalse();

        actingAs($contact, 'contact')->postJson(
            route('api.portal.service-request.store', ['type' => $type]),
            [
                'Main' => [
                    'title' => 'Portal missing upload test',
                    'description' => 'A missing temporary file fails the field.',
                    'upload-file' => [['path' => $mainPath, 'originalFileName' => 'main.png']],
                ],
                'Details' => [$field->getKey() => [['path' => $savedPath, 'originalFileName' => 'saved.png']]],
                'More' => [$secondField->getKey() => [['path' => $missingPath, 'originalFileName' => 'missing.png']]],
            ],
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors("More.{$secondField->getKey()}");

        expect(ServiceRequest::query()->exists())->toBeFalse()
            ->and(Media::query()->exists())->toBeFalse()
            ->and(Storage::disk('s3')->allFiles())->toBe([$mainPath]);

        Bus::assertNothingBatched();
    });

    it('rejects too many files on the main upload field when no custom upload field is used', function () use ($setUp): void {
        Bus::fake();

        [$type] = $setUp(false);
        $contact = Contact::factory()->create();
        $files = array_map(
            fn (): array => ['path' => 'tmp/' . Str::uuid() . '.png', 'originalFileName' => 'file.png'],
            range(1, 7),
        );

        actingAs($contact, 'contact')->postJson(
            route('api.portal.service-request.store', ['type' => $type]),
            ['Main' => ['title' => 'Portal limit test', 'description' => 'Files are limited.', 'upload-file' => $files]],
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('Main.upload-file');

        expect(ServiceRequest::query()->exists())->toBeFalse();

        Bus::assertNothingBatched();
    });

    it('limits the total number of files when custom upload fields are used', function (int $mainFiles, int $customFiles, bool $isAccepted) use ($setUp): void {
        Storage::fake('s3');
        Bus::fake();

        [$type, $field] = $setUp(false);
        $contact = Contact::factory()->create();
        $upload = function (): array {
            $path = 'tmp/' . Str::uuid() . '.png';
            Storage::disk('s3')->put($path, UploadedFile::fake()->image('file.png')->getContent());

            return ['path' => $path, 'originalFileName' => 'file.png'];
        };

        $data = ['Main' => ['title' => 'Portal limit test', 'description' => 'Files are limited in total.']];
        $data['Main']['upload-file'] = array_map($upload, array_fill(0, $mainFiles, null));
        $data['Details'][$field->getKey()] = array_map($upload, array_fill(0, $customFiles, null));

        $response = actingAs($contact, 'contact')->postJson(route('api.portal.service-request.store', ['type' => $type]), $data);

        if ($isAccepted) {
            $response->assertSuccessful();
        } else {
            $response->assertUnprocessable()
                ->assertJsonValidationErrors(['Main.upload-file', "Details.{$field->getKey()}"]);

            Bus::assertNothingBatched();
        }

        expect(ServiceRequest::query()->exists())->toBe($isAccepted)
            ->and(Media::query()->count())->toBe($isAccepted ? $customFiles : 0);
    })->with([
        'at the limit' => [5, 1, true],
        'over the limit' => [6, 1, false],
    ]);

    it('removes temporary and copied files when saving custom upload media fails', function (string $event) use ($setUp): void {
        Storage::fake('s3');
        Bus::fake();

        [$type, $field] = $setUp(false);
        $contact = Contact::factory()->create();
        $path = 'tmp/' . Str::uuid() . '.png';
        Storage::disk('s3')->put($path, UploadedFile::fake()->image('upload.png')->getContent());
        Event::listen($event, function (): never {
            throw new RuntimeException('Media persistence failed.');
        });

        expect(Media::query()->exists())->toBeFalse();

        actingAs($contact, 'contact')->postJson(
            route('api.portal.service-request.store', ['type' => $type]),
            [
                'Main' => ['title' => 'Portal failing upload test', 'description' => 'Failed custom uploads are cleaned up.'],
                'Details' => [$field->getKey() => [['path' => $path, 'originalFileName' => 'upload.png']]],
            ],
        )->assertInternalServerError();

        expect(ServiceRequest::query()->exists())->toBeFalse()
            ->and(Media::query()->exists())->toBeFalse()
            ->and(Storage::disk('s3')->allFiles())->toBe([]);
    })->with([
        'before the file is copied' => fn (): string => 'eloquent.creating: ' . Media::class,
        'after the file is copied' => MediaHasBeenAddedEvent::class,
    ]);
});

describe('checkbox form fields', function (): void {
    $setUp = function (string $fieldType, array $config = []): array {
        $type = ServiceRequestType::factory()->create();
        $priority = ServiceRequestPriority::factory()->for($type, 'type')->create();
        $field = new ServiceRequestFormField([
            'label' => 'Agree',
            'type' => $fieldType,
            'is_required' => true,
            'config' => $config,
        ]);
        $form = ServiceRequestForm::factory()->for($type, 'type')->create();
        $field->submissible()->associate($form);
        $field->save();

        $form->update([
            'content' => [
                'type' => 'doc',
                'content' => [[
                    'type' => 'customBlock',
                    'attrs' => ['id' => $fieldType, 'config' => ['fieldId' => $field->getKey(), 'label' => 'Agree', 'isRequired' => true, ...$config]],
                ]],
            ],
        ]);

        return [$type, $priority, $field];
    };

    it('submits a checkboxes field and shows its answer', function () use ($setUp): void {
        [$type, $priority, $field] = $setUp('checkboxes', ['hasOtherOption' => false, 'options' => [['label' => 'Red', 'value' => 'red'], ['label' => 'Blue', 'value' => 'blue']]]);
        $contact = Contact::factory()->create();

        actingAs($contact, 'contact')->postJson(
            route('api.portal.service-request.store', ['type' => $type]),
            [
                'Main' => ['title' => 'Checkboxes', 'description' => 'Checkboxes field.', 'priority' => $priority->getKey()],
                'Details' => [$field->getKey() => ['red']],
            ],
        )->assertSuccessful();

        $submission = ServiceRequest::query()->sole()->serviceRequestFormSubmission;

        expect($submission->fields()->whereKey($field)->firstOrFail()->pivot->getAttribute('response'))->toBe('["red"]');

        $html = view('service-management::submission', ['submission' => $submission->load('submissible', 'fields')])->render();

        expect($html)->toContain('Red')->and($html)->not->toContain('No response');
    });

    it('rejects a boolean answer for a checkboxes field that was not migrated', function () use ($setUp): void {
        [$type, $priority, $field] = $setUp('checkboxes', ['hasOtherOption' => false, 'options' => [['label' => 'Red', 'value' => 'red']]]);
        $contact = Contact::factory()->create();

        actingAs($contact, 'contact')->postJson(
            route('api.portal.service-request.store', ['type' => $type]),
            [
                'Main' => ['title' => 'Boolean', 'description' => 'Boolean answer.', 'priority' => $priority->getKey()],
                'Details' => [$field->getKey() => true],
            ],
        )->assertUnprocessable()
            ->assertJsonValidationErrors("Details.{$field->getKey()}");
    });

    it('ignores a field with an unknown type instead of failing the submission', function () use ($setUp): void {
        [$type, $priority, $field] = $setUp('removed_block_type');
        $contact = Contact::factory()->create();

        actingAs($contact, 'contact')->postJson(
            route('api.portal.service-request.store', ['type' => $type]),
            ['Main' => ['title' => 'Unknown type', 'description' => 'Unknown field type.', 'priority' => $priority->getKey()]],
        )->assertSuccessful();

        expect(ServiceRequest::query()->count())->toBe(1);
    });
});
