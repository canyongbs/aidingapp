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

namespace AidingApp\Portal\Jobs;

use AidingApp\Form\Filament\Blocks\UploadFormFieldBlock;
use AidingApp\ServiceManagement\Actions\ResolveServiceRequestUploadName;
use AidingApp\ServiceManagement\Enums\ServiceRequestFileUploadType;
use AidingApp\ServiceManagement\Models\ServiceRequest;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\SkipIfBatchCancelled;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

class PersistServiceRequestUpload implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use Batchable;

    public bool $deleteWhenMissingModels = true;

    public function __construct(
        protected ServiceRequest $serviceRequest,
        protected string $path,
        protected string $originalFileName,
        protected string $collection,
    ) {}

    /**
     * @return array<SkipIfBatchCancelled>
     */
    public function middleware(): array
    {
        return [
            new SkipIfBatchCancelled(),
        ];
    }

    public function handle(): void
    {
        $this->validatePath();

        if (! Storage::exists($this->path)) {
            return;
        }

        $uploadName = app(ResolveServiceRequestUploadName::class)($this->originalFileName);

        try {
            $this->serviceRequest
                ->addMediaFromDisk($this->path)
                ->usingName($uploadName['name'])
                ->usingFileName($uploadName['fileName'])
                ->createdBy($this->serviceRequest->respondent)
                ->withCustomProperties([
                    ServiceRequestFileUploadType::CUSTOM_PROPERTY => ServiceRequestFileUploadType::RequestSubmission->value,
                ])
                ->toMediaCollection($this->collection);
        } finally {
            Storage::delete($this->path);
        }
    }

    protected function validatePath(): void
    {
        if (str_contains($this->path, '..') || str_contains($this->path, '//')) {
            throw new InvalidArgumentException('Invalid path: path traversal not allowed');
        }

        if (! str_starts_with($this->path, 'tmp/')) {
            throw new InvalidArgumentException('Invalid path: must be within tmp/ directory');
        }

        if (! preg_match(UploadFormFieldBlock::TEMPORARY_UPLOAD_PATH_PATTERN, $this->path)) {
            throw new InvalidArgumentException('Invalid path: does not match expected format');
        }
    }
}
