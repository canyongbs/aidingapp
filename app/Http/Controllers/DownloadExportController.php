<?php

/*
<COPYRIGHT>

    Copyright © 2016-2026, Canyon GBS Inc. All rights reserved.

    Aiding App® is licensed under the Elastic License 2.0. For more details,
    see <https://github.com/canyongbs/aidingapp/blob/main/LICENSE.>

</COPYRIGHT>
*/

namespace App\Http\Controllers;

use App\Enums\Feature;
use App\Models\Export;
use Filament\Actions\Exports\Downloaders\CsvDownloader;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DownloadExportController extends Controller
{
    public function __invoke(Export $export): StreamedResponse
    {
        abort_unless(auth()->user()->can('import_export.import'), 403);
        abort_if(in_array($export->exporter, Feature::getDisabledImporterAndExporterClasses(), true), 403);

        return app(CsvDownloader::class)($export);
    }
}
