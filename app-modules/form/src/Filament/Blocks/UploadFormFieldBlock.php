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

namespace AidingApp\Form\Filament\Blocks;

use AidingApp\Form\Models\SubmissibleField;
use AidingApp\ServiceManagement\Actions\ResolveUploadsMediaCollectionForServiceRequest;
use AidingApp\ServiceManagement\Rules\AcceptedServiceRequestUploadTypes;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

class UploadFormFieldBlock extends FormFieldBlock
{
    public const string TEMPORARY_UPLOAD_PATH_PATTERN = '/^tmp\/[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}(\.[a-zA-Z0-9]+)?\z/';

    public static bool $internal = true;

    public static function type(): string
    {
        return 'upload';
    }

    /**
     * Only an extension that TEMPORARY_UPLOAD_PATH_PATTERN accepts is kept.
     */
    public static function makeTemporaryUploadPath(string $originalFileName): string
    {
        $extension = preg_match('/\.[a-zA-Z0-9]+\z/', $originalFileName, $matches) ? $matches[0] : '';

        return 'tmp/' . Str::uuid() . $extension;
    }

    /**
     * @return array<string, mixed>
     */
    public static function getFormKitSchema(SubmissibleField $field): array
    {
        $uploadsMediaCollection = app(ResolveUploadsMediaCollectionForServiceRequest::class)();

        return [
            '$formkit' => 'upload',
            'label' => $field->label,
            'name' => $field->id,
            ...($field->is_required ? ['validation' => 'required'] : []),
            'multiple' => $field->config['multiple'] ?? false,
            'accept' => ($field->config['accept'] ?? null) ?: ($uploadsMediaCollection?->getExtensionsFull() ?? []),
            'limit' => $field->config['limit'] ?? $uploadsMediaCollection?->getMaxNumberOfFiles(),
            'size' => $field->config['size'] ?? $uploadsMediaCollection?->getMaxFileSizeInMb(),
            'uploadUrl' => route('api.portal.service-request.request-upload-url'),

            ...self::getDescriptionSectionsSchema($field),
        ];
    }

    /**
     * @return array<int, string|ValidationRule>
     */
    public static function getValidationRules(SubmissibleField $field): array
    {
        return ['nullable', 'list', new AcceptedServiceRequestUploadTypes()];
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function getNestedValidationRules(SubmissibleField $field): array
    {
        return [
            '*.path' => ['required', 'string', 'regex:' . static::TEMPORARY_UPLOAD_PATH_PATTERN],
            '*.originalFileName' => ['required', 'string', 'max:255'],
        ];
    }

    protected static function renderedView(): string
    {
        return 'form::blocks.submissions.upload';
    }
}
