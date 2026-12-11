<?php

/*
<COPYRIGHT>

    Copyright © 2016-2026, Canyon GBS Inc. All rights reserved.

    Aiding App® is licensed under the Elastic License 2.0. For more details,
    see <https://github.com/canyongbs/aidingapp/blob/main/LICENSE.>

</COPYRIGHT>
*/

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ImportExportTab: string implements HasLabel
{
    case Import = 'import';

    case Export = 'export';

    public function canView(): bool
    {
        return auth()->user()?->can('import_export.view-any') ?? false;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Import => 'Import',
            self::Export => 'Export',
        };
    }
}
