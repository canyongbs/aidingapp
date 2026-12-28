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

use Illuminate\Validation\ValidationException;

class EnsureServiceRequestUploadsAreWithinLimit
{
    /**
     * A service request only keeps its latest uploads, so a submission with too many files across
     * its upload fields would silently lose some of them.
     *
     * @param array<string, array<int, mixed>|null> $uploadFieldFiles The files of each custom upload field, keyed by its validation key.
     * @param string $mainAttribute The validation key of the main upload field.
     * @param array<int, mixed> $mainFiles
     */
    public function __invoke(array $uploadFieldFiles, string $mainAttribute, array $mainFiles): void
    {
        $uploadFieldFiles = array_filter($uploadFieldFiles);

        // The main upload field keeps its existing behavior, where only the browser limits the number of files.
        if ($uploadFieldFiles === []) {
            return;
        }

        $uploadsMediaCollection = app(ResolveUploadsMediaCollectionForServiceRequest::class)();

        assert($uploadsMediaCollection !== null);

        $maxNumberOfFiles = $uploadsMediaCollection->getMaxNumberOfFiles();
        $filesByAttribute = array_filter([...$uploadFieldFiles, $mainAttribute => $mainFiles]);

        if (array_sum(array_map(count(...), $filesByAttribute)) <= $maxNumberOfFiles) {
            return;
        }

        throw ValidationException::withMessages(
            array_map(fn (): string => "No more than {$maxNumberOfFiles} files can be uploaded in total.", $filesByAttribute),
        );
    }
}
