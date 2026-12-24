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
use App\Filament\Exports\UserExporter;
use App\Filament\Imports\UserImporter;
use App\Filament\Pages\ImportExport;
use App\Livewire\ExportsTable;
use App\Livewire\ImportsTable;
use App\Models\Export;
use App\Models\Import;
use App\Models\User;
use App\Settings\LicenseSettings;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function (): void {
    Storage::fake('s3');
});

it('is gated by the import_export.view-any permission', function (): void {
    $user = User::factory()->create();

    actingAs($user);

    get(ImportExport::getUrl())->assertForbidden();

    $user->givePermissionTo('import_export.view-any');

    get(ImportExport::getUrl())->assertSuccessful();
});

it('renders the import/export page', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('import_export.view-any');

    actingAs($user);

    get(ImportExport::getUrl())
        ->assertSuccessful();
});

it('defaults the active tab to import', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('import_export.view-any');

    actingAs($user);

    Livewire::test(ImportExport::class)
        ->assertSet('activeTab', 'import');
});

it('keeps an authorized requested tab selected', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('import_export.view-any');

    actingAs($user);

    Livewire::withQueryParams(['tab' => 'export'])
        ->test(ImportExport::class)
        ->assertSet('activeTab', 'export');
});

it('falls back to the first visible tab when the requested tab is unknown', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('import_export.view-any');

    actingAs($user);

    Livewire::withQueryParams(['tab' => 'does-not-exist'])
        ->test(ImportExport::class)
        ->assertSet('activeTab', 'import');
});

it('syncs the active tab into the component state when switching tabs', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('import_export.view-any');

    actingAs($user);

    Livewire::test(ImportExport::class)
        ->assertSet('activeTab', 'import')
        ->set('activeTab', 'export')
        ->assertSet('activeTab', 'export');
});

it('marks the active tab as current', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('import_export.view-any');

    actingAs($user);

    $html = Livewire::test(ImportExport::class)
        ->set('activeTab', 'export')
        ->html();

    $activeLabel = null;

    if (preg_match('/<button\b(?=[^>]*aria-selected="true")[^>]*>(.*?)<\/button>/is', $html, $match)) {
        $activeLabel = trim(preg_replace('/\s+/', ' ', strip_tags($match[1])));
    }

    expect($activeLabel)->toContain('Export');
});

it('renders the import table', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('import_export.view-any');

    actingAs($user);

    Livewire::test(ImportsTable::class)
        ->assertSuccessful();
});

it('renders the export table', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('import_export.view-any');

    actingAs($user);

    Livewire::test(ExportsTable::class)
        ->assertSuccessful();
});

it('forbids export table requests without the import_export.view-any permission', function (): void {
    $user = User::factory()->create();

    actingAs($user);

    Livewire::test(ExportsTable::class)
        ->assertForbidden();
});

it('forbids import table requests without the import_export.view-any permission', function (): void {
    $user = User::factory()->create();

    actingAs($user);

    Livewire::test(ImportsTable::class)
        ->assertForbidden();
});

it('displays import records in the import table', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('import_export.view-any');

    actingAs($user);

    $import = new Import();
    $import->user()->associate($user);
    $import->file_name = 'test-import.csv';
    $import->file_path = '/tmp/test-import.csv';
    $import->importer = UserImporter::class;
    $import->total_rows = 100;
    $import->save();

    Livewire::test(ImportsTable::class)
        ->assertCanSeeTableRecords([$import]);
});

it('shows import download button when import is completed and file exists and user has permission', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('import_export.view-any');
    $user->givePermissionTo('import_export.import');

    actingAs($user);

    $import = new Import();
    $import->user()->associate($user);
    $import->file_name = 'test-import.csv';
    $import->file_path = '/tmp/test-import.csv';
    $import->importer = UserImporter::class;
    $import->total_rows = 50;
    $import->completed_at = now();
    $import->save();

    Storage::disk('s3')->put("imports/{$import->getKey()}.csv", 'test,data');

    Livewire::test(ImportsTable::class)
        ->assertTableActionVisible('download', $import);
});

it('hides import download button when the import is not completed', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('import_export.view-any');
    $user->givePermissionTo('import_export.import');

    actingAs($user);

    $import = new Import();
    $import->user()->associate($user);
    $import->file_name = 'test-import.csv';
    $import->file_path = '/tmp/test-import.csv';
    $import->importer = UserImporter::class;
    $import->total_rows = 50;
    $import->save();

    Storage::disk('s3')->put("imports/{$import->getKey()}.csv", 'test,data');

    Livewire::test(ImportsTable::class)
        ->assertTableActionHidden('download', $import);
});

it('hides import download button when import file does not exist on disk', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('import_export.view-any');
    $user->givePermissionTo('import_export.import');

    actingAs($user);

    $import = new Import();
    $import->user()->associate($user);
    $import->file_name = 'test-import.csv';
    $import->file_path = '/tmp/test-import.csv';
    $import->importer = UserImporter::class;
    $import->total_rows = 50;
    $import->completed_at = now();
    $import->save();

    Livewire::test(ImportsTable::class)
        ->assertTableActionHidden('download', $import);
});

it('hides import download button when user lacks import_export.import permission', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('import_export.view-any');

    actingAs($user);

    $import = new Import();
    $import->user()->associate($user);
    $import->file_name = 'test-import.csv';
    $import->file_path = '/tmp/test-import.csv';
    $import->importer = UserImporter::class;
    $import->total_rows = 50;
    $import->completed_at = now();
    $import->save();

    Storage::disk('s3')->put("imports/{$import->getKey()}.csv", 'test,data');

    Livewire::test(ImportsTable::class)
        ->assertTableActionHidden('download', $import);
});

it('displays export records in the export table', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('import_export.view-any');

    actingAs($user);

    $export = new Export();
    $export->user()->associate($user);
    $export->file_name = 'test-export.csv';
    $export->file_disk = 's3';
    $export->exporter = UserExporter::class;
    $export->total_rows = 200;
    $export->save();

    Livewire::test(ExportsTable::class)
        ->assertCanSeeTableRecords([$export]);
});

it('shows export download button when the export is completed and the user has permission', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('import_export.view-any');
    $user->givePermissionTo('import_export.import');

    actingAs($user);

    $export = new Export();
    $export->user()->associate($user);
    $export->file_name = 'test-export.csv';
    $export->file_disk = 's3';
    $export->exporter = UserExporter::class;
    $export->total_rows = 200;
    $export->completed_at = now();
    $export->save();

    Livewire::test(ExportsTable::class)
        ->assertTableActionVisible('download', $export);
});

it('hides export download button when the export is not completed', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('import_export.view-any');
    $user->givePermissionTo('import_export.import');

    actingAs($user);

    $export = new Export();
    $export->user()->associate($user);
    $export->file_name = 'test-export.csv';
    $export->file_disk = 's3';
    $export->exporter = UserExporter::class;
    $export->total_rows = 200;
    $export->save();

    Livewire::test(ExportsTable::class)
        ->assertTableActionHidden('download', $export);
});

it('hides export download button when user lacks import_export.import permission', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('import_export.view-any');

    actingAs($user);

    $export = new Export();
    $export->user()->associate($user);
    $export->file_name = 'test-export.csv';
    $export->file_disk = 's3';
    $export->exporter = UserExporter::class;
    $export->total_rows = 200;
    $export->completed_at = now();
    $export->save();

    Livewire::test(ExportsTable::class)
        ->assertTableActionHidden('download', $export);
});

it('hides disabled add-on records from the import table', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('import_export.view-any');

    actingAs($user);

    // No importer is mapped to an add-on yet, so a mapped exporter class stands in.
    $disabledImport = new Import();
    $disabledImport->user()->associate($user);
    $disabledImport->file_name = 'service-requests-import.csv';
    $disabledImport->file_path = '/tmp/service-requests-import.csv';
    $disabledImport->setAttribute('importer', ServiceRequestsExporter::class);
    $disabledImport->total_rows = 10;
    $disabledImport->save();

    $enabledImport = new Import();
    $enabledImport->user()->associate($user);
    $enabledImport->file_name = 'users-import.csv';
    $enabledImport->file_path = '/tmp/users-import.csv';
    $enabledImport->importer = UserImporter::class;
    $enabledImport->total_rows = 10;
    $enabledImport->save();

    $settings = app(LicenseSettings::class);
    $settings->data->addons->serviceManagement = false;
    $settings->save();

    Livewire::test(ImportsTable::class)
        ->assertCanNotSeeTableRecords([$disabledImport])
        ->assertCanSeeTableRecords([$enabledImport]);
});

it('hides disabled add-on exporters from the export table', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('import_export.view-any');

    actingAs($user);

    $disabledExport = new Export();
    $disabledExport->user()->associate($user);
    $disabledExport->file_name = 'service-requests-export.csv';
    $disabledExport->file_disk = 's3';
    $disabledExport->exporter = ServiceRequestsExporter::class;
    $disabledExport->total_rows = 10;
    $disabledExport->completed_at = now();
    $disabledExport->save();

    $enabledExport = new Export();
    $enabledExport->user()->associate($user);
    $enabledExport->file_name = 'users-export.csv';
    $enabledExport->file_disk = 's3';
    $enabledExport->exporter = UserExporter::class;
    $enabledExport->total_rows = 10;
    $enabledExport->completed_at = now();
    $enabledExport->save();

    $settings = app(LicenseSettings::class);
    $settings->data->addons->serviceManagement = false;
    $settings->save();

    Livewire::test(ExportsTable::class)
        ->assertCanNotSeeTableRecords([$disabledExport])
        ->assertCanSeeTableRecords([$enabledExport]);
});
