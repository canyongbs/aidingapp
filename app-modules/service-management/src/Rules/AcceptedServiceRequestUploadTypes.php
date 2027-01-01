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

namespace AidingApp\ServiceManagement\Rules;

use AidingApp\Form\Filament\Blocks\UploadFormFieldBlock;
use AidingApp\ServiceManagement\Actions\ResolveUploadsMediaCollectionForServiceRequest;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Storage;
use Illuminate\Translation\PotentiallyTranslatedString;

class AcceptedServiceRequestUploadTypes implements ValidationRule
{
    /**
     * Validates the whole list of entries, so that the error is reported on the upload field itself.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            return;
        }

        $uploadsMediaCollection = app(ResolveUploadsMediaCollectionForServiceRequest::class)();

        assert($uploadsMediaCollection !== null);

        $maxNumberOfFiles = $uploadsMediaCollection->getMaxNumberOfFiles();

        // Checked before reading storage, so that a long list cannot cause an unbounded number of requests.
        if ($maxNumberOfFiles !== null && count($value) > $maxNumberOfFiles) {
            $fail("No more than {$maxNumberOfFiles} files can be uploaded.");

            return;
        }

        $disk = Storage::disk('s3');

        foreach ($value as $file) {
            $path = data_get($file, 'path');

            // Malformed entries are reported by the block's nested rules, and must not be read from storage.
            if (! is_string($path) || ! preg_match(UploadFormFieldBlock::TEMPORARY_UPLOAD_PATH_PATTERN, $path) || ! $disk->exists($path)) {
                continue;
            }

            if (! in_array($disk->mimeType($path), $uploadsMediaCollection->getMimes(), true)) {
                $fail('One or more files are of a type that is not supported.');

                return;
            }

            $maxFileSizeInMb = $uploadsMediaCollection->getMaxFileSizeInMb();

            // The collection counts a megabyte as 1,000,000 bytes.
            if ($maxFileSizeInMb !== null && $disk->size($path) > $maxFileSizeInMb * 1000 * 1000) {
                $fail("Each file must be {$maxFileSizeInMb} MB or smaller.");

                return;
            }
        }
    }
}
