<?php

use App\Features\DuplicateProjectsFeature;
use Illuminate\Database\Migrations\Migration;

return new class () extends Migration {
    public function up(): void
    {
        DuplicateProjectsFeature::activate();
    }

    public function down(): void
    {
        DuplicateProjectsFeature::deactivate();
    }
};
