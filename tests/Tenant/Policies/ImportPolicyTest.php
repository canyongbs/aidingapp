<?php

/*
<COPYRIGHT>

    Copyright © 2016-2026, Canyon GBS Inc. All rights reserved.

    Aiding App® is licensed under the Elastic License 2.0. For more details,
    see <https://github.com/canyongbs/aidingapp/blob/main/LICENSE.>

</COPYRIGHT>
*/

use AidingApp\Report\Filament\Exports\ServiceRequestsExporter;
use App\Filament\Imports\UserImporter;
use App\Models\Import;
use App\Models\User;
use App\Settings\LicenseSettings;
use Illuminate\Support\Facades\URL;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

$createImport = function (User $user, string $importer = UserImporter::class): Import {
    $import = new Import();
    $import->user()->associate($user);
    $import->file_name = 'test-import.csv';
    $import->file_path = '/tmp/test-import.csv';
    $import->importer = $importer;
    $import->total_rows = 10;
    $import->completed_at = now();
    $import->save();

    return $import;
};

$failedRowsUrl = fn (Import $import): string => URL::signedRoute('filament.imports.failed-rows.download', ['authGuard' => 'web', 'import' => $import], absolute: false);

it('allows only the user who ran the import to download failed rows', function () use ($createImport, $failedRowsUrl): void {
    $owner = User::factory()->create();
    $import = $createImport($owner);

    actingAs($owner);

    get($failedRowsUrl($import))->assertSuccessful();

    actingAs(User::factory()->create());

    get($failedRowsUrl($import))->assertForbidden();
});

it('forbids failed rows download when the import belongs to a disabled add-on class', function () use ($createImport, $failedRowsUrl): void {
    $owner = User::factory()->create();
    $import = $createImport($owner, ServiceRequestsExporter::class);

    actingAs($owner);

    $settings = app(LicenseSettings::class);
    $settings->data->addons->serviceManagement = false;
    $settings->save();

    get($failedRowsUrl($import))->assertForbidden();
});
