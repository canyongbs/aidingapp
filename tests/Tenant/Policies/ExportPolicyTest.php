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

$downloadUrl = fn (Export $export): string => URL::signedRoute('filament.exports.download', ['authGuard' => 'web', 'export' => $export, 'format' => 'csv'], absolute: false);

it('allows only the user who ran the export to download it', function () use ($createExport, $downloadUrl): void {
    $owner = User::factory()->create();
    $export = $createExport($owner);

    actingAs($owner);

    get($downloadUrl($export))->assertSuccessful();

    actingAs(User::factory()->create());

    get($downloadUrl($export))->assertForbidden();
});

it('forbids export download when the exporter belongs to a disabled add-on class', function () use ($createExport, $downloadUrl): void {
    $owner = User::factory()->create();
    $export = $createExport($owner, ServiceRequestsExporter::class);

    actingAs($owner);

    $settings = app(LicenseSettings::class);
    $settings->data->addons->serviceManagement = false;
    $settings->save();

    get($downloadUrl($export))->assertForbidden();
});
