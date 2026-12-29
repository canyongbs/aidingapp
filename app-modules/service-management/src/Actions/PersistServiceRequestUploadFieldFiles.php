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

namespace AidingApp\ServiceManagement\Actions;

use AidingApp\Form\Filament\Blocks\UploadFormFieldBlock;
use AidingApp\ServiceManagement\Enums\ServiceRequestFileUploadType;
use AidingApp\ServiceManagement\Models\ServiceRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class PersistServiceRequestUploadFieldFiles
{
    /**
     * Must be called inside a database transaction, so that the stored files are removed if it is rolled back.
     *
     * @param array<int, array{path: string, originalFileName: string}> $files
     * @param string $attribute The validation key of the upload field, used to report errors against it.
     *
     * @return array<int, int|string> The IDs of the saved media.
     */
    public function __invoke(ServiceRequest $serviceRequest, array $files, string $collection, string $attribute): array
    {
        $mediaIds = [];

        foreach ($files as $file) {
            $path = $file['path'];

            // Errors are keyed on the field, because the forms cannot show an error for a single entry.
            if (! preg_match(UploadFormFieldBlock::TEMPORARY_UPLOAD_PATH_PATTERN, $path)) {
                throw ValidationException::withMessages([
                    $attribute => 'The upload path must be a temporary upload.',
                ]);
            }

            if (! Storage::disk('s3')->exists($path)) {
                throw ValidationException::withMessages([
                    $attribute => 'An uploaded file could not be found. Please upload it again.',
                ]);
            }

            $existingMediaIds = $serviceRequest->media()->pluck('id');
            $uploadName = app(ResolveServiceRequestUploadName::class)($file['originalFileName']);

            try {
                $media = $serviceRequest
                    ->addMediaFromDisk($path, 's3')
                    ->usingName($uploadName['name'])
                    ->usingFileName($uploadName['fileName'])
                    ->createdBy($serviceRequest->respondent)
                    ->withCustomProperties([
                        ServiceRequestFileUploadType::CUSTOM_PROPERTY => ServiceRequestFileUploadType::RequestSubmission->value,
                    ])
                    ->toMediaCollection($collection);
            } finally {
                Storage::disk('s3')->delete($path);

                // Stored files are not part of the transaction, so a rollback has to remove them. Querying
                // for them also finds a file whose save failed after it was written.
                $serviceRequest->media()
                    ->whereNotIn('id', $existingMediaIds)
                    ->get()
                    ->each(fn (Media $storedMedia) => DB::afterRollBack(fn () => $storedMedia->delete()));
            }

            $mediaIds[] = $media->getKey();
        }

        return $mediaIds;
    }
}
