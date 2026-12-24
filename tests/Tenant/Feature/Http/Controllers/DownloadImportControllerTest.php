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

use AidingApp\Report\Filament\Exports\ServiceRequestsExporter;
use App\Filament\Imports\UserImporter;
use App\Models\Import;
use App\Models\User;
use App\Settings\LicenseSettings;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function (): void {
    Storage::fake('s3');
});

$createImport = function (User $user, string $importer = UserImporter::class, bool $storeFile = true): Import {
    $import = new Import();
    $import->user()->associate($user);
    $import->file_name = 'test-import.csv';
    $import->file_path = '/tmp/test-import.csv';
    $import->importer = $importer;
    $import->total_rows = 10;
    $import->completed_at = now();
    $import->save();

    if ($storeFile) {
        Storage::disk('s3')->put("imports/{$import->getKey()}.csv", 'name,email');
    }

    return $import;
};

it('returns 403 when user lacks import_export.import permission', function () use ($createImport): void {
    $user = User::factory()->create();

    actingAs($user);

    $import = $createImport($user);

    get(URL::signedRoute('imports.download', ['import' => $import]))
        ->assertForbidden();
});

it('returns 404 when import file does not exist on disk', function () use ($createImport): void {
    $user = User::factory()->create();
    $user->givePermissionTo('import_export.import');

    actingAs($user);

    $import = $createImport($user, storeFile: false);

    get(URL::signedRoute('imports.download', ['import' => $import]))
        ->assertNotFound();
});

it('downloads the import file when user is authorized and file exists', function () use ($createImport): void {
    $user = User::factory()->create();
    $user->givePermissionTo('import_export.import');

    actingAs($user);

    $import = $createImport($user);

    get(URL::signedRoute('imports.download', ['import' => $import]))
        ->assertSuccessful()
        ->assertDownload('test-import.csv');
});

it('returns 403 when the signed URL is invalid', function () use ($createImport): void {
    $user = User::factory()->create();
    $user->givePermissionTo('import_export.import');

    actingAs($user);

    $import = $createImport($user);

    get(route('imports.download', ['import' => $import]))
        ->assertForbidden();
});

it('returns 403 when the import belongs to a disabled add-on class', function () use ($createImport): void {
    $user = User::factory()->create();
    $user->givePermissionTo('import_export.import');

    actingAs($user);

    $import = $createImport($user, importer: ServiceRequestsExporter::class);

    $settings = app(LicenseSettings::class);
    $settings->data->addons->serviceManagement = false;
    $settings->save();

    get(URL::signedRoute('imports.download', ['import' => $import]))
        ->assertForbidden();
});
