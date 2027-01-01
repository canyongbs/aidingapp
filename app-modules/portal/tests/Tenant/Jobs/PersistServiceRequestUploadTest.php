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

use AidingApp\Portal\Jobs\PersistServiceRequestUpload;
use AidingApp\ServiceManagement\Enums\ServiceRequestFileUploadType;
use AidingApp\ServiceManagement\Models\ServiceRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

it('records the file as a request submission uploaded by the respondent', function (): void {
    Storage::fake('s3');

    $serviceRequest = ServiceRequest::factory()->create();
    $path = 'tmp/' . Str::uuid() . '.png';
    Storage::disk('s3')->put($path, UploadedFile::fake()->image('screenshot.png')->getContent());

    expect($serviceRequest->getMedia('uploads'))->toBeEmpty();

    (new PersistServiceRequestUpload($serviceRequest, $path, 'screenshot.png', 'uploads'))->handle();

    $media = $serviceRequest->fresh()->getFirstMedia('uploads');

    expect(ServiceRequestFileUploadType::fromMedia($media))->toBe(ServiceRequestFileUploadType::RequestSubmission)
        ->and($media->createdBy->is($serviceRequest->respondent))->toBeTrue()
        ->and(Storage::disk('s3')->exists($path))->toBeFalse();
});

it('saves the file under its original name', function (string $originalFileName, string $storedFileName): void {
    Storage::fake('s3');

    $serviceRequest = ServiceRequest::factory()->create();
    $path = 'tmp/' . Str::uuid();
    Storage::disk('s3')->put($path, UploadedFile::fake()->image('screenshot.png')->getContent());

    (new PersistServiceRequestUpload($serviceRequest, $path, $originalFileName, 'uploads'))->handle();

    $media = $serviceRequest->fresh()->getFirstMedia('uploads');

    expect($media->file_name)->toBe($storedFileName)
        ->and($media->getDownloadFilename())->toBe($originalFileName);

    Storage::disk('s3')->assertExists($media->getPathRelativeToRoot());
})->with([
    'spaces and no extension' => ['my file', 'my-file'],
    'no extension' => ['my-file', 'my-file'],
    'hyphenated extension' => ['report.v2-final', 'report.v2-final'],
    'risky extension before the last dot' => ['manual.pl.pdf', 'manual-pl.pdf'],
    'non-English name' => ['résumé.pdf', 'résumé.pdf'],
    'spaces after a dot' => ['Dr. Smith notes', 'Dr--Smith-notes'],
    'long non-English name' => [str_repeat('é', 200) . '.pdf', str_repeat('é', 125) . '.pdf'],
]);

it('does not accept a path that is not a temporary upload', function (string $storedPath, string $path): void {
    Storage::fake('s3');

    $serviceRequest = ServiceRequest::factory()->create();
    Storage::disk('s3')->put($storedPath, UploadedFile::fake()->create('document.pdf', 10, 'application/pdf')->getContent());

    expect(fn () => (new PersistServiceRequestUpload($serviceRequest, $path, 'document.pdf', 'uploads'))->handle())
        ->toThrow(InvalidArgumentException::class);

    expect($serviceRequest->fresh()->getMedia('uploads'))->toBeEmpty();

    Storage::disk('s3')->assertExists($storedPath);
})->with([
    'uppercase temporary directory' => ['TMP/0b0f8f4e-6f3e-4a8b-9c1d-2e3f4a5b6c7d.pdf', 'TMP/0b0f8f4e-6f3e-4a8b-9c1d-2e3f4a5b6c7d.pdf'],
    'trailing newline' => ['tmp/0b0f8f4e-6f3e-4a8b-9c1d-2e3f4a5b6c7d.pdf', "tmp/0b0f8f4e-6f3e-4a8b-9c1d-2e3f4a5b6c7d.pdf\n"],
]);
