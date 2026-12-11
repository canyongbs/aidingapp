<?php

/*
<COPYRIGHT>

    Copyright © 2016-2026, Canyon GBS Inc. All rights reserved.

    Aiding App® is licensed under the Elastic License 2.0. For more details,
    see <https://github.com/canyongbs/aidingapp/blob/main/LICENSE.>

</COPYRIGHT>
*/

use AidingApp\Report\Filament\Exports\ServiceRequestsExporter;
use App\Filament\Exports\UserExporter;
use App\Models\Export;
use App\Models\User;
use App\Settings\LicenseSettings;
use Filament\Actions\Exports\Downloaders\CsvDownloader;
use Illuminate\Support\Facades\URL;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function (): void {
    $csvDownloader = Mockery::mock(CsvDownloader::class);
    $csvDownloader->shouldReceive('__invoke')->andReturn(response()->streamDownload(fn (): int => print ('test,data'), 'test-export.csv'));

    app()->instance(CsvDownloader::class, $csvDownloader);
});

$createExport = function (User $user, string $exporter = UserExporter::class): Export {
    $export = new Export();
    $export->user()->associate($user);
    $export->file_name = 'test-export.csv';
    $export->file_disk = 's3';
    $export->exporter = $exporter;
    $export->total_rows = 10;
    $export->completed_at = now();
    $export->save();

    return $export;
};

it('returns 403 when user lacks import_export.import permission', function () use ($createExport): void {
    $user = User::factory()->create();

    actingAs($user);

    $export = $createExport($user);

    get(URL::signedRoute('exports.download', ['export' => $export]))
        ->assertForbidden();
});

it('downloads the export when user is authorized', function () use ($createExport): void {
    $user = User::factory()->create();
    $user->givePermissionTo('import_export.import');

    actingAs($user);

    $export = $createExport($user);

    get(URL::signedRoute('exports.download', ['export' => $export]))
        ->assertSuccessful()
        ->assertDownload('test-export.csv');
});

it('returns 403 when the signed URL is invalid', function () use ($createExport): void {
    $user = User::factory()->create();
    $user->givePermissionTo('import_export.import');

    actingAs($user);

    $export = $createExport($user);

    get(route('exports.download', ['export' => $export]))
        ->assertForbidden();
});

it('returns 403 when the export belongs to a disabled add-on class', function () use ($createExport): void {
    $user = User::factory()->create();
    $user->givePermissionTo('import_export.import');

    actingAs($user);

    $export = $createExport($user, exporter: ServiceRequestsExporter::class);

    $settings = app(LicenseSettings::class);
    $settings->data->addons->serviceManagement = false;
    $settings->save();

    get(URL::signedRoute('exports.download', ['export' => $export]))
        ->assertForbidden();
});
