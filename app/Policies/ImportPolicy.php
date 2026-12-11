<?php

/*
<COPYRIGHT>

    Copyright © 2016-2026, Canyon GBS Inc. All rights reserved.

    Aiding App® is licensed under the Elastic License 2.0. For more details,
    see <https://github.com/canyongbs/aidingapp/blob/main/LICENSE.>

</COPYRIGHT>
*/

namespace App\Policies;

use App\Enums\Feature;
use App\Models\Authenticatable;
use App\Models\Import;
use App\Support\FeatureAccessResponse;
use Illuminate\Auth\Access\Response;

class ImportPolicy
{
    public function view(Authenticatable $authenticatable, Import $import): Response
    {
        if (in_array($import->importer, Feature::getDisabledImporterAndExporterClasses(), true)) {
            return FeatureAccessResponse::deny();
        }

        return $import->user()->is($authenticatable)
            ? Response::allow()
            : Response::deny('You do not have permission to view this import.');
    }
}
