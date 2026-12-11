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
use App\Models\Import;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DownloadImportController extends Controller
{
    public function __invoke(Import $import): StreamedResponse
    {
        abort_unless(auth()->user()->can('import_export.import'), 403);
        abort_if(in_array($import->importer, Feature::getDisabledImporterAndExporterClasses(), true), 403);

        $path = "imports/{$import->getKey()}.csv";

        abort_unless(Storage::disk('s3')->exists($path), 404);

        return Storage::disk('s3')->download($path, $import->file_name);
    }
}
