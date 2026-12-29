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

use AidingApp\Form\Actions\GenerateSubmissibleValidation;
use AidingApp\Form\Filament\Blocks\FormFieldBlockRegistry;
use AidingApp\Form\Filament\Blocks\UploadFormFieldBlock;
use AidingApp\ServiceManagement\Models\ServiceRequestFormField;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

it('skips fields whose block type is not in the registry', function (): void {
    $known = new ServiceRequestFormField(['type' => 'text_input', 'label' => 'Name', 'is_required' => true, 'config' => []]);
    $known->id = (string) str()->uuid();

    $unknown = new ServiceRequestFormField(['type' => 'removed_block_type', 'label' => 'Gone', 'is_required' => true, 'config' => []]);
    $unknown->id = (string) str()->uuid();

    $rules = (new GenerateSubmissibleValidation())->fields(FormFieldBlockRegistry::keyByType(), new Collection([$known, $unknown]) /** @phpstan-ignore argument.type */);

    expect($rules)->toHaveKey($known->id)->not()->toHaveKey($unknown->id);
});

it('rejects upload field entries that are not temporary uploads', function (string $path, bool $passes): void {
    Storage::fake('s3');

    $field = new ServiceRequestFormField(['type' => UploadFormFieldBlock::type(), 'label' => 'Screenshot', 'is_required' => false, 'config' => []]);
    $field->id = (string) str()->uuid();

    $rules = (new GenerateSubmissibleValidation())->fields(FormFieldBlockRegistry::keyByType(internal: true), new Collection([$field]) /** @phpstan-ignore argument.type */);

    $validator = Validator::make([
        $field->id => [
            ['path' => $path, 'originalFileName' => 'screenshot.png'],
        ],
    ], $rules);

    expect($validator->passes())->toBe($passes)
        ->and($validator->errors()->has("{$field->id}.0.path"))->toBe(! $passes);
})->with([
    'temporary upload' => ['tmp/0b0f8f4e-6f3e-4a8b-9c1d-2e3f4a5b6c7d.png', true],
    'uppercase hex in the file name' => ['tmp/0B0F8F4E-6F3E-4A8B-9C1D-2E3F4A5B6C7D.png', true],
    'other stored file' => ['uploads/screenshot.png', false],
    'additional path segments' => ['tmp/0b0f8f4e-6f3e-4a8b-9c1d-2e3f4a5b6c7d.png/../other.png', false],
    'trailing newline' => ["tmp/0b0f8f4e-6f3e-4a8b-9c1d-2e3f4a5b6c7d.png\n", false],
    'uppercase temporary directory' => ['TMP/0b0f8f4e-6f3e-4a8b-9c1d-2e3f4a5b6c7d.pdf', false],
    'no extension' => ['tmp/0b0f8f4e-6f3e-4a8b-9c1d-2e3f4a5b6c7d', true],
    'extension with a hyphen' => ['tmp/0b0f8f4e-6f3e-4a8b-9c1d-2e3f4a5b6c7d.v2-final', false],
    'trailing dot' => ['tmp/0b0f8f4e-6f3e-4a8b-9c1d-2e3f4a5b6c7d.', false],
]);

it('rejects an upload field value that is not a list of entries', function (): void {
    Storage::fake('s3');

    $field = new ServiceRequestFormField(['type' => UploadFormFieldBlock::type(), 'label' => 'Attachment', 'is_required' => false, 'config' => []]);
    $field->id = (string) str()->uuid();

    $rules = (new GenerateSubmissibleValidation())->fields(FormFieldBlockRegistry::keyByType(internal: true), new Collection([$field]) /** @phpstan-ignore argument.type */);

    $validator = Validator::make([
        $field->id => [
            'attachment' => ['path' => 'tmp/0b0f8f4e-6f3e-4a8b-9c1d-2e3f4a5b6c7d.pdf', 'originalFileName' => 'x.pdf'],
        ],
    ], $rules);

    expect($validator->errors()->has($field->id))->toBeTrue();
});

it('accepts an empty optional upload field', function (): void {
    $field = new ServiceRequestFormField(['type' => UploadFormFieldBlock::type(), 'label' => 'Attachment', 'is_required' => false, 'config' => []]);
    $field->id = (string) str()->uuid();

    $rules = (new GenerateSubmissibleValidation())->fields(FormFieldBlockRegistry::keyByType(internal: true), new Collection([$field]) /** @phpstan-ignore argument.type */);

    $validator = Validator::make([$field->id => null], $rules);

    expect($validator->passes())->toBeTrue();
});

it('requires entries for a required upload field', function (): void {
    $field = new ServiceRequestFormField(['type' => UploadFormFieldBlock::type(), 'label' => 'Attachment', 'is_required' => true, 'config' => []]);
    $field->id = (string) str()->uuid();

    $rules = (new GenerateSubmissibleValidation())->fields(FormFieldBlockRegistry::keyByType(internal: true), new Collection([$field]) /** @phpstan-ignore argument.type */);

    $validator = Validator::make([$field->id => null], $rules);

    expect($validator->fails())->toBeTrue()
        ->and($validator->failed())->toHaveKey("{$field->id}.Required");
});
