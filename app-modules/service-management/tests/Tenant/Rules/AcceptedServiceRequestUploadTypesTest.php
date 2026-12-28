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

use AidingApp\ServiceManagement\Actions\ResolveUploadsMediaCollectionForServiceRequest;
use AidingApp\ServiceManagement\Rules\AcceptedServiceRequestUploadTypes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

it('limits the number of files to the service request uploads maximum', function (int $filesOverMaximum, bool $passes): void {
    Storage::fake('s3');

    $maxNumberOfFiles = app(ResolveUploadsMediaCollectionForServiceRequest::class)()->getMaxNumberOfFiles();
    $files = array_map(
        fn (): array => ['path' => 'tmp/' . str()->uuid() . '.png', 'originalFileName' => 'screenshot.png'],
        range(1, $maxNumberOfFiles + $filesOverMaximum),
    );

    $validator = Validator::make(['files' => $files], ['files' => [new AcceptedServiceRequestUploadTypes()]]);

    expect($validator->passes())->toBe($passes);
})->with([
    'at the maximum' => [0, true],
    'over the maximum' => [1, false],
]);

it('limits the size of each file to the service request uploads maximum', function (int $bytesOverMaximum, bool $passes): void {
    Storage::fake('s3');

    $maxFileSizeInBytes = app(ResolveUploadsMediaCollectionForServiceRequest::class)()->getMaxFileSizeInMb() * 1000 * 1000;
    $path = 'tmp/' . str()->uuid() . '.png';
    Storage::disk('s3')->put($path, str_pad(UploadedFile::fake()->image('a.png')->getContent(), $maxFileSizeInBytes + $bytesOverMaximum, "\x00"));

    $validator = Validator::make(['files' => [['path' => $path]]], ['files' => [new AcceptedServiceRequestUploadTypes()]]);

    expect($validator->passes())->toBe($passes);
})->with([
    'at the maximum' => [0, true],
    'over the maximum' => [1, false],
]);
